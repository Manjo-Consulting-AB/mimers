"""Processanrop och notiser."""
import os
import re
import subprocess


class KommandoFel(Exception):
    pass


def kor(args, cwd=None, check=True, input=None, timeout=None, env=None):
    """Kör ett kommando utan skal. Stor text går på stdin (`input`), aldrig i
    argv: kärnan vägrar argument över 128 KiB."""
    try:
        res = subprocess.run(args, cwd=cwd, input=input, text=True, capture_output=True,
                             timeout=timeout, env=env)
    except subprocess.TimeoutExpired:
        raise TimeoutError(f"{' '.join(args[:4])} tog över {timeout} s och dödades")
    if check and res.returncode != 0:
        raise KommandoFel(f"{' '.join(args[:6])} (kod {res.returncode})\n"
                          f"UT: {(res.stdout or '').strip()[-2000:]}\n"
                          f"FEL: {(res.stderr or '').strip()[-2000:]}")
    return res


def utskrift(res):
    return f"{res.stdout or ''}\n{res.stderr or ''}"


_ANSI = re.compile(r"\x1b\[[0-9;]*m")


def kapa(text, grans):
    """Kortar text till ungefär `grans` tecken; svansen (där Pest och skripten
    skriver sin sammanfattning) får tre fjärdedelar. ANSI-färgkoder tas bort
    först: de syns annars som skräptecken i kommentaren och äter av gränsen."""
    text = _ANSI.sub("", text or "")
    if len(text) <= grans:
        return text
    huvud = grans // 4
    return f"{text[:huvud]}\n[... {len(text) - grans} tecken utelämnade ...]\n{text[-(grans - huvud):]}"


# Nivåer: "info" (tyst), "klar" (mergad), "tony" (kräver Tony).
_PRIO = {"info": ("-1", ""), "klar": ("0", "magic"), "tony": ("1", "tugboat")}


def notis(text, niva="info"):
    print(f"[notis/{niva}] {text}")
    prio, ljud = _PRIO[niva]
    try:
        subprocess.run([os.path.expanduser("~/.local/bin/notify-tony"), text, "Claude", prio, ljud],
                       check=True, capture_output=True, timeout=30)
    except Exception as e:
        print(f"  ⚠ notisen gick inte fram: {e}")
