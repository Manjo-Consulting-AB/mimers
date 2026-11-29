#!/usr/bin/env python3
"""Enhetstester för process_next_issue.py - ren python3, inget pytest.

Repot har inga python-tester sedan tidigare, och den här filen inför
medvetet ingen testberoende (issue 259, beslut 11): bara stdlib-`assert` och
ett `if __name__ == "__main__"`-block som kör och rapporterar. Modulen är
importerbar utan sidoeffekter - allt som faktiskt kör ett kommando ligger
bakom `if __name__ == "__main__":` i process_next_issue.py - så den här filen
importerar den direkt i stället för att mocka den. De tre funktioner som
testas (`ska_eskalera_till_arkitekt`, `bygg_granskningsprompt`, `oppna_fragor`,
`ar_arkitektsvar`) är rena: inget `gh`-anrop att mocka bort.

Körs av CI (.github/workflows/ci.yml, steget "Pipelinens egna enhetstester")
och lokalt med:
    python3 .github/scripts/test_process_next_issue.py
"""
import json
import os
import re
import subprocess
import sys
import tempfile
import types
from datetime import datetime, timezone

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import process_next_issue as p
import pr_kroppen  # noqa: E402


# =====================================================================
# Beslut 2: ska_eskalera_till_arkitekt() - dämparen
# =====================================================================

def test_eskalerar_med_fraga_och_ingen_etikett():
    """Klart när #1: en obesvarad fråga utan etiketten eskalerar."""
    assert p.ska_eskalera_till_arkitekt("en fråga", []) is True


def test_eskalerar_inte_med_fraga_och_etikett_satt():
    """Klart när #2: granskaren har redan triagerat frågan."""
    assert p.ska_eskalera_till_arkitekt("en fråga", ["fraga:besvarad"]) is False


def test_eskalerar_inte_utan_fraga_och_utan_etikett():
    """Klart när #3: inget att eskalera när frågeavsnittet är tomt."""
    assert p.ska_eskalera_till_arkitekt("", []) is False


def test_eskalerar_inte_utan_fraga_men_med_etikett():
    """Klart när #4: en gammal etikett utan en ny fråga är fortfarande inget
    att eskalera - etiketten dämpar bara en fråga som faktiskt finns."""
    assert p.ska_eskalera_till_arkitekt("", ["fraga:besvarad"]) is False


def test_liknande_etiketter_eskalerar_fortfarande():
    """Klart när #5: fail-closed. `fraga:arkitekt` (Tonys egen väg TILL
    arkitekten) och `besvarad` (utan prefixet `fraga:`) är inte
    ARKITEKTFRAGA_BESVARAD, och ska inte dämpa något."""
    assert p.ska_eskalera_till_arkitekt("en fråga", ["fraga:arkitekt"]) is True
    assert p.ska_eskalera_till_arkitekt("en fråga", ["besvarad"]) is True
    assert p.ska_eskalera_till_arkitekt("en fråga", ["fraga:arkitekt", "besvarad"]) is True


# =====================================================================
# Beslut 3/4: bygg_granskningsprompt()s fragor=""-argument
# =====================================================================

def _dagens_prompt_utan_fragor(issue_body, diff, uppfoljning=False):
    """Rekonstruktion av bygg_granskningsprompt()s utdata som den var innan
    issue 259 - facit att jämföra mot, inte samma kod som testas. Skrivs ut
    här i stället för att importeras, så att en framtida ändring av den
    riktiga funktionen som råkar bevara byte-identiteten ändå upptäcks om
    den ändrar den delen av prompten som INTE hör till frågeblocket."""
    inledning = (
        "Du gör en avslutande granskning av en PR vars tidigare fynd ska vara åtgärdade. "
        "Det här är INTE en avprickning av att fynden är fixade - det är en ny granskning "
        "av hela lösningen som den ser ut nu. Åtgärderna kan ha infört något nytt."
        if uppfoljning else
        "Gör en noggrann säkerhets- och arkitekturgranskning av lösningen nedan."
    )
    return (
        f"{inledning}\n\n"
        f"=== ISSUEN, som är kontraktet ===\n{issue_body}\n\n"
        f"=== HELA DIFFEN ===\n{diff}\n\n"
        f"=== SÅ HÄR GRANSKAR DU ===\n"
        f"1. Gå igenom issuens 'Klart när'-punkter en och en och peka ut vilket "
        f"namngivet test som bevisar var och en. En punkt utan test är ett fynd - "
        f"det är den enda kontrollen av att inget missats.\n"
        f"2. Kontrollera att issuens numrerade beslut faktiskt följs, och att varje "
        f"avvikelse är motiverad i PR-kroppen.\n"
        f"3. Omfångsrutan ägs av .github/scripts/omfangsruta.py, inte av dig. Ligger en "
        f"ändrad fil utanför 'In scope' skriver du EN rad om vilken fil det är och om "
        f"ändringen i sig är riktig - och håller ALDRIG inne review:approved för rutans "
        f"skull. Etiketten säger att koden är rätt; grinden säger att rutan är rätt, och "
        f"mergespärren kräver båda, så en PR med röd ruta mergas inte för att du "
        f"godkände koden. Är ändringen utanför rutan dessutom sakligt fel är den ett "
        f"vanligt fynd som vilket annat. Beställ ALDRIG en ändring i en fil som ligger "
        f"utanför rutan - be i så fall om att den bryts ut till en egen issue, eftersom "
        f"en sådan beställning bara gör PR:en röd.\n"
        f"4. Sedan det vanliga: säkerhet, samtidighet, felhantering, datamodell.\n\n"
        f"Har du fynd, skriv dem som en numrerad lista - konkret nog att en annan "
        f"implementerare kan åtgärda dem utan att fråga dig något mer."
    )


def test_bygg_granskningsprompt_tom_fragor_ar_teckenidentisk_med_dagens():
    """Klart när #6: `bygg_granskningsprompt(issue, diff)` och
    `bygg_granskningsprompt(issue, diff, fragor="")` ger identiska strängar,
    och identiska med utdata innan issue 259."""
    utan_arg = p.bygg_granskningsprompt("ISSUEBODY", "DIFFTEXT")
    med_tomt = p.bygg_granskningsprompt("ISSUEBODY", "DIFFTEXT", fragor="")
    assert utan_arg == med_tomt
    assert utan_arg == _dagens_prompt_utan_fragor("ISSUEBODY", "DIFFTEXT")

    # Samma sak för uppföljningsvarvet.
    utan_arg_up = p.bygg_granskningsprompt("ISSUEBODY", "DIFFTEXT", uppfoljning=True)
    med_tomt_up = p.bygg_granskningsprompt("ISSUEBODY", "DIFFTEXT", uppfoljning=True, fragor="")
    assert utan_arg_up == med_tomt_up
    assert utan_arg_up == _dagens_prompt_utan_fragor("ISSUEBODY", "DIFFTEXT", uppfoljning=True)


def test_bygg_granskningsprompt_med_fragor_innehaller_text_etikett_och_gh_api():
    """Klart när #7: en icke-tom `fragor` bjuder in etiketten - texten, dess
    eget namn, och gh-kommandot som sätter den ska alla synas i prompten, med
    det riktiga PR-numret ilagt - inte platshållaren `<PR-numret>` som en
    granskare aldrig kunde fylla i (den bugg den här issuen fixar)."""
    prompt = p.bygg_granskningsprompt(
        "ISSUEBODY", "DIFFTEXT", fragor="Vilket fält ska X ligga i?", pr_number="260"
    )
    assert "Vilket fält ska X ligga i?" in prompt
    assert p.ARKITEKTFRAGA_BESVARAD in prompt
    assert "gh api" in prompt
    assert f"labels[]={p.ARKITEKTFRAGA_BESVARAD}" in prompt
    assert "issues/260/labels" in prompt
    assert "<PR-numret>" not in prompt


def test_bygg_granskningsprompt_uppfoljning_far_samma_fragoblock():
    """Klart när #8: åtgärdsvarvets granskning (uppfoljning=True) får samma
    frågeblock som förstagångsgranskningen, med samma riktiga PR-nummer."""
    prompt = p.bygg_granskningsprompt(
        "ISSUEBODY", "DIFFTEXT", uppfoljning=True, fragor="Vilket fält ska X ligga i?",
        pr_number="260",
    )
    assert "Vilket fält ska X ligga i?" in prompt
    assert p.ARKITEKTFRAGA_BESVARAD in prompt
    assert "gh api" in prompt
    assert f"labels[]={p.ARKITEKTFRAGA_BESVARAD}" in prompt
    assert "issues/260/labels" in prompt
    assert "<PR-numret>" not in prompt


def test_bygg_granskningsprompt_fragor_utan_pr_number_reser_fel():
    """Fragor utan pr_number får inte gå tyst fel - se docstringen för valet:
    ett direkt ValueError vid promptbygget, hellre än att tyst skriva
    platshållaren igen eller tyst hoppa över frågeblocket."""
    try:
        p.bygg_granskningsprompt("ISSUEBODY", "DIFFTEXT", fragor="Vilket fält ska X ligga i?")
    except ValueError:
        pass
    else:
        raise AssertionError("bygg_granskningsprompt() borde ha rest ValueError utan pr_number")


# =====================================================================
# Beslut 1: oppna_fragor() - triggern, oförändrad (regressionsskydd)
# =====================================================================

def test_oppna_fragor_inga_ger_tomt():
    assert p.oppna_fragor("## Frågor och antaganden\nInga.\n") == ""


def test_oppna_fragor_dash_ger_tomt():
    assert p.oppna_fragor("## Frågor och antaganden\n-\n") == ""


def test_oppna_fragor_platshallare_fran_bygg_pr_kropp():
    """Klart när #9, med en dokumenterad avvikelse: issue 259s "Klart när"-
    lista påstår att `oppna_fragor()` ska ge tomt för avsnittet
    bygg_pr_kropp() skriver när modellen inte fyllde i rubriken alls
    ("_Modellen skrev inte det här avsnittet._"). Den befintliga koden gör
    inte det - och ska inte ändras av den här issuen (beslut 1: "oppna_fragor()
    är kvar som trigger, oförändrad"). Funktionens egen kommentar säger
    uttryckligen motsatsen till "Klart när"-listan: "Kursiv markering ... är
    inte samma sak som 'Inga.', och ska stanna PR:en" - dvs. den ska vara
    icke-tom, inte tom. Testet här låser den verkliga, oförändrade koden.
    Se PR-kroppens '## Frågor och antaganden' för motsägelsen i sak."""
    body = "## Frågor och antaganden\n\n_Modellen skrev inte det här avsnittet._\n"
    assert p.oppna_fragor(body) != ""


def test_oppna_fragor_riktig_fraga_ger_icke_tomt():
    body = "## Frågor och antaganden\nVilket fält ska X ligga i?\n"
    assert p.oppna_fragor(body) == "Vilket fält ska X ligga i?"


# =====================================================================
# sakerstall_closes_rad() - lagar en agent-öppnad PR som saknar Closes-raden
# (PR #262 / issue #254: agenten öppnade PR:en själv med en egen mall utan
# "Closes #", omfangsruta.py fällde CI och issue #254 landade hos Tony för
# att lägga till en rad vars värde redan stod i branchnamnet)
# =====================================================================

def test_sakerstall_closes_rad_saknas_laggs_till():
    kropp = p.sakerstall_closes_rad("## Sammanfattning\n\nNågot.", "254")
    assert kropp == "Closes #254\n\n## Sammanfattning\n\nNågot."


def test_sakerstall_closes_rad_finns_redan_ger_none():
    assert p.sakerstall_closes_rad("Closes #254\n\nText.", "254") is None


def test_sakerstall_closes_rad_fel_nummer_raknas_som_saknad():
    """En Closes-rad mot fel issue ska lagas, inte tolkas som redan löst."""
    kropp = p.sakerstall_closes_rad("Closes #47\n\nText.", "254")
    assert kropp == "Closes #254\n\nCloses #47\n\nText."


def test_sakerstall_closes_rad_case_insensitive():
    assert p.sakerstall_closes_rad("closes #254", "254") is None


def test_sakerstall_closes_rad_tom_kropp():
    assert p.sakerstall_closes_rad("", "254") == "Closes #254\n\n"


def test_sakerstall_closes_rad_none_kropp():
    assert p.sakerstall_closes_rad(None, "254") == "Closes #254\n\n"


# =====================================================================
# bygg_kroppsuppdatering() - PR-kroppen skrivs om via REST, inte gh pr edit
# (issue #291: `gh pr edit 297 --body ...` kraschade hela körningen med
# "Projects (classic) is being deprecated ... repository.pullRequest.projectCards",
# kroppen blev aldrig uppdaterad, och CI fällde PR #297 för saknad Closes-rad)
# =====================================================================

