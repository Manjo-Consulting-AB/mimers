#!/usr/bin/env python3
"""Enhetstester för kön (ko/). Bara rena funktioner; inget nätanrop.

    python3 .github/scripts/test_ko.py
"""
import os
import subprocess
import sys
from datetime import datetime, timezone

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))

import omfangsruta  # noqa: E402
from ko import agent, ci, flode, kropp, lokalt, proc, prompter, steg, tillstand  # noqa: E402
from ko.konfig import (ARKITEKTSVAR_MARKOR, CI_PAGAR_TAK, CI_STEG_OMFANG, CI_STEG_TESTER, IN_PROGRESS,  # noqa: E402
                       NEEDS_HUMAN, SPARRADE_VERKTYG)

ROT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

FEL = []


def fall(namn, fakt, vantat):
    if fakt != vantat:
        FEL.append(f"{namn}: väntade {vantat!r}, fick {fakt!r}")


def t_(**over):
    return {**tillstand.nytt("deepseek"), **over}


def f_(ci="gron", ci_steg=(), pr=True, head="h1", ci_pagat=0, **t):
    return {"pr": pr, "head": head, "ci": ci, "ci_steg": set(ci_steg), "ci_pagat": ci_pagat, "t": t_(**t)}


# --- steg.nasta_steg: hela beslutstabellen -------------------------------
TABELL = [
    ("ingen PR bygger", f_(pr=False), steg.BYGG),
    ("väntande fynd åtgärdas", f_(fynd="x"), steg.ATGARDA),
    ("fynd går före rött CI", f_(ci="rod", ci_steg=[CI_STEG_TESTER], fynd="x"), steg.ATGARDA),
    ("fynd utan budget till Tony", f_(fynd="x", varv=5, varv_tak=5), steg.TONY),
    ("röd omfångsgrind frågar arkitekten", f_(ci="rod", ci_steg=[CI_STEG_OMFANG]), steg.ARKITEKT_OMFANG),
    ("omfång + tester frågar arkitekten först", f_(ci="rod", ci_steg=[CI_STEG_OMFANG, CI_STEG_TESTER]), steg.ARKITEKT_OMFANG),
    ("omfång redan frågat på head, tester kvar", f_(ci="rod", ci_steg=[CI_STEG_OMFANG, CI_STEG_TESTER], omfang_fragad_sha="h1"), steg.CI_TILL_FYND),
    ("bara omfång kvar efter svaret till Tony", f_(ci="rod", ci_steg=[CI_STEG_OMFANG], omfang_fragad_sha="h1"), steg.TONY),
    ("omfång frågat på gammal head frågas igen", f_(ci="rod", ci_steg=[CI_STEG_OMFANG], omfang_fragad_sha="h0"), steg.ARKITEKT_OMFANG),
    ("bara tester körs om en gång", f_(ci="rod", ci_steg=[CI_STEG_TESTER]), steg.KOR_OM_CI),
    ("tester efter omkörning blir fynd", f_(ci="rod", ci_steg=[CI_STEG_TESTER], omkord_sha="h1"), steg.CI_TILL_FYND),
    ("annat rött blir fynd", f_(ci="rod", ci_steg=["Statisk analys"]), steg.CI_TILL_FYND),
    ("rött utan budget till Tony", f_(ci="rod", ci_steg=["Statisk analys"], varv=5, varv_tak=5), steg.TONY),
    ("grönt ogranskat granskas", f_(), steg.GRANSKA),
    ("oläsbar CI granskas ändå", f_(ci="olasbar"), steg.GRANSKA),
    ("granskad gammal head granskas om", f_(granskad_sha="h0", utfall="godkänd"), steg.GRANSKA),
    ("godkänd och grön mergas", f_(granskad_sha="h1", utfall="godkänd"), steg.MERGA),
    ("godkänd medan CI pågår väntar", f_(ci="pagar", granskad_sha="h1", utfall="godkänd"), steg.VANTA_CI),
    ("godkänd, CI pågått i sex timmar, till Tony", f_(ci="pagar", ci_pagat=CI_PAGAR_TAK, granskad_sha="h1", utfall="godkänd"), steg.TONY),
    ("godkänd men CI saknas till Tony", f_(ci="saknas", granskad_sha="h1", utfall="godkänd"), steg.TONY),
    ("godkänd med fråga frågar arkitekten", f_(granskad_sha="h1", utfall="godkänd", fragor_till_arkitekt="?"), steg.ARKITEKT),
    ("godkänd, arkitekten svarat, mergas", f_(granskad_sha="h1", utfall="godkänd", fragor_till_arkitekt="?", arkitekt_fragad=True), steg.MERGA),
    ("eskalera frågar arkitekten", f_(granskad_sha="h1", utfall="eskalera"), steg.ARKITEKT),
    ("eskalera igen till Tony", f_(granskad_sha="h1", utfall="eskalera", arkitekt_fragad=True), steg.TONY),
    ("issue-fel till Tony", f_(granskad_sha="h1", utfall="issue-fel"), steg.TONY),
    ("omtag utan fynd till Tony", f_(granskad_sha="h1", utfall="omtag"), steg.TONY),
]
for namn, fakta, vantat in TABELL:
    fall(namn, steg.nasta_steg(fakta)[0], vantat)

