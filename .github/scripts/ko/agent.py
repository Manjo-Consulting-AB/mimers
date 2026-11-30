"""Modellanropen.

Två regler bär hela modulen:

1. Agenterna ändrar filer, inget annat. Git och `gh` är spärrade med
   --disallowedTools (gäller även i bypassPermissions, provat 2026-11-29).
   Committar en agent ändå på något annat sätt backas HEAD mjukt, så att
   ändringarna ligger ocommittade och kön ser dem som vanligt.
2. Granskare och arkitekt svarar med --json-schema. Utfallet läses ur
   `structured_output`, inte ur etiketter modellen sätter eller ur hur lång
   texten blev.
"""
import json
import os
import re
import time
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo

from . import git
from .konfig import AGENT_TIMEOUT, MIN_USAGE_KVAR, SPARRADE_VERKTYG
from .proc import kor, notis, utskrift

OVERBELASTAD = re.compile(r"API Error: 5\d\d|\b529\b|overloaded", re.I)
OVERBELASTAD_PAUSER = (60, 300, 900)
SESSIONSGRANS = re.compile(
    r"hit your (?:session|usage) limit.*?resets\s+(?:at\s+)?(?P<timme>\d{1,2})(?::(?P<minut>\d{2}))?"
    r"\s*(?P<ampm>[ap]m)?(?:\s*\((?P<zon>[^)]+)\))?", re.I | re.S)
MAX_SESSIONSVANTAN = 5 * 3600 + 15 * 60


def is_peak(nu=None):
    """DeepSeeks peak hours: vardagar 01-04 och 06-10 UTC."""
    nu = nu or datetime.now(timezone.utc)
    return nu.weekday() < 5 and (1 <= nu.hour < 4 or 6 <= nu.hour < 10)


def sessionsgransens_vantan(text, nu):
    """Sekunder till att sessionsgränsen släpper, eller None om `text` inte är
    det felet. Oläsbar tid ger en halvtimme."""
    m = SESSIONSGRANS.search(text or "")
    if not m:
        return 1800 if re.search(r"hit your (?:session|usage) limit", text or "", re.I) else None
    timme, minut = int(m["timme"]), int(m["minut"] or 0)
    ampm = (m["ampm"] or "").lower()
    if ampm == "pm" and timme != 12:
        timme += 12
    elif ampm == "am" and timme == 12:
        timme = 0
    try:
        namn = (m["zon"] or "UTC").strip()
        zon = timezone.utc if namn.upper() == "UTC" else ZoneInfo(namn)
    except Exception:
        return 1800
    if timme > 23 or minut > 59:
        return 1800
    lokalt = nu.astimezone(zon)
    start = lokalt.replace(hour=timme, minute=minut, second=0, microsecond=0)
    if start <= lokalt:
        start += timedelta(days=1)
    return int((start - lokalt).total_seconds()) + 120


def _kommando(modell, format_args):
    if modell == "deepseek":
        # Wrappern sätter proxyns adress och kör `claude --model haiku`.
        bas = [os.path.expanduser("~/.local/bin/claude-subagent"), "-p",
               "--permission-mode", "bypassPermissions"]
    else:
        # Prefixet matchar allow-raderna i ~/.claude/settings.json - ändra bara svansen.
        bas = ["claude", "-p", "--model", modell, "--permission-mode", "bypassPermissions",
               "--setting-sources", "user,project"]
    return bas + format_args + ["--disallowedTools", *SPARRADE_VERKTYG]


def _anropa(modell, prompt, cwd, format_args):
    """Kör modellen och väntar ut fel som säger att de går över: sessionsgränsen,
    529/5xx, och (DeepSeek) en proxy som earlyoom dödat - wrappern reser den."""
    cmd = _kommando(modell, format_args)
    vantat, overbelastad, deepseek_omtag = 0, 0, 0
    while True:
        res = kor(cmd, cwd=cwd, check=False, input=prompt, timeout=AGENT_TIMEOUT)
        if res.returncode == 0:
            return res.stdout
        text = utskrift(res)
        paus = sessionsgransens_vantan(text, datetime.now(timezone.utc))
        if paus is not None and vantat + paus <= MAX_SESSIONSVANTAN:
            notis(f"⏸️ {modell}: sessionsgränsen, väntar {paus // 60} min.")
            time.sleep(paus)
            vantat += paus
        elif OVERBELASTAD.search(text) and overbelastad < len(OVERBELASTAD_PAUSER):
            time.sleep(OVERBELASTAD_PAUSER[overbelastad])
            overbelastad += 1
        elif modell == "deepseek" and deepseek_omtag == 0:
            deepseek_omtag = 1
            print("  ↻ claude-subagent föll - omtag (kolla journalctl | grep earlyoom om det upprepas)")
        else:
            raise RuntimeError(f"{modell} föll (kod {res.returncode}):\n{text.strip()[-3000:]}")


def bygg(modell, prompt, cwd):
    """Låter en agent ändra filer i `cwd`. Returnerar dess sista text."""
    print(f"--> {modell} arbetar...")
    fore = git.head(cwd)
    svar = _anropa(modell, prompt, cwd, ["--output-format", "text"])
    if git.head(cwd) != fore:
        print("  ⚠ agenten committade trots spärren - ändringarna läggs tillbaka ocommittade")
        git.git(["reset", "--soft", fore], cwd)
    return svar


def fraga(modell, prompt, cwd, schema):
    """Ett strukturerat svar enligt `schema` (en dict), eller RuntimeError."""
    print(f"--> {modell} svarar strukturerat...")
    fore = git.head(cwd)
    ut = _anropa(modell, prompt, cwd,
                 ["--output-format", "json", "--json-schema", json.dumps(schema)])
    if git.head(cwd) != fore:
        git.git(["reset", "--soft", fore], cwd)
    try:
        d = json.loads(ut)
    except json.JSONDecodeError:
        raise RuntimeError(f"{modell} svarade inte med JSON:\n{ut[-2000:]}")
    svar = d.get("structured_output")
    if d.get("is_error") or not isinstance(svar, dict):
        raise RuntimeError(f"{modell} gav inget strukturerat svar: {str(d.get('result'))[-2000:]}")
    return svar


def usage_ok():
    """Är minst MIN_USAGE_KVAR kvar av 5-timmarsfönstret? Felar öppet."""
    cmd = ["claude", "-p", "--model", "sonnet", "--permission-mode", "bypassPermissions",
           "--output-format", "stream-json", "--verbose", "--max-turns", "1"]
    try:
        res = kor(cmd, check=False, input="ok", timeout=300)
    except TimeoutError:
        return True
    for rad in res.stdout.splitlines():
        try:
            h = json.loads(rad)
            if h.get("type") == "rate_limit_event":
                kvar = 1 - float(h["rate_limit_info"]["unifiedWindows"]["five_hour"]["utilization"])
                if kvar < MIN_USAGE_KVAR:
                    print(f"⏸️ Bara {kvar:.0%} kvar av 5-timmarsfönstret - väntar.")
                    return False
                return True
        except (ValueError, KeyError, TypeError):
            continue
    return True
