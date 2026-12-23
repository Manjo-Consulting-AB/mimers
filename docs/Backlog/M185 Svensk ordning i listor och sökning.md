# M185 Svensk ordning i listor och sökning

2026-12-22. Tony såg att å, ä och ö sorteras som a och o. Besluten står i [[ADR-0134 Ordningen i listor och bokstäverna i sökningen]].

**Körordning:** 851 → 852 → 853 → 855 → 856. GitHub-issuerna är bindande.

---

### 851. Ordningen i valvet

GitHub #2723. Docs-issue: ADR-0134, den här milstolpen, raderna i [[ADR-index]] och [[Backlog]], och de fem uppföljningarna 847–850 och 854. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 852. Listor följer användarens ordning

GitHub #2724. Namn sorteras efter användarens format på ett enda ställe i koden, också i sidbrytningen.

**Läs:** [[ADR-0134 Ordningen i listor och bokstäverna i sökningen]] § 1 till § 3

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` low

**Användartext:** `improved` Names that start with letters like Å, Ä and Ö are now sorted the way your number and date format expects.

**Beror på:** 851

### 853. Rätt bokstäver först i sökningen

GitHub #2725. Innehåller sökordet å, ä, ö eller en annan bokstav utanför a–z kommer träffar med samma bokstäver först.

**Läs:** [[ADR-0134 Ordningen i listor och bokstäverna i sökningen]] § 4 · [[ADR-0122 Relevans i sökningen]] § 3 och § 4

**Axlar:** `ambiguity` low · `blast_radius` module · `risk_class` none

**Användartext:** `improved` Searching for a word with å, ä or ö now shows matches with the same letters first.

**Beror på:** 852

### 855. Tillägget intl krävs vid utrullning

GitHub #2738. `composer.json` kräver `ext-intl`, och `deploy/deploy.sh` avbryter utrullningen innan något ändrats om tillägget saknas. Ersätter uppföljningarna från PR #2737.

**Läs:** [[Pipeline]] § `deploy/deploy.sh` · [[ADR-0134 Ordningen i listor och bokstäverna i sökningen]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` low

**Användartext:** —

**Beror på:** —

### 856. Provet om andra frågor än namn utan citattecken

GitHub #2742. Provet *sorterar inte om andra frågor än namn* letade efter `"item"."id" asc`, men MariaDB skriver kolumnen med omvända citattecken. Provet tar nu bort citattecknen ur SQL-texten och jämför med `item.id asc`.

**Läs:** [[ADR-0134 Ordningen i listor och bokstäverna i sökningen]] § 2

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 855
