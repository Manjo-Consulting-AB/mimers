# M145 · Platsvalet på Tasks

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-10. Efter milstolpen går det att söka i platsvalet på containerns *Tasks* när containern har många items. Snabbraden säger också vart en uppgift hamnar, både i platshållaren och på knappen.

**Ordningen:** en Docs-issue (680) och två implementationsissues (681 och 682), i den ordningen. Båda ändrar samma komponent, så 682 väntar på 681. Docs-issuen är #2282. Implementationsissuerna är skapade i GitHub (#2283 och #2284) utan Build och sammanfattade här. GitHub-issuen är bindande.

## Beslut

[[ADR-0074 Registrering i vyn]] § Tillägg 2026-12-10: platsvalet på Tasks.

---

### 680. Beslutet i valvet

GitHub #2282. Docs-issue. Tillägget och statusraden i ADR-0074, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0074 Registrering i vyn]] § 4

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 681. Sök i platsvalet

GitHub #2283. Platsvalet i `ContainerTaskQuickCreate.vue` får ett sökfält när containern har fler än 8 items. Fältet filtrerar listan i minnet, *Inbox* står alltid kvar, och tangentbordet räcker hela vägen.

**Läs:** [[ADR-0074 Registrering i vyn]] § Tillägg 2026-12-10: platsvalet på Tasks, punkt 1–4

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` When you add a task in a container with many items, you can search for the item the task belongs to.

**Beror på:** 680

### 682. Snabbraden säger vart uppgiften hamnar

GitHub #2284. Platshållaren blir *Add a task to Inbox…* eller *Add a task to* följt av itemets namn, och platsknappen får ordet *To* och, för inboxen, inkorgsikonen.

**Läs:** [[ADR-0074 Registrering i vyn]] § Tillägg 2026-12-10: platsvalet på Tasks, punkt 5–8

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The field for a new task says where the task will go, and the button next to it is easier to spot.

**Beror på:** 681
