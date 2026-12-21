"""Konstanter för kön. Inget här gör något, allt här styr något."""
import os
import shutil
import sys

SKRIPT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, SKRIPT)

import omfangsruta  # noqa: E402

REPO_ROOT = os.path.dirname(os.path.dirname(SKRIPT))


def _huvudcheckout(rot):
    """Huvudcheckouten även när kön körs ur en worktree, där .git är en fil
    som pekar på <huvud>/.git/worktrees/<namn>."""
    dotgit = os.path.join(rot, ".git")
    if os.path.isfile(dotgit):
        with open(dotgit, encoding="utf-8") as f:
            gitdir = f.read().split("gitdir:", 1)[-1].strip()
        return os.path.dirname(os.path.dirname(os.path.dirname(gitdir)))
    return rot


HUVUD = _huvudcheckout(REPO_ROOT)
# Syskon till repot: Claude Code läser CLAUDE.md i varje katalog ovanför cwd.
WORKTREE_BASE = os.path.join(os.path.dirname(HUVUD), "mimers-worktrees")
# Samma lås som synka-huvudtradet tar, så synken aldrig drar main under en körning.
LAS = os.path.join(HUVUD, ".claude", "process-next-issue.lock")
BAS_ROD_FIL = os.path.join(HUVUD, ".claude", "bas-rod.json")
KRASCH_FIL = os.path.join(HUVUD, ".claude", "ko-krascher.json")
GH_REPO = "Manjo-Consulting-AB/mimers"
# Kön kör composer med samma PHP som CI och produktionen, oberoende av vad
# `php` på VPS:en råkar peka på (update-alternatives byter den tyst).
COMPOSER = ["php8.5", shutil.which("composer") or "/usr/local/bin/composer"]

# Etiketter. Bara Tonys avtryckare och två statusmärken; köns eget tillstånd
# ligger i tillståndskommentaren på PR:en (tillstand.py).
BUILD = "Build"
NEEDS_HUMAN = "needs-human"
IN_PROGRESS = "in-progress"
GODKAND = "review:approved"  # sätts av kön som synligt märke, aldrig av en modell
FRAGA_ARKITEKT = "fraga:arkitekt"
ATGARDA_ARKITEKTSVAR = "atgarda:arkitektsvar"

# Markörer. Varje kommentar kön postar bär KO_MARKOR; det är så en människas
# kommentar skiljs från köns. Arkitektsvarets och undantagets form läses av
# omfangsruta.py i CI och importeras därifrån.
KO_MARKOR = "<!-- mimers-"
ARKITEKTSVAR_MARKOR = omfangsruta.ARKITEKTSVAR_MARKOR
UNDANTAGSMARKOR = omfangsruta.UNDANTAGSMARKOR
CI_STEG_OMFANG = "Diffen ligger innanför omfångsrutan"
CI_STEG_TESTER = "Tester"

# Byggare och budget. Både bygget och åtgärdsvarven (CI-fel och granskningsfynd
# delar budgeten) får tre omgångar med byggaren och sedan en per modell uppåt i
# kedjan: DeepSeek ×3, Sonnet, Opus. Arkitekten frågas automatiskt högst en gång.
ESKALERING = {"deepseek": "sonnet", "sonnet": "opus", "opus": None}
NAMN = {"deepseek": "DeepSeek", "sonnet": "Sonnet", "opus": "Opus"}
BYGGFORSOK = 3


def modellkedja(byggare):
    """Modellen för varje omgång i en full budget. Ren funktion."""
    kedja, nasta = [byggare] * BYGGFORSOK, ESKALERING[byggare]
    while nasta:
        kedja.append(nasta)
        nasta = ESKALERING[nasta]
    return kedja

ATGARDA_ARKITEKTSVAR_VARV = 4  # nya varv när Tony sätter atgarda:arkitektsvar

# Tider (sekunder).
AGENT_TIMEOUT = 90 * 60
GIT_TIMEOUT = 300
CI_TIMEOUT = 30 * 60
# Så länge kön väntar in pågående CI på samma head. Sex timmar är den längsta
# tid ett jobb i GitHub Actions får köra.
CI_PAGAR_TAK = 6 * 3600
CI_REGISTRERING_TIMEOUT = 10 * 60
CI_POLL = 15
BAS_ROD_PAUS = 60 * 60
LOSA_OBJEKT_TAK = 1200
MAX_KRASCHER = 2
MIN_USAGE_KVAR = 0.15

# Agenterna ändrar filer. Git och GitHub sköter kön.
SPARRADE_VERKTYG = [
    "Bash(git commit:*)", "Bash(git push:*)", "Bash(git reset:*)",
    "Bash(git checkout:*)", "Bash(git switch:*)", "Bash(git rebase:*)",
    "Bash(git merge:*)", "Bash(git stash:*)", "Bash(git branch:*)",
    "Bash(gh:*)",
]

PR_KROPP_FIL = ".pr-kropp.md"
BYGGKALLOR = ("resources/js", "resources/css")
