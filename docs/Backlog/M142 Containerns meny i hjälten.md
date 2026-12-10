# M142 · Containerns meny i hjälten

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-09. Efter milstolpen står containerns meny i hjälten över `md:`, med en ikon över varje etikett och ett förstoringsglas sist som öppnar sökningen i containern. Flikraden under hjälten finns inte längre på desktop, så den kan inte förväxlas med itemets egen meny. Mobilen är orörd.

**Ordningen:** en Docs-issue (674) och en implementationsissue (675), som väntar på 674. Docs-issuen är #2242. Implementationsissuen är skapad i GitHub (#2243) utan Build och sammanfattad här. GitHub-issuen är bindande.

## Beslut

[[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-09 — containerns meny i hjälten.

---

### 674. Beslutet i valvet

GitHub #2242. Docs-issue. Uppföljningen i ADR-0050, hänvisningen i ADR-0121, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0050 Desktopdesignen]] § Uppföljning 2026-11-10 — hjälten på itemvyn

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 675. Containerns meny i hjälten

GitHub #2243. Ny komponent `ContainerHeroNav.vue` i `ContainerHero`, med ikoner och förstoringsglaset sist. Regeln för den aktiva fliken flyttar ur `UiTabs` till `activeTab.js`, så att båda läser samma. Flikraden döljs över `md:`, och sidan för nytt schema får den låga hjälten.

**Läs:** [[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-09 — containerns meny i hjälten

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` Containerns meny står i hjälten, med ett förstoringsglas för sökningen i containern.

**Beror på:** 674
