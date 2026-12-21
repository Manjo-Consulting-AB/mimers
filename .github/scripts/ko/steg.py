"""Nästa steg för en issue, som ren funktion av fakta om dess PR.

Hela köns beslutslogik står här, och testas som en tabell i test_ko.py. Inget
beror på var i ett anropsflöde kön råkar vara: samma fakta ger samma steg,
både mitt i en körning och efter en krasch.

Fakta (dict):
    pr       - finns en öppen PR för issuens gren
    head     - PR:ens head-commit
    ci       - CI-läget på head: gron, rod, pagar, saknas, olasbar
    ci_steg  - namnen på stegen som föll, när ci är rod
    ci_pagat - valfritt: sekunder som CI på head har pågått (förval 0)
    t        - tillståndet ur tillstand.py
"""
from .konfig import CI_PAGAR_TAK, CI_STEG_OMFANG, CI_STEG_TESTER

BYGG = "bygg"
ATGARDA = "atgarda"            # t["fynd"] till implementeraren
CI_TILL_FYND = "ci_till_fynd"  # rött CI blir fynd
KOR_OM_CI = "kor_om_ci"
VANTA_CI = "vanta_ci"          # godkänd, CI pågår: kön pausar
ARKITEKT_OMFANG = "arkitekt_omfang"
GRANSKA = "granska"
ARKITEKT = "arkitekt"
MERGA = "merga"
TONY = "tony"


def nasta_steg(f):
    """Returnerar (steg, skäl). Skälet blir eskaleringstexten när steget är TONY."""
    if not f["pr"]:
        return BYGG, ""
    t, head = f["t"], f["head"]
    budget_kvar = t["varv"] < t["varv_tak"]

    if t["fynd"]:
        if budget_kvar:
            return ATGARDA, ""
        return TONY, f"Fynd kvarstår efter {t['varv']} åtgärdsvarv."

    if f["ci"] == "rod":
        steg = set(f.get("ci_steg") or ())
        if CI_STEG_OMFANG in steg and t["omfang_fragad_sha"] != head:
            return ARKITEKT_OMFANG, ""
        if steg == {CI_STEG_TESTER} and t["omkord_sha"] != head:
            return KOR_OM_CI, ""
        if steg == {CI_STEG_OMFANG}:
            return TONY, "Omfångsgrinden är röd även efter arkitektens svar."
        if budget_kvar:
            return CI_TILL_FYND, ""
        return TONY, f"CI är rött efter {t['varv']} åtgärdsvarv: {', '.join(sorted(steg)) or 'okända steg'}."

    if t["granskad_sha"] != head:
        return GRANSKA, ""

    utfall = t["utfall"]
    if utfall == "omtag":
        return TONY, "Granskningen hittade fynd som inte blev åtgärdade."
    if utfall == "issue-fel":
        return TONY, "Granskaren bedömer att issuen säger emot sig själv eller saknar svar i läslistan."
    if utfall == "eskalera" or (utfall == "godkänd" and t["fragor_till_arkitekt"]):
        if not t["arkitekt_fragad"]:
            return ARKITEKT, ""
        if utfall == "eskalera":
            return TONY, "Granskaren eskalerar även efter arkitektens svar."
    if utfall == "godkänd":
        if f["ci"] == "gron":
            return MERGA, ""
        if f["ci"] == "pagar":
            if f.get("ci_pagat", 0) < CI_PAGAR_TAK:
                return VANTA_CI, ""
            return TONY, f"Godkänd, men CI på {head[:8]} har pågått i över {CI_PAGAR_TAK // 3600} timmar."
        return TONY, f"Godkänd, men CI på {head[:8]} blev aldrig grönt (läge: {f['ci']})."
    return TONY, f"Okänt granskningsutfall `{utfall}`."
