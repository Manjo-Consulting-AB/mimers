# M159 · Uppladdningskön visar bara det som pågår

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-13. Efter milstolpen står en uppladdad fil på ett ställe, i listan. Kön visar bara det som väntar, laddas upp eller misslyckades, och raden under släppytan säger hur långt kön kommit.

**Fyndet, ur Tonys skärmbild 2026-12-13:** tre filer stod i kön med *Done* samtidigt som de syns i listan under, följt av *Files uploaded: 3 of 3.* Det första filnamnet bröts på två rader.

**Ordningen:** en docs-issue (725) och en implementationsissue (726). Docs-issuen är #2387 och implementationsissuen #2388, skapad utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0074 Registrering i vyn]] § Tillägg 2026-12-13. Det ändrar issue 60 Beslut 4 för de lyckade raderna.

---

### 725. Uppladdningskön i valvet

GitHub #2387. Docs-issue: tillägget i [[ADR-0074 Registrering i vyn]], den här milstolpen och raden i [[Backlog]].

**Läs:** [[ADR-0074 Registrering i vyn]] § Tillägg 2026-12-01: släppytan på Documents

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 726. Kön släpper de lyckade filerna

GitHub #2388. Efteråt lämnar en lyckad fil kön när listan har den, kön visar bara väntande, pågående och misslyckade filer på rader med en höjd, och raden under släppytan säger *Uploading 2 of 3…* medan kön arbetar.

**Läs:** [[ADR-0074 Registrering i vyn]] § Tillägg 2026-12-13: uppladdningskön

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` An uploaded file leaves the upload queue as soon as it appears in the list, and a line shows how far the upload has come.

**Beror på:** 725
