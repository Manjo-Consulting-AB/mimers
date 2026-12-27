"""Utförandet: varje steg som steg.nasta_steg() kan välja.

Ett steg gör sin sak, skriver tillståndet och returnerar. Inget steg avslutar
processen och inget steg anropar ett annat; loopen i kor_pr() läser om fakta
och frågar steg.nasta_steg() igen.
"""
import re
import time

from . import agent, ci, gh, git, kropp, lokalt, prompter, steg, tillstand
from .konfig import (ARKITEKTSVAR_MARKOR, COMPOSER, BYGGFORSOK, modellkedja, GODKAND, IN_PROGRESS,
                     KO_MARKOR, NAMN, NEEDS_HUMAN)
from .proc import kapa, kor, notis

import granskningsspar
import omfangslint

MAX_STEG = 40
NOTISMARKOR = "<!-- mimers-ko: notis -->"


class Paus(Exception):
    """Kön ska sluta för den här körningen utan att något är fel (peak hours,
    usage-fönstret). Nästa körning fortsätter där tillståndet står."""


def valj_byggare(etiketter):
    if "model:opus" in etiketter:
        return "opus"
    if "model:sonnet" in etiketter:
        return "sonnet"
    return "deepseek"


byggforsok = modellkedja


def notera(nummer, rubrik, text):
    """En kommentar från kön. Markören skiljer den från en människas."""
    gh.kommentera(nummer, f"{NOTISMARKOR}\n### {rubrik}\n{text}")


def ar_maskinkommentar(body):
    body = (body or "").lstrip()
    return KO_MARKOR in body or body.startswith("### ")


def manniskans_svans(kommentarer):
    """Den obrutna svansen av mänskliga kommentarer sist i tråden."""
    svans = []
    for k in reversed(kommentarer):
        body = (k.get("body") or "").strip()
        if not body:
            continue
        if ar_maskinkommentar(body):
            break
        svans.append(body)
    return "\n\n".join(reversed(svans))


def senaste_arkitektsvar(kommentarer):
    """Senaste arkitektsvaret i tråden: köns (markören) eller en människas
    egen kommentar med `arkitektsvar` i första raden."""
    for k in reversed(kommentarer):
        body = k.get("body") or ""
        forsta = next((r.strip().lstrip("#*> ").lower() for r in body.splitlines() if r.strip()), "")
        if ARKITEKTSVAR_MARKOR in body or ("arkitektsvar" in forsta and NOTISMARKOR not in body):
            return body
    return ""


def issue_for_pr(pr):
    m = re.search(r"Closes #(\d+)", pr["kropp"], re.I)
    return gh.issue(m.group(1)) if m else None


# --- byggfasen -----------------------------------------------------------

def omfangsnotis(issue, wt, byggare):
    """Omfångslinten före bygget. Returnerar (text, skäl): kommentaren att
    posta (eller "") och skälet som stoppar bygget i läget `fast` (eller None).
    Ett fel här ger ("", None) — linten får aldrig stoppa kön av misstag."""
    try:
        mekaniska, fraga, innanfor, lage = omfangslint.analysera(issue["kropp"], wt)
        modellfynd = []
        if fraga:
            svar = agent.bygg(byggare, fraga, wt)
            if git.ocommittat(wt):
                git.aterstall(wt, git.head(wt))
            modellfynd = omfangslint.fynd_ur_modellsvar(
                svar, innanfor, wt,
                utanfor=omfangslint.o.globbar(omfangslint.o.avsnitt(issue["kropp"], "Out of scope")))
        text = omfangslint.rapport(mekaniska, modellfynd, lage,
                                   omfangslint.lasfynd(issue["kropp"], wt),
                                   omfangslint.foljande_prov(innanfor, wt),
                                   omfangslint.vaktprov(innanfor, wt),
                                   omfangslint.riktade_prov(innanfor, wt))
        skal = omfangslint.stoppar(issue["kropp"], mekaniska, lage)
    except Exception as e:
        print(f"  ⚠ omfångslinten föll: {e}")
        return "", None
    return text or "", skal


