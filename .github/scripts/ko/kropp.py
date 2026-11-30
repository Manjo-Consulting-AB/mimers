"""PR-kroppen. Bara kön skriver den; agenten lämnar sin text i PR_KROPP_FIL."""
import os
import re

from .konfig import PR_KROPP_FIL, omfangsruta

import pr_kroppen  # samma test som CI-steget "PR-kroppen bär processnoteringen"

SAKNAS = "_Modellen skrev inte det här avsnittet._"
ATGARDSVARV = "## Åtgärdsvarv"
BYGGFORSOK = "## Byggförsök"
UPPGIFTEN = "## Uppgiften"
_FELRAD = re.compile(r"FAIL|ERROR|Error|error|failed|might not|undefined|Undefined|Expected|✗|Tests:")


def las_kroppsfil(cwd):
    """Agentens kroppstext ur PR_KROPP_FIL, som tas bort så att den inte
    committas. Tom sträng om filen saknas."""
    sokvag = os.path.join(cwd, PR_KROPP_FIL)
    if not os.path.isfile(sokvag):
        return ""
    try:
        with open(sokvag, encoding="utf-8") as f:
            return f.read().strip()
    except (OSError, UnicodeDecodeError):
        return ""
    finally:
        os.remove(sokvag)


def laga_retrofalt(kropp, fore=""):
    """Ser till att pr_kroppen.RUBRIKER finns med innehåll, med samma test som
    CI. En felstavad rubrik döps om, ett tomt eller saknat fält får texten från
    `fore` (kroppen innan) eller SAKNAS. Ren funktion."""
    for rubrik in pr_kroppen.RUBRIKER:
        if pr_kroppen.innehall_under(kropp, rubrik):
            continue
        if pr_kroppen.innehall_under(kropp, rubrik) is None:
            kropp = re.sub(rf"^##[ \t]+{re.escape(rubrik)}\S*[^\n]*$", f"## {rubrik}",
                           kropp, count=1, flags=re.M | re.I)
            if pr_kroppen.innehall_under(kropp, rubrik):
                continue
        text = pr_kroppen.innehall_under(fore or "", rubrik) or SAKNAS
        tom = re.search(rf"^##[ \t]+{re.escape(rubrik)}[ \t]*$", kropp, flags=re.M)
        if tom:
            kropp = kropp[:tom.end()] + f"\n\n{text}\n" + kropp[tom.end():]
            continue
        avsnitt = f"## {rubrik}\n\n{text}\n\n"
        atg = re.search(rf"^{re.escape(ATGARDSVARV)}[ \t]*$", kropp, flags=re.M)
        kropp = (kropp[:atg.start()] + avsnitt + kropp[atg.start():] if atg
                 else kropp.rstrip("\n") + "\n\n" + avsnitt.rstrip("\n") + "\n")
    return kropp


def uppgiften(issue_kropp):
    """`## Uppgiften`: issuens Mål och Klart när, kopierade ur issuen så att
    PR:en går att förstå på egen hand. Rubriker i texten avväpnas så att de inte
    bryter PR-kroppens avsnitt. Tom sträng när issuen saknar båda. Ren funktion."""
    def ren(text):
        text = re.sub(r"^(\s*)#", r"\1\\#", text.strip(), flags=re.M)
        return re.sub(r"^(\s*)- \[[ xX]\] ", r"\1- ", text, flags=re.M)

    mal = omfangsruta.avsnitt(issue_kropp or "", "Mål").strip()
    klart = omfangsruta.avsnitt(issue_kropp or "", "Klart när").strip()
    if not (mal or klart):
        return ""
    delar = [UPPGIFTEN, "_Ur issuen, inte skrivet av agenten._"]
    if mal:
        delar += ["**Mål**", ren(mal)]
    if klart:
        delar += ["**Klart när**", ren(klart)]
    return "\n\n".join(delar)


def _avsnitt(kropp, rubrik):
    """Hela avsnittet med rubrik, fram till nästa `## `, eller tom sträng."""
    m = re.search(rf"^{re.escape(rubrik)}[ \t]*$", kropp, flags=re.M)
    if not m:
        return ""
    nasta = re.search(r"^##[ \t]+", kropp[m.end():], flags=re.M)
    return kropp[m.start():m.end() + (nasta.start() if nasta else len(kropp))].strip()


def ny(issue_nummer, text, issue_kropp=""):
    """Kroppen för en ny PR: Closes-raden, uppgiften ur issuen, agentens text
    och lagade retro-fält."""
    text = (text or "").strip()
    if not re.search(r"^##[ \t]+Sammanfattning[ \t]*$", text, flags=re.M | re.I):
        text = f"## Sammanfattning\n\n{SAKNAS}\n\n{text}".strip()
    upp = uppgiften(issue_kropp)
    return laga_retrofalt(f"Closes #{issue_nummer}\n\n" + (f"{upp}\n\n" if upp else "") + text)


def forsta_felrad(utskrift):
    """Den första rad i en felutskrift som ser ut som själva felet. Ren funktion."""
    rader = [r.strip(" |-") for r in (utskrift or "").splitlines() if r.strip(" |-")]
    traff = next((r for r in rader if _FELRAD.search(r)), rader[-1] if rader else "")
    return traff[:200]


def med_byggforsok(kropp, forsok):
    """Lägger `## Byggförsök` sist: en rad per fallerat försök, (nr, modell,
    led, felrad). Tom lista ger kroppen oförändrad. Ren funktion."""
    if not forsok:
        return kropp
    rader = "\n".join(f"- Försök {i} ({modell}) föll i {led}: `{felrad.replace('`', chr(39))}`"
                      for i, modell, led, felrad in forsok)
    return kropp.rstrip("\n") + f"\n\n{BYGGFORSOK}\n\n{rader}\n"


def ersatt(gammal, issue_nummer, text):
    """Agenten skrev en ny kroppstext i ett åtgärdsvarv: byt allt utom
    Closes-raden och köns egna avsnitt (Uppgiften, Byggförsök, Åtgärdsvarv), och behåll
    retro-fälten om den nya texten tappade dem."""
    kons = [m.start() for rubrik in (BYGGFORSOK, ATGARDSVARV)
            for m in [re.search(rf"^{re.escape(rubrik)}[ \t]*$", gammal, flags=re.M)] if m]
    svans = gammal[min(kons):] if kons else ""
    upp = _avsnitt(gammal, UPPGIFTEN)
    kropp = laga_retrofalt(f"Closes #{issue_nummer}\n\n" + (f"{upp}\n\n" if upp else "") + text.strip(),
                           fore=gammal)
    return kropp.rstrip("\n") + ("\n\n" + svans if svans else "\n")


def med_atgardsvarv(kropp, varv, modell, sha, filer, issue_kropp):
    """Lägger en rad om varvet sist i `## Åtgärdsvarv`: vilka filer det ändrade,
    och vilka av dem som ligger utanför In scope. Ren funktion."""
    innanfor = omfangsruta.globbar(omfangsruta.avsnitt(issue_kropp, "In scope"))
    poster = [f"`{f}`" + ("" if any(omfangsruta.matchar(f, g) for g in innanfor) else " (utanför In scope)")
              for f in filer]
    rad = f"- Varv {varv} ({modell}, `{sha[:8]}`): " + ", ".join(poster)
    if not re.search(rf"^{re.escape(ATGARDSVARV)}[ \t]*$", kropp, flags=re.M):
        return kropp.rstrip("\n") + f"\n\n{ATGARDSVARV}\n\n{rad}\n"
    return kropp.rstrip("\n") + f"\n{rad}\n"