def test_kroppsuppdatering_gar_via_rest_inte_gh_pr_edit():
    argv = p.bygg_kroppsuppdatering("297", "Closes #291\n\n## Sammanfattning")
    assert argv[:3] == ["gh", "api", "--method"]
    assert "edit" not in argv
    assert argv[3] == "PATCH"
    assert argv[4] == f"repos/{p.GH_REPO}/pulls/297"


def test_kroppsuppdatering_skickar_hela_kroppen():
    """Kroppen skickas som ett enda -f-argument; radbrytningar och backticks
    ska överleva ordagrant (argv, inget skal)."""
    kropp = "Closes #291\n\n## Sammanfattning\n\n- `lang/sv/ui.php` \u2014 text"
    argv = p.bygg_kroppsuppdatering("297", kropp)
    assert argv[-2] == "-f"
    assert argv[-1] == f"body={kropp}"


def test_ingen_gh_pr_edit_kvar_i_skriptet():
    """Tripwire: varje `gh pr edit` mot en PR i det här repot felar på
    projectCards. Etiketten (satt_label) och kroppen gick båda den vägen;
    nya anrop ska inte smyga tillbaka in."""
    kalla = open(
        os.path.join(os.path.dirname(os.path.abspath(__file__)), "process_next_issue.py"),
        encoding="utf-8",
    ).read()
    rader = [
        rad.strip() for rad in kalla.splitlines()
        if '"gh", "pr", "edit"' in rad.replace(" ", " ")
    ]
    assert rader == [], f"gh pr edit används fortfarande: {rader}"


# =====================================================================
# Beslut 11: modulen är importerbar utan sidoeffekter
# =====================================================================

def test_import_gor_inga_processanrop():
    """Klart när #10: `import process_next_issue` kör inga gh-kommandon och
    gör inga nätanrop. Kör importen i en fräsch process med `subprocess.run`
    monkeypatchad att krascha om den anropas, i stället för att mocka en
    funktion i process_next_issue - vi testar importens sidoeffekter, inte
    en av de tre rena funktionerna."""
    script = (
        "import subprocess, sys\n"
        "def kraschande(*a, **kw):\n"
        "    raise SystemExit('subprocess.run anropades vid import')\n"
        "subprocess.run = kraschande\n"
        f"sys.path.insert(0, {os.path.dirname(os.path.abspath(__file__))!r})\n"
        "import process_next_issue\n"
        "print('OK')\n"
    )
    result = subprocess.run([sys.executable, "-c", script], capture_output=True, text=True)
    assert result.returncode == 0, (
        f"Importen gjorde ett processanrop eller kraschade:\n"
        f"stdout: {result.stdout}\nstderr: {result.stderr}"
    )
    assert result.stdout.strip() == "OK"



# =====================================================================
# beviljar_undantag() - omkörningen av CI efter ett beviljat undantag
# =====================================================================

def test_undantagsmarkoren_ar_synkad_med_omfangsrutan():
    """Markören är speglad i två skript; drift gör omkörningen tyst verkningslös."""
    import omfangsruta
    assert p.UNDANTAGSMARKOR == omfangsruta.UNDANTAGSMARKOR


def test_beviljar_undantag_med_markoren():
    svar = ("### Arkitektsvar\n\nUndantag beviljat.\n\n"
            "Beviljat undantag från omfångsrutan:\n```\ntests/Feature/Omfang/MigreringTest.php\n```")
    assert p.beviljar_undantag(svar) is True


def test_beviljar_inte_undantag_utan_markoren():
    """PR #284 fick sitt undantag i prosa först - den formen är inte ett undantag."""
    assert p.beviljar_undantag("Undantag från omfångsrutan beviljas för filen.") is False


def test_beviljar_inte_undantag_pa_tomt_svar():
    """Ett tappat Opus-svar får inte råka starta om CI."""
    assert p.beviljar_undantag("") is False
    assert p.beviljar_undantag(None) is False


# =====================================================================
# arkitektsvar_pa_oppen_fraga() - eskaleringen finns på BÅDA banorna
# (issue 292 / PR #299: granskaren skrev tre varv i rad att fyndet krävde
#  ett arkitektbeslut, och ingen väg ledde dit)
# =====================================================================

# =====================================================================
# kapa_felutskrift() - issue 109 (#450): svansen får inte kapas bort
# =====================================================================

def test_kapa_felutskrift_kort_text_orord():
    assert p.kapa_felutskrift("kort", 100) == "kort"


def test_kapa_felutskrift_none_ger_tomt():
    assert p.kapa_felutskrift(None, 100) == ""


def test_kapa_felutskrift_behaller_svansen():
    """Sammanfattningen står sist - den ska överleva kapningen."""
    text = "fillista\n" + "x" * 10_000 + "\n::error::2 testfil(er) är gröna"
    kapad = p.kapa_felutskrift(text, 1000)
    assert kapad.startswith("fillista")
    assert kapad.endswith("::error::2 testfil(er) är gröna")
    assert "tecken utelämnade" in kapad
    assert len(kapad) < 1100


def test_ingen_felutskrift_kapas_bara_fran_borjan():
    """Återfall: `test_output[:N]` tappar sammanfattningen i slutet."""
    assert not re.search(r"test_output\[:\d+\]", _kalla())


def _kalla(filnamn="process_next_issue.py"):
    return open(
        os.path.join(os.path.dirname(os.path.abspath(__file__)), filnamn),
        encoding="utf-8",
    ).read()


def _funktionskropp(namn, filnamn="process_next_issue.py"):
    """Källtexten för EN funktion på toppnivå - så att ett träffande ord i en
    annan funktions docstring inte kan få ett tripwire-test att se grönt ut."""
    kalla = _kalla(filnamn)
    start = kalla.index(f"\ndef {namn}(")
    nasta = kalla.find("\ndef ", start + 1)
    return kalla[start:nasta if nasta != -1 else len(kalla)]


def test_arkitekteskaleringen_anropas_fran_bada_banorna():
    """Klart när: både MERGE-steget (efter godkännande) och GRANSKNINGS-steget
    (när åtgärdsloopen inte fick något godkänt) går via samma funktion.

    Tripwire mot exakt den generaliseringsmiss retron redan noterat: en
    mekanism som finns på ett anropsställe och saknas på ett annat."""
    # GRANSKNINGS-steget bor i granska_och_merga() sedan det brots ut ur
    # _process_in_worktree() sa att --granska kan kora samma bana (PR #312).
    for funktion in ("granska_och_merga", "los_fraga_och_merga"):
        assert "= arkitektsvar_pa_oppen_fraga(" in _funktionskropp(funktion), (
            f"{funktion}() eskalerar inte en obesvarad fråga till arkitekten. "
            f"Ett omnämnande i en kommentar räcker inte - anropet ska finnas."
        )


def test_ingen_egen_kopia_av_eskaleringen_kvar():
    """Tripwire: run_opus_answer() ska bara nås via den delade funktionen.
    Två inline-kopior var hela felet - den ena hann aldrig få banan som
    saknades."""
    rader = [
        rad.strip() for rad in _kalla().splitlines()
        if "= run_opus_answer(" in rad
    ]
    assert len(rader) == 1, f"run_opus_answer anropas från fler än ett ställe: {rader}"


def test_atgardsloopens_avslag_far_inte_ga_rakt_till_eskalera():
    """Klart när: `if not godkand: eskalera(...)` direkt efter åtgärdsloopen i
    run_review_flow är precis det som lämnade issue 292 på needs-human med kön
    blockerad. Arkitektfrågan ska ligga emellan."""
    kropp = _funktionskropp("granska_och_merga")
    loop = kropp.index("granskning, fragor=fragor")
    eskalering = kropp.index("Fynd kvarstår efter åtgärdsloopen")
    assert "= arkitektsvar_pa_oppen_fraga(" in kropp[loop:eskalering], (
        "Åtgärdsloopens avslag går rakt till eskalera() igen - arkitektfrågan hoppas över."
    )


# =====================================================================
# backa_trasig_egen_commit() - en agentcommit som föll på testgrinden
# får inte bli kvar (issue 292 / PR #299: varv 4:s Sonnet committade och
# pushade en revert som gjorde sviten röd, och den blev PR:ens head)
# =====================================================================

def test_backar_inget_nar_agenten_inte_committat_sjalv():
    """Ett varv där bara arbetsträdet ändrats ska inte röra git alls - loopens
    vanliga väg committar och pushar själv efter testgrinden."""
    class _Tyst:
        """Svarar på allt backningen kan tänkas läsa, så att testet faller på
        sin assertion i stället för på ett AttributeError."""
        returncode, stdout, stderr = 0, "", ""

    anropade = []
    original = p.run_cmd
    p.run_cmd = lambda *a, **kw: (anropade.append(a), _Tyst())[1]
    try:
        p.backa_trasig_egen_commit("/finns/inte", "feature/issue-292", "abc123", "abc123", 4)
    finally:
        p.run_cmd = original
    assert anropade == [], f"Rörde git trots att HEAD stod stilla: {anropade}"


def test_backningen_anvander_force_with_lease_inte_force():
    """En blank --force skriver över vad som helst som hunnit landa på grenen."""
    kropp = _funktionskropp("backa_trasig_egen_commit")
    assert "--force-with-lease" in kropp
    assert '"--force"' not in kropp


def test_testgrindens_avslag_backar_egen_commit():
    """Klart när: raden som skriver 'Åtgärden bröt testsviten' följs av
    backningen, inte av ett ensamt `continue`."""
    kalla = _kalla()
    start = kalla.index("Åtgärden bröt testsviten på varv")
    assert "        backa_trasig_egen_commit(" in kalla[start:start + 600], (
        "Ett varv som bröt sviten lämnar agentens egen commit kvar på grenen."
    )


# =====================================================================
# senaste_arkitektsvar() - vilken kommentar åtgärdsloopen kör på
# =====================================================================

def test_arkitektsvar_med_versal_rubrik_hittas():
    """PR #310: arkitekten skrev '## Arkitektsvar på de tre frågorna' och
    matchningen var skiftlägeskänslig - svaret låg i tråden, men banan avslog
    och skyllde på att arkitekten inte hade svarat."""
    assert p.ar_arkitektsvar("## Arkitektsvar på de tre frågorna\n\nBeslut 1: ...") is True


def test_pipelinens_egna_rubriker_ar_inte_arkitektsvar():
    """Notiserna ligger i samma tråd och innehåller ordet. Räknades någon av dem
    skulle åtgärdsloopen köra pipelinens egen felnotis som fynd."""
    for rubrik in p.PIPELINENS_ARKITEKTNOTISER:
        assert p.ar_arkitektsvar(f"### {rubrik}\nBrödtext.") is False, rubrik


def test_pipelinens_notisrubriker_postas_via_konstanterna():
    """Vakt mot drift: filtret är värdelöst om en rubrik formuleras om på
    postningsstället utan att konstanten följer med."""
    kalla = _kalla()
    for rubrik in p.PIPELINENS_ARKITEKTNOTISER:
        assert f"### {rubrik}" not in kalla, (
            f"Rubriken '{rubrik}' postas i klartext i stället för via konstanten - "
            "formuleras den om slutar ar_arkitektsvar() att filtrera bort den."
        )


def test_opus_egna_rubriker_ar_arkitektsvar():
    """Bägge banorna pipelinen själv postar svar på ska räknas."""
    assert p.ar_arkitektsvar("### Opus 5 - arkitektsvar på din fråga\nSvar.") is True
    assert p.ar_arkitektsvar("### Opus 5 - arkitektsvar på Frågor och antaganden\nSvar.") is True


def test_vanlig_kommentar_ar_inte_arkitektsvar():
    assert p.ar_arkitektsvar("Pipeline crashade. Verifiera att pr går att merga.") is False
    assert p.ar_arkitektsvar("") is False
    assert p.ar_arkitektsvar(None) is False


def test_rubrik_efter_inledande_blankrad_hittas():
    """GitHubs webbformulär lägger då och då dit en blankrad först."""
    assert p.ar_arkitektsvar("\n\n## Arkitektsvar\nBrödtext.") is True


def test_senaste_arkitektsvar_tar_svaret_och_inte_notisen():
    """Tråden på PR #310 i miniatyr: fråga, svar, och pipelinens avslag sist.
    Det är svaret som ska köras - inte avslaget, som ligger senare."""
    trad = [
        {"body": "Till arkitekt, gränssnittet ska vara intuitivt."},
        {"body": "### Opus 5 - arkitektsvar på din fråga\nGammalt svar."},
        {"body": "## Arkitektsvar på de tre frågorna\nNytt svar."},
        {"body": f"### {p.NOTIS_INGET_ARKITEKTSVAR}\nPR:en bar etiketten ..."},
    ]
    assert p.senaste_arkitektsvar(trad) == "## Arkitektsvar på de tre frågorna\nNytt svar."


def test_senaste_arkitektsvar_tom_trad():
    assert p.senaste_arkitektsvar([]) == ""