# --- budgeten: sista varvet går till nästa modell ------------------------
fall("DeepSeek-PR har fem varv", tillstand.nytt("deepseek")["varv_tak"], 5)
fall("Sonnet-PR har fyra varv", tillstand.nytt("sonnet")["varv_tak"], 4)
fall("åtgärdsvarven för DeepSeek",
     [flode.modell_for_varv(t_(varv=v)) for v in range(5)], ["deepseek"] * 3 + ["sonnet", "opus"])
fall("åtgärdsvarven för Sonnet",
     [flode.modell_for_varv({**tillstand.nytt("sonnet"), "varv": v}) for v in range(4)], ["sonnet"] * 3 + ["opus"])
fall("fyra nya varv från Tony slutar hos Opus",
     [flode.modell_for_varv(t_(varv=v, varv_tak=9)) for v in range(5, 9)], ["deepseek", "deepseek", "sonnet", "opus"])
fall("DeepSeek går hela vägen till Opus", flode.byggforsok("deepseek"), ["deepseek"] * 3 + ["sonnet", "opus"])
fall("Sonnet eskalerar till Opus", flode.byggforsok("sonnet"), ["sonnet"] * 3 + ["opus"])
fall("Opus har ingen över sig i bygget", flode.byggforsok("opus"), ["opus"] * 3)
fall("byggare ur etiketter", flode.valj_byggare(["model:sonnet", "model:opus"]), "opus")

# --- tillståndet överlever kommentaren, även med --> i fynden -----------
t = t_(fynd="a --> b } --> c", varv=2)
_, tillbaka = tillstand.tolka([{"id": 7, "body": "annat"}, {"id": 9, "body": tillstand.text(t)}])
fall("tillstånd tur och retur", tillbaka, t)
fall("kommentaren bär ingen -->", tillstand.text(t).count("-->"), 1)
fall("okänd tråd", tillstand.tolka([{"id": 1, "body": "hej"}]), (None, None))
fall("nytt tillstånd har förra granskningen",
     (tillstand.nytt("sonnet")["forra_granskning_sha"], tillstand.nytt("sonnet")["forra_fynd"]), ("", ""))
_, gammalt = tillstand.tolka([{"id": 3, "body": f'{tillstand.MARKOR}{{"byggare": "sonnet", "varv": 1}} -->'}])
fall("gammalt tillstånd utan fälten läses",
     (gammalt["varv"], gammalt["forra_granskning_sha"], gammalt["forra_fynd"]), (1, "", ""))
fall("gammalt tillstånd utan uppfoljningar läses med tom lista", gammalt["uppfoljningar"], [])
fall("nytt tillstånd har tom uppföljningslista", tillstand.nytt("sonnet")["uppfoljningar"], [])

# --- trådläsning ---------------------------------------------------------
tråd = [{"body": "### Gammal notis"}, {"body": "Fråga del 1"}, {"body": "Fråga del 2"}]
fall("människans svans", flode.manniskans_svans(tråd), "Fråga del 1\n\nFråga del 2")
fall("svansen bryts av köns markör", flode.manniskans_svans(tråd + [{"body": "<!-- mimers-ko: notis -->\nx"}]), "")
svar = {"svar": "Bevilja.", "kraver_kodandring": False, "undantag": ["tests/Feature/XTest.php"]}
kommentar = prompter.arkitektkommentar("Opus - arkitektsvar på omfångsgrinden", svar, ARKITEKTSVAR_MARKOR)
fall("omfangsruta läser undantaget", omfangsruta.undantag_ur_kommentar(kommentar), ["tests/Feature/XTest.php"])
fall("senaste arkitektsvar", flode.senaste_arkitektsvar([{"body": kommentar}, {"body": "tack"}]), kommentar)
fall("notis är inget arkitektsvar",
     flode.senaste_arkitektsvar([{"body": f"{flode.NOTISMARKOR}\n### Hittade inget arkitektsvar\nx"}]), "")

# --- PR-kroppen ----------------------------------------------------------
ny = kropp.ny("12", "## Sammanfattning\n\nGjort.\n\n## Processnoteringen\n\nInget.")
fall("Closes först", ny.splitlines()[0], "Closes #12")
fall("felstavad rubrik lagad", "## Processnotering\n" in ny and "Processnoteringen" not in ny, True)
fall("saknat fält synligt", "## Frågor och antaganden\n\n" + kropp.SAKNAS in ny, True)
med = kropp.med_atgardsvarv(ny, 1, "DeepSeek", "abcdef123", ["app/X.php"], "### In scope\n\n- `tests/**`\n")
fall("åtgärdsvarv markerar utanför rutan", "`app/X.php` (utanför In scope)" in med, True)
ersatt = kropp.ersatt(med, "12", "## Sammanfattning\n\nNy text.")
fall("ersatt behåller Closes", ersatt.startswith("Closes #12"), True)
fall("ersatt behåller retro-fält", "## Processnotering\n\nInget." in ersatt, True)
fall("ersatt behåller åtgärdsvarven sist", ersatt.rstrip().endswith("(utanför In scope)"), True)

