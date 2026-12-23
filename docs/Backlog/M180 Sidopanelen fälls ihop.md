# M180 · Sidopanelen fälls ihop

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-20, efter att Tony frågat om det inte vore bra UX att kunna fälla ihop menyn till en smal rad med ikoner för att få större yta. När milstolpen är klar kan sidopanelen fällas ihop till 64 px över `md:`. Containrarna och favoriterna nås då ur en flytande lista som öppnas med ett klick.

**Läget i dag, verifierat 2026-12-20:** sidopanelen i `AppLayout.vue` är `md:w-64` och alltid utfälld. Raderna ritas av `ShellSections.vue`, som också ritar mobilmenyn, och containerlistan av `ShellContainerList.vue`. Varje rad har en ikon. Det finns ingen komponent för en flytande lista.

**Ordningen:** en docs-issue (804) och två implementationsissues (805–806), i en rak följd. 805 bygger knappen, ikonraden och sparandet. I ihopfällt läge döljer den containerlistan och favoriterna, och raden *Containers* står då kvar som en länk. 806 byter raden mot knappen och den flytande listan. GitHub-numren är #2601, #2602 och #2603. GitHub-issuerna är bindande.

## Beslut

[[ADR-0130 Sidopanelen fälls ihop]]. Ikonraden och den flytande listan för containrarna är Tonys beslut. Knappen, sparandet, bredden och hur listan öppnas är utformade av Claude.

---

### 804. Sidopanelen fälls ihop i valvet

GitHub #2601. Docs-issue: ADR-0130, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 805. Ikonraden

GitHub #2602. En knapp överst i sidopanelen fäller ihop den till 64 px. Raderna visar då bara sina ikoner, och valet sparas i `localStorage`. I ihopfällt läge döljs containerlistan och favoriterna.

**Läs:** [[ADR-0130 Sidopanelen fälls ihop]] § Utformat av Claude

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` Collapse the side menu to a narrow row of icons to give the page more room.

**Beror på:** 804

### 806. Containrarna och favoriterna i en flytande lista

GitHub #2603. I ihopfällt läge ersätts raden *Containers* av en knapp som öppnar containerlistan i en flytande yta intill raden. Favoriterna får en knapp med samma form.

**Läs:** [[ADR-0130 Sidopanelen fälls ihop]] § Utformat av Claude

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` With the side menu collapsed, click the containers icon to pick a container.

**Beror på:** 805

### 865. Utloggningen får sin ikon

GitHub #2760. Raden *Log out* i sidopanelen byter den vanliga högerpilen mot Lucides `log-out`, och gästens *Log in* får `log-in`, så att raden går att förstå i den ihopfällda panelen. Nya roller `logout` och `login`; `arrow-right` finns kvar för hjälten.

**Läs:** [[ADR-0057 Ikoner och typsnitt]] § 1 och 2

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The log out button has a clearer icon.

**Beror på:** 860