def bygg(issue, wt, byggare, gren):
    """Bygger issuen och öppnar PR:en. Returnerar PR-numret, eller None när
    bygget stannade (Tony, röd main, issuen stängd, omfångslinten i `fast`)."""
    n = issue["nummer"]
    if not agent.usage_ok():
        raise Paus("usage-fönstret")
    forsok = byggforsok(byggare)
    if byggare == "deepseek" and agent.is_peak():
        raise Paus("peak hours")
    gh.satt_etikett(n, IN_PROGRESS)
    notis(f"🚀 Påbörjar #{n} '{issue['titel']}' med {NAMN[byggare]}.")
    text, skal = omfangsnotis(issue, wt, byggare)
    notisen = ""
    if skal:
        text = (
            (f"{text}\n\n" if text else f"{omfangslint.RUBRIK}\n\n")
            + f"**Kön stoppar i läget `fast`:** {skal}.\n\n"
            "Rätta rutan eller sätt läget till `spårad`, och ta sedan bort `needs-human`."
        )
    if text:
        gh.kommentera(n, f"{NOTISMARKOR}\n{text}")
        notisen = f"\n\n=== OMFÅNGSLINTEN (upplysning; rutan är fortfarande bindande) ===\n{text}"
    if skal:
        gh.satt_etikett(n, NEEDS_HUMAN)
        gh.ta_bort_etikett(n, IN_PROGRESS)
        return None
    bas = git.bas(wt)
    fel, bas_provad, text, modell = "", False, "", byggare
    fallna = []  # (nr, modell, led, felrad) till PR-kroppens ## Byggförsök

    for i, modell in enumerate(forsok, 1):
        if i > BYGGFORSOK:
            notis(f"⚠️ #{n}: försök {i - 1} föll - eskalerar till {NAMN[modell]}.")
            git.aterstall(wt, bas)
        print(f"--> Byggförsök {i}/{len(forsok)} ({NAMN[modell]})")
        svar = agent.bygg(modell, prompter.bygg(issue["kropp"], notisen, fel), wt)
        text = kropp.las_kroppsfil(wt) or svar
        if not git.ocommittat(wt):
            print(f"  ✗ Försök {i}: inga ändrade filer")
            fallna.append((i, NAMN[modell], "inga ändringar", "agenten ändrade ingen fil"))
            fel += f"\n--- Försök {i} ---\nDu ändrade ingen fil. Skriv koden som löser issuen.\n"
            continue
        gron, led, ut = lokalt.grind(wt)
        if gron:
            print(f"  ✓ Försök {i}: grinden grön")
            break
        print(f"  ✗ Försök {i} föll i {led}:\n{kapa(ut, 800)}")
        fallna.append((i, NAMN[modell], led, kropp.forsta_felrad(ut)))
        if led == lokalt.LED_TESTER and not bas_provad:
            bas_provad = True
            rod, bas_ut = lokalt.sviten_rod_pa_basen(wt)
            if rod:
                pausa_rod_main(n, bas, bas_ut)
                return None
        fel += f"\n--- Försök {i} föll i {led} ---\n{kapa(ut, 3000)}\n"
    else:
        till_tony(n, None, f"Bygget föll efter {len(forsok)} försök.\n\nSista felet:\n```\n{kapa(fel, 3000)}\n```")
        return None

    if not gh.issue(n)["oppen"]:
        print(f"🛑 #{n} stängdes under bygget - öppnar ingen PR.")
        gh.ta_bort_etikett(n, IN_PROGRESS)
        return None
    git.commit(wt, f"Fix #{n}: {issue['titel']}")
    git.push(wt, gren, tvinga=True)
    pr = gh.skapa_pr(f"Fix #{n}: {issue['titel']}", kropp.med_byggforsok(kropp.ny(n, text, issue["kropp"]), fallna), gren)
    tillstand.spara(pr, None, tillstand.nytt(modell))
    notis(f"🧩 #{n}: {NAMN[modell]} byggde grönt, PR #{pr} öppnad.")
    return pr


