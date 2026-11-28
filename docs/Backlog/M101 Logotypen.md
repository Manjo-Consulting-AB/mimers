# M101 · Logotypen

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-28. Efter milstolpen står Mimers symbol, ett M med blå droppe, bredvid namnet i skalet, på inloggningssidan och på startsidan, och webbläsarfliken har en favicon. Källfilerna ligger i `docs/Design/Logotyp/`:

- `mimers-symbol-only-dark.svg`: symbolen med mörkt M, för ljusa ytor.
- `mimers-symbol-only-light.svg`: symbolen med vitt M, för mörka ytor som skalet.
- `mimers-logo-outlined.svg`: symbolen och ordet MIMERS i konturtext. Den används inte i gränssnittet, eftersom konturen blir ett hårstreck i menystorlek.
- `mimers-logo-light-raster-transparent.png`: hela logotypen med vit text, i raster. Den används inte i gränssnittet, eftersom den väger 584 KB.

**Ordningen:** docs-issuen är GitHub #1818 och issue 537 är GitHub #1819. Issuen är skapad i GitHub och sammanfattad här. GitHub-issuen är bindande.

---

### 537. Logotypen i skalet, på inloggningen och som favicon

GitHub #1819. Efteråt visar en ny komponent `BrandMark` symbolen följd av namnet. Den används på de sex ställen där märket i dag bara är text, och tonen följer ytan. `public/favicon.svg` länkas från `app.blade.php` och byter färg på M:et i webbläsarens mörka läge.

**Läs:** `docs/Design/Logotyp/`, [[ADR-0042 Designsystemet]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Beror på:** docs-issuen #1818
