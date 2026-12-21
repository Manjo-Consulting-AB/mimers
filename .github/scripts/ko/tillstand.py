"""Köns tillstånd för en PR, i en enda kommentar som skrivs om på plats.

Allt kön behöver komma ihåg mellan körningar står här: vilken commit som
granskades och med vilket utfall, vilka fynd som väntar på åtgärd, hur mycket
av budgeten som är kvar och om arkitekten redan frågats. En krasch kostar
därför bara det pågående steget; nästa körning läser kommentaren och fortsätter.
"""
import json
import re

from . import gh
from .konfig import modellkedja

MARKOR = "<!-- mimers-ko: tillstand "
_JSON = re.compile(re.escape(MARKOR) + r"(\{.*?\}) -->", re.S)
MAX_FYND = 20000


def nytt(byggare):
    return {"byggare": byggare, "varv": 0, "varv_tak": len(modellkedja(byggare)),
            "granskad_sha": "", "utfall": "", "fynd": "", "fynd_kalla": "", "arkitekt_fragad": False,
            "fragor_till_arkitekt": "", "omkord_sha": "", "omfang_fragad_sha": "",
            "forra_granskning_sha": "", "forra_fynd": "", "uppfoljningar": [],
            "ci_pagar_sha": "", "ci_pagar_sedan": 0, "ci_vantan_notad_sha": ""}


def tolka(kommentarer):
    """(kommentar-id, tillstånd) ur trådens tillståndskommentar, eller (None, None)."""
    for k in kommentarer:
        m = _JSON.search(k.get("body") or "")
        if m:
            try:
                return k["id"], {**nytt("deepseek"), **json.loads(m.group(1))}
            except ValueError:
                continue
    return None, None


def las(pr_nummer):
    return tolka(gh.kommentarer(pr_nummer))


def text(t):
    """Kommentarens kropp: markören med JSON först, sedan en läsbar rad."""
    t = {**t, "fynd": (t.get("fynd") or "")[-MAX_FYND:],
         "forra_fynd": (t.get("forra_fynd") or "")[-MAX_FYND:]}
    rad = (f"Granskad: `{(t['granskad_sha'] or '-')[:8]}` ({t['utfall'] or 'inte än'}) · "
           f"åtgärdsvarv {t['varv']}/{t['varv_tak']} · "
           f"arkitekten {'frågad' if t['arkitekt_fragad'] else 'inte frågad'}"
           + (" · fynd väntar på åtgärd" if t["fynd"] else ""))
    # `>` bara inuti JSON-strängar, så > är giltig JSON och ingen `-->`
    # i fynden kan avsluta HTML-kommentaren.
    data = json.dumps(t, ensure_ascii=False).replace(">", "\\u003e")
    return f"{MARKOR}{data} -->\n### Köns tillstånd\n{rad}"


def spara(pr_nummer, kommentar_id, t):
    """Skriver tillståndet och returnerar kommentarens id."""
    if kommentar_id:
        gh.andra_kommentar(kommentar_id, text(t))
        return kommentar_id
    return gh.kommentera(pr_nummer, text(t))["id"]
