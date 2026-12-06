# M126 · Känd webbläsare och Kom ihåg mig

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-06 efter en felrapport: mejlet om en ny inloggning kom vid i stort sett varje inloggning, eftersom IP-gruppen byts när IP-adressen byts. Efter milstolpen känner en kaka igen webbläsaren, och mejlet kommer bara från en webbläsare som inte använts förut. Inloggningen får också *Remember me*, som håller användaren inloggad i 30 dagar.

**Ordningen:** en Docs-issue (621) och två implementationsissues. 622 och 623 väntar på 621, och 623 väntar också på 622 eftersom båda ändrar inloggningens tre kontroller. Docs-issuen är #2100. Issuerna är skapade i GitHub (#2101, #2102) utan Build och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

[[ADR-0116 Känd webbläsare och Kom ihåg mig]], antagen 2026-12-06. § 1, § 3 och § 4 är Tonys, och resten är utformat av Claude. Den ändrar [[ADR-0104 Säkerhetslöften]] § 2 och § 10.

---

### 621. Beslutet i valvet

GitHub #2100. Docs-issue. ADR-0116, den här milstolpen, tillägget i ADR-0104, kolumnerna `security_log.device_key` och `user.remember_token` i [[Konton och åtkomst]] och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0104 Säkerhetslöften]] § 10. Mejl vid inloggning från en ny enhet

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 622. Kakan som känner igen webbläsaren

GitHub #2101. Kakan `mimers_device` sätts vid varje lyckad webbinloggning, `security_log.device_key` sparar pseudonymen, och `NotifyNewSignIn` räknar en inloggning med känd nyckel som känd innan den faller tillbaka på enhetsnamn och IP-grupp.

**Läs:** [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 1. En kaka känner igen webbläsaren (Tony 2026-12-06), § 2. Säkerhetsloggen sparar en pseudonym för kakan (utformat av Claude), § 3. Känd webbläsare (Tony 2026-12-06)

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `fixed` The email about a new sign-in no longer arrives every time you sign in from the same browser.

**Beror på:** 621

### 623. Kom ihåg mig

GitHub #2102. Rutan *Remember me* på `/login` och på sidorna där magiska länken och koden bekräftas, remember-kakan i 30 dagar, `user.remember_token`, att varje väg som tar bort en session byter token, och knappen *Sign out everywhere else*.

**Läs:** [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 4. Kom ihåg mig (Tony 2026-12-06), § 5. Livslängden är 30 dagar (utformat av Claude), § 6. En återställd session är ingen ny inloggning (utformat av Claude), § 7. Att ta bort en session glömmer alla ihågkomna webbläsare (utformat av Claude)

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` Tick *Remember me* when you sign in to stay signed in on that browser for 30 days.

**Beror på:** 621, 622