bygg = kropp.med_byggforsok(ny, [(1, "Sonnet", "phpstan", kropp.forsta_felrad(
    " ------ ----\n  Line   tests/X.php\n  45     Variable $nyckel might not be defined.\n [ERROR] Found 1 error"))])
fall("byggförsök i kroppen", "- Försök 1 (Sonnet) föll i phpstan: `45     Variable $nyckel might not be defined.`" in bygg, True)
fall("inga fallna försök, ingen rubrik", kropp.med_byggforsok(ny, []), ny)
fall("retro-fälten läses före byggförsöken", kropp.pr_kroppen.innehall_under(bygg, "Processnotering"), "Inget.")
med2 = kropp.med_atgardsvarv(bygg, 1, "Sonnet", "abcdef123", ["tests/A.php"], "### In scope\n\n- `tests/**`\n")
ersatt2 = kropp.ersatt(med2, "12", "## Sammanfattning\n\nNytt.")
fall("ersatt behåller byggförsöken", "## Byggförsök" in ersatt2 and "## Åtgärdsvarv" in ersatt2, True)
fall("ersatt släpper gammal sammanfattning", "Gjort." in ersatt2, False)

ISSUE = ("### Mål\n\nGör X.\n   ## Inte en PR-rubrik\n\n### Läs\n\n[[ADR-0106 Ändringsloggen]] Riktning 4\n\n"
         "### Klart när\n\n- [ ] Provet fäller Y.\n- [x] Sviten är grön.\n")
med_upp = kropp.ny("12", "## Sammanfattning\n\nGjort.", ISSUE)
fall("uppgiften efter Closes", med_upp.split("\n\n")[1], "## Uppgiften")
fall("mål och klart när kopierade", "Gör X." in med_upp and "- Provet fäller Y." in med_upp, True)
fall("rubrik i målet avväpnad", "   \\## Inte en PR-rubrik" in med_upp, True)
fall("uppgiften stör inte sammanfattningen", kropp.pr_kroppen.innehall_under(med_upp, "Sammanfattning"), "Gjort.")
fall("ingen uppgift utan mål och klart när", kropp.uppgiften("ingen mall"), "")
ersatt3 = kropp.ersatt(med_upp, "12", "## Sammanfattning\n\nOmskrivet.")
fall("ersatt behåller uppgiften", "## Uppgiften" in ersatt3 and "Gör X." in ersatt3 and "Omskrivet." in ersatt3, True)
granskning = prompter.granska(ISSUE, "diff", "kropp", "")
fall("granskaren får läslistan", "=== LÄSLISTAN ===\n[[ADR-0106 Ändringsloggen]] Riktning 4" in granskning, True)
fall("granskaren ska öppna dokumenten", "Öppna och läs varje dokument i läslistan" in granskning, True)
fall("schemat kräver iakttagelser", "iakttagelser" in prompter.GRANSKNINGSSCHEMA["required"], True)
fall("första granskningen får regeln om iakttagelser", "skriver du i `iakttagelser`" in granskning, True)
fall("schemat kräver uppfoljningar", "uppfoljningar" in prompter.GRANSKNINGSSCHEMA["required"], True)
fall("uppföljningen har rubrik och beskrivning",
     prompter.GRANSKNINGSSCHEMA["properties"]["uppfoljningar"]["items"]["required"],
     ["rubrik", "beskrivning"])
fall("första granskningen får punkt 7", "7. Det som kräver en egen issue" in granskning
     and "`uppfoljningar`" in granskning, True)
OMGRANSKNING = ("=== FÖRRA GRANSKNINGENS FYND ===", "=== ÄNDRAT SEDAN FÖRRA GRANSKNINGEN ===",
                "Ett fynd får ge `omtag` bara om")
fall("första granskningen saknar omgranskningsavsnitten", [s in granskning for s in OMGRANSKNING], [False] * 3)
fall("utan delta ändrar förra fynd inget", prompter.granska(ISSUE, "diff", "kropp", "", "1. x", None), granskning)
omgranskning = prompter.granska(ISSUE, "diff", "kropp", "", "1. Provet saknas.", "delta-raden")
fall("omgranskningen får avsnitten och regeln", [s in omgranskning for s in OMGRANSKNING], [True] * 3)
fall("omgranskningen får fynd, delta och hela diffen",
     all(s in omgranskning for s in ("1. Provet saknas.", "delta-raden", "=== DIFFEN ===\ndiff")), True)

