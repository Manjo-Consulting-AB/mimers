# M181 · Rättelser ur kodgenomgången

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-21 ur en genomgång av koden. När milstolpen är klar är nio avgränsade fel och förstärkningar åtgärdade. De hänger inte ihop med varandra, och ingen av dem ändrar hur produkten är tänkt att fungera.

**Ordningen:** en docs-issue (807) och nio implementationsissues (808–816). Kodissuerna beror bara på 807 och byggs i nummerordning. GitHub-numren är #2623 för docs-issuen och #2624–#2632 för resten. GitHub-issuerna är bindande.

## Beslut

Att ett fryst mottagarkonto bara får läsa items, precis som containrar, är Tonys beslut 2026-12-21. Resten är utformat av Claude:

- **Exporten:** `running` äldre än 2 timmar och `pending` äldre än 24 timmar räknas som avbrutna.
- **Sign out everywhere else** kopplar inte från agenter och API-token. Det skulle stoppa integrationer utan förvarning. Texten säger det i stället.
- **Sessionerna krypteras.** Alla utan *Remember me* loggas ut en gång när det slås på.
- **Webhooks** har en budget på 40 sekunder per körning. Fler långsamma mottagare ger senare leveranser, inte förlorade.
- **Content-Security-Policy** införs i rapportläge. Den slås på skarpt i en egen issue, när rapporterna från produktionen är genomgångna.

**Handpåläggning efter 814:** Tony kontrollerar att `shared/.env` i staging och produktion inte har `SESSION_ENCRYPT=false`.

---

### 807. Rättelserna i valvet

GitHub #2623. Docs-issue: den här milstolpen, raden i [[Backlog]], tre meningar i datamodellen och en punkt i [[Tankar]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 808. En avbruten export blockerar inte nästa

GitHub #2624. `failed()` i exportjobben och ett timsvep sätter en avbruten export till `failed`, så att en ny går att beställa.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `fixed` An export that gets interrupted no longer stops you from ordering a new one.

**Beror på:** 807

### 809. Lyft phpseclib till 4.0.5

GitHub #2625. `composer.lock` får `phpseclib/phpseclib` 4.0.5.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 807

### 810. Ett fryst konto ger bara läsning i det som delats med kontot

GitHub #2626. `ResolveItemScope` räknar ett fryst mottagarkontos åtkomst som `read`, och `Account::isFrozen()` ersätter policyernas två kopior.

**Läs:** [[Konton och åtkomst]] § Behörighetsregler

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `fixed` Members of a read-only account can now only view what has been shared with that account, items included.

**Beror på:** 807

### 811. Städningen efter en misslyckad uppladdning tar radlåset

GitHub #2627. Städningen i `StoreAttachment` tar hashens plats i det unika indexet innan den raderar filen.

**Läs:** [[Filer och lagring]] § Radering

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** —

**Beror på:** 807

### 812. Ett bytt mejl avbryter en väntande radering

GitHub #2628. `ConfirmEmailChange` ogiltigförklarar en väntande länk för personradering.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `improved` Changing your email address cancels any pending link to delete your account.

**Beror på:** 807

### 813. Sign out everywhere else säger vad som fortsätter gälla

GitHub #2629. Förklaringen under knappen säger att agenter och API-token fortsätter gälla.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Sign out everywhere else now says that connected agents and API tokens keep working.

**Beror på:** 807

### 814. Sessionens innehåll krypteras

GitHub #2630. `SESSION_ENCRYPT` är på som förval.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 807

### 815. Webhookleveransen får en tidsbudget

GitHub #2631. `DeliversWebhooks` slutar ta nya rader efter 40 sekunder och tar de som väntat längst först.

**Läs:** [[Notiser]] § webhook_delivery

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 807

### 816. Content-Security-Policy i rapportläge

GitHub #2632. HTML-sidorna bär `Content-Security-Policy-Report-Only`, och överträdelser rapporteras till Sentry.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 807

### 849. AccountPolicy använder kontots egen frysregel

GitHub #2638. `AccountPolicy` använder kontots egen frysregel i stället för en egen kopia.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 807
