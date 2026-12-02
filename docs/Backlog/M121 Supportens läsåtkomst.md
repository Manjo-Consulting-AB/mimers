# M121 · Supportens läsåtkomst

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-02. **Förslag, inte beslutat.** Supporten kan i dag inte se det användaren frågar om. Milstolpen låter användaren ge supporten läsåtkomst till en container under en begränsad tid, med en knapp på delningssidan eller en ruta i kontaktformuläret. Supporten ser containern med sin egen identitet. Ingen loggar in som användaren.

**Ordningen:** en Docs-issue (594) och fem implementationsissues. 595 väntar på 594. 596 och 597 väntar på 595. 598 väntar på 595 och 596. 599 väntar på 596 och 598. Docs-issuen är #2025. Issuerna är skapade i GitHub (#2026–#2030) utan Build och sammanfattade här. GitHub-issuerna är bindande.

**Docs-issuen förutsätter att ADR:en är antagen.** Den för in Tonys svar på § Öppna frågor. Kön läser inte den här raden.

## Beslut

[[ADR-0113 Supportens läsåtkomst]], föreslagen 2026-12-02. Datamodellen skrivs i [[Konton och åtkomst]] § container_access av issue 594.

---

### 594. Beslutet i valvet

GitHub #2025. Docs-issue. ADR-0113 får status Antagen och Tonys svar på § Öppna frågor. `kind = support` och `first_viewed_at` skrivs in i [[Konton och åtkomst]] § container_access, och § Behörighetsregler får regel 7. [[ADR-0003 Åtkomstmodell]] och [[ADR-0096 Kontaktformuläret]] får varsitt tillägg. [[Notiser]] får `support_access.opened`, och [[Registerförteckning]] får raden *Supportåtkomst*.

**Läs:** [[ADR-0113 Supportens läsåtkomst]], Tonys svar

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Tonys svar på ADR-0113 § Öppna frågor

### 595. Supportåtkomsten i servern

GitHub #2026. Formen `support` i `container_access`, kolumnen `first_viewed_at`, `config('support.account')` och actionen `GrantSupportAccess`. Nivån är alltid `read`, utgångstiden 24 timmar, 72 timmar eller 7 dagar, och en ny åtkomst ersätter den gamla. Den räknas inte mot delningstaket. Tvåfaktor krävs alltid av supportens användare. De vanliga vägarna avvisar formen och supportkontot. Säkerhetsloggen får `support_access.granted` och `support_access.revoked`. Rutten `POST /api/containers/{container}/support-access`.

**Läs:** [[ADR-0113 Supportens läsåtkomst]] § 2 till § 6 och § 8, [[Konton och åtkomst]] § container_access och § Behörighetsregler

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 594

### 596. Knappen och raden i webben

GitHub #2027. Delningssidan får en sektion för supporten med knappen *Give access*, val av tid och, om användaren vill, ett item. Containerns och itemets sidor får en rad överst för ägarkontots medlemmar med *End access*, och en egen rad för supportens användare.

**Läs:** [[ADR-0113 Supportens läsåtkomst]] § 3, § 4 och § 7

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` You can let Mimers Support view a container, read-only, for up to seven days, and end it whenever you like.

**Beror på:** 595

### 597. Första öppningen och notisen

GitHub #2028. `first_viewed_at` sätts första gången supportens användare öppnar containern under en åtkomst. Säkerhetsloggen får `support_access.opened`, och den som gav åtkomsten får notisen `support_access.opened` i klockan.

**Läs:** [[ADR-0113 Supportens läsåtkomst]] § 8, [[Notiser]] § notification

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `new` You get a notification when Mimers Support opens a container you have shared with it.

**Beror på:** 595

### 598. Sammanhanget och rutan i kontaktformuläret

GitHub #2029. Kontaktlänken på containerns och itemets sidor bär containerns och itemets ULID. Mejlet får sammanhanget när personen får läsa containern. Den som hanterar åtkomster får rutan som ger supporten åtkomst i 72 timmar när meddelandet skickas.

**Läs:** [[ADR-0113 Supportens läsåtkomst]] § 9, [[ADR-0096 Kontaktformuläret]] § 3

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` When you contact us from a container, we see which container you mean, and you can let us view it while we help.

**Beror på:** 595 och 596

### 599. Hjälpartikeln om supportens åtkomst

GitHub #2030. En fråga i hjälpcentret: hur man ger supporten åtkomst, vad supporten ser och inte ser, hur länge och hur man avslutar.

**Läs:** [[ADR-0113 Supportens läsåtkomst]] § 1 till § 10, [[ADR-0094 Hjälpcentret]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 596 och 598