# --- CI-fynd -------------------------------------------------------------
fall("tomt CI säger det", "Inget gick att läsa" in ci.fynd({"steg": set(), "rader": [], "loggar": []}), True)
lang = ci.fynd({"steg": {"Tester"}, "rader": ["fel"], "loggar": [("test", "x" * 50000)]})
fall("CI-fynd kapas", len(lang) < 8000, True)

# --- kapa och ANSI-färgkoder --------------------------------------------
fall("färgkoder bort", proc.kapa("\x1b[32;1m✓\x1b[39;22m Tests: 12 passed", 3000), "✓ Tests: 12 passed")
ofargad = proc.kapa("a" * 2000, 1000)
fall("ofärgad text kapas som förut", ofargad.startswith("a" * 250) and ofargad.endswith("a" * 750), True)
fall("ofärgad text räknar utelämnade", "[... 1000 tecken utelämnade ...]" in ofargad, True)
fargad_lang = "".join(f"\x1b[32m{c}\x1b[39m" for c in "x" * 2000)
fargad_kapad = proc.kapa(fargad_lang, 1000)
fall("färgad text över gränsen visar svansen", fargad_kapad.endswith("x" * 750) and "\x1b" not in fargad_kapad, True)
fall("färgkoder äter inte av gränsen", "[... 1000 tecken utelämnade ...]" in fargad_kapad, True)

# --- övrigt --------------------------------------------------------------
nu = datetime(2026, 11, 30, 10, 0, tzinfo=timezone.utc)
fall("sessionsgräns med tid", agent.sessionsgransens_vantan("You've hit your session limit · resets 1:30pm (UTC)", nu), 3 * 3600 + 30 * 60 + 120)
fall("sessionsgräns utan tid", agent.sessionsgransens_vantan("hit your usage limit", nu), 1800)
fall("inget sessionsfel", agent.sessionsgransens_vantan("annat fel", nu), None)
fall("peak måndag 07 UTC", agent.is_peak(datetime(2026, 11, 30, 7, tzinfo=timezone.utc)), True)
fall("inte peak lördag", agent.is_peak(datetime(2026, 11, 28, 7, tzinfo=timezone.utc)), False)
fall("röd main pausar samma sha", lokalt.bas_rod_paus_galler({"sha": "a", "tid": 100}, "a", 200), True)
fall("röd main släpper ny sha", lokalt.bas_rod_paus_galler({"sha": "a", "tid": 100}, "b", 200), False)
fall("git commit spärrad", "Bash(git commit:*)" in SPARRADE_VERKTYG and "Bash(gh:*)" in SPARRADE_VERKTYG, True)
fall("spärren står sist i kommandot", agent._kommando("sonnet", ["--output-format", "text"])[-len(SPARRADE_VERKTYG) - 1:],
     ["--disallowedTools", *SPARRADE_VERKTYG])
fall("allow-radens prefix", agent._kommando("opus", [])[:6],
     ["claude", "-p", "--model", "opus", "--permission-mode", "bypassPermissions"])

# --- omfångsstoppet före bygget (M124) ----------------------------------

STOPPKROPP = """### In scope

```shell
docs/**
```

### Out of scope

```shell
app/Http/**
```

### Mål

`/settings/security` nås från navigeringen.
"""


class _Byggdes(Exception):
    pass


def _stubba_gh(etiketter, bort, kommentarer):
    """Fångar etikett- och kommentarsanropen, och tystar notisen."""
    gamla = (flode.gh.satt_etikett, flode.gh.ta_bort_etikett, flode.gh.kommentera, flode.notis)
    flode.gh.satt_etikett = lambda n, e: etiketter.append(e)
    flode.gh.ta_bort_etikett = lambda n, e: bort.append(e)
    flode.gh.kommentera = lambda n, t: kommentarer.append(t)
    flode.notis = lambda *a, **k: None
    return gamla


def _aterstall_gh(gamla):
    flode.gh.satt_etikett, flode.gh.ta_bort_etikett, flode.gh.kommentera, flode.notis = gamla


def test_bygg_stoppar_utan_att_starta_byggaren():
    kommentarer, etiketter, bort = [], [], []
    gamla_gh = _stubba_gh(etiketter, bort, kommentarer)
    gamla_usage, gamla_bygg = flode.agent.usage_ok, flode.agent.bygg
    try:
        flode.agent.usage_ok = lambda: True

        def byggare(*a, **k):
            raise AssertionError("byggaren anropades")

        flode.agent.bygg = byggare
        try:
            resultat = flode.bygg({"nummer": 14, "kropp": STOPPKROPP, "titel": "X"},
                                  ROT, "sonnet", "gren")
        except AssertionError as e:
            resultat = f"fel: {e}"
    finally:
        flode.agent.usage_ok, flode.agent.bygg = gamla_usage, gamla_bygg
        _aterstall_gh(gamla_gh)
    fall("stoppet startar ingen byggare", resultat, None)
    fall("stoppet sätter needs-human", NEEDS_HUMAN in etiketter, True)
    fall("stoppet tar bort in-progress", bort, [IN_PROGRESS])
    fall("kommentaren bär lintkommentaren",
         bool(kommentarer) and "Nämnda rutter" in kommentarer[0], True)
    fall("kommentaren bär skälet",
         bool(kommentarer) and "Kön stoppar" in kommentarer[0]
         and "Out of scope" in kommentarer[0], True)
    fall("kommentaren säger vad som löser det",
         bool(kommentarer) and "spårad" in kommentarer[0]
         and "needs-human" in kommentarer[0], True)


