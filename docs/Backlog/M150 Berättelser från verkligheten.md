# M150 · Berättelser från verkligheten

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-11. Efter milstolpen har startsidan sektionen *From real life* mellan förtroendesektionen och priserna, med fyra användares berättelser i ett rutnät, och flikarna under *What matters to you?* länkar till rätt berättelse.

**Ordningen:** en Docs-issue (695) och en implementationsissue (696). Docs-issuen är #2327. Implementationsissuen är skapad i GitHub (#2328) och sammanfattad här; GitHub-issuen är bindande. Den väntar på 695, på berättelsernas text från Tony och på bilderna, som läggs in i en egen PR utan kod, som #2302.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (2) — berättelserna i *From real life*.

### 695. Berättelserna i valvet

GitHub #2327. Docs-issue: tillägget i ADR-0119, sektionen 08b i [[Landningssida]], den här filen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 · [[Landningssida]] § 08 och § 6–7
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** —

### 696. Sektionen From real life

GitHub #2328. En ny komponent `Stories.vue` ritar de fyra korten mellan sektionerna `trust` och `pricing`, och panelerna i `UseCases.vue` länkar till rätt berättelse.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (2)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
Startsidan är av i produktion, [[ADR-0119 Startsidan och prissidan]] § 11.
**Beror på:** 695, 698 i [[M151 Panelerna för användningsområdena]], berättelsernas text i GitHub-issuen, bildernas PR
