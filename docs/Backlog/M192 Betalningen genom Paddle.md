# M192 Betalningen genom Paddle

2026-12-24. Pro och Pro+ går att köpa, byta och säga upp. Allt byggs och prövas mot Paddles sandlåda på staging, och produktionen är avstängd tills Tony slår på den. Besluten står i [[ADR-0139 Betalningen genom Paddle]].

**Körordning:** 883 → 884 → 885 → 886 → 887 → 888 → 889 → 890, efter [[M191 Vilande containrar]]. GitHub-issuerna är bindande.

**Före provet på staging:** nycklarna i `shared/.env`, webhook-adressen `https://staging.mimers.app/api/webhooks/paddle` och betalningslänken `https://staging.mimers.app/settings/plan` i sandlådan. Kör sedan `php artisan paddle:check`.

**Före produktionen:** avtalet, Paddles granskning av domänen, produkter och priser i det riktiga kontot, egna nycklar och hela köpet genomgånget på staging.

---

### 883. Betalningen i valvet

GitHub #2809. Docs-issue: ADR-0139, den här milstolpen, datamodellen och raderna i [[ADR-index]], [[Backlog]] och ADR-0014. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

### 884. Grunden för Paddle

GitHub #2810. Konfigurationen, klienten mot Paddles API och tabellerna. Allt är avstängt tills nycklarna finns.

**Läs:** [[ADR-0139 Betalningen genom Paddle]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 883

### 885. Händelserna från Paddle

GitHub #2811. Webhooken, synken som skriver abonnemanget och avstämningen varje natt.

**Läs:** [[ADR-0139 Betalningen genom Paddle]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 884

### 886. Köpa Pro och Pro+

GitHub #2812. Köpknapparna på plansidan, kassan och grundarpriset.

**Läs:** [[ADR-0139 Betalningen genom Paddle]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` You can upgrade to Pro or Pro+ from Settings → Plan.

**Beror på:** 885

### 887. Hantera abonnemanget

GitHub #2813. Paddles kundportal, bytet från Pro till Pro+ och vad plansidan säger om förnyelse och uppsägning.

**Läs:** [[ADR-0139 Betalningen genom Paddle]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` Change your card, download receipts, cancel or move from Pro to Pro+ under Settings → Plan.

**Beror på:** 886

### 888. När betalningen ska upphöra

GitHub #2814. Raderat konto, dödsfall, återbetalning och bestridd betalning avslutar abonnemanget hos Paddle.

**Läs:** [[ADR-0139 Betalningen genom Paddle]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 887

### 889. Mejlen om förnyelse och betalning

GitHub #2815. Mejlet före förnyelsen som villkoren lovar, mejlet när en betalning inte går igenom och varningen innan en uppsagd plan tar slut.

**Läs:** [[ADR-0139 Betalningen genom Paddle]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` We email you well before your subscription renews, and if a payment does not go through.

**Beror på:** 888

### 890. Prissidan och hjälpen när köpet finns

GitHub #2816. Slutdatumet för grundarpriset, länkarna utan `?plan=` och tre hjälpartiklar.

**Läs:** [[ADR-0139 Betalningen genom Paddle]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** —

**Beror på:** 889
