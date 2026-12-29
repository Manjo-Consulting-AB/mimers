# M194 Supportens kommandon

2026-12-29. Tre kommandon i terminalen för vanliga kundärenden. Besluten står i [[ADR-0140 Supportens kommandon]].

**Körordning:** 903 → 904 → 905 → 906. GitHub-issuerna är bindande.

---

### 903. Beslutet i valvet

GitHub #2925. Docs-issue: ADR-0140, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]]. Ingen kod ändras.

**Läs:** [[ADR-0140 Supportens kommandon]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

### 904. Visa ett kontos läge

GitHub #2926. `support:show` svarar på de vanligaste frågorna utan att visa innehåll.

**Läs:** [[ADR-0140 Supportens kommandon]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 903

### 905. Släppa en spärrad adress

GitHub #2927. `support:release-email` tar bort spärren hos Mimers och säger vad som ska göras hos Mailgun.

**Läs:** [[ADR-0140 Supportens kommandon]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 903

### 906. Återställa tvåfaktorn

GitHub #2928. `support:reset-two-factor` för den som tappat både appen och återställningskoderna.

**Läs:** [[ADR-0140 Supportens kommandon]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 903
