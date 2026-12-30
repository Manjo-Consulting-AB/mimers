# M197 Rabattkoden följer med in

2026-12-30. Den som kommer genom en annons får rabatten utan att skriva något, också efter registreringen. Beslutet står i [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30.

**Körordning:** 917 → 918 → 919 → 920 → 921. GitHub-issuerna är bindande.

---

### 917. Beslutet i valvet

GitHub #2986. Docs-issue: tillägget i ADR-0086, den här milstolpen, datamodellen och raden i [[Backlog]]. Ingen kod ändras.

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

### 918. Koden sparas på vägen in

GitHub #2987. Koden i länken sparas i sessionen, på registreringen och på kontot.

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30, [[ADR-0137 Vägen in]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 917

### 919. Plansidan använder den sparade koden

GitHub #2988. Priset med rabatt visas och köpet får rabatten utan kod i adressen.

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 918

### 920. Valutaknapparna tas bort

GitHub #2993. Startsidan och prissidan visar valutan efter tidszonen, utan knappar. Besluten i ADR-0086, ADR-0119 och ADR-0141 skrivs in.

**Läs:** [[ADR-0141 Priser i kronor och dollar]] § Tillägg 2026-12-30 (2)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 919

### 921. Rabatten syns i priserna

GitHub #2994. Den som kommer genom en rabattlänk ser det nedsatta priset på startsidan och prissidan.

**Läs:** [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30 (2)

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 920