def pausa_rod_main(n, bas, utskrift):
    """Sviten är röd redan på main: inget försök kan bli grönt. Kön pausar
    utan needs-human; kommentar och notis bara första gången per commit."""
    gh.ta_bort_etikett(n, IN_PROGRESS)
    if lokalt.spara_bas_rod(bas):
        notera(n, "Kön pausar: testsviten är röd på main",
               f"Sviten är röd på `{bas[:8]}` även utan försökets kod. Kön försöker igen om en "
               f"timme eller när main får en ny commit.\n```\n{kapa(utskrift, 3000)}\n```")
        notis(f"⏸️ Testsviten är röd på main ({bas[:8]}) - kön pausar.", "tony")


def till_tony(n, pr, skal):
    gh.ta_bort_etikett(n, IN_PROGRESS)
    gh.satt_etikett(n, NEEDS_HUMAN)
    if pr:
        try:
            granskningsspar.posta_spar(pr, "eskalerad", "Kön", f"Eskalerad till Tony: {skal}",
                                       repo=gh.GH_REPO)
        except Exception as e:
            print(f"  ⚠ spåret gick inte att posta: {e}")
    else:
        notera(n, "Kön lämnar över till Tony", skal)
    notis(f"🚨 #{n}{f' (PR #{pr})' if pr else ''}: {skal.splitlines()[0]}", "tony")


# --- PR-fasen ------------------------------------------------------------

