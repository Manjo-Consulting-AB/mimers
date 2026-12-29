# M195 Priser i kronor och dollar

2026-12-29. Köpare i Sverige ser och betalar i kronor och köpare i USA i dollar. Besluten står i [[ADR-0141 Priser i kronor och dollar]].

**Körordning:** 907 → 908 → 909 → 910 → 911. GitHub-issuerna är bindande.

---

### 907. Beslutet i valvet

GitHub #2944. Docs-issue: ADR-0141, den här milstolpen, datamodellen och raderna i [[ADR-index]] och [[Backlog]]. Ingen kod ändras.

**Läs:** [[ADR-0141 Priser i kronor och dollar]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

---

### 908. Beloppen i databasen

GitHub #2945. Tabellen `plan_price`, klassen `PriceCurrency` och `paddle:check` för alla tre valutorna.

**Läs:** [[ADR-0141 Priser i kronor och dollar]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 907

---

### 909. Valutan på startsidan och prissidan

GitHub #2946. Sidorna visar priset i besökarens valuta, med ett val och en förklaring. Hjälpens två artiklar om priset får alla tre valutorna.

**Läs:** [[ADR-0141 Priser i kronor och dollar]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` The start page and the pricing page now show prices in Swedish kronor, US dollars or euros.

**Beror på:** 908

---

### 910. Valutan i köpet på plansidan

GitHub #2947. Korten och rabatten visas i köparens valuta. Köpet skickas till Paddle utan valuta.

**Läs:** [[ADR-0141 Priser i kronor och dollar]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `new` The plan page now shows prices in Swedish kronor if you pay from Sweden and in US dollars if you pay from the United States.

**Beror på:** 908, 909

---

### 911. Abonnemangets valuta

GitHub #2948. Valutan sparas på abonnemanget och används på plansidan, vid bytet till Pro+ och i mejlet före förnyelsen.

**Läs:** [[ADR-0141 Priser i kronor och dollar]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` Your subscription's own currency is now used on the plan page and in the email before renewal.

**Beror på:** 908