# =====================================================================
# Prompter går på stdin, aldrig i argv (Errno 7, "Argument list too long")
# =====================================================================

class _Fangad:
    """Fångar argumenten till run_cmd i stället för att köra något."""

    def __init__(self):
        self.args = None
        self.input = None
        self.stdout = "svar från modellen"
        self.stderr = ""
        self.returncode = 0

    def __call__(self, args, **kw):
        self.args = args
        self.input = kw.get("input")
        return self


def test_deepseek_far_prompten_pa_stdin_inte_i_argv():
    fangad = _Fangad()
    original = p.run_cmd
    p.run_cmd = fangad
    try:
        p.call_deepseek("PROMPTTEXT", cwd=".")
    finally:
        p.run_cmd = original
    assert fangad.input == "PROMPTTEXT"
    assert "PROMPTTEXT" not in fangad.args


class _FallerForstaGangen:
    """run_cmd som dör en gång och sedan lyckas - earlyooms signatur: ingen
    egen felutskrift, bara connector-varningen på stderr."""

    VARNING = ("⚠ claude.ai connectors are disabled because ANTHROPIC_API_KEY "
               "or another auth source is set")

    def __init__(self, antal_fel=1):
        self.antal_fel = antal_fel
        self.anrop = 0

    def __call__(self, args, **kw):
        self.anrop += 1
        if self.anrop <= self.antal_fel:
            return types.SimpleNamespace(returncode=1, stdout="", stderr=self.VARNING)
        return types.SimpleNamespace(returncode=0, stdout="svar från modellen", stderr="")


def test_deepseek_gor_ett_omtag_nar_proxyn_dodas_mitt_i():
    """earlyoom SIGTERM:ar LiteLLM-proxyn när minnet tar slut. Anropet dör utan
    eget felmeddelande; wrappern reser proxyn vid nästa anrop, så omtaget ska
    rädda körningen i stället för att krascha pipelinen (issue #430)."""
    faller = _FallerForstaGangen()
    original = p.run_cmd
    p.run_cmd = faller
    try:
        svar = p.call_deepseek("PROMPTTEXT", cwd=".")
    finally:
        p.run_cmd = original
    assert faller.anrop == 2
    assert svar == "svar från modellen"


def test_deepseek_ger_upp_efter_tva_forsok_och_bar_med_stdout():
    """Två fall i rad är ett riktigt fel. Felet måste bära stdout och koden -
    `claude -p` skriver sina egna fel där, och en rapport med bara stderr
    pekade ut ett autentiseringsfel som inte fanns."""
    faller = _FallerForstaGangen(antal_fel=2)
    original = p.run_cmd
    p.run_cmd = faller
    try:
        p.call_deepseek("PROMPTTEXT", cwd=".")
        raise AssertionError("skulle ha kastat")
    except Exception as e:
        assert "två gånger" in str(e)
        assert "earlyoom" in str(e)
    finally:
        p.run_cmd = original
    assert faller.anrop == 2


def test_call_claude_direct_far_prompten_pa_stdin_inte_i_argv():
    fangad = _Fangad()
    original = p.run_cmd
    p.run_cmd = fangad
    try:
        p.call_claude_direct("sonnet", "PROMPTTEXT", cwd=".")
    finally:
        p.run_cmd = original
    assert fangad.input == "PROMPTTEXT"
    assert "PROMPTTEXT" not in fangad.args


def test_claude_kommandots_prefix_matchar_allow_raden():
    """Allow-raden i ~/.claude/settings.json matchar på prefix. Ett återinfört
    promptargument efter -p skulle både bryta matchningen (cron-körningen
    stannar på permission-klassificeraren) och ta tillbaka Errno 7."""
    fangad = _Fangad()
    original = p.run_cmd
    p.run_cmd = fangad
    try:
        p.call_claude_direct("opus", "x" * 500_000, cwd=".")
    finally:
        p.run_cmd = original
    # Argumenten kortas i felmeddelandet: prompten här är en halv megabyte, och
    # ett assert som skriver ut den gör testutskriften oläsbar.
    kortad = [a[:40] for a in fangad.args]
    assert fangad.args[:6] == [
        "claude", "-p", "--model", "opus", "--permission-mode", "bypassPermissions",
    ], kortad


def test_run_cmd_avvisar_for_langt_argument_med_begripligt_fel():
    """Kärnan ger bara '[Errno 7] Argument list too long: claude' och pekar inte
    ut vilket argument som sprängde gränsen. Guarden gör det - och felar innan
    execve() i stället för mitt i en 20-40 minuter lång åtgärdsloop."""
    try:
        p.run_cmd(["echo", "x" * (p.MAX_ARG_STRLEN + 1)])
    except Exception as e:
        assert "stdin" in str(e), str(e)
        assert str(p.MAX_ARG_STRLEN) in str(e), str(e)
    else:
        raise AssertionError("run_cmd släppte igenom ett argument över MAX_ARG_STRLEN")


def test_run_cmd_slapper_igenom_argument_precis_under_gransen():
    resultat = p.run_cmd(["true"] + ["x" * (p.MAX_ARG_STRLEN - 1)])
    assert resultat.returncode == 0


def test_ingen_prompt_i_argv_kvar_i_skriptet():
    """Tripwire: `-p` följt av ett promptargument är exakt mönstret som
    kraschade åtgärdsloopen upprepade gånger. Inget nytt anrop ska smyga in."""
    kalla = open(
        os.path.join(os.path.dirname(os.path.abspath(__file__)), "process_next_issue.py"),
        encoding="utf-8",
    ).read()
    # Nästa element efter "-p" ska vara en flagga ("--model", "--permission-mode"),
    # aldrig en prompt - vare sig en variabel eller ett strängliteral.
    traffar = re.findall(r'"-p",\s*(?!"--)([^\s,\]]+)', kalla)
    assert traffar == [], f'"-p" följs av ett promptargument: {traffar}'


# =====================================================================
# --granska: den forsta granskningen pa en PR som redan finns
# =====================================================================

def test_granska_och_merga_finns_i_en_enda_kopia():
    """Granskningsbanan ar utbruten sa STEG 5 och --granska delar den. Skulle
    den kopieras tillbaka kan en fix traffa den ena kopian och missa den andra -
    exakt det som hande med "gjorde agenten nagot"-kontrollen (issue #172)."""
    kalla = open(
        os.path.join(os.path.dirname(os.path.abspath(__file__)), "process_next_issue.py"),
        encoding="utf-8",
    ).read()
    assert kalla.count("def granska_och_merga(") == 1
    # Anropas fran huvudflodet och fran --granska, ingen annanstans.
    assert kalla.count("granska_och_merga(") == 3, kalla.count("granska_och_merga(")


def test_granska_pr_ar_wirad_till_cli():
    kalla = open(
        os.path.join(os.path.dirname(os.path.abspath(__file__)), "process_next_issue.py"),
        encoding="utf-8",
    ).read()
    assert 'sys.argv[1] == "--granska"' in kalla
    assert "granska_pr(sys.argv[2])" in kalla


def test_granska_pr_vagrar_pa_pr_som_redan_granskats():
    """Fail-closed: en andra forstagranskning skulle posta en ny analys i samma
    trad och starta om atgardsloopen fran fynd som redan ar atgardade."""
    svar = json.dumps({
        "number": 312, "state": "OPEN", "body": "Closes #305",
        "headRefName": "feature/issue-305",
        "comments": [{"body": "### Sonnet 5 Granskningsanalys\nAllt bra."}],
    })

    class _Svar:
        stdout = svar

    original = p.run_cmd
    p.run_cmd = lambda args, **kw: _Svar()
    try:
        p.granska_pr("312")
    except SystemExit as e:
        assert e.code == 1
    else:
        raise AssertionError("granska_pr kordes pa en redan granskad PR")
    finally:
        p.run_cmd = original


def test_granska_pr_vagrar_pa_stangd_pr():
    svar = json.dumps({
        "number": 312, "state": "MERGED", "body": "Closes #305",
        "headRefName": "feature/issue-305", "comments": [],
    })

    class _Svar:
        stdout = svar

    original = p.run_cmd
    p.run_cmd = lambda args, **kw: _Svar()
    try:
        p.granska_pr("312")
    except SystemExit as e:
        assert e.code == 1
    else:
        raise AssertionError("granska_pr kordes pa en stangd PR")
    finally:
        p.run_cmd = original


def test_granska_och_merga_utan_pushed_sha_vantar_inte_in_head():
    """--granska laser en PR vars head star stilla och skickar ingen sha.
    wait_for_pr_head() far inte anropas med None - den skulle indexera pa den."""
    kalla = open(
        os.path.join(os.path.dirname(os.path.abspath(__file__)), "process_next_issue.py"),
        encoding="utf-8",
    ).read()
    assert "if pushed_sha and not wait_for_pr_head(pr_number, pushed_sha, worktree_path):" in kalla


# =====================================================================
# Objektlagrets underhåll - NFS-hängningen i issue 71b
# =====================================================================

def test_run_cmd_har_inget_forvalt_tak():
    """Agentkörningarna går genom run_cmd och tar lagligen 20-40 minuter.
    Ett förvalt timeout hade dödat dem mitt i; taket ska vara opt-in."""
    import inspect
    sig = inspect.signature(p.run_cmd)
    assert sig.parameters["timeout"].default is None


def test_run_cmd_reser_timeouterror_i_stallet_for_att_hanga():
    """En tyst blockering ska bli ett fel med kommandot i texten, inte en
    körning som håller flock:en för evigt."""
    try:
        p.run_cmd(["sleep", "5"], timeout=0.2)
    except TimeoutError as e:
        assert "sleep 5" in str(e), str(e)
    else:
        assert False, "run_cmd tog inte timeout"


def test_taket_ar_lagre_an_gits_eget_auto_gc():
    """Gits gc.auto går på 6700 och hann aldrig slå till under 70 issues.
    Vårt tak måste ligga under det för att göra någon skillnad alls."""
    assert p.LOSA_OBJEKT_TAK < 6700


def test_rakna_losa_objekt_laser_en_enda_katalog():
    """Heuristiken ska kosta en katalogläsning, inte ett find över hela
    objektlagret - det är just den NFS-kostnaden vi undviker."""
    kalla = _kalla()
    kropp = kalla.split("def rakna_losa_objekt(")[1].split("\ndef ")[0]
    assert "os.listdir(" in kropp
    assert "256" in kropp
    assert "walk" not in kropp and "glob" not in kropp


def test_gc_kan_inte_falla_korningen():
    """Ett misslyckat underhåll gör pushen långsam, inte omöjlig. Därför
    check=False - en rest som kastar hade tagit hela cron-körningen."""
    kalla = _kalla()
    kropp = kalla.split("def underhall_objektlagret(")[1].split("\ndef ")[0]
    assert "check=False" in kropp


def test_underhallet_anropas_pa_en_enda_plats():
    """Varje bana i __main__ drabbas av ett svällt objektlager. Kontrollen
    ska ligga på den plats de delar, inte kopierad in i varje gren - samma
    fälla som PR #163 gick i."""
    kalla = _kalla()
    anrop = [r.strip() for r in kalla.splitlines()
             if "underhall_objektlagret()" in r and not r.strip().startswith("#")]
    assert anrop == ["underhall_objektlagret()"], anrop


def test_alla_pushar_gar_genom_git_natverk():
    """Tripwire: en `git push` utan tak kan blockera tyst för evigt på
    NFS-mounten (issue 71b). Nya pushar ska inte smyga förbi git_natverk()."""
    kalla = _kalla()
    rader = [r.strip() for r in kalla.splitlines()
             if '"git", "push"' in r and "git_natverk(" not in r
             and not r.strip().startswith("#")]
    assert rader == [], f"push utanför git_natverk(): {rader}"


def test_ingen_no_verify_i_skriptet():
    """Repot har inga egna hooks (bara .git/hooks/*.sample), så --no-verify
    botar ingenting - den skulle bara stänga av framtida hooks tyst. Den
    riktiga orsaken till hängningen var objektlagret, och flaggan får inte
    smyga in som en "fix" nästa gång en push känns långsam.

    Söker på argumentformen, inte på ordet: prosan ovan förklarar just varför
    flaggan är fel och ska inte fälla sitt eget test."""
    rader = [r.strip() for r in _kalla().splitlines()
             if '"--no-verify"' in r]
    assert rader == [], f"--no-verify används: {rader}"


def test_omfangslinten_nar_bada_implementationsprompterna():
    """Linten är värdelös om dess fynd inte når den som bygger. Båda banorna -
    DeepSeeks tre försök och Sonnet-eskaleringen - ska bära notisen."""
    kropp = _funktionskropp("_process_in_worktree")
    assert "omfangsnotis = kor_omfangslint(" in kropp
    assert kropp.count("{omfangsnotis}") == 2, "notisen når inte båda prompterna"


