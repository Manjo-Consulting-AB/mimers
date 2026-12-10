# M147 · Anteckningen vid skapandet

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-10. Efter milstolpen kan den som skapar ett item skriva anteckningen direkt, i ett fält under beskrivningen i *More details*. Redigeringen är oförändrad: där skrivs anteckningen i sin ruta på itemets sida.

**Ordningen:** en Docs-issue (685) och en implementationsissue (686), som väntar på 685. Docs-issuen är #2291. Implementationsissuen är skapad i GitHub (#2292) utan Build och sammanfattad här. GitHub-issuen är bindande.

## Beslut

[[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-10 — anteckningen åter i skapaformuläret.

---

### 685. Beslutet i valvet

GitHub #2291. Docs-issue. Tillägget och ändringen i § 8 i ADR-0068, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0068 Itemets sida och skapandet]] § 8

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 686. Anteckningen i skapaformuläret

GitHub #2292. `ItemForm.vue` får fältet *Notes* under *Description* i *More details*, bara vid skapandet, och provet som sade att fältet saknas vänds.

**Läs:** [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-10 — anteckningen åter i skapaformuläret

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` You can write a note when you create an item, under More details.

**Beror på:** 685
