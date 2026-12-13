# M156 · Transaktionerna vid ägarbyte

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-13. Efter milstolpen följer transaktionerna med när säljaren behåller items vid ett ägarbyte. Köparen ser inte längre säljarens kostnader på de behållna itemen, säljarens nya container räknar dem, och säljaren betalar för raderna i kvoten igen. Rader som redan blivit fel rättas.

**Fyndet, verifierat med ett prov 2026-12-13:** `AcceptOwnershipTransfer` flyttar de behållna itemen till containern *… (behållna poster)* men rör inte `item_transaction.container_id`, som är denormaliserad från itemet. Rapporten, *Finances* och kvotens radräkning läser kolumnen. Köparens summering av containern visade säljarens undantagna item med namn och belopp, och raden fick köparen som betalare i kvoten.

**Ordningen:** en docs-issue (718) och en implementationsissue (719). Docs-issuen är #2370 och implementationsissuen #2371, skapad utan Build. GitHub-issuerna är bindande.

## Beslut

Inget nytt beslut. Rättelsen gör att koden följer [[Konton och åtkomst]] § ownership_transfer: det säljaren behåller följer inte med till köparen. Anteckningen om `container_id` i [[Items och organisation]] § cost_entry rättas, eftersom ett item byter container vid ägarbytet.

---

### 718. Rättelsen i valvet

GitHub #2370. Docs-issue: den här milstolpen, anteckningen om `container_id` i [[Items och organisation]] § cost_entry och raden i [[Backlog]].

**Läs:** [[Items och organisation]] § cost_entry

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 719. Transaktionerna följer de behållna itemen

GitHub #2371. Efteråt flyttar ägarbytet transaktionerna på de behållna itemen till säljarens nya container, i samma databastransaktion och före kvotens flytt. En migration rättar rader som redan blivit fel.

**Läs:** [[Items och organisation]] § cost_entry, [[Konton och åtkomst]] § ownership_transfer

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 718