def test_omfangslinten_backar_ett_smutsat_arbetstrad():
    """Modellanropet går genom en agent med skrivrätt. Prompten ber om en lista,
    men PR #163 visar att en agent gör vad den vill - alltså mäts trädet."""
    kropp = _funktionskropp("kor_omfangslint")
    assert 'run_cmd(["git", "reset", "--hard", head_fore]' in kropp
    assert '"clean", "-fd"' in kropp


def test_omfangslinten_stoppar_aldrig_kon():
    """Fail-open i varje led: ett falskt positivt utfall som stoppar arbetet
    kostar mer än linten sparar."""
    kropp = _funktionskropp("kor_omfangslint")
    # Ruttabellen, modellanropet och läslistan - tre led, tre fångade fel.
    assert kropp.count("except Exception") == 3
    assert "sys.exit" not in kropp and "eskalera(" not in kropp


def test_omfangslintens_instruktion_sager_att_rutan_galler():
    """Notisen får aldrig läsas som ett tillstånd att vidga rutan."""
    kalla = _kalla()
    block = kalla.split("OMFANGSLINT_INSTRUKTION = (")[1].split(")\n")[0]
    assert "inte ett tillstånd" in block
    assert "fortfarande bindande" in block
    assert "Utanför rutan:" in block


def test_omforsoket_packar_forst():
    """Omförsöket ska åtgärda orsaken, inte bara hoppas på bättre tur."""
    kalla = _kalla()
    kropp = kalla.split("def git_natverk(")[1].split("\ndef ")[0]
    assert "underhall_objektlagret(tvinga=True)" in kropp


# =====================================================================
# PR #522 - mergespärren, arkitektsvarets markör och röd bas
# =====================================================================

def test_arkitektsvarsmarkoren_ar_synkad_med_omfangsrutan():
    """Markören skrivs här och läses i omfangsruta.py. Glider de isär beviljar
    arkitekten undantag som grinden aldrig ser."""
    import omfangsruta
    assert p.ARKITEKTSVAR_MARKOR == omfangsruta.ARKITEKTSVAR_MARKOR


def test_arkitektkommentaren_las_av_grinden():
    """Hela kedjan: det pipelinen postar är det grinden godtar."""
    import omfangsruta
    svar = ("Undantag beviljat.\n\nBeviljat undantag från omfångsrutan:\n"
            "```\ntests/Feature/Frontend/TodovyTest.php\n```")
    kropp = p.arkitektkommentar("Opus 5 - arkitektsvar på omfångsgrinden", svar)
    assert omfangsruta.undantag_ur_kommentar(kropp) == ["tests/Feature/Frontend/TodovyTest.php"]


def test_alla_arkitektsvar_postas_via_arkitektkommentar():
    """Tripwire: ett arkitektsvar som postas med en egen f-sträng saknar
    markören, och dess undantag läses aldrig av grinden."""
    kalla = _kalla()
    rader = [r.strip() for r in kalla.splitlines()
             if ('"### Opus' in r or 'f"### {rubrik}' in r) and not r.strip().startswith("#")
             and "ARKITEKTSVAR_MARKOR" not in r]
    assert rader == [], f"arkitektsvar postas förbi arkitektkommentar(): {rader}"


def test_ci_stegnamnen_finns_i_ci_yml():
    """klassa_ci_fel() jämför mot stegnamnen. Byter ci.yml namn på ett steg
    ska det här fällas, inte klassningen tyst bli 'annat'."""
    ci = _kalla(os.path.join("..", "workflows", "ci.yml"))
    assert f"- name: {p.CI_STEG_OMFANG}\n" in ci
    assert f"- name: {p.CI_STEG_TESTER}\n" in ci


def test_klassa_ci_fel():
    assert p.klassa_ci_fel([]) == "okand"
    assert p.klassa_ci_fel([("test", p.CI_STEG_OMFANG)]) == "omfang"
    assert p.klassa_ci_fel([("test", p.CI_STEG_TESTER)]) == "tester"
    # Blandningar och okända steg går alltid till Tony.
    assert p.klassa_ci_fel([("test", p.CI_STEG_OMFANG), ("test", p.CI_STEG_TESTER)]) == "annat"
    assert p.klassa_ci_fel([("test", "Statisk analys")]) == "annat"
    assert p.klassa_ci_fel([("test", None)]) == "annat"


# =====================================================================
# Issue 1876: granskningen väntar in CI, rött CI går tillbaka till implementeraren
# =====================================================================

def test_plan_for_rott_ci():
    omf, tes = ("test", p.CI_STEG_OMFANG), ("test", p.CI_STEG_TESTER)
    assert p.plan_for_rott_ci([omf]) == ("arkitekt",)
    assert p.plan_for_rott_ci([tes]) == ("kor_om", "atgarda")
    # Blandningen från PR #1874.
    assert p.plan_for_rott_ci([omf, tes]) == ("arkitekt", "atgarda")
    assert p.plan_for_rott_ci([omf, ("test", "Statisk analys")]) == ("arkitekt", "atgarda")
    assert p.plan_for_rott_ci([tes, ("test", "Pint")]) == ("atgarda",)
    assert p.plan_for_rott_ci([("test", "Statisk analys")]) == ("atgarda",)
    assert p.plan_for_rott_ci([("test", None)]) == ("atgarda",)
    assert p.plan_for_rott_ci([]) == ()


def test_formatera_ci_fynd_tar_med_steg_felrader_och_logg():
    text = p.formatera_ci_fynd(
        [("test", p.CI_STEG_TESTER), ("test", p.CI_STEG_OMFANG)],
        ["app/Foo.php ligger utanför rutan"],
        [("test", "rad 1\nFAILED Tests\\FooTest\nsista raden")],
    )
    assert p.CI_STEG_TESTER in text and p.CI_STEG_OMFANG in text
    assert "app/Foo.php ligger utanför rutan" in text
    assert "FAILED Tests" in text and "sista raden" in text
    assert "--parallel" in text and "seriellt" in text


def test_formatera_ci_fynd_haller_sig_under_gransen_med_lang_logg():
    lang = "x" * 50000 + "SLUTRADEN"
    text = p.formatera_ci_fynd([("test", p.CI_STEG_TESTER)], [], [("test", lang), ("lint", lang)])
    assert len(text) <= p.CI_FYND_GRANS + 500
    assert "SLUTRADEN" in text
    assert "utelämnade" in text


def test_formatera_ci_fynd_ar_aldrig_tom():
    text = p.formatera_ci_fynd([], [], [])
    assert text.strip()
    assert "gick inte att läsa" in text


def test_granskningen_vantar_in_ci_fore_diffen_och_forsta_granskningen():
    kropp = _funktionskropp("granska_och_merga")
    assert "vanta_in_ci(" in kropp and "atgarda_rott_ci(" in kropp
    assert kropp.index("vanta_in_ci(") < kropp.index("run_review(")
    assert kropp.index("atgarda_rott_ci(") < kropp.index('gh", "pr", "diff"')
    assert kropp.index("vanta_in_ci(") < kropp.index("atgarda_rott_ci(")


def test_atgarda_rott_ci_kollar_inte_godkannandet_men_mergesparren_gor():
    assert "review:approved" not in _funktionskropp("atgarda_rott_ci")
    assert "review:approved" in _funktionskropp("hantera_mergesparr")


def test_hantera_mergesparr_anvander_atgarda_rott_ci_och_saknar_egen_annat_gren():
    kropp = _funktionskropp("hantera_mergesparr")
    assert "atgarda_rott_ci(" in kropp
    assert "klassa_ci_fel(" not in kropp
    assert 'typ ==' not in kropp
    # Uppföljningsgranskningen efter ett omtag ligger före mergen.
    assert kropp.index("uppfoljning=True") < kropp.rindex("merga_om_tillatet(")


def test_fix_loopen_med_ci_verifiering_granskar_inte():
    import inspect
    assert inspect.signature(p.run_findings_fix_loop).parameters["verifiering"].default == "granskning"
    kropp = _funktionskropp("run_findings_fix_loop")
    ci = kropp[kropp.index('if verifiering == "ci":'):kropp.index("new_diff =")]
    assert "vanta_in_ci(pushed_sha)" in ci
    assert "run_review(" not in ci
    assert "ci_fynd(pushed_sha)" in ci


def test_atgarda_rott_ci_beteende_med_monkeypatch():
    """Blandningen från PR #1874 går arkitekt -> åtgärd, och en grön CI efter
    arkitekten hoppar över åtgärden."""
    omf, tes = ("test", p.CI_STEG_OMFANG), ("test", p.CI_STEG_TESTER)
    anrop = []
    sparat = {n: getattr(p, n) for n in (
        "pr_head", "misslyckade_ci_steg", "arkitektsvar_pa_oppen_fraga", "beviljar_undantag",
        "vanta_in_ci", "run_findings_fix_loop", "ci_fynd", "send_pushover",
        "sviten_ar_rod_pa_basen", "stanna_pa_rod_bas")}
    try:
        p.pr_head = lambda pr: "a" * 40
        p.misslyckade_ci_steg = lambda sha: ([omf, tes], ["fel"])
        p.arkitektsvar_pa_oppen_fraga = lambda *a, **kw: (anrop.append("arkitekt"), ("svar", False))[1]
        p.beviljar_undantag = lambda svar: True
        p.send_pushover = lambda *a, **kw: None
        p.ci_fynd = lambda sha: "fynd"
        p.sviten_ar_rod_pa_basen = lambda wt: (False, "b" * 40, "")
        p.run_findings_fix_loop = lambda *a, **kw: (anrop.append(("atgarda", kw.get("verifiering"))), (True, ""))[1]

        lagen = iter(["rod", "gron"])
        p.vanta_in_ci = lambda sha: next(lagen)
        assert p.atgarda_rott_ci("1", "issue", "2", "kropp", "gren", "/wt") is True
        assert anrop == ["arkitekt", ("atgarda", "ci")]

        anrop.clear()
        lagen = iter(["gron"])
        assert p.atgarda_rott_ci("1", "issue", "2", "kropp", "gren", "/wt") is True
        assert anrop == ["arkitekt"]
    finally:
        for n, v in sparat.items():
            setattr(p, n, v)


def test_mergesparren_forsoker_atgarda_innan_den_eskalerar():
    """PR #522: spärren gick rakt till eskalera() och låste kön, fast det enda
    röda var omfångsgrinden. Åtgärdsförsöket ska ligga före beskedet."""
    for funktion, notis in (("los_fraga_och_merga", "Mergespärren slog till efter godkännande"),
                            ("atgarda_arkitektsvar", "NOTIS_MERGESPARR}")):
        kropp = _funktionskropp(funktion)
        assert "hantera_mergesparr(" in kropp, funktion
        assert kropp.index("hantera_mergesparr(") < kropp.index(notis), funktion


def test_omfangsgrinden_gar_till_arkitekten_trots_fraga_besvarad():
    """Mergespärrens väg till arkitekten får inte dämpas av etiketten - den
    röda grinden är beviset på att granskarens bedömning inte räckte."""
    kropp = _funktionskropp("arkitektsvar_pa_oppen_fraga")
    gren = kropp.split("if underlag_fran_ci:")[1].split("else:")[0]
    assert "ska_eskalera_till_arkitekt" not in gren
    assert "ska_eskalera_till_arkitekt" in kropp.split("else:", 1)[1]


def test_granskningsprompten_sager_att_undantag_kraver_arkitekten():
    prompt = p.bygg_granskningsprompt("ISSUE", "DIFF", fragor="Får jag behålla filen?", pr_number="522")
    assert "undantag från omfångsrutan" in prompt
    assert "ALLTID ett sådant arkitekturbeslut" in prompt


def test_alla_merger_ar_bundna_till_head():
    """En push mellan CI-läsningen och mergen ska få GitHub att vägra, inte
    merga ogranskad kod. Alla merger går genom merga_om_tillatet()."""
    rader = [r.strip() for r in _kalla().splitlines()
             if '"gh", "pr", "merge"' in r and not r.strip().startswith("#")]
    assert len(rader) == 1, rader
    assert "--match-head-commit" in rader[0]
    assert '"gh", "pr", "merge"' in _funktionskropp("merga_om_tillatet")


def test_granskad_sha_som_inte_ar_head_spärrar():
    """Vet körningen vilken commit den godkände räcker en jämförelse."""
    original_run_cmd = p.run_cmd

    class _Etiketter:
        stdout = json.dumps({"labels": [{"name": "review:approved"}]})

    p.run_cmd = lambda args, **kw: _Etiketter()
    p.GRANSKAD_SHA["999"] = "a" * 40
    try:
        assert p.pr_far_mergas("999", "b" * 40) is False
    finally:
        p.run_cmd = original_run_cmd
        p.GRANSKAD_SHA.pop("999", None)


class _Svar:
    def __init__(self, stdout="", returncode=0):
        self.stdout, self.stderr, self.returncode = stdout, "", returncode