def kor_pr(issue, pr_nr, wt, gren):
    """Kör PR:en genom steg.nasta_steg() tills den är mergad, hos Tony eller pausad."""
    n = issue["nummer"]
    gh.satt_etikett(n, IN_PROGRESS)  # också när kön tar upp en befintlig PR
    kid, t = tillstand.las(pr_nr)
    if t is None:
        t = tillstand.nytt(valj_byggare(issue["etiketter"]))
        kid = tillstand.spara(pr_nr, None, t)

    for _ in range(MAX_STEG):
        pr = gh.pr(pr_nr)
        if not pr["oppen"]:
            print(f"--> PR #{pr_nr} är {'mergad' if pr['mergad'] else 'stängd'}.")
            return
        head = pr["head"]
        if git.head(wt) != head:  # någon annan har pushat
            git.natverk(["fetch", "origin", gren], wt)
            git.aterstall(wt, head)
        fore_vantan = time.time()
        lage = ci.vanta(head)
        if lage == "pagar" and t["ci_pagar_sha"] != head:
            t["ci_pagar_sha"], t["ci_pagar_sedan"] = head, fore_vantan
        ci_pagat = (time.time() - t["ci_pagar_sedan"]
                    if lage == "pagar" and t["ci_pagar_sha"] == head else 0)
        cifel = ci.fel(head) if lage == "rod" else {"steg": set(), "rader": [], "loggar": []}
        val, skal = steg.nasta_steg({"pr": True, "head": head, "ci": lage,
                                     "ci_steg": cifel["steg"], "ci_pagat": ci_pagat, "t": t})
        print(f"--> PR #{pr_nr} @ {head[:8]}: CI {lage}, steg {val}")

        if val == steg.TONY:
            till_tony(n, pr_nr, skal)
            return
        if val == steg.VANTA_CI:
            if t["ci_vantan_notad_sha"] != head:
                notera(pr_nr, "Kön väntar på CI",
                       f"`{head[:8]}` är godkänd, men kontrollerna {', '.join(ci.pagaende(head)) or '(okända)'} "
                       f"pågår. Kön tar upp PR:en igen nästa körning. Pågår CI fortfarande sex timmar "
                       f"efter att kön först såg det går PR:en till Tony.")
                t["ci_vantan_notad_sha"] = head
            tillstand.spara(pr_nr, kid, t)
            gh.ta_bort_etikett(n, IN_PROGRESS)
            raise Paus(f"CI pågår på PR #{pr_nr} @ {head[:8]}")
        if val == steg.MERGA:
            if gh.merga(pr_nr, head):
                gh.ta_bort_etikett(n, IN_PROGRESS)
                nya, fel = [], []
                for u in t.get("uppfoljningar") or []:
                    kropp_text = (f"{u.get('beskrivning', '').strip()}\n\n"
                                  f"Restes av granskningen av PR #{pr_nr} (issue #{n}).")
                    try:
                        nya.append(gh.skapa_issue(u["rubrik"], kropp_text, ["uppföljning"]))
                    except Exception as e:
                        fel.append(f"{u.get('rubrik', '?')}: {e}")
                t["uppfoljningar"] = []
                tillstand.spara(pr_nr, kid, t)
                text = f"✅ #{n} '{issue['titel']}' mergad, PR #{pr_nr}."
                if nya:
                    text += "\nUppföljningar: " + ", ".join(f"#{nr}" for nr in nya)
                if fel:
                    text += "\nKunde inte skapa uppföljningsissues: " + "; ".join(fel)
                notis(text, "klar")
            else:
                till_tony(n, pr_nr, "Godkänd och grön, men GitHub vägrade mergen (konflikt?).")
            return
        if val == steg.ATGARDA:
            atgarda(issue, pr, t, wt, gren)
        elif val == steg.CI_TILL_FYND:
            t["fynd"], t["fynd_kalla"] = ci.fynd(cifel), "CI"
        elif val == steg.KOR_OM_CI:
            notera(pr_nr, "CI körs om en gång",
                   "Bara teststeget föll, och sviten var grön lokalt. Faller det igen får implementeraren felen.")
            t["omkord_sha"] = head
            kor_om_ci(gren, head)
        elif val == steg.ARKITEKT_OMFANG:
            fraga = ("Omfångsgrinden i CI fällde PR:en på raderna nedan. Avgör om filerna ska beviljas "
                     "som undantag eller om ändringarna i dem ska backas.\n\n" + "\n".join(cifel["rader"][:30])
                     + f"\n\nImplementerarens frågor och motivering ur PR-beskrivningen:\n{pr['kropp']}")
            fraga_arkitekten(issue, pr, t, wt, fraga, "Opus - arkitektsvar på omfångsgrinden", gren)
            t["omfang_fragad_sha"] = head
        elif val == steg.GRANSKA:
            granska(pr, issue, t, wt)
        elif val == steg.ARKITEKT:
            fraga_arkitekten(issue, pr, t, wt, t["fragor_till_arkitekt"],
                             "Opus - arkitektsvar på granskningens frågor", gren)
            t["arkitekt_fragad"] = True
            if t["utfall"] == "eskalera" and not t["fynd"]:
                t["granskad_sha"] = ""  # granska om med svaret i tråden
        kid = tillstand.spara(pr_nr, kid, t)
    till_tony(n, pr_nr, f"Kön tog {MAX_STEG} steg utan att bli klar - troligen en loop i steg.py.")


def modell_for_varv(t):
    """Modellen för nästa åtgärdsvarv. Budgetens sista varv följer kedjans
    slut (DeepSeek ×3, Sonnet, Opus), så även nya varv från
    atgarda:arkitektsvar slutar hos Opus. Ren funktion."""
    kedja = modellkedja(t["byggare"])
    pos = len(kedja) - (t["varv_tak"] - t["varv"])
    return kedja[min(max(pos, 0), len(kedja) - 1)]


