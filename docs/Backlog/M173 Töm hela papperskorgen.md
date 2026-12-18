# M173 · Töm hela papperskorgen
Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-18. Efter milstolpen kan användaren tömma papperskorgen på `/trash`. Den tömmer allt i de egna containrarna och inboxen på en gång i stället för att gå till varje container.

**Tonys fråga (2026-12-18):** det som hamnar i papperskorgen ligger kvar i 30 dagar. Borde användaren kunna tömma den före det?

**Läget, verifierat i koden 2026-12-18:** containerns papperskorg har *Empty trash* (issue 1058–1059, `App\Actions\Trash\EmptyTrash`, `ContainerPolicy::emptyTrash`, `DELETE /containers/{container}/trash`). Den samlade papperskorgen på `/trash` (`TrashOverviewController`, `resources/js/pages/Trash/Index.vue`) har bara *Restore*, enligt [[ADR-0065 Den samlade papperskorgen]] § 8. Lagringsvyn kan radera enskilda bilagor för gott.

**Ordningen:** en docs-issue (783) och en implementationsissue (784). Docs-issuen är #2536 och implementationsissuen #2537, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0065 Den samlade papperskorgen]] § Tillägg 2026-12-18. Knappen tömmer allt användaren får tömma, inte bara det som syns. Raderna får ingen *Delete forever*.

---

### 783. Tömningen i valvet

GitHub #2536. Docs-issue: tillägget i ADR-0065, raden i [[ADR-index]], milstolpefilen och raden i [[Backlog]]. Ingen kod ändras.

**Läs:** none
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none
**Användartext:** —
**Beror på:** none

### 784. Knappen på /trash

GitHub #2537. `/trash` får *Empty trash*. Knappen tömmer papperskorgen i varje container användaren får tömma, inboxen inräknad, och gallrar de mjukraderade containrarna i användarens konton. Hjälpartikeln om lagring säger var knappen finns.

**Läs:** [[ADR-0065 Den samlade papperskorgen]] § 8 och § Tillägg 2026-12-18
**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated
**Användartext:** `new` Empty the whole trash at once from Trash.
**Beror på:** 783
