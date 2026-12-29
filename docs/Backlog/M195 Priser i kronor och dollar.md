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

**Användartext:** `new` Prices are now shown in Swedish kronor in Sweden, US dollars in the United States and euros everywhere else.

**Beror på:** 908

---

### 910. Valutan i köpet på plansidan

GitHub #2947. Korten och rabatten visas i köparens valuta. Köpet skickas till Paddle utan valuta.

**Läs:** [[ADR-0141 Priser i kronor och dollar]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `new` You now pay for Pro and Pro+ in Swedish kronor in Sweden and in US dollars in the United States.

**Beror på:** 908, 909

---

### 911. Abonnemangets valuta

GitHub #2948. Valutan sparas på abonnemanget och används på plansidan, vid bytet till Pro+ och i mejlet före förnyelsen.

**Läs:** [[ADR-0141 Priser i kronor och dollar]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` Your plan and the renewal email now show the price in the currency you pay in.

**Beror på:** 908
