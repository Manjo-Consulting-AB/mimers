# M105 · Ändringsloggen

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-29. Efter milstolpen finns den publika sidan `/changelog`, *What's new*, med en post per release, och versionsnumret i sidfoten leder dit. Texten skrivs i issuerna som `**Användartext:**`, och releaseritualen samlar ihop den till en post före taggen. Besluten står i [[ADR-0106 Ändringsloggen]].

**Ordningen:** en rak följd, 552, 553, 554. Docs-issuen är GitHub #1864. Issuerna är skapade i GitHub (#1865–#1867) och sammanfattade här. GitHub-issuerna är bindande.

**Releasen av M105** är den första som behöver en post i `resources/changelog/` ([[Pipeline]] § Releaseritualen steg 1b), eftersom 554 får staging att vägra en tagg utan post.

---

### 552. Ändringsloggens poster och sidan /changelog

GitHub #1865. Efteråt finns `GET /changelog`, som når både gäster och inloggade och visar posterna ur `resources/changelog/` nyast först, med versionen som ankare. `ChangelogValidator` prövar varje post.

**Läs:** [[ADR-0106 Ändringsloggen]] Riktning 1, 2, 3, 5 och 8

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` A public What's new page shows what changed in each release of Mimers.

**Beror på:** docs-issuen #1864

### 553. Sidfotens version leder till ändringsloggen

GitHub #1866. Efteråt är versionen i sidfoten en länk till sin post, och sidfötterna för inloggade och gäster har en länk *What's new*.

**Läs:** [[ADR-0106 Ändringsloggen]] Riktning 1

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The version number at the bottom of the page now links to what changed in that version.

**Beror på:** 552

### 554. Grindarna för användartexten och ändringsloggens post

GitHub #1867. Efteråt fäller sviten en issue från 552 och framåt som saknar `**Användartext:**`, och `staging.yml` vägrar en versionstagg utan sin post.

**Läs:** [[ADR-0106 Ändringsloggen]] Riktning 4 och 7

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 553