def _ci_falska(head_sha, svar_per_anrop):
    """Falsk run_cmd för pr_far_mergas(): etiketter, och check-runs för
    `head_sha` ur `svar_per_anrop` i tur och ordning (sista upprepas). Den
    gamla commitens cancelled-checkar finns bara under sin egen SHA och ska
    aldrig läsas. Returnerar (falska, frågade_shas)."""
    fragade = []
    kvar = list(svar_per_anrop)

    def falska(args, **kw):
        if args[:3] == ["gh", "pr", "view"]:
            return _Svar(json.dumps({"labels": [{"name": "review:approved"}]}))
        if args[:2] == ["gh", "pr"] and "checks" in args:
            raise AssertionError("gh pr checks läser PR:en, inte commiten")
        if args[:2] == ["gh", "api"] and "/check-runs" in args[2]:
            sha = args[2].split("/commits/")[1].split("/")[0]
            fragade.append(sha)
            if sha != head_sha:
                return _Svar(json.dumps({"check_runs": [
                    {"name": "test", "status": "completed", "conclusion": "cancelled"}]}))
            runs = kvar.pop(0) if len(kvar) > 1 else kvar[0]
            return _Svar(json.dumps({"check_runs": runs}))
        raise AssertionError(f"oväntat anrop: {args}")
    return falska, fragade


def _kor_pr_far_mergas(head_sha, svar_per_anrop):
    original = (p.run_cmd, p.time.sleep)
    falska, fragade = _ci_falska(head_sha, svar_per_anrop)
    p.run_cmd, p.time.sleep = falska, (lambda s: None)
    p.GRANSKAD_SHA["999"] = head_sha
    try:
        return p.pr_far_mergas("999", head_sha), fragade
    finally:
        p.run_cmd, p.time.sleep = original
        p.GRANSKAD_SHA.pop("999", None)


def test_ny_sha_utan_runs_vantas_in_och_mergas():
    """PR #1413: förra commitens checkar var cancelled, den nya hade inga än.
    Kön ska vänta in den nya commitens runs, inte läsa läget som rött."""
    ny = "c" * 40
    gron = [{"name": "test", "status": "completed", "conclusion": "success"},
            {"name": "migreringar", "status": "completed", "conclusion": "success"}]
    pagar = [{"name": "test", "status": "in_progress", "conclusion": None},
             {"name": "migreringar", "status": "queued", "conclusion": None}]
    ok, fragade = _kor_pr_far_mergas(ny, [[], [], pagar, pagar, gron])
    assert ok is True
    assert set(fragade) == {ny}, "checkar från en äldre SHA får aldrig läsas"
    assert len(fragade) == 5


def test_ny_sha_med_rod_check_spärrar():
    ny = "d" * 40
    rod = [{"name": "test", "status": "completed", "conclusion": "failure"},
           {"name": "migreringar", "status": "completed", "conclusion": "success"}]
    ok, _ = _kor_pr_far_mergas(ny, [[], rod])
    assert ok is False


def test_ny_sha_som_aldrig_far_runs_spärrar_efter_taket():
    ny = "e" * 40
    original = (p.run_cmd, p.time.sleep, p.time.monotonic)
    falska, _ = _ci_falska(ny, [[]])
    klocka = [0.0]

    def sov(s):
        klocka[0] += s
    p.run_cmd, p.time.sleep, p.time.monotonic = falska, sov, (lambda: klocka[0])
    p.GRANSKAD_SHA["999"] = ny
    try:
        assert p.pr_far_mergas("999", ny) is False
        assert p.CI_REGISTRERING_TIMEOUT <= klocka[0] < p.CI_VANT_TIMEOUT
    finally:
        p.run_cmd, p.time.sleep, p.time.monotonic = original
        p.GRANSKAD_SHA.pop("999", None)


def test_ci_lage():
    def lage(runs, kod=0):
        original = p.run_cmd
        p.run_cmd = lambda args, **kw: _Svar(json.dumps({"check_runs": runs}), kod)
        try:
            return p.ci_lage("f" * 40)
        finally:
            p.run_cmd = original
    klar = lambda c: {"name": "x", "status": "completed", "conclusion": c}
    assert lage([]) == "saknas"
    # PR #1413 efter tre kroppsredigeringar: varje `edited` är en egen suite,
    # och filter=latest lämnar de avbrutna kvar på samma SHA.
    assert lage([{"id": 1, "name": "test", "status": "completed", "conclusion": "success"},
                 {"id": 3, "name": "test", "status": "completed", "conclusion": "cancelled"},
                 {"id": 4, "name": "test", "status": "completed", "conclusion": "success"},
                 {"id": 2, "name": "migreringar", "status": "completed", "conclusion": "success"}]) == "gron"
    assert lage([{"id": 4, "name": "test", "status": "completed", "conclusion": "success"},
                 {"id": 5, "name": "test", "status": "queued", "conclusion": None}]) == "pagar"
    assert lage([klar("success"), klar("skipped")]) == "gron"
    assert lage([klar("success"), {"name": "y", "status": "queued", "conclusion": None}]) == "pagar"
    assert lage([klar("cancelled")]) == "rod"
    assert lage([klar("success")], kod=1) == "olasbar"


def test_ci_lases_bara_per_commit():
    """`gh pr checks` läser PR:en och såg den gamla commitens checkar (PR #1413).
    Inget ställe i kön får vänta in eller läsa CI den vägen."""
    rader = [r.strip() for r in _kalla().splitlines()
             if '"gh", "pr", "checks"' in r and not r.strip().startswith("#")]
    assert rader == [], rader
    assert "senaste_per_namn(" in _funktionskropp("ci_lage")
    assert "senaste_per_namn(" in _funktionskropp("misslyckade_ci_steg")


def test_mergesparren_eskalerar_inte_okand_som_rott():
    """Tomma steg på HEAD och CI som inte är rött ska vänta in och pröva igen,
    och eskaleringstexten får bara säga rött när CI är det."""
    kropp = _funktionskropp("atgarda_rott_ci")
    tom = kropp.index("if not plan:")
    assert 'ci_lage(head_sha) == "rod"' in kropp[tom:tom + 600]
    assert "vanta_in_ci(head_sha)" in kropp[tom:tom + 900]
    kalla = _kalla()
    assert 'CI blev rött."' not in kalla
    assert 'CI blev rött.",' not in kalla


def test_godkannande_foraldrat():
    godkant = {"event": "labeled", "label": {"name": "review:approved"}, "created_at": "2026-09-25T23:05:00Z"}
    fore = {"event": "committed", "committer": {"date": "2026-09-25T22:58:00Z"}}
    efter = {"event": "head_ref_force_pushed", "created_at": "2026-09-25T23:10:00Z"}
    assert p.godkannande_foraldrat([fore]) is None
    assert p.godkannande_foraldrat([fore, godkant]) == ()
    assert p.godkannande_foraldrat([fore, godkant, efter])[1] == "head_ref_force_pushed"


def test_bas_rod_paus_galler():
    t = {"sha": "abc", "tid": 1000.0}
    assert p.bas_rod_paus_galler(t, "abc", 1000.0 + 60) is True
    # main har flyttat - kan vara lagat, pröva igen
    assert p.bas_rod_paus_galler(t, "def", 1000.0 + 60) is False
    # pausen har gått ut - en klockberoende röd bas kan ha blivit grön
    assert p.bas_rod_paus_galler(t, "abc", 1000.0 + p.BAS_ROD_PAUS + 1) is False
    # oläsbart tillstånd pausar ingenting
    assert p.bas_rod_paus_galler({}, "abc", 1000.0) is False
    assert p.bas_rod_paus_galler({"sha": "abc", "tid": "igår"}, "abc", 1000.0) is False
    assert p.bas_rod_paus_galler(t, "", 1000.0) is False


def test_rod_bas_proves_bara_pa_testsvitens_steg():
    """PHPStan eller rott-pa-basen kan aldrig bero på att main är röd."""
    kropp = _funktionskropp("_process_in_worktree")
    assert "steg == STEG_TESTER and not bas_provad" in kropp
    assert "stanna_pa_rod_bas(" in kropp


def test_rod_bas_markerar_inte_needs_human():
    """Issuen har inte gjort något fel - en röd bas ska inte låsa den hos Tony."""
    kropp = _funktionskropp("stanna_pa_rod_bas")
    assert '"--add-label", "needs-human"' not in kropp
    assert "sys.exit(0)" in kropp


def test_sviten_pa_basen_felar_oppet():
    """Kan prövningen inte göras ska kön göra som förut, inte pausa."""
    original = p.run_cmd

    def _kraschar(args, **kw):
        raise Exception("nätet är nere")

    p.run_cmd = _kraschar
    try:
        rod, _, _ = p.sviten_ar_rod_pa_basen(".")
    finally:
        p.run_cmd = original
    assert rod is False


def test_basprovningen_lanar_node_modules():
    """Issue 193 (#645): kopian saknade node_modules, så Node-proven föll på
    'Cannot find package vue' och en frisk main dömdes röd."""
    kropp = _funktionskropp("sviten_ar_rod_pa_basen")
    assert "node_modules" in kropp
    assert "os.symlink(" in kropp
    assert '"cp", "-r", moduler' not in kropp


def test_basprovningen_felar_oppet_pa_saknat_nodepaket():
    """Ett saknat Node-paket är en miljöbrist, inte en röd bas."""
    original = p.run_cmd
    nad_composer_test = []

    class _Svar:
        def __init__(self, kod=0, ut="", fel=""):
            self.returncode, self.stdout, self.stderr = kod, ut, fel

    def _stubb(args, **kw):
        if args[:2] == ["git", "merge-base"]:
            return _Svar(ut="a" * 40 + "\n")
        if args[:2] == ["git", "archive"]:
            open(args[args.index("--output") + 1], "w").close()
        if args[0] == "tar":
            open(os.path.join(args[args.index("-C") + 1], ".env.example"), "w").close()
        if args[:2] == ["composer", "test"]:
            nad_composer_test.append(True)
            return _Svar(1, "Error [ERR_MODULE_NOT_FOUND]: Cannot find package 'vue'")
        return _Svar()

    p.run_cmd = _stubb
    try:
        rod, _, utskrift = p.sviten_ar_rod_pa_basen(".")
    finally:
        p.run_cmd = original
    assert rod is False
    assert utskrift == ""
    assert nad_composer_test, "stubben nådde aldrig sviten - provet bevisar inget"


def test_sonnet_fasen_borjar_fran_basen():
    """`reset --hard HEAD` lät Sonnet börja ovanpå DeepSeeks egna commits."""
    kropp = _funktionskropp("_process_in_worktree")
    assert '"reset", "--hard", "HEAD"' not in kropp
    assert '"reset", "--hard", bas' in kropp


# =====================================================================
# Issue 1274: ett tomt FAS 1-försök räknas mot basen, inte mot försökets start
# =====================================================================

def test_rent_trad_pa_basen_raknas_som_tomt_forsok():
    """Klart när #1: varken trädet eller HEAD rörde sig från basen."""
    assert p.ar_tomt_forsok("", "abc123", "abc123") is True


def test_rent_trad_pa_tidigare_forsoks_commit_raknas_inte_som_tomt():
    """Klart när #2: DeepSeek committade i försök 1 och föll på miljön. HEAD
    står kvar på den commiten i försök 2 - försöket är inte tomt, testerna ska
    köras (issue #1222)."""
    assert p.ar_tomt_forsok("", "abc123", "def456") is False


def test_smutsigt_trad_raknas_inte_som_tomt_forsok():
    """Klart när #3: ocommittade ändringar är alltid något att testa."""
    assert p.ar_tomt_forsok(" M app/a.php", "abc123", "abc123") is False
    assert p.ar_tomt_forsok(" M app/a.php", "abc123", "def456") is False


def test_fas_1_raknar_basen_en_gang_fore_forsoksloopen():
    """Klart när #2: basen ska inte flyttas av en agent som rebasear eller
    hämtar origin/main mitt i loopen - den räknas ut en gång före den."""
    kropp = _funktionskropp("_process_in_worktree")
    fore_loopen, efter_loopen = kropp.split("for attempt in range(1, 4):", 1)
    forsoksloop = efter_loopen.split("STEG 3:", 1)[0]
    assert '["git", "merge-base", "HEAD", "origin/main"]' in fore_loopen
    assert "ar_tomt_forsok(status, head_efter, bas)" in forsoksloop
    assert "head_fore" not in forsoksloop


def test_atgardsloopen_och_omfangslinten_jamfor_fortfarande_mot_head_fore():
    """Klart när #4: åtgärdsvarvet bygger på en befintlig PR och linten ska
    inte röra något alls - där är jämförelsen mot varvets start rätt."""
    atgard = _funktionskropp("run_findings_fix_loop")
    assert "if not status and head_efter == head_fore:" in atgard
    lint = _funktionskropp("kor_omfangslint")
    assert "head_efter != head_fore" in lint