def atgarda(issue, pr, t, wt, gren):
    modell = modell_for_varv(t)
    if modell == "deepseek" and agent.is_peak():
        raise Paus("peak hours")
    t["varv"] += 1
    kalla = {"CI": "CI", "arkitekten": "arkitektens svar"}.get(t.get("fynd_kalla"), "en kodgranskning")
    notis(f"🔁 #{issue['nummer']}: åtgärdsvarv {t['varv']}/{t['varv_tak']} ({NAMN[modell]}) på fynd från {kalla}.")
    agent.bygg(modell, prompter.atgarda(issue["kropp"], t["fynd"], kalla), wt)
    ny_text = kropp.las_kroppsfil(wt)

    filer = []
    if git.ocommittat(wt):
        gron, led, ut = lokalt.grind(wt)
        if not gron:
            print(f"  ✗ Åtgärdsvarv {t['varv']} föll i {led} och backas:\n{kapa(ut, 800)}")
            git.aterstall(wt, pr["head"])
            t["fynd"] += f"\n\nFörra åtgärden föll i den lokala grinden ({led}) och backades:\n```\n{kapa(ut, 1500)}\n```"
            return
        filer = git.commit(wt, f"Åtgärda fynd från {kalla}, varv {t['varv']} ({NAMN[modell]})")
    elif not ny_text:
        print(f"  ✗ Åtgärdsvarv {t['varv']}: inga ändringar")
        t["fynd"] += "\n\nFörra varvet ändrade ingen fil. Peka ut fil och rad för varje fynd och ändra koden."
        return

    ny_kropp = kropp.ersatt(pr["kropp"], issue["nummer"], ny_text) if ny_text else pr["kropp"]
    if filer:
        ny_kropp = kropp.med_atgardsvarv(ny_kropp, t["varv"], NAMN[modell], git.head(wt), filer, issue["kropp"])
    if ny_kropp != pr["kropp"]:
        gh.uppdatera_kropp(pr["nummer"], ny_kropp)  # före pushen: CI avbryter då edited-körningen
    if filer:
        git.push(wt, gren)
        vanta_pa_head(pr["nummer"], git.head(wt))
    else:
        t["granskad_sha"] = ""  # bara kroppen ändrades: granska om
    t["fynd"], t["fynd_kalla"] = "", ""