def test_lintfel_stoppar_inte_bygget():
    kommentarer, etiketter, bort = [], [], []
    gamla_gh = _stubba_gh(etiketter, bort, kommentarer)
    gamla_usage, gamla_bygg = flode.agent.usage_ok, flode.agent.bygg
    gamla_analysera = flode.omfangslint.analysera
    gamla_bas = flode.git.bas
    try:
        flode.agent.usage_ok = lambda: True
        flode.git.bas = lambda wt: "bas-sha"

        def byggare(*a, **k):
            raise _Byggdes()

        flode.agent.bygg = byggare

        def spranger(*a, **k):
            raise RuntimeError("trasig lint")

        flode.omfangslint.analysera = spranger
        try:
            flode.bygg({"nummer": 15, "kropp": "", "titel": "X"}, ROT, "sonnet", "gren")
        except _Byggdes:
            anropad = True
        else:
            anropad = False
    finally:
        flode.agent.usage_ok, flode.agent.bygg = gamla_usage, gamla_bygg
        flode.omfangslint.analysera = gamla_analysera
        flode.git.bas = gamla_bas
        _aterstall_gh(gamla_gh)
    fall("lintfel stoppar inte bygget", anropad, True)
    fall("lintfel sätter ingen needs-human", NEEDS_HUMAN in etiketter, False)
    fall("lintfel tar inte bort in-progress", bort, [])


# --- granskningen och omgranskningen -------------------------------------

def _granska(t, head, svar, delta="delta-raden"):
    """Kör flode.granska() utan processanrop. Returnerar (prompten, kommentaren,
    sha:erna som deltat begärdes för)."""
    prompter_, spar, begarda = [], [], []
    gamla = (flode.agent.usage_ok, flode.agent.fraga, flode.gh.ta_bort_etikett, flode.gh.satt_etikett,
             flode.gh.kommentarer, flode.gh.diff, flode.granskningsspar.posta_spar, flode.git.git)

    def fraga(modell, prompt, cwd, schema):
        prompter_.append(prompt)
        return {"utlatande": "Granskat.", "fynd": [], "iakttagelser": [], "uppfoljningar": [],
                "fragor": [], **svar}

    def git_(args, cwd, check=True):
        begarda.append(args[-1])
        return subprocess.CompletedProcess(args, 128 if delta is None else 0, delta or "", "")

    try:
        flode.agent.usage_ok = lambda: True
        flode.agent.fraga = fraga
        flode.gh.ta_bort_etikett = flode.gh.satt_etikett = lambda n, e: None
        flode.gh.kommentarer = lambda n: []
        flode.gh.diff = lambda n: "hela-diffen"
        flode.granskningsspar.posta_spar = lambda pr, utfall, vem, text, repo: spar.append(text)
        flode.git.git = git_
        flode.granska({"nummer": 1, "head": head, "kropp": ""}, {"kropp": ISSUE}, t, ROT)
    finally:
        (flode.agent.usage_ok, flode.agent.fraga, flode.gh.ta_bort_etikett, flode.gh.satt_etikett,
         flode.gh.kommentarer, flode.gh.diff, flode.granskningsspar.posta_spar, flode.git.git) = gamla
    return prompter_[0], spar[0], begarda


def test_iakttagelser_paverkar_inte_utfallet():
    t = t_()
    _, kommentar, _ = _granska(t, "h1", {"utfall": "godkänd", "iakttagelser": ["Fokusringen klipps."]})
    fall("iakttagelser ger godkänd", t["utfall"], "godkänd")
    fall("iakttagelser blir inga fynd", (t["fynd"], t["forra_fynd"]), ("", ""))
    fall("iakttagelserna står under egen rubrik",
         "**Iakttagelser (påverkar inte utfallet)**\n- Fokusringen klipps." in kommentar, True)
    _, kommentar, _ = _granska(t_(), "h1", {"utfall": "omtag", "fynd": ["F."], "iakttagelser": ["I."]})
    fall("iakttagelserna står efter fynden",
         -1 < kommentar.find("**Fynd**") < kommentar.find("**Iakttagelser"), True)