def test_tillfalliga_commiten_backas_aven_vid_fel():
    kropp = _funktionskropp("run_local_tests")
    finally_del = kropp.split("finally:")[1]
    assert '"reset", "--soft", "HEAD~1"' in finally_del
    assert 'git_natverk(["git", "fetch", "origin", "main"]' in kropp


def test_modellanropen_har_tak():
    """Ett anrop som aldrig kommer tillbaka ska bli en krasch, inte ett
    evigt hållet lås."""
    assert "timeout=AGENT_TIMEOUT" in _funktionskropp("call_deepseek")
    assert "timeout=AGENT_TIMEOUT" in _funktionskropp("call_claude_direct")
    assert "CI_VANT_TIMEOUT" in _funktionskropp("vanta_in_ci")


def test_arkitektbanan_mergar_bara_kons_egna_godkanda_pr_efter_undantag():
    """Ett beviljat undantag ska låsa upp en köns egen, godkänd PR - men aldrig
    en retro-, process- eller skuld-PR som Tony mergar själv, och aldrig utan
    att svaret faktiskt beviljade något."""
    kropp = _funktionskropp("besvara_arkitektfraga")
    villkor = kropp.split("merga_om_tillatet(")[0]
    assert "korning = kora_om_ci_efter_undantag(" in villkor
    assert 'startswith("feature/issue-")' in villkor
    assert 'har_label(pr_number, "review:approved")' in villkor


def test_resume_pr_mergar_genom_sparren():
    kropp = _funktionskropp("resume_pr")
    assert "merga_om_tillatet(pr_number)" in kropp
    assert "manuella merge" not in kropp


def test_usage_vakten_tal_ett_nytt_format():
    original = p.run_cmd
    nad_composer_test = []

    class _Svar:
        stdout = json.dumps({"type": "rate_limit_event", "rate_limit_info": {"annat": 1}})

    p.run_cmd = lambda args, **kw: _Svar()
    try:
        assert p.usage_ok_to_proceed() is True
    finally:
        p.run_cmd = original


# =====================================================================
# skapa_pr(): 504 från GitHub fast PR:en skapades (issue #682, PR #703)
# =====================================================================
class _PrSkapande:
    """Svarar på `gh pr create` med `create_svar` och på `gh pr list` med
    `listor` i tur och ordning."""
    def __init__(self, create_svar, listor):
        self.create_svar = create_svar
        self.listor = list(listor)
        self.anrop = []

    def __call__(self, args, **kw):
        self.anrop.append(args)
        if args[:3] == ["gh", "pr", "create"]:
            return self.create_svar
        if args[:3] == ["gh", "pr", "list"]:
            return types.SimpleNamespace(returncode=0, stdout=self.listor.pop(0), stderr="")
        raise AssertionError(f"oväntat anrop: {args}")


def _kor_skapa_pr(falsk):
    original_run, original_sleep = p.run_cmd, p.time.sleep
    p.run_cmd, p.time.sleep = falsk, lambda s: None
    try:
        return p.skapa_pr("682", "Titel", "Closes #682", "feature/issue-682", cwd=".")
    finally:
        p.run_cmd, p.time.sleep = original_run, original_sleep


def test_skapa_pr_laser_numret_ur_urlen():
    ok = types.SimpleNamespace(returncode=0, stdout="https://github.com/o/r/pull/703\n", stderr="")
    assert _kor_skapa_pr(_PrSkapande(ok, [])) == "703"


def test_skapa_pr_ateranvander_pr_som_skapades_trots_504():
    fel = types.SimpleNamespace(returncode=1, stdout="", stderr="HTTP 504: We couldn't respond")
    falsk = _PrSkapande(fel, ["[]", '[{"number": 703}]'])
    assert _kor_skapa_pr(falsk) == "703"


def test_skapa_pr_kastar_nar_ingen_pr_finns():
    fel = types.SimpleNamespace(returncode=1, stdout="", stderr="HTTP 504")
    falsk = _PrSkapande(fel, ["[]", "[]", "[]"])
    try:
        _kor_skapa_pr(falsk)
        raise AssertionError("skulle ha kastat")
    except Exception as e:
        assert "HTTP 504" in str(e)


# =====================================================================
# Issue 229 (#727): basträden får inte fylla /tmp
# =====================================================================

def _gammal(sokvag, sekunder):
    t = os.path.getmtime(sokvag) - sekunder
    os.utime(sokvag, (t, t))


def test_stada_bastrad_tar_bara_gamla_egna_trad():
    """Ett kvarlämnat basträd från en dödad körning fyllde /tmp. Städningen
    får bara ta våra egna träd, och bara de som inte kan vara i bruk."""
    import tempfile
    with tempfile.TemporaryDirectory() as rot:
        gamla_rott = os.path.join(rot, "mimers-rott-aaaa")
        gamla_bas = os.path.join(rot, "mimers-bas-bbbb")
        farsk = os.path.join(rot, "mimers-rott-cccc")
        gammal_tmp = os.path.join(rot, "tmp.dddd")
        frammande_tmp = os.path.join(rot, "tmp.eeee")
        worktree = os.path.join(rot, "feature")
        os.makedirs(os.path.join(gammal_tmp, ".github", "scripts"))
        open(os.path.join(gammal_tmp, ".github", "scripts", "rott-pa-basen.sh"), "w").close()
        for k in (gamla_rott, gamla_bas, farsk, frammande_tmp, worktree):
            os.makedirs(k)
        for k in (gamla_rott, gamla_bas, gammal_tmp, frammande_tmp, worktree):
            _gammal(k, p.BASTRAD_MAXALDER + 60)

        p.stada_bastrad([rot])

        kvar = sorted(os.listdir(rot))
    assert kvar == ["feature", "mimers-rott-cccc", "tmp.eeee"], kvar


def test_lana_vendor_skriver_inte_igenom_till_kallan():
    """dump-autoload skriver om vendor/composer och vendor/autoload.php. Var de
    hårdlänkade skulle basträdets dump skriva över worktreens autoload."""
    import tempfile
    with tempfile.TemporaryDirectory() as rot:
        kalla = os.path.join(rot, "vendor")
        os.makedirs(os.path.join(kalla, "composer"))
        os.makedirs(os.path.join(kalla, "paket"))
        os.makedirs(os.path.join(kalla, "pestphp", "pest", ".temp"))
        for f in ("autoload.php", "composer/autoload_classmap.php", "paket/Klass.php",
                  "pestphp/pest/.temp/test-results"):
            with open(os.path.join(kalla, f), "w") as fh:
                fh.write("worktree")
        mal = os.path.join(rot, "mimers-bas-x", "vendor")
        os.makedirs(os.path.dirname(mal))

        p.lana_vendor(kalla, mal)

        for f in ("autoload.php", "composer/autoload_classmap.php", "pestphp/pest/.temp/test-results"):
            with open(os.path.join(mal, f), "w") as fh:
                fh.write("basen")
            with open(os.path.join(kalla, f)) as fh:
                assert fh.read() == "worktree", f
        assert os.path.samefile(os.path.join(kalla, "paket/Klass.php"),
                                os.path.join(mal, "paket/Klass.php")), "paketen ska hårdlänkas, inte kopieras"


def test_basprovningen_kopierar_inte_vendor_till_tmp():
    kropp = _funktionskropp("sviten_ar_rod_pa_basen")
    assert '"cp", "-r", vendor' not in kropp
    assert "lana_vendor(" in kropp
    assert "dir=" in kropp.split("mkdtemp(")[1].split(")")[0]


def test_rott_pa_basen_lagger_inte_tradet_i_tmp():
    skript = open(os.path.join(os.path.dirname(os.path.abspath(__file__)), "rott-pa-basen.sh")).read()
    assert 'ARBETE="$(mktemp -d)"' not in skript
    assert "mimers-rott-XXXXXXXX" in skript
    assert "cp -al" in skript


def test_rensa_phpstan_cache_raderar_katalogen_och_tolererar_saknad():
    import contextlib
    import io
    import tempfile
    with tempfile.TemporaryDirectory() as rot:
        cache = os.path.join(rot, "phpstan")
        os.makedirs(os.path.join(cache, "cache", "ab"))
        with open(os.path.join(cache, "cache", "ab", "post.php"), "wb") as f:
            f.write(b"x" * 1024)
        ut = io.StringIO()
        with contextlib.redirect_stdout(ut):
            p.rensa_phpstan_cache(cache)
        assert not os.path.exists(cache)
        assert "Rensade PHPStan-cachen" in ut.getvalue()
        ut = io.StringIO()
        with contextlib.redirect_stdout(ut):
            p.rensa_phpstan_cache(cache)  # saknas: inget fel, inget skrivs
        assert ut.getvalue() == ""


def test_rensa_phpstan_cache_kastar_inte_vid_fel():
    import contextlib
    import io
    import tempfile
    riktig = p.shutil.rmtree

    def trasig(*a, **k):
        raise OSError("nekad")
    with tempfile.TemporaryDirectory() as rot:
        cache = os.path.join(rot, "phpstan")
        os.makedirs(cache)
        p.shutil.rmtree = trasig
        ut = io.StringIO()
        try:
            with contextlib.redirect_stdout(ut):
                p.rensa_phpstan_cache(cache)
        finally:
            p.shutil.rmtree = riktig
    assert "Kunde inte rensa" in ut.getvalue()


def test_rensa_phpstan_cache_anropas_efter_usage_fore_paborjar():
    kropp = _funktionskropp("process_next_issue")
    assert kropp.index("usage_ok_to_proceed(") < kropp.index("rensa_phpstan_cache(") < kropp.index("🚀 Påbörjar")
    assert "rensa_phpstan_cache(" not in _kalla("process_next_issue.py").split('if __name__ == "__main__":')[1]


def test_hanteraren_kastar_dodad_av_signal_med_namn():
    import signal
    try:
        p.hantera_sigterm(signal.SIGTERM, None)
        assert False, "hanteraren kastade inte"
    except p.DodadAvSignal as e:
        assert e.namn == "SIGTERM" and e.nummer == int(signal.SIGTERM)
        assert "SIGTERM" in str(e)


def test_sigterm_i_underprocess_hamnar_i_except_och_stadar():
    kod = (
        "import os, signal, sys, time\n"
        "sys.path.insert(0, %r)\n"
        "import process_next_issue as p\n"
        "signal.signal(signal.SIGTERM, p.hantera_sigterm)\n"
        "try:\n"
        "    os.kill(os.getpid(), signal.SIGTERM)\n"
        "    time.sleep(5)\n"
        "except p.DodadAvSignal as e:\n"
        "    print('STADAT ' + e.namn)\n"
    ) % os.path.dirname(os.path.abspath(p.__file__))
    res = subprocess.run([sys.executable, "-c", kod], capture_output=True, text=True, timeout=20)
    assert "STADAT SIGTERM" in res.stdout, (res.stdout, res.stderr)


def test_krashanteringen_kanner_igen_sigterm_och_stadar_fortfarande():
    kropp = _funktionskropp("process_next_issue")
    assert "DodadAvSignal" in kropp
    assert "SIGTERM" in kropp or "e.namn" in kropp
    assert "dödades av {e.namn}" in kropp
    assert "cleanup_worktree(" in kropp
    assert '"needs-human"' in kropp
    assert "journalctl -u earlyoom" in kropp


def test_sigterm_hanteraren_installeras_efter_acquire_lock_i_main():
    huvud = _kalla("process_next_issue.py").split('if __name__ == "__main__":')[1]
    assert huvud.index("acquire_lock()") < huvud.index("signal.signal(signal.SIGTERM")


def test_dodad_av_signal_svaljs_inte_av_except_exception():
    sviljd = False
    try:
        try:
            raise p.DodadAvSignal(15, "SIGTERM")
        except Exception:
            sviljd = True
    except p.DodadAvSignal:
        pass
    assert not sviljd
    assert not issubclass(p.DodadAvSignal, Exception)


def test_dodad_av_signal_star_i_except_tupeln_i_process_next_issue():
    assert "except (Exception, KeyboardInterrupt, DodadAvSignal) as e:" in _funktionskropp("process_next_issue")


def test_stadningen_kors_for_varje_bana():
    huvud = open(p.__file__).read().split('if __name__ == "__main__":')[1]
    assert huvud.index("stada_bastrad()") < huvud.index('sys.argv[1] == "--resume-pr"')


# =====================================================================
# Tillfälliga API-fel: vänta och ta om i stället för needs-human (#517, #604)
# =====================================================================

KLOCKAN_TIO_UTC = datetime(2026, 9, 26, 10, 0, 14, tzinfo=timezone.utc)


def test_sessionsgransen_vantar_till_aterstarten():
    utskrift = "You've hit your session limit · resets 1:30pm (UTC)"
    vantan = p.sessionsgransens_vantan(utskrift, KLOCKAN_TIO_UTC)
    assert vantan == 3 * 3600 + 29 * 60 + 46 + p.SESSIONSGRANS_MARGINAL, vantan