def vanta_pa_head(pr_nr, sha, sekunder=60):
    for _ in range(sekunder // 3):
        if gh.pr(pr_nr)["head"] == sha:
            return
        time.sleep(3)
    raise RuntimeError(f"PR #{pr_nr} visar inte {sha[:8]} som head efter {sekunder} s")


def kor_om_ci(gren, head):
    """Kör om fallerade jobb och vänta tills omkörningen syns, så att nästa
    läsning inte ser det gamla röda utfallet."""
    if not gh.kor_om_fallerade(gren):
        return
    for _ in range(24):
        if ci.lage(head) != "rod":
            return
        time.sleep(5)


def granska(pr, issue, t, wt):
    if not agent.usage_ok():
        raise Paus("usage-fönstret")
    gh.ta_bort_etikett(pr["nummer"], GODKAND)
    arkitektsvar = senaste_arkitektsvar(gh.kommentarer(pr["nummer"]))
    forra_sha, delta, utan_delta = t["forra_granskning_sha"], None, ""
    if forra_sha and forra_sha != pr["head"]:
        delta = git.diff_sedan(wt, forra_sha)
        if delta is None:
            utan_delta = (f"Förra granskningens commit `{forra_sha[:8]}` går inte att jämföra med "
                          "(force-push eller rebase), så hela diffen granskades på nytt.")
    g = agent.fraga("sonnet", prompter.granska(issue["kropp"], gh.diff(pr["nummer"]), pr["kropp"],
                                               arkitektsvar, t["forra_fynd"], delta),
                    wt, prompter.GRANSKNINGSSCHEMA)
    fynd = "\n".join(f"{i}. {f}" for i, f in enumerate(g["fynd"], 1))
    till_ark = [q for q in g["fragor"] if q["kraver_arkitekt"]]
    t["granskad_sha"], t["utfall"] = pr["head"], g["utfall"]
    t["fragor_till_arkitekt"] = "\n\n".join(
        [f"Granskaren eskalerar:\n{g['utlatande']}\n{fynd}"] * (g["utfall"] == "eskalera")
        + [f"Fråga: {q['fraga']}\nGranskarens bedömning: {q['svar']}" for q in till_ark])
    if g["utfall"] == "omtag":
        t["fynd"], t["fynd_kalla"] = fynd or g["utlatande"], "granskning"
    denna_granskning = []
    for u in g.get("uppfoljningar") or []:
        rubrik = (u.get("rubrik") or "").strip()
        if not rubrik:
            continue
        denna_granskning.append(u)
        if not any(x.get("rubrik") == rubrik for x in t["uppfoljningar"]):
            t["uppfoljningar"].append(u)
    t["forra_granskning_sha"] = pr["head"]
    t["forra_fynd"] = (fynd or g["utlatande"]) if g["utfall"] == "omtag" else ""
    if g["utfall"] == "godkänd":
        gh.satt_etikett(pr["nummer"], GODKAND)

    delar = [g["utlatande"].strip()]
    if utan_delta:
        delar.append(utan_delta)
    if fynd:
        delar.append(f"**Fynd**\n{fynd}")
    if g["iakttagelser"]:
        delar.append("**Iakttagelser (påverkar inte utfallet)**\n"
                     + "\n".join(f"- {i}" for i in g["iakttagelser"]))
    if denna_granskning:
        delar.append("**Uppföljningar (blir issues när PR:en mergas)**\n"
                     + "\n".join(f"- {u['rubrik']}" for u in denna_granskning))
    if g["fragor"]:
        delar.append("**Frågor och antaganden — hanterade**\n" + "\n".join(
            f"- {q['fraga']} → {q['svar']}{' _(till arkitekten)_' if q['kraver_arkitekt'] else ''}"
            for q in g["fragor"]))
    utfall = {"godkänd": "godkänd", "omtag": "omtag"}.get(g["utfall"], "eskalerad")
    if utfall == "eskalerad":
        delar.append("Eskaleras till arkitekten." if not t["arkitekt_fragad"] else "Eskaleras till Tony.")
    granskningsspar.posta_spar(pr["nummer"], utfall, "Sonnet 5", "\n\n".join(delar), repo=gh.GH_REPO)


def fraga_arkitekten(issue, pr, t, wt, fraga, rubrik, gren):
    """Opus svarar strukturerat. Kön skriver kommentaren i den form
    omfångsgrinden läser, kör om CI vid beviljat undantag, och lägger ett svar
    som kräver kodändring som fynd."""
    notis(f"🏛️ #{issue['nummer']}: frågar arkitekten på PR #{pr['nummer']}.")
    svar = agent.fraga("opus", prompter.arkitekt(issue["kropp"], gh.diff(pr["nummer"]), fraga),
                       wt, prompter.ARKITEKTSCHEMA)
    gh.kommentera(pr["nummer"], prompter.arkitektkommentar(rubrik, svar, ARKITEKTSVAR_MARKOR))
    if svar["kraver_kodandring"]:
        t["fynd"] = f"{t['fynd']}\n\n=== ARKITEKTENS SVAR ===\n{svar['svar']}".strip()
        t["fynd_kalla"] = "arkitekten"
    elif svar["undantag"]:
        kor_om_ci(gren, pr["head"])


# --- en issue från början till slut --------------------------------------

def kor_issue(issue):
    n = issue["nummer"]
    gren = f"feature/issue-{n}"
    pr_nr = gh.oppen_pr_for_gren(gren)
    print(f"==> #{n} {issue['titel']} ({f'PR #{pr_nr}' if pr_nr else 'ingen PR än'})")
    wt = git.worktree(gren, finns_pa_origin=bool(pr_nr))
    try:
        print(f"--> composer setup i {wt}")
        kor([*COMPOSER, "setup"], cwd=wt)
        if not pr_nr:
            pr_nr = bygg(issue, wt, valj_byggare(issue["etiketter"]), gren)
        if pr_nr:
            kor_pr(issue, pr_nr, wt, gren)
    except BaseException as e:
        # Före städningen, som tar tid på NFS: dödas processen under den ska
        # orsaken ändå stå i loggen.
        print(f"🚨 #{n} avbröts: {type(e).__name__}: {str(e)[:500]}")
        raise
    finally:
        print(f"--> städar {wt}")
        git.ta_bort_worktree(wt, gren)
