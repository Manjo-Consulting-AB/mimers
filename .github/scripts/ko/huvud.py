"""Startpunkten. En körning (cron var annan minut):

1. Tonys frågor till arkitekten (`fraga:arkitekt`) besvaras.
2. Tonys `atgarda:arkitektsvar` ger PR:en arkitektsvaret som fynd och nya varv.
3. Den äldsta öppna issuen med Build körs: byggs om den saknar PR, annars
   förs dess PR vidare från där tillståndet står.

Användning:
    kon.py              en vanlig körning
    kon.py --issue N    kör issue N före kön
    kon.py --pr N       för PR N vidare (issuen läses ur Closes-raden)
"""
import fcntl
import json
import os
import signal
import sys
import time

from . import agent, flode, gh, git, lokalt, prompter, tillstand
from .flode import Paus, notera
from .konfig import (ARKITEKTSVAR_MARKOR, ATGARDA_ARKITEKTSVAR, ATGARDA_ARKITEKTSVAR_VARV,
                     FRAGA_ARKITEKT, KRASCH_FIL, LAS, MAX_KRASCHER, NEEDS_HUMAN, REPO_ROOT)
from .proc import kapa, notis

sys.stdout.reconfigure(line_buffering=True)
sys.stderr.reconfigure(line_buffering=True)


class DodadAvSignal(BaseException):
    """SIGTERM (earlyoom) som undantag, så att finally-städningen körs."""


def _sigterm(signum, _):
    raise DodadAvSignal(signal.Signals(signum).name)


def las():
    os.makedirs(os.path.dirname(LAS), exist_ok=True)
    fd = open(LAS, "w")
    try:
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        print("🔒 En annan körning pågår.")
        sys.exit(0)
    return fd


# --- Tonys avtryckare ----------------------------------------------------

def besvara_arkitektfragor(nummer=None):
    for pr_nr in [nummer] if nummer else gh.prs_med_etikett(FRAGA_ARKITEKT):
        gh.ta_bort_etikett(pr_nr, FRAGA_ARKITEKT)  # före anropet: en krasch ska inte loopa mot Opus
        try:
            pr = gh.pr(pr_nr)
            fraga = flode.manniskans_svans(gh.kommentarer(pr_nr))
            if not fraga:
                notera(pr_nr, "Arkitektfrågan hittades inte",
                       f"PR:en bar `{FRAGA_ARKITEKT}`, men sist i tråden står ingen kommentar från en "
                       "människa. Skriv frågan som kommentar (utan `### `-rubrik) och sätt etiketten igen.")
                continue
            issue = flode.issue_for_pr(pr)
            svar = agent.fraga("opus", prompter.arkitekt(issue["kropp"] if issue else "", gh.diff(pr_nr), fraga),
                               REPO_ROOT, prompter.ARKITEKTSCHEMA)
            gh.kommentera(pr_nr, prompter.arkitektkommentar("Opus - arkitektsvar på din fråga", svar,
                                                            ARKITEKTSVAR_MARKOR))
            if svar["undantag"]:
                flode.kor_om_ci(pr["gren"], pr["head"])
            notis(f"🏛️ PR #{pr_nr}: arkitektsvar postat.")
        except Exception as e:
            notis(f"🚨 PR #{pr_nr}: arkitektfrågan föll: {e}", "tony")


