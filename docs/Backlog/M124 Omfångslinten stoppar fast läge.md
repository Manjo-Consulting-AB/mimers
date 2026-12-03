# M124 · Omfångslinten stoppar fast läge

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-03. M119 skrevs i läget `fast` rakt igenom, och rutorna sade emot issuernas Mål. Omfångslinten såg det före bygget, men den är bara en upplysning, och bruset dränkte signalen. Varje lucka blev ett arkitektsvar och ett nytt varv. Fynden står i [[Lärdomar]] § Observerat.

**Ordningen:** en Docs-issue (613) och en kodissue (614), som väntar på 613. Docs-issuen är #2048. Kodissuen är #2049 och är skapad utan Build. GitHub-issuerna är bindande.

## Beslut

Ingen ADR. Kön bygger inte en issue i läget `fast` när linten ser en motsägelse mot Out of scope, en ny notistyp vars kedja inte finns i rutan, eller `blast_radius: cross-module`. Issuen får `needs-human`, och det som löser stoppet är att rätta rutan eller sätta läget till `spårad`. Linten slutar läsa säkerhetsloggens handlingar och felkoder som notistyper.

---

### 613. Fynden i valvet

GitHub #2048. Docs-issue. Posten i [[Lärdomar]] § Observerat och den här milstolpen.

**Läs:** [[Lärdomar]] § Observerat

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 614. Linten stoppar fast läge

GitHub #2049. `omfangslint.py` får regler för säkerhetsloggen och felkoderna, skriver vaktproven på en rad och får funktionen `stoppar()`. `ko/flode.py` sätter `needs-human` i stället för att bygga när `stoppar()` ger ett skäl.

**Läs:** [[Lärdomar]] § Observerat

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 613
