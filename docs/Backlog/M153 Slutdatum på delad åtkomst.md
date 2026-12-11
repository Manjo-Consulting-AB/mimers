# M153 · Slutdatum på delad åtkomst

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-11. Efter milstolpen kan ägaren bestämma när en delning ska dras in: ett valfritt datum när inbjudan skickas, och ett datum som går att sätta, flytta och ta bort på en befintlig åtkomst. Utan datum gäller åtkomsten tills vidare, som förut.

**Ordningen:** först en docs-issue (707). Sedan servern (708): kolumnen på inbjudan, överföringen vid accept och regeln för gästens datum. Sist webben (709), som skickar de fält 708 tar emot. Docs-issuen är #2352 och implementationsissuerna #2353 och #2354. De sammanfattas här, men det är GitHub-issuerna som är bindande.

## Beslut

[[ADR-0003 Åtkomstmodell]] § Tillägg 2026-12-11 — ett slutdatum på varje delning.

### 707. Slutdatumet i valvet

GitHub #2352. Docs-issue: tillägget i ADR-0003, kolumnen `access_expires_at` och noten om `expires_at` i [[Konton och åtkomst]], den här filen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0003 Åtkomstmodell]]
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** —

### 708. Slutdatumet på servern

GitHub #2353. `invitation.access_expires_at` läggs till och tas emot när en inbjudan skapas, på `/api` och på webben. `AcceptInvitation` för över det till raden och nekar en inbjudan vars datum redan passerat. Webbens `PATCH` på en åtkomst tar emot `expires_at` på alla former, och `null` nekas på en gästrad.

**Läs:** [[ADR-0003 Åtkomstmodell]] § Tillägg 2026-12-11, [[Konton och åtkomst]] § container_access och § invitation
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated
**Användartext:** —
**Beror på:** 707

### 709. Slutdatumet på delningssidan

GitHub #2354. Inbjudningsformuläret får ett valfritt datumfält, och varje åtkomstkort får fältet för slutdatum med en väg att ta bort det, utom på en gäst.

**Läs:** [[ADR-0003 Åtkomstmodell]] § Tillägg 2026-12-11
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `new` When you invite someone or share access, you can choose a date when the access ends. You can change or remove the date later on the Sharing page.
**Beror på:** 708
