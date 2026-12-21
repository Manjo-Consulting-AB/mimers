#!/usr/bin/env python3
"""PreToolUse-hook: kod kräver en issue.

Registreras i .claude/settings.json under PreToolUse med matchern
Edit|Write|NotebookEdit. Läser tool_input.file_path ur stdin. Ligger filen under
en kodkatalog och är den aktuella grenen inte en implementationsgren
(IMPLEMENTATIONSGREN, samma mönster som omfangsruta.py) avslutar hooken med 2
och skriver skälet på stderr, vilket Claude Code ger sessionen. Undantag:
resources/changelog/ (ICKE_KOD) är innehåll, inte kod, och släpps igenom på varje gren.

Hooken täcker inte skrivningar via Bash - det är känt. Spärren som inte går runt
är omfangsruta.py i CI. Hooken blockerar aldrig på ett eget fel: saknas git, eller
felar det, eller är indatat oläsligt, avslutar den med 0.
"""

import json
import os
import re
import subprocess
import sys

IMPLEMENTATIONSGREN = re.compile(r"^(?:feature/)?issue-\d+")
KODKATALOGER = (
    "app/", "bootstrap/", "config/", "database/", "lang/",
    "public/", "resources/", "routes/", "tests/",
)
# Ska vara samma tuppel som ICKE_KOD i .github/scripts/omfangsruta.py. Ändrings-
# loggens poster är innehåll som skrivs i releaseritualen och har ingen issue.
ICKE_KOD = ("resources/changelog/",)


def git(*args):
    """Kör ett skrivskyddat git-kommando; None vid fel eller om git saknas."""
    try:
        res = subprocess.run(
            ["git", *args], capture_output=True, text=True, timeout=10
        )
    except (OSError, subprocess.SubprocessError):
        return None
    if res.returncode != 0:
        return None
    return res.stdout.strip()


def relativ(fil, rot):
    """Filens sökväg relativt repots rot, eller None om den ligger utanför."""
    absolut = os.path.realpath(fil if os.path.isabs(fil) else os.path.join(rot, fil))
    rel = os.path.relpath(absolut, os.path.realpath(rot)).replace(os.sep, "/")
    if rel == ".." or rel.startswith("../"):
        return None
    return rel


def beslut(fil):
    """Meddelande att blockera med, eller None."""
    rot = git("rev-parse", "--show-toplevel")
    if not rot:
        return None
    rel = relativ(fil, rot)
    if rel is None or not rel.startswith(KODKATALOGER) or rel.startswith(ICKE_KOD):
        return None
    gren = git("symbolic-ref", "--short", "-q", "HEAD") or ""
    if IMPLEMENTATIONSGREN.match(gren):
        return None
    return (
        f"Kod kräver en issue: {rel} ligger under en kodkatalog och grenen "
        f"`{gren or 'lös HEAD'}` är ingen implementationsgren (issue-NN). "
        "Implementera inte - skriv issuen i stället, och låt kön bygga den."
    )


def main():
    try:
        data = json.load(sys.stdin)
        fil = (data.get("tool_input") or {}).get("file_path")
        if not isinstance(fil, str) or not fil:
            return 0
        text = beslut(fil)
    except Exception:
        return 0
    if text:
        print(text, file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())
