"""CI läst per commit, aldrig per PR: strax efter en push har den nya commiten
inga check-runs än, och PR-vyn visar då den förra commitens avbrutna (PR #1413)."""
import time

from . import gh
from .konfig import CI_POLL, CI_REGISTRERING_TIMEOUT, CI_TIMEOUT
from .proc import kapa

GRONA = ("success", "skipped", "neutral")


def lage(sha):
    """"gron", "rod", "pagar", "saknas" eller "olasbar" för exakt `sha`."""
    checkar = gh.check_runs(sha)
    if checkar is None:
        return "olasbar"
    if not checkar:
        return "saknas"
    if any(c.get("status") != "completed" for c in checkar):
        return "pagar"
    return "gron" if all(c.get("conclusion") in GRONA for c in checkar) else "rod"


def pagaende(sha):
    """Sorterade namn på kontrollerna på `sha` som inte är klara. [] om CI inte gick att läsa."""
    checkar = gh.check_runs(sha)
    if checkar is None:
        return []
    return sorted(c.get("name") or "?" for c in checkar if c.get("status") != "completed")


def vanta(sha):
    """Väntar tills CI på `sha` är grön eller röd. "saknas"/"olasbar" väntas
    in i CI_REGISTRERING_TIMEOUT, "pagar" i CI_TIMEOUT."""
    start = time.monotonic()
    while True:
        l = lage(sha)
        if l in ("gron", "rod"):
            return l
        if time.monotonic() - start >= (CI_TIMEOUT if l == "pagar" else CI_REGISTRERING_TIMEOUT):
            return l
        time.sleep(CI_POLL)


def fel(sha):
    """Allt om rött CI på `sha` i ett svep: {"steg": set av stegnamn,
    "rader": ::error-rader, "loggar": [(jobb, logg)]}. Felar mot tomt."""
    ut = {"steg": set(), "rader": [], "loggar": []}
    for c in gh.check_runs(sha) or []:
        if c.get("conclusion") in GRONA:
            continue
        fallna = [s["name"] for s in gh.jobb_steg(c["id"]) if s.get("conclusion") == "failure"]
        ut["steg"].update(fallna or [f"{c['name']} (inget enskilt steg)"])
        ut["rader"] += [a.get("message") or "" for a in gh.annoteringar(c["id"])
                        if a.get("annotation_level") == "failure"]
        ut["loggar"].append((c["name"], gh.jobblogg(c["id"])))
    return ut


def fynd(f, grans=6000):
    """Fyndtexten implementeraren får för rött CI. Ren funktion."""
    delar = ["Fynden kommer från CI. CI kör `artisan test --parallel` medan den lokala sviten "
             "körs seriellt: ett prov som är grönt lokalt och rött i CI delar troligen tillstånd "
             "mellan processer (databas, filer, klocka, statiska variabler)."]
    if f["steg"]:
        delar.append("Fallerade steg:\n" + "\n".join(f"- {s}" for s in sorted(f["steg"])))
    rader = [r.strip() for r in f["rader"] if r.strip()]
    if rader:
        delar.append("Felrader:\n" + "\n".join(f"- {kapa(r, 300)}" for r in rader[:30]))
    loggar = [(n, t) for n, t in f["loggar"] if t.strip()]
    if not (f["steg"] or rader or loggar):
        delar.append("Inget gick att läsa ur CI. Kör sviten själv och leta efter vad som skiljer miljöerna åt.")
    if loggar:
        per = max(400, (grans - sum(map(len, delar))) // len(loggar))
        delar += [f"Logg ur {n}:\n```\n{kapa(t.strip(), per)}\n```" for n, t in loggar]
    return "\n\n".join(delar)
