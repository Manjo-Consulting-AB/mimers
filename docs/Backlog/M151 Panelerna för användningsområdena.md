# M151 · Panelerna för användningsområdena

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-11. Efter milstolpen har panelerna för Home, Vehicles, Boat, Business och Projects under *What matters to you?* en egen liten rubrik, rubrik och krok, och var sitt bevis ur Mimers med en egen form. Panelerna står på samma yta, så sidan hoppar inte när fliken byts. *Something else* väntar.

**Ordningen:** en Docs-issue (697), sedan ramen med Vehicles (698) och därefter ett bevis per issue: Home (699), Boat (700), Business (701) och Projects (702). Varje bevisissue bygger på 698 och rör samma filer, så de byggs en åt gången i nummerordning. Docs-issuen är #2330 och implementationsissuerna #2331–#2335, sammanfattade här; GitHub-issuerna är bindande. **Issue 696 (#2328) i [[M150 Berättelser från verkligheten]] bygger på 698**: berättelselänken läggs i panelens fot, som 698 ger plats för.

## Beslut

[[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (3) — panelerna får egen text och ett eget bevis.

### 697. Panelerna i valvet

GitHub #2330. Docs-issue: tillägget i ADR-0119, avsnittet 02 i [[Landningssida]], den här filen, beroendet i M150 och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 · [[Landningssida]] § 02 – Use cases
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** —

### 698. Panelens ram, texterna och Vehicles

GitHub #2331. `UseCases.vue` staplar panelerna på samma yta och ritar liten rubrik, rubrik, krok och ett bevis per flik ur en karta. Texterna för de fem flikarna kommer in, `panel_body` utgår, och Vehicles får sitt rutnät i `proofs/VehiclesProof.vue`.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (3)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** 697

### 699. Beviset för Home

GitHub #2332. `proofs/HomeProof.vue`: kortet *Coming up* med tre uppgifter och kortet *Dishwasher* med kvitto, garanti och manual.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (3)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** 698

### 700. Beviset för Boat

GitHub #2333. `proofs/BoatProof.vue`: de fyra säsongerna med sina uppgifter, och *You are here* på sommaren.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (3)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** 698

### 701. Beviset för Business

GitHub #2334. `proofs/BusinessProof.vue`: åtkomstlistan för *Rack B3 · Spare pumps* med tre personer och deras åtkomst.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (3)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** 698

### 702. Beviset för Projects

GitHub #2335. `proofs/ProjectsProof.vue`: kostnaderna för *Bathroom renovation* som staplar per post, med summan.

**Läs:** [[ADR-0119 Startsidan och prissidan]] § Tillägg 2026-12-11 (3)
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** 698