def atgarda_arkitektsvar(nummer=None):
    """Arkitektsvaret blir fynd med nya varv, och PR:en körs direkt."""
    for pr_nr in [nummer] if nummer else gh.prs_med_etikett(ATGARDA_ARKITEKTSVAR):
        pr = gh.pr(pr_nr)
        issue = flode.issue_for_pr(pr)
        if not issue or not pr["gren"].startswith("feature/issue-"):
            gh.ta_bort_etikett(pr_nr, ATGARDA_ARKITEKTSVAR)
            notera(pr_nr, "Bara köns egna PR:er", f"`{ATGARDA_ARKITEKTSVAR}` gäller PR:er på `feature/issue-N`.")
            continue
        kid, t = tillstand.las(pr_nr)
        t = t or tillstand.nytt(flode.valj_byggare(issue["etiketter"]))
        if t["byggare"] == "deepseek" and agent.is_peak():
            continue  # etiketten står kvar; nästa körning efter peak tar den
        gh.ta_bort_etikett(pr_nr, ATGARDA_ARKITEKTSVAR)
        kommentarer = gh.kommentarer(pr_nr)
        svar = flode.senaste_arkitektsvar(kommentarer)
        if not svar:
            notera(pr_nr, "Hittade inget arkitektsvar",
                   "Ingen kommentar i tråden är ett arkitektsvar. Be arkitekten först med "
                   f"`{FRAGA_ARKITEKT}`, eller skriv svaret med *arkitektsvar* i första raden.")
            continue
        tillagg = flode.manniskans_svans(kommentarer)
        t["fynd"] = svar + (f"\n\n=== TONYS TILLÄGG ===\n{tillagg}" if tillagg else "")
        t["fynd_kalla"] = "arkitekten"
        t["varv_tak"] = t["varv"] + ATGARDA_ARKITEKTSVAR_VARV
        tillstand.spara(pr_nr, kid, t)
        gh.ta_bort_etikett(issue["nummer"], NEEDS_HUMAN)
        notera(pr_nr, "Arkitektsvaret plockat",
               f"Kör svaret som fynd, med {ATGARDA_ARKITEKTSVAR_VARV} nya åtgärdsvarv. Mergas när CI och granskning är gröna.")
        kor_skyddat(issue)


# --- en issue, med kraschhantering ---------------------------------------

def _krascher():
    try:
        with open(KRASCH_FIL, encoding="utf-8") as f:
            return json.load(f)
    except (OSError, ValueError):
        return {}


def _spara_krascher(k):
    with open(KRASCH_FIL, "w", encoding="utf-8") as f:
        json.dump(k, f)


def kor_skyddat(issue):
    """Kör issuen. En krasch lämnar PR och tillstånd orörda - nästa körning
    fortsätter - och blir needs-human först efter MAX_KRASCHER i rad."""
    n = issue["nummer"]
    krascher = _krascher()
    try:
        flode.kor_issue(issue)
        krascher.pop(n, None)
    except Paus as p:
        print(f"⏸️ Pausar: {p}")
    except (Exception, DodadAvSignal) as e:
        krascher[n] = krascher.get(n, 0) + 1
        orsak = f"dödad av {e}" if isinstance(e, DodadAvSignal) else f"kraschade: {e}"
        print(f"🚨 #{n} {orsak}")
        if krascher[n] >= MAX_KRASCHER:
            flode.till_tony(n, None, f"Kön {orsak} {krascher[n]} gånger i rad.\n```\n{kapa(str(e), 2000)}\n```")
            krascher.pop(n)
        else:
            notis(f"⚠️ #{n}: kön {orsak.splitlines()[0][:200]} - försöker igen nästa körning.")
        if isinstance(e, DodadAvSignal):
            raise
    finally:
        _spara_krascher(krascher)


def nasta_issue():
    issues = gh.build_issues()
    if not issues:
        print("Kön är tom.")
        return
    issue = issues[0]
    if NEEDS_HUMAN in issue["etiketter"]:
        print(f"🛑 Kön står på #{issue['nummer']} (needs-human).")
        return
    if not gh.oppen_pr_for_gren(f"feature/issue-{issue['nummer']}"):
        main_sha = git.natverk(["ls-remote", "origin", "refs/heads/main"], REPO_ROOT).stdout.split()[:1]
        if main_sha and lokalt.bas_rod_paus_galler(lokalt.las_bas_rod(), main_sha[0], time.time()):
            print("⏸️ Testsviten var röd på main nyss och main har inte flyttat.")
            return
    kor_skyddat(issue)


def main(argv):
    fd = las()
    signal.signal(signal.SIGTERM, _sigterm)
    try:
        git.underhall()
        lokalt.stada()
        if len(argv) == 2 and argv[0] == "--issue":
            kor_skyddat(gh.issue(argv[1]))
        elif len(argv) == 2 and argv[0] == "--pr":
            issue = flode.issue_for_pr(gh.pr(argv[1]))
            if not issue:
                sys.exit(f"PR #{argv[1]} har ingen Closes-rad.")
            kor_skyddat(issue)
        elif len(argv) == 2 and argv[0] == "--arkitekt":
            besvara_arkitektfragor(argv[1])
        elif not argv:
            besvara_arkitektfragor()
            atgarda_arkitektsvar()
            nasta_issue()
        else:
            sys.exit(__doc__)
    finally:
        fcntl.flock(fd, fcntl.LOCK_UN)
        fd.close()
