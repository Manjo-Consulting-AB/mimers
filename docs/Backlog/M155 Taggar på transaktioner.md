# M155 · Taggar på transaktioner

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-13. Efter milstolpen kan en transaktion bära containerns taggar, och *Finances* och kostnadsrapporten kan filtrera och gruppera transaktioner på dem. Ett taggfilter träffar en transaktion när transaktionen själv eller dess item bär taggen.

**Ordningen:** en docs-issue (712) och fem implementationsissues i rak följd: 713 kopplingen och skrivningarna, 714 svaren, MCP och exporten, 715 rapporten och filtren på servern, 716 formuläret och raderna, 717 filtret i *Finances*. Docs-issuen är #2364. Implementationsissuerna är skapade i GitHub (#2365, #2366, #2367, #2368, #2369) utan Build och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

[[ADR-0124 Taggar på transaktioner]].

---

### 712. Beslutet i valvet

GitHub #2364. Docs-issue: ADR-0124, den här milstolpen, avsnittet `item_transaction_tag` och meningen i § Kostnadsrapporter i [[Items och organisation]], och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[ADR-0109 Bilagor på transaktioner]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 713. Kopplingen och skrivningarna

GitHub #2365. Efteråt finns `item_transaction_tag`, och skrivningarna i webben och i `/transactions` tar emot `tags` med regeln om samma container. Ägarbytet tar bort kopplingarna på items som flyttas till en ny container.

**Läs:** [[ADR-0124 Taggar på transaktioner]], [[Items och organisation]] § item_transaction_tag

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 712

### 714. Taggarna i svaren, MCP och exporten

GitHub #2366. Efteråt bär transaktionens svar och raderna i *Finances* `tags`, `transactions_create` och `transactions_update` tar emot `tags`, och exporten bär `tag_ulids`.

**Läs:** [[ADR-0124 Taggar på transaktioner]] § 8. API, MCP och exporten

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 713

### 715. Rapporten och filtren på servern

GitHub #2367. Efteråt träffar kostnadsrapportens taggfilter och gruppering både transaktionens och itemets taggar, och containerns *Finances* och `/finances` tar emot `tags[]`.

**Läs:** [[ADR-0124 Taggar på transaktioner]] § 4. Ett taggfilter träffar både transaktionen och itemet, [[Items och organisation]] § Kostnadsrapporter

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 713

### 716. Taggarna i formuläret och på raderna

GitHub #2368. Efteråt har transaktionsformuläret fältet *Tags*, och raderna på itemets flik, containerns sida och `/finances` visar transaktionens taggar.

**Läs:** [[ADR-0124 Taggar på transaktioner]] § 9. Ytan

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` You can add the container's tags to a transaction, and see them in the list.

**Beror på:** 714

### 717. Taggfiltret i Finances

GitHub #2369. Efteråt har filterraden på containerns *Finances* en taggväljare, `/finances` har den när exakt en container är vald, och ett klick på en tagg i en rad lägger till den i filtret.

**Läs:** [[ADR-0124 Taggar på transaktioner]] § 9. Ytan

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` You can filter Finances by tag.

**Beror på:** 715, 716