def test_sessionsgransen_som_redan_passerat_galler_i_morgon():
    utskrift = "You've hit your session limit · resets 9am (UTC)"
    vantan = p.sessionsgransens_vantan(utskrift, KLOCKAN_TIO_UTC)
    assert 22 * 3600 < vantan < 24 * 3600, vantan


def test_sessionsgransen_utan_lasbar_tid_vantar_en_halvtimme():
    assert p.sessionsgransens_vantan("You've hit your usage limit", KLOCKAN_TIO_UTC) == \
        p.SESSIONSGRANS_UTAN_TID


def test_annat_fel_ar_ingen_sessionsgrans():
    assert p.sessionsgransens_vantan("API Error: 529 Overloaded", KLOCKAN_TIO_UTC) is None


def test_overbelastat_kanns_igen():
    assert p.OVERBELASTAD.search("UT: API Error: 529 Overloaded. This is a server-side issue")
    assert not p.OVERBELASTAD.search("UT: Error: 401 Unauthorized")


def _kor_med_svar(svar):
    """Kör call_claude_direct() mot en följd av påhittade processutfall, utan att sova."""
    anrop, sovit = [], []
    ursprung = (p.run_cmd, p.time.sleep, p.send_pushover)
    utfall = iter(svar)
    p.run_cmd = lambda *a, **k: anrop.append(a) or next(utfall)
    p.time.sleep = sovit.append
    p.send_pushover = lambda *a, **k: None
    try:
        return p.call_claude_direct("opus", "prompt", "/tmp"), anrop, sovit
    finally:
        p.run_cmd, p.time.sleep, p.send_pushover = ursprung


def _utfall(kod, ut=""):
    return types.SimpleNamespace(returncode=kod, stdout=ut, stderr="")


def test_overbelastat_api_tas_om_och_lyckas():
    svar, anrop, sovit = _kor_med_svar([_utfall(1, "API Error: 529 Overloaded"), _utfall(0, "klart")])
    assert svar == "klart"
    assert len(anrop) == 2
    assert sovit == [p.OVERBELASTAD_PAUSER[0]]


def test_overbelastat_api_ger_upp_efter_sista_pausen():
    fel = [_utfall(1, "API Error: 529 Overloaded")] * (len(p.OVERBELASTAD_PAUSER) + 1)
    try:
        _kor_med_svar(fel)
    except Exception as e:
        assert "Kommando misslyckades" in str(e) and "529" in str(e)
    else:
        raise AssertionError("ett bestående 529 ska till slut resa ett fel")


def test_vanligt_fel_tas_inte_om():
    try:
        _kor_med_svar([_utfall(1, "Error: 401 Unauthorized")])
    except Exception as e:
        assert "401" in str(e)
    else:
        raise AssertionError("ett fel som inte är tillfälligt ska resas direkt")


# =====================================================================
# Issue 1104: granskningsspåret postas via granskningsspar.py
# =====================================================================

def test_granska_och_merga_postar_sitt_spar_via_skriptet():
    import inspect
    kalla = inspect.getsource(p.granska_och_merga)
    assert "granskningsspar.posta_spar(" in kalla
    assert "Granskningsanalys" not in kalla


def test_eskalera_postar_ett_eskalerat_spar_och_overlamnar_anda():
    anrop, handelser = [], []
    orig = (p.granskningsspar.posta_spar, p.run_cmd, p.send_pushover, p.cleanup_worktree)
    p.granskningsspar.posta_spar = lambda *a, **k: anrop.append((a, k))
    p.run_cmd = lambda *a, **k: handelser.append("run_cmd")
    p.send_pushover = lambda *a, **k: handelser.append("pushover")
    p.cleanup_worktree = lambda *a, **k: handelser.append("cleanup")
    try:
        try:
            p.eskalera("5", "9", "/x", "feature/issue-5", "CI blev rött.")
        except SystemExit as e:
            assert e.code == 1
        else:
            raise AssertionError("eskalera ska avsluta")
    finally:
        p.granskningsspar.posta_spar, p.run_cmd, p.send_pushover, p.cleanup_worktree = orig
    assert anrop[0][0][:2] == ("9", "eskalerad")
    assert "Tony" in anrop[0][0][3]
    assert handelser == ["run_cmd", "pushover", "cleanup"]


def test_eskalera_overlamnar_aven_om_sparet_inte_gar_att_posta():
    orig = (p.granskningsspar.posta_spar, p.run_cmd, p.send_pushover, p.cleanup_worktree)
    def kasta(*a, **k):
        raise RuntimeError("nätet nere")
    handelser = []
    p.granskningsspar.posta_spar = kasta
    p.run_cmd = lambda *a, **k: None
    p.send_pushover = lambda *a, **k: handelser.append("pushover")
    p.cleanup_worktree = lambda *a, **k: None
    try:
        try:
            p.eskalera("5", "9", "/x", "feature/issue-5", "skäl")
        except SystemExit:
            pass
    finally:
        p.granskningsspar.posta_spar, p.run_cmd, p.send_pushover, p.cleanup_worktree = orig
    assert handelser == ["pushover"]


def test_atgardsvarvets_utlatande_postas_via_skriptet():
    import inspect
    kalla = inspect.getsource(p.run_findings_fix_loop)
    assert 'granskningsspar.posta_spar(pr_number, "godkänd" if approved else "omtag"' in kalla
    assert "verifiering av åtgärdsvarv" not in kalla


def test_arkitektsvaret_postar_eskalerat_spar_fore_svaret_och_talar_spar_fel():
    orig = (p.granskningsspar.posta_spar, p.run_cmd, p.run_opus_answer,
            p.kora_om_ci_efter_undantag, p.oppna_fragor)
    handelser = []

    def spar(*a, **k):
        handelser.append(("spar", a))
        raise RuntimeError("nätet nere")

    p.granskningsspar.posta_spar = spar
    p.run_cmd = lambda *a, **k: types.SimpleNamespace(
        stdout='{"labels": []}', returncode=0)
    p.oppna_fragor = lambda body: "en fråga"

    def opus(*a, **k):
        handelser.append(("opus", None))
        return "svar", False

    p.run_opus_answer = opus
    p.kora_om_ci_efter_undantag = lambda *a, **k: None
    try:
        res = p.arkitektsvar_pa_oppen_fraga("issue", "9", "body", "/x", "Rubrik")
    finally:
        (p.granskningsspar.posta_spar, p.run_cmd, p.run_opus_answer,
         p.kora_om_ci_efter_undantag, p.oppna_fragor) = orig
    assert res == ("svar", False)
    assert [h[0] for h in handelser] == ["spar", "opus"]
    assert handelser[0][1][:2] == ("9", "eskalerad")
    assert "arkitekten" in handelser[0][1][3]


def test_lasarna_kanner_igen_bade_markoren_och_gamla_rubriken():
    ny = p.granskningsspar.bygg_kommentar("omtag", "abc", "Sonnet", "fynd")
    assert p.ar_granskningskommentar(ny)
    assert p.ar_granskningskommentar("### Sonnet Granskningsanalys\nfynd")
    assert not p.ar_granskningskommentar("### Mergespärren slog till")
    assert not p.ar_granskningskommentar(None)


# =====================================================================
# Issue 1273: kön håller frontendbygget färskt innan sviten körs
# =====================================================================

def _skriv_sokvag(rot, *delar, tid=None):
    """Skapar en fil under rot och ger den en bestämd mtime."""
    sokvag = os.path.join(rot, *delar)
    os.makedirs(os.path.dirname(sokvag), exist_ok=True)
    open(sokvag, "w").close()
    if tid is not None:
        os.utime(sokvag, (tid, tid))
    return sokvag


def test_bygget_ar_inaktuellt_nar_en_kalla_ar_nyare_an_manifestet():
    """Klart när #1: .vue-filen som redigerades efter bygget ska ge omslag."""
    with tempfile.TemporaryDirectory() as rot:
        manifest = _skriv_sokvag(rot, "public", "build", "manifest.json", tid=1000)
        kalla = _skriv_sokvag(rot, "resources", "js", "App.vue", tid=2000)
        assert p.bygget_ar_inaktuellt(rot) is True

        # Samma träd med ett manifest som är nyare än källan: färskt.
        os.utime(kalla, (500, 500))
        assert os.path.getmtime(manifest) == 1000
        assert p.bygget_ar_inaktuellt(rot) is False


def test_bygget_ar_inaktuellt_laser_aven_css():
    with tempfile.TemporaryDirectory() as rot:
        _skriv_sokvag(rot, "public", "build", "manifest.json", tid=1000)
        _skriv_sokvag(rot, "resources", "js", "App.vue", tid=500)
        _skriv_sokvag(rot, "resources", "css", "app.css", tid=2000)
        assert p.bygget_ar_inaktuellt(rot) is True


def test_saknat_manifest_raknas_som_inaktuellt():
    """Klart när #2: UtrullningsartefaktTest läser manifestet, så frånvaro är
    samma fel som ett gammalt bygge."""
    with tempfile.TemporaryDirectory() as rot:
        _skriv_sokvag(rot, "resources", "js", "App.vue", tid=1000)
        assert p.bygget_ar_inaktuellt(rot) is True


def test_byggkallorna_ar_synkade_med_testforutsattningar():
    """Samma kataloger och samma manifest som PHP-skriptet - annars säger kön
    "färskt" om precis den katalog som fäller sviten."""
    php = _kalla("testforutsattningar.php")
    assert "foreach (['resources/js', 'resources/css'] as $katalog)" in php
    assert "public/build/manifest.json" in php
    assert p.BYGGKALLOR == ("resources/js", "resources/css")


def test_bygget_ar_inaktuellt_utan_kallkataloger_ar_farskt():
    """En worktree utan resources/ har ingenting som kan vara nyare."""
    with tempfile.TemporaryDirectory() as rot:
        _skriv_sokvag(rot, "public", "build", "manifest.json", tid=1000)
        assert p.bygget_ar_inaktuellt(rot) is False


def _kor_local_tests_med_stubb(rot, byggkod=0):
    """Kör run_local_tests() mot en inspelande run_cmd-stubb.

    Returnerar ((passed, utskrift, steg), anrop) där anrop är argv-listorna i
    ordning. Stubben svarar som ett felfritt träd: git-kommandona ger tom
    stdout, så run_local_tests() når fram till sitt tidiga "inget nytt"-svar.
    """
    anrop = []
    ursprung = p.run_cmd

    class _Svar:
        def __init__(self, kod=0, ut="", fel=""):
            self.returncode, self.stdout, self.stderr = kod, ut, fel

    def stubb(args, **kw):
        anrop.append(list(args))
        if args[:3] == ["npm", "run", "build"]:
            return _Svar(byggkod, "", "vite: bygget föll" if byggkod else "")
        return _Svar()

    p.run_cmd = stubb
    try:
        return p.run_local_tests(cwd=rot), anrop
    finally:
        p.run_cmd = ursprung


def test_run_local_tests_bygger_fore_sviten_nar_bygget_ar_inaktuellt():
    """Klart när #3: bygget sker före composer test - och bara då."""
    with tempfile.TemporaryDirectory() as rot:
        (passed, _, _), anrop = _kor_local_tests_med_stubb(rot)  # manifest saknas
        kommandon = [a[:3] for a in anrop]
        assert passed is True
        assert ["npm", "run", "build"] in kommandon
        assert kommandon.index(["npm", "run", "build"]) < kommandon.index(["composer", "test"])

        # Färskt manifest: inget bygge.
        _skriv_sokvag(rot, "public", "build", "manifest.json", tid=1000)
        _skriv_sokvag(rot, "resources", "js", "App.vue", tid=500)
        (passed, _, _), anrop = _kor_local_tests_med_stubb(rot)
        assert passed is True
        assert ["npm", "run", "build"] not in [a[:3] for a in anrop]
        assert ["composer", "test"] in [a[:2] for a in anrop]


def test_misslyckat_bygge_ger_rott_byggled_och_hoppar_over_sviten():
    """Klart när #4: agenten ska få veta att bygget föll, inte att ett prov föll."""
    with tempfile.TemporaryDirectory() as rot:
        (passed, utskrift, steg), anrop = _kor_local_tests_med_stubb(rot, byggkod=1)
        assert passed is False
        assert steg == p.STEG_BYGGE
        assert "Frontendbygget (npm run build) misslyckades" in utskrift
        assert "vite: bygget föll" in utskrift
        assert ["composer", "test"] not in [a[:2] for a in anrop]


def test_byggaren_ar_deepseek_utan_etikett():
    assert p.valj_byggare(["Build", "risk:low"]) == "deepseek"


def test_byggaren_valjs_med_etikett_opus_fore_sonnet():
    assert p.valj_byggare(["model:sonnet"]) == "sonnet"
    assert p.valj_byggare(["model:sonnet", "model:opus"]) == "opus"


