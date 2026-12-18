# M175 · Flikbytet lägger raden överst

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-18. Efter milstolpen landar man med flikraden överst och den nya flikens början direkt under när man byter flik på itemets sida med raden fastnad, som [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-18 punkt 2 säger.

**Tonys fynd (2026-12-18), efter utrullningen av [[M174 Flikraden på itemets sida]] i v0.72.0:** flikraden fastnar överst som den ska, men vid ett flikbyte står sidan kvar på samma höjd som förut. Den som scrollat långt ner i en lång flik och byter till en kortare hamnar långt ner i den nya fliken, eller nedanför den, i stället för vid dess början.

**Vad koden gör, läst 2026-12-18:** `resources/js/composables/useTabAnchor.js` mäter ankarets topp i Inertias `before`, och i `success` scrollar den till ankaret i en `nextTick`. Flikens länkar har `preserve-scroll`. Det som syns är `preserve-scroll` utan scrollningen efteråt: antingen körs den inte, eller så skrivs den över.

**Orsaken är inte verifierad i en webbläsare.** I källkoden till `@inertiajs/core` 3.11.0 återställer `preserveScroll` bara element med `scroll-region`, och appen har inga sådana. Inertia flyttar alltså inte fönstret tillbaka. Ett flikbyte är ett GET-besök utan `preserveState`, så `visitOptions` i `resources/js/app.js` ger det `viewTransition: true`. Bytet görs då i webbläsarens View Transition, och `success` kommer inifrån den. Det är den troligaste platsen där scrollningen går förlorad, men det är en misstanke.

**Rättelsen gör orsaken oviktig.** Ankaret står på samma plats i sidan före och efter bytet. Ytan under raden är minst en fönsterhöjd (punkt 4), så sidan kan alltid scrollas dit. Scrollar vi i `before`, innan besöket går iväg, står raden redan överst när den nya fliken ritas. `preserve-scroll` håller den där. Ingenting behöver hända efter bytet, och varken övergången, förhämtningen eller ommonteringen spelar roll.

**Ordningen:** en docs-issue (787) och en implementationsissue (788). Docs-issuen är #2549 och implementationsissuen #2550, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

Inget nytt beslut. [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-18 gäller som skrivet.

---

### 787. Flikbytet i valvet

GitHub #2549. Docs-issue: den här milstolpen och raden i [[Backlog]].

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 788. Flikbytet scrollar före besöket

GitHub #2550. `useTabAnchor` scrollar raden överst i `before` i stället för i `success`, och provet slår fast det.

**Läs:** [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-18

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `fixed` Switching tabs on an item with the tab row stuck at the top now shows the new tab from its beginning.

**Beror på:** 787
