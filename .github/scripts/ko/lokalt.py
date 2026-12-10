"""Den lokala grinden: samma kontroller som CI, körda före varje push så att
agenten får felen i nästa prompt i stället för i CI."""
import json
import os
import shutil
import tempfile
import time

from . import git
from .konfig import BAS_ROD_FIL, COMPOSER, BAS_ROD_PAUS, BYGGKALLOR, WORKTREE_BASE
from .proc import kor, utskrift

LED_ANALYS, LED_BYGGE, LED_TESTER, LED_ROTT = "phpstan", "bygge", "tester", "rott-pa-basen"


def bygget_ar_inaktuellt(rot):
    """Speglar testforutsattningar.php: saknat manifest eller en källfil under
    resources/js eller resources/css som är nyare än det."""
    manifest = os.path.join(rot, "public", "build", "manifest.json")
    if not os.path.isfile(manifest):
        return True
    tid = os.path.getmtime(manifest)
    for katalog in BYGGKALLOR:
        for r, _, filer in os.walk(os.path.join(rot, katalog), followlinks=True):
            for f in filer:
                try:
                    if os.path.getmtime(os.path.join(r, f)) > tid:
                        return True
                except OSError:
                    continue
    return False


def grind(cwd):
    """Pint (rättar), PHPStan, frontendbygget om det är inaktuellt, sviten och
    rott-pa-basen.sh. Returnerar (gron, led, utskrift)."""
    kor([*COMPOSER, "fix"], cwd=cwd, check=False)
    res = kor([*COMPOSER, "analyse"], cwd=cwd, check=False)
    if res.returncode:
        return False, LED_ANALYS, utskrift(res)
    if bygget_ar_inaktuellt(cwd):
        res = kor(["npm", "run", "build"], cwd=cwd, check=False)
        if res.returncode:
            return False, LED_BYGGE, utskrift(res)
    res = kor([*COMPOSER, "test"], cwd=cwd, check=False)
    if res.returncode:
        return False, LED_TESTER, utskrift(res)
    return _rott_pa_basen(cwd)


def _rott_pa_basen(cwd):
    """rott-pa-basen.sh läser HEAD, så ocommittat arbete committas tillfälligt
    och backas mjukt efteråt, vad som än händer."""
    natverk_ok = git.natverk(["fetch", "origin", "main"], cwd, check=False).returncode == 0
    if not natverk_ok:
        print("  ⚠ fetch av main misslyckades - rott-pa-basen körs mot senast hämtade main")
    tillfallig = bool(git.commit(cwd, "Tillfällig commit för rott-pa-basen"))
    try:
        bas = git.bas(cwd)
        if git.head(cwd) == bas:
            return True, "", ""
        res = kor(["bash", ".github/scripts/rott-pa-basen.sh"], cwd=cwd, check=False,
                  env={**os.environ, "BASE_SHA": bas})
    finally:
        if tillfallig:
            git.git(["reset", "--soft", "HEAD~1"], cwd)
    if res.returncode:
        return False, LED_ROTT, "Nya/ändrade tester är gröna redan på basen:\n" + utskrift(res)
    return True, "", ""


def sviten_rod_pa_basen(cwd):
    """Är sviten röd utan agentens ändringar? Ändringarna läggs undan med
    `git stash -u`, sviten körs, och de läggs tillbaka. Byttes beroenden ut
    går det inte att avgöra, och svaret blir nej (kön gör då som förut).
    Returnerar (rod, utskrift)."""
    andrat = git.git(["status", "--porcelain"], cwd).stdout
    if "composer.lock" in andrat or "package-lock.json" in andrat:
        return False, ""
    git.git(["stash", "push", "-u", "-q"], cwd)
    try:
        if bygget_ar_inaktuellt(cwd):
            kor(["npm", "run", "build"], cwd=cwd, check=False)
        res = kor([*COMPOSER, "test"], cwd=cwd, check=False)
    finally:
        git.git(["stash", "pop", "-q"], cwd)
    text = utskrift(res)
    if res.returncode == 0 or "Testmiljön är inte uppsatt" in text:
        return False, ""
    return True, text


# --- pausen när main är röd ----------------------------------------------

def bas_rod_paus_galler(tillstand, main_sha, nu):
    """Ren funktion: pausen gäller samma main-commit i högst BAS_ROD_PAUS s."""
    sha, tid = tillstand.get("sha"), tillstand.get("tid")
    if not sha or not main_sha or not isinstance(tid, (int, float)):
        return False
    return sha == main_sha and 0 <= nu - tid < BAS_ROD_PAUS


def las_bas_rod():
    try:
        with open(BAS_ROD_FIL, encoding="utf-8") as f:
            return json.load(f)
    except (OSError, ValueError):
        return {}


def spara_bas_rod(sha):
    """Sparar pausen. Returnerar True om det är en ny röd main-commit."""
    ny = las_bas_rod().get("sha") != sha
    os.makedirs(os.path.dirname(BAS_ROD_FIL), exist_ok=True)
    with open(BAS_ROD_FIL, "w", encoding="utf-8") as f:
        json.dump({"sha": sha, "tid": time.time()}, f)
    return ny


# --- städning -------------------------------------------------------------

def stada():
    """Rester efter dödade körningar: basträd från rott-pa-basen.sh och
    PHPStans cache i /tmp (tmpfs, alltså RAM, och växer per worktree)."""
    nu = time.time()
    try:
        for n in os.listdir(WORKTREE_BASE):
            p = os.path.join(WORKTREE_BASE, n)
            if n.startswith(("mimers-rott-", "mimers-bas-")) and nu - os.path.getmtime(p) > 3 * 3600:
                shutil.rmtree(p, ignore_errors=True)
    except OSError:
        pass
    shutil.rmtree(os.path.join(tempfile.gettempdir(), "phpstan"), ignore_errors=True)