def test_omgranskningen_far_forra_fynd_och_delta():
    t = t_()
    prompt, _, begarda = _granska(t, "h1", {"utfall": "omtag", "fynd": ["Provet saknas."]})
    fall("första granskningen begär inget delta", begarda, [])
    fall("första granskningen saknar delta-avsnitt", "=== ÄNDRAT SEDAN" in prompt, False)
    fall("granskningen sparar head och fynd",
         (t["forra_granskning_sha"], t["forra_fynd"]), ("h1", "1. Provet saknas."))
    t["granskad_sha"], t["fynd"] = "", ""  # som efter ett åtgärdsvarv
    prompt, kommentar, begarda = _granska(t, "h2", {"utfall": "godkänd"})
    fall("deltat tas från förra sha:n", begarda, ["h1..HEAD"])
    fall("förra fynden i prompten", "=== FÖRRA GRANSKNINGENS FYND ===\n1. Provet saknas." in prompt, True)
    fall("deltat i prompten", "=== ÄNDRAT SEDAN FÖRRA GRANSKNINGEN ===\ndelta-raden" in prompt, True)
    fall("ingen rad om saknad sha", "force-push" in kommentar, False)
    fall("godkänd nollar förra fynden", (t["forra_granskning_sha"], t["forra_fynd"]), ("h2", ""))
    prompt, _, begarda = _granska(t, "h2", {"utfall": "godkänd"})
    fall("samma head granskas i sin helhet", (begarda, "=== ÄNDRAT SEDAN" in prompt), ([], False))


def test_misslyckat_delta_granskar_allt():
    t = t_(forra_granskning_sha="borta123", forra_fynd="1. x")
    prompt, kommentar, _ = _granska(t, "h2", {"utfall": "godkänd"}, delta=None)
    fall("utan delta inga omgranskningsavsnitt", [s in prompt for s in OMGRANSKNING], [False] * 3)
    fall("utan delta skickas hela diffen", "=== DIFFEN ===\nhela-diffen" in prompt, True)
    fall("kommentaren säger att allt granskades", "`borta123` går inte att jämföra med" in kommentar, True)


def test_uppfoljningar_dedup_och_kommentar():
    t = t_()
    u = {"rubrik": "Webbkontrollerna lägger family_cap_exceeded på fel fält.",
         "beskrivning": "Fem vyer; ligger utanför den här PR:ens omfång."}
    _, kommentar, _ = _granska(t, "h1", {"utfall": "godkänd", "iakttagelser": ["I."],
                                         "uppfoljningar": [u]})
    fall("uppföljningen sparas", t["uppfoljningar"], [u])
    fall("kommentaren har uppföljningsavsnittet",
         "**Uppföljningar (blir issues när PR:en mergas)**\n- " + u["rubrik"] in kommentar, True)
    fall("uppföljningarna står efter iakttagelserna",
         -1 < kommentar.find("**Iakttagelser") < kommentar.find("**Uppföljningar"), True)

    t["granskad_sha"] = ""
    _, kommentar2, _ = _granska(t, "h2", {"utfall": "godkänd", "uppfoljningar": [u]})
    fall("samma rubrik två gånger ger en post", len(t["uppfoljningar"]), 1)
    fall("denna gransknings uppföljning står i kommentaren",
         "**Uppföljningar (blir issues när PR:en mergas)**\n- " + u["rubrik"] in kommentar2, True)

    _, kommentar3, _ = _granska(t_(), "h1", {"utfall": "godkänd"})
    fall("tom lista ger inget uppföljningsavsnitt", "**Uppföljningar" in kommentar3, False)


def _kor_pr_merge(t, merga_ok, skapa_fel=None):
    """Kör flode.kor_pr() fram till mergen med utbytt gh. Returnerar
    (skapa_issue-anrop, sparade tillstånd, notiser)."""
    skapade, sparade, notiser = [], [], []

    def skapa(titel, kropp, etiketter):
        if skapa_fel:
            raise skapa_fel
        skapade.append((titel, kropp, list(etiketter)))
        return str(100 + len(skapade))

    gamla = (flode.gh.satt_etikett, flode.gh.ta_bort_etikett, flode.gh.kommentera,
             flode.gh.pr, flode.gh.merga, flode.gh.skapa_issue, flode.git.head,
             flode.ci.vanta, flode.tillstand.las, flode.tillstand.spara, flode.notis,
             flode.granskningsspar.posta_spar)
    try:
        flode.gh.satt_etikett = lambda n, e: None
        flode.gh.ta_bort_etikett = lambda n, e: None
        flode.gh.kommentera = lambda n, text: {"id": 5}
        flode.gh.pr = lambda n: {"nummer": str(n), "titel": "X", "kropp": "", "gren": "gren",
                                 "head": "h1", "oppen": True, "mergad": False, "etiketter": []}
        flode.gh.merga = lambda n, sha: merga_ok
        flode.gh.skapa_issue = skapa
        flode.git.head = lambda wt: "h1"
        flode.ci.vanta = lambda head: "gron"
        flode.tillstand.las = lambda pr: (7, t)
        flode.tillstand.spara = lambda pr, kid, tt: (sparade.append(
            {**tt, "uppfoljningar": list(tt.get("uppfoljningar") or [])}), 7)[1]
        flode.notis = lambda *a, **k: notiser.append(a[0])
        flode.granskningsspar.posta_spar = lambda *a, **k: None
        flode.kor_pr({"nummer": "1", "titel": "Fix", "etiketter": []}, "2", ROT, "gren")
    finally:
        (flode.gh.satt_etikett, flode.gh.ta_bort_etikett, flode.gh.kommentera,
         flode.gh.pr, flode.gh.merga, flode.gh.skapa_issue, flode.git.head,
         flode.ci.vanta, flode.tillstand.las, flode.tillstand.spara, flode.notis,
         flode.granskningsspar.posta_spar) = gamla
    return skapade, sparade, notiser


