# M139 · Länkar i containerns beskrivning

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-09. Efter milstolpen kan användaren skriva `[[` i containerns beskrivning och länka till ett item, som i de sex fälten ur [[M134 Länkar i fler fält]].

**Ordningen:** en Docs-issue (666) och en implementationsissue (667). 667 väntar på 666. Docs-issuen är #2218. Implementationsissuen är skapad i GitHub (#2219) utan Build och sammanfattad här. GitHub-issuen är bindande.

## Beslut

[[ADR-0120 Länkar mellan items i fler fält]] § Tillägg 2026-12-09 — containerns beskrivning, antaget 2026-12-09. § 3 är utformat av Claude, resten är Tonys.

---

### 666. Beslutet i valvet

GitHub #2218. Docs-issue. Tillägget i ADR-0120, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0120 Länkar mellan items i fler fält]] § 1. Sex fält får länkar till items (Tony 2026-12-08)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 667. Länkar i containerns beskrivning

GitHub #2219. `UiTextarea` med `item-links` i containerns formulär för att skapa och redigera. `ContainerHero.vue` och översikten ritar beskrivningen med `LinkedText.vue`, `ContainerResource` skickar `item_links` bara där beskrivningen ritas, och pärmens försättsblad visar bara länktexten.

**Läs:** [[ADR-0120 Länkar mellan items i fler fält]] § Tillägg 2026-12-09 — containerns beskrivning, [[ADR-0120 Länkar mellan items i fler fält]] § 4. Servern säger vilka länkar läsaren får öppna (utformat av Claude)

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `improved` Type [[ in a container's description to link to an item.

**Beror på:** 666