def test_atgardsvarven_eskalerar_ett_steg_uppat():
    assert p.atgardsvarv_for("deepseek") == [("DeepSeek", "deepseek")] * 3 + [("Sonnet", "sonnet")]
    assert p.atgardsvarv_for("sonnet") == [("Sonnet", "sonnet")] * 3 + [("Opus", "opus")]
    assert p.atgardsvarv_for("opus") == [("Opus", "opus")] * 3


def test_peak_hours_stoppar_bara_deepseek():
    assert p.vantar_pa_peak(["Build"], True)
    assert not p.vantar_pa_peak(["Build"], False)
    assert not p.vantar_pa_peak(["Build", "model:sonnet"], True)
    assert not p.vantar_pa_peak(["Build", "model:opus"], True)


# =====================================================================
# Åtgärdsvarvet i PR-kroppen (#902)
# =====================================================================

_KROPP_AV = "Closes #1\n\n## Sammanfattning\n\nx\n\n## Frågor och antaganden\n\nInga.\n\n## Processnotering\n\nInget."


def test_atgardsvarv_skapar_avsnittet_sist():
    ny = p.atgardsvarv_i_kropp(_KROPP_AV, 1, "DeepSeek", "1a2b3c4d5e", ["a.php"], ["a.php"])
    assert ny.index("## Åtgärdsvarv") > ny.index("## Processnotering")
    assert "- Varv 1 (DeepSeek, `1a2b3c4d`): `a.php`" in ny


def test_atgardsvarv_lagger_till_rad_i_befintligt_avsnitt():
    ett = p.atgardsvarv_i_kropp(_KROPP_AV, 1, "DeepSeek", "1a2b3c4d5e", ["a.php"], ["*"])
    tva = p.atgardsvarv_i_kropp(ett, 2, "Sonnet", "9f8e7d6c5b", ["b.vue"], ["*"])
    assert tva.count("## Åtgärdsvarv") == 1
    assert tva.index("Varv 1") < tva.index("Varv 2")


def test_atgardsvarv_markerar_fil_utanfor_rutan():
    ny = p.atgardsvarv_i_kropp(_KROPP_AV, 2, "DeepSeek", "1a2b3c4d5e",
                               ["app/a.php", "ui/b.vue"], ["app/**"])
    assert "`ui/b.vue` (utanför In scope)" in ny
    assert "`app/a.php` (utanför" not in ny


def test_atgardsvarv_ar_idempotent_per_sha():
    ett = p.atgardsvarv_i_kropp(_KROPP_AV, 1, "DeepSeek", "1a2b3c4d5e", ["a.php"], ["a.php"])
    assert p.atgardsvarv_i_kropp(ett, 1, "DeepSeek", "1a2b3c4d5e", ["a.php"], ["a.php"]) == ett


def test_processnoteringen_lases_oforandrad_efter_atgardsvarv():
    ny = p.atgardsvarv_i_kropp(_KROPP_AV, 1, "DeepSeek", "1a2b3c4d5e", ["a.php"], ["a.php"])
    assert pr_kroppen.innehall_under(ny, "Processnotering") == pr_kroppen.innehall_under(_KROPP_AV, "Processnotering")



# =====================================================================
# laga_retrofalt() - retro-fälten överlever en omskriven PR-kropp
# =====================================================================

def _grinden_slapper(kropp):
    return all(pr_kroppen.innehall_under(kropp, r) for r in pr_kroppen.RUBRIKER)


def test_laga_retrofalt_rör_inte_en_hel_kropp():
    assert p.laga_retrofalt(_KROPP_AV, "") == _KROPP_AV


def test_laga_retrofalt_aterstaller_processnoteringen_fran_fore():
    """PR #1425: åtgärdsvarvet skrev om kroppen och tappade fältet."""
    fore = _KROPP_AV.replace("Inget.", "Läslistan var för tunn.") + "\n\n## Åtgärdsvarv\n\n- Varv 1"
    efter = ("Closes #1\n\n## Sammanfattning\n\nny text\n\n## Frågor och antaganden\n\n"
             "- en fråga\n\n## Åtgärdsvarv\n\n- Varv 1\n- Varv 2")
    lagad = p.laga_retrofalt(efter, fore)
    assert _grinden_slapper(lagad)
    assert pr_kroppen.innehall_under(lagad, "Processnotering") == "Läslistan var för tunn."
    assert pr_kroppen.innehall_under(lagad, "Frågor och antaganden") == "- en fråga"
    assert lagad.index("## Processnotering") < lagad.index("## Åtgärdsvarv")
    assert "- Varv 2" in lagad


def test_laga_retrofalt_dopar_om_felstavad_rubrik():
    """PR #1372: `## Processnoteringen` föll i CI men inte i bygg_pr_kropp()."""
    kropp = _KROPP_AV.replace("## Processnotering", "## Processnoteringen")
    lagad = p.laga_retrofalt(kropp)
    assert _grinden_slapper(lagad)
    assert pr_kroppen.innehall_under(lagad, "Processnotering") == "Inget."
    assert p.SAKNAT_AVSNITT not in lagad


def test_laga_retrofalt_fyller_tom_rubrik():
    kropp = _KROPP_AV.replace("## Processnotering\n\nInget.", "## Processnotering\n")
    lagad = p.laga_retrofalt(kropp, _KROPP_AV)
    assert _grinden_slapper(lagad)
    assert lagad.count("## Processnotering") == 1


def test_laga_retrofalt_skriver_synlig_lucka_utan_fore():
    lagad = p.laga_retrofalt("Closes #1\n\n## Sammanfattning\n\nx")
    assert _grinden_slapper(lagad)
    assert pr_kroppen.innehall_under(lagad, "Processnotering") == p.SAKNAT_AVSNITT
    # Luckan i frågefältet stannar PR:en hos arkitekten, som förut.
    assert p.oppna_fragor(lagad)


def test_laga_retrofalt_behaller_agentens_egen_text():
    fore = _KROPP_AV
    efter = _KROPP_AV.replace("## Frågor och antaganden\n\nInga.", "## Frågor och antaganden\n\n- ny fråga")
    assert p.laga_retrofalt(efter, fore) == efter


def test_bygg_pr_kropp_slapps_alltid_av_grinden():
    for sammanfattning in ("", "## Sammanfattning\n\nx", "## Sammanfattning\n\nx\n\n## Processnoteringen\n\nDyrt."):
        assert _grinden_slapper(p.bygg_pr_kropp(1, sammanfattning)), sammanfattning


def test_worktree_base_ligger_utanfor_repot():
    assert os.path.commonpath([p.WORKTREE_BASE, p.REPO_ROOT]) != p.REPO_ROOT
    assert p.WORKTREE_BASE == os.path.join(os.path.dirname(p.REPO_ROOT), "mimers-worktrees")


def test_docstringen_namner_inte_gamla_worktreebasen():
    assert ".claude/worktrees" not in p.__doc__



# =====================================================================
# Dubbelbygge när issuet redan har en PR eller stängs under bygget
# (#1865: needs-human togs bort medan PR #1897 stod öppen; kön byggde om
# issuet, #1897 mergades under bygget och kön öppnade dubbletten #1901)
# =====================================================================

def _svar(returncode=0, stdout=""):
    return types.SimpleNamespace(returncode=returncode, stdout=stdout, stderr="")


def _med_run_cmd(falsk, kropp):
    original = p.run_cmd
    p.run_cmd = falsk
    try:
        return kropp()
    finally:
        p.run_cmd = original


def test_oppen_pr_for_gren_ger_numret():
    svar = _med_run_cmd(lambda *a, **kw: _svar(stdout='[{"number": 1897}]'),
                        lambda: p.oppen_pr_for_gren("feature/issue-1865"))
    assert svar == "1897"


def test_oppen_pr_for_gren_ingen_eller_fel_ger_none():
    assert _med_run_cmd(lambda *a, **kw: _svar(stdout="[]"),
                        lambda: p.oppen_pr_for_gren("feature/issue-1")) is None
    assert _med_run_cmd(lambda *a, **kw: _svar(returncode=1),
                        lambda: p.oppen_pr_for_gren("feature/issue-1")) is None


def test_issue_ar_oppen():
    assert _med_run_cmd(lambda *a, **kw: _svar(stdout="CLOSED\n"),
                        lambda: p.issue_ar_oppen("1865")) is False
    assert _med_run_cmd(lambda *a, **kw: _svar(stdout="OPEN\n"),
                        lambda: p.issue_ar_oppen("1865")) is True
    # Oläsbart: gör som förut hellre än att kasta ett färdigt bygge.
    assert _med_run_cmd(lambda *a, **kw: _svar(returncode=1),
                        lambda: p.issue_ar_oppen("1865")) is True


def test_befintlig_pr_kollas_oavsett_in_progress():
    """Kontrollen får inte ligga inne i `if "in-progress" in labels:` - när
    needs-human tas bort bär issuet ingen av etiketterna."""
    kalla = open(p.__file__, encoding="utf-8").read()
    flode = kalla[kalla.index("def process_next_issue("):]
    assert flode.index("oppen_pr_for_gren(branch_name)") < flode.index('if "in-progress" in labels:')


def test_status_kollas_fore_push():
    kalla = open(p.__file__, encoding="utf-8").read()
    flode = kalla[kalla.index("def _process_in_worktree("):]
    push = 'git_natverk(["git", "push", "origin", branch_name, "--force"]'
    assert flode.index("issue_ar_oppen(issue_num)") < flode.index(push)


def test_in_progress_tas_bort_efter_merge():
    anrop = []

    def fangad(args, **kw):
        anrop.append(args)
        if args[:3] == ["gh", "pr", "view"]:
            return _svar(stdout="Closes #1865\n\n## Sammanfattning")
        return _svar()

    _med_run_cmd(fangad, lambda: p.ta_bort_in_progress_efter_merge("1897"))
    assert ["gh", "issue", "edit", "1865", "--remove-label", "in-progress"] in anrop


def test_merge_tar_bort_in_progress():
    kalla = open(p.__file__, encoding="utf-8").read()
    funk = kalla[kalla.index("def merga_om_tillatet("):kalla.index("def misslyckade_ci_steg(")]
    assert "ta_bort_in_progress_efter_merge(pr_number)" in funk


if __name__ == "__main__":
    testfunktioner = [
        (namn, func) for namn, func in sorted(globals().items())
        if namn.startswith("test_") and callable(func)
    ]

    lyckade = 0
    misslyckade = []
    for namn, func in testfunktioner:
        try:
            func()
        except AssertionError as e:
            misslyckade.append((namn, str(e)))
            print(f"✗ {namn}: {e}")
        except Exception as e:
            misslyckade.append((namn, f"{type(e).__name__}: {e}"))
            print(f"✗ {namn} (oväntat fel): {e}")
        else:
            lyckade += 1
            print(f"✓ {namn}")

    print(f"\n{lyckade}/{len(testfunktioner)} tester gröna.")
    if misslyckade:
        print(f"{len(misslyckade)} misslyckade:")
        for namn, fel in misslyckade:
            print(f"  - {namn}: {fel}")
        sys.exit(1)



# --- PR-kroppen läses ur .pr-kropp.md, inte ur stdout (issue 1797) ---

def test_summary_instruction_ber_om_kroppsfilen():
    kalla = open(p.__file__, encoding="utf-8").read()
    start = kalla.index("summary_instruction = (")
    block = kalla[start:kalla.index("agent_summary = \"\"", start)]
    assert "PR_KROPP_FIL" in block
    assert p.PR_KROPP_FIL == ".pr-kropp.md"


def test_kroppsfilen_gar_fore_stdout_och_tas_bort(tmp_path, capsys):
    fil = tmp_path / p.PR_KROPP_FIL
    fil.write_text("## Sammanfattning\n\nRent.\n", encoding="utf-8")
    text = p.las_pr_kropp_fil(str(tmp_path), "## Sammanfattning\n\nRent.\n\nBevakningen gick ut.")
    assert not fil.exists()
    kropp = p.bygg_pr_kropp(7, text)
    assert kropp.startswith("Closes #7\n\n## Sammanfattning\n\nRent.")
    assert "Bevakningen" not in kropp


def test_saknad_kroppsfil_faller_tillbaka_pa_stdout_och_loggar(tmp_path, capsys):
    text = p.las_pr_kropp_fil(str(tmp_path), "## Sammanfattning\n\nFrån stdout.")
    assert text == "## Sammanfattning\n\nFrån stdout."
    assert "saknades" in capsys.readouterr().out


def test_kroppsfil_utan_retrofalt_lagas():
    kropp = p.bygg_pr_kropp(7, "## Sammanfattning\n\nBara det.")
    assert kropp.startswith("Closes #7")
    assert "Frågor och antaganden" in kropp and "Processnotering" in kropp