def test_merge_skapar_uppfoljningsissues():
    u = [{"rubrik": "Rubrik ett", "beskrivning": "Vad ett."},
         {"rubrik": "Rubrik två", "beskrivning": "Vad två."}]
    t = t_(granskad_sha="h1", utfall="godkänd", uppfoljningar=list(u))
    skapade, sparade, notiser = _kor_pr_merge(t, True)
    fall("en issue per uppföljning", [s[0] for s in skapade], ["Rubrik ett", "Rubrik två"])
    fall("etiketten är uppföljning och inget Build",
         [s[2] for s in skapade], [["uppföljning"], ["uppföljning"]])
    fall("kroppen är beskrivningen plus raden",
         skapade[0][1], "Vad ett.\n\nRestes av granskningen av PR #2 (issue #1).")
    fall("listan är tom efter mergen", t["uppfoljningar"], [])
    fall("tillståndet sparas utan uppföljningar", sparade[-1]["uppfoljningar"], [])
    fall("notisen bär de nya numren",
         bool(notiser) and "#101" in notiser[0] and "#102" in notiser[0], True)

    t2 = t_(granskad_sha="h1", utfall="godkänd", uppfoljningar=list(u))
    skapade2, sparade2, notiser2 = _kor_pr_merge(t2, False)
    fall("misslyckad merge skapar inga issues", skapade2, [])
    fall("misslyckad merge behåller listan", t2["uppfoljningar"], u)
    fall("misslyckad merge sparar inte tom lista",
         all(s["uppfoljningar"] for s in sparade2), True)

    t3 = t_(granskad_sha="h1", utfall="godkänd", uppfoljningar=list(u))
    skapade3, sparade3, notiser3 = _kor_pr_merge(t3, True, skapa_fel=RuntimeError("nätet"))
    fall("fel vid issue-skapande påverkar inte mergen", t3["uppfoljningar"], [])
    fall("felet står i notisen",
         bool(notiser3) and "Kunde inte skapa" in notiser3[0], True)


def test_skapa_issue_skapar_etikett_om_den_saknas():
    anrop, resultat = [], {"view": 1}

    class R:
        def __init__(self, rc):
            self.returncode = rc

    def gh_(args, check=True, input=None):
        anrop.append(list(args))
        if args[:2] == ["label", "view"]:
            return R(resultat["view"])
        if args[:2] == ["label", "create"]:
            resultat["view"] = 0
        return R(0)

    def api_(sokvag, metod="GET", data=None, check=True):
        anrop.append(["api", metod, sokvag, data])
        return {"number": 42}

    gamla_gh, gamla_api = flode.gh._gh, flode.gh.api
    try:
        flode.gh._gh, flode.gh.api = gh_, api_
        nr = flode.gh.skapa_issue("Rubrik", "Kropp", ["uppföljning"])
        skapad = [a for a in anrop if a[:2] == ["label", "create"]]
        flode.gh.skapa_issue("Rubrik", "Kropp", ["uppföljning"])
    finally:
        flode.gh._gh, flode.gh.api = gamla_gh, gamla_api
    fall("skapa_issue returnerar numret", nr, "42")
    fall("etiketten skapas med färgen och beskrivningen",
         skapad, [["label", "create", "uppföljning", "--force", "--color", "FBCA04",
                   "--description", "Restes av granskningen; skrivs om till en agentuppgift före bygget"]])
    fall("issuen skapas med etiketten",
         [a for a in anrop if a[:2] == ["api", "POST"]][0][3]["labels"], ["uppföljning"])
    fall("befintlig etikett skapas inte om", len([a for a in anrop if a[:2] == ["label", "create"]]), 1)


