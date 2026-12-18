# M174 · Flikraden på itemets sida
Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-18. Efter milstolpen fastnar flikraden på itemets sida överst när man scrollat förbi den, och ett flikbyte hoppar inte längre upp till sidans topp. Står raden på sin plats rör sig ingenting. Har man scrollat förbi den landar man med raden överst och den nya flikens början direkt under.

**Tonys fynd (2026-12-18):** den som scrollar ner på ett item för att läsa under *Overview*, *Documents*, *Finances* och de andra flikarna kastas upp till toppen och bilden varje gång en ny flik väljs. Sidan borde stå kvar eller ha flikraden som ett ankare överst, så att den känns mer som en app.

**Orsaken, verifierad i koden 2026-12-18:** varje flik i `resources/js/components/UiTabs.vue` är en Inertia-`<Link>` till `?tab=…` utan `preserve-scroll`. Ett flikbyte är ett nytt besök på `ItemController::show()`, och Inertia scrollar då till toppen. Inget beslut säger att det ska vara så. Enbart `preserve-scroll` räcker inte: flikarna är olika långa, och den som står långt ner i en lång flik och byter till en kort hamnar vid sidans slut i stället för vid flikens början.

**Ordningen:** en docs-issue (785) och en implementationsissue (786). Docs-issuen är #2539 och implementationsissuen #2540, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-18. Flikraden fastnar överst, och ett flikbyte behåller platsen eller lägger raden överst. Containerns flikrad ändras inte.

---

### 785. Flikraden i valvet

GitHub #2539. Docs-issue: tillägget i ADR-0068, raden i [[ADR-index]], milstolpefilen och raden i [[Backlog]]. Ingen kod ändras.

**Läs:** none
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** none

### 786. Flikraden står kvar

GitHub #2540. Flikraden på itemets sida fastnar överst när man scrollat förbi den. Ett flikbyte, från raden eller från en länk i översikten, behåller platsen när raden står på sin plats och lägger annars raden överst med den nya flikens början under.

**Läs:** [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-18
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** `improved` Switching tabs on an item keeps your place: the tab row stays at the top instead of the page jumping back up to the image.
**Beror på:** 785
