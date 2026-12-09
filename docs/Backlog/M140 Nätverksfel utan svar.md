# M140 · Nätverksfel utan svar

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-09. Efter milstolpen rapporteras ett anrop som aldrig fick svar inte längre till Sentry som ett ohanterat undantag. Användaren får i stället en rad om att anslutningen föll.

**Ordningen:** en Docs-issue (668) och en implementationsissue (669). 669 väntar på 668. Docs-issuen är #2231. Implementationsissuen är skapad i GitHub (#2232) utan Build och sammanfattad här. GitHub-issuen är bindande.

## Beslut

[[ADR-0079 Övervakning]] § Tillägg 2026-12-09 — nätverksfel utan svar, antaget 2026-12-09. § 3 och § 4 är utformade av Claude, resten är Tonys.

---

### 668. Beslutet i valvet

GitHub #2231. Docs-issue. Tillägget i ADR-0079, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0079 Övervakning]] § 1. Felrapportering med Sentry i EU-regionen

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 669. Raden om att anslutningen föll

GitHub #2232. En lyssnare på `inertia:networkError` i `app.js` hanterar felet. `ConnectionNotice.vue` visar raden när ett besök användaren startat faller, men inte när en förhämtning faller. `ItemForm.vue` returnerar `false` ur sin `onNetworkError`.

**Läs:** [[ADR-0079 Övervakning]] § Tillägg 2026-12-09 — nätverksfel utan svar

**Axlar:** `ambiguity` high · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` If your connection drops, Mimers now tells you instead of doing nothing.

**Beror på:** 668