def _kor_pr_pagar(t):
    """Kör flode.kor_pr() med CI som pågår. Returnerar (paus, etiketter satta,
    etiketter borttagna, kommentarer, sparade tillstånd)."""
    satta, borttagna, kommentarer, sparade = [], [], [], []
    namn = [(flode.gh, "satt_etikett"), (flode.gh, "ta_bort_etikett"), (flode.gh, "kommentera"),
            (flode.gh, "pr"), (flode.git, "head"), (flode.ci, "vanta"), (flode.ci, "pagaende"),
            (flode.tillstand, "las"), (flode.tillstand, "spara"), (flode, "notis"),
            (flode.granskningsspar, "posta_spar")]
    gamla = [getattr(m, n) for m, n in namn]
    paus = None
    try:
        flode.gh.satt_etikett = lambda n, e: satta.append(e)
        flode.gh.ta_bort_etikett = lambda n, e: borttagna.append(e)
        flode.gh.kommentera = lambda n, text: (kommentarer.append(text), {"id": 5})[1]
        flode.gh.pr = lambda n: {"nummer": str(n), "titel": "X", "kropp": "", "gren": "gren",
                                 "head": "h1", "oppen": True, "mergad": False, "etiketter": []}
        flode.git.head = lambda wt: "h1"
        flode.ci.vanta = lambda head: "pagar"
        flode.ci.pagaende = lambda head: ["Psalm"]
        flode.tillstand.las = lambda pr: (7, t)
        flode.tillstand.spara = lambda pr, kid, tt: (sparade.append(dict(tt)), 7)[1]
        flode.notis = lambda *a, **k: None
        flode.granskningsspar.posta_spar = lambda *a, **k: None
        try:
            flode.kor_pr({"nummer": "1", "titel": "Fix", "etiketter": []}, "2", ROT, "gren")
        except flode.Paus as e:
            paus = e
    finally:
        for (m, n), g in zip(namn, gamla):
            setattr(m, n, g)
    return paus, satta, borttagna, kommentarer, sparade


def test_godkand_medan_ci_pagar_pausar():
    t = t_(granskad_sha="h1", utfall="godkänd")
    paus, satta, borttagna, kommentarer, sparade = _kor_pr_pagar(t)
    fall("Paus höjs", paus is not None, True)
    fall("needs-human sätts inte", NEEDS_HUMAN in satta, False)
    fall("in-progress tas bort", IN_PROGRESS in borttagna, True)
    fall("ci_pagar_sha sparas", sparade[-1]["ci_pagar_sha"], "h1")
    fall("ci_pagar_sedan sparas", sparade[-1]["ci_pagar_sedan"] > 0, True)
    fall("ci_vantan_notad_sha sparas", sparade[-1]["ci_vantan_notad_sha"], "h1")
    fall("en kommentar om Psalm", len([k for k in kommentarer if "Psalm" in k]), 1)
    kommentarer.clear()
    paus2, satta2, _, kommentarer2, _ = _kor_pr_pagar(sparade[-1])
    fall("andra körningen pausar också", paus2 is not None, True)
    fall("andra körningen kommenterar inte igen", kommentarer2, [])
    gammalt = {**sparade[-1], "ci_pagar_sedan": sparade[-1]["ci_pagar_sedan"] - CI_PAGAR_TAK - 60}
    paus3, satta3, _, _, _ = _kor_pr_pagar(gammalt)
    fall("efter sex timmar sätts needs-human", NEEDS_HUMAN in satta3, True)
    fall("efter sex timmar ingen Paus", paus3, None)


def test_tolka_utan_nya_falt_ger_forval():
    nytt = tillstand.nytt("deepseek")
    gammal = {k: v for k, v in nytt.items()
              if k not in ("ci_pagar_sha", "ci_pagar_sedan", "ci_vantan_notad_sha")}
    _, t = tillstand.tolka([{"id": 1, "body": tillstand.text(gammal)}])
    fall("förvalen", (t["ci_pagar_sha"], t["ci_pagar_sedan"], t["ci_vantan_notad_sha"]), ("", 0, ""))


def test_pagaende_namnger_ofardiga_kontroller():
    gammal = ci.gh.check_runs
    try:
        ci.gh.check_runs = lambda sha: [{"name": "Psalm", "status": "queued"},
                                        {"name": "Alfa", "status": "in_progress"},
                                        {"name": "Klar", "status": "completed"}]
        ut = ci.pagaende("h1")
        ci.gh.check_runs = lambda sha: None
        tom = ci.pagaende("h1")
    finally:
        ci.gh.check_runs = gammal
    fall("sorterade namn på pågående", ut, ["Alfa", "Psalm"])
    fall("None ger tom lista", tom, [])


test_godkand_medan_ci_pagar_pausar()
test_tolka_utan_nya_falt_ger_forval()
test_pagaende_namnger_ofardiga_kontroller()
test_iakttagelser_paverkar_inte_utfallet()
test_omgranskningen_far_forra_fynd_och_delta()
test_misslyckat_delta_granskar_allt()
test_uppfoljningar_dedup_och_kommentar()
test_merge_skapar_uppfoljningsissues()
test_skapa_issue_skapar_etikett_om_den_saknas()

if FEL:
    print("\n".join(FEL))
    sys.exit(1)
print(f"test_ko: alla {len(TABELL)} stegfall och övriga prov gröna.")
