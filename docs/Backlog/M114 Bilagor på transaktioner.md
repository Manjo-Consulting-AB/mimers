# M114 · Bilagor på transaktioner

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-30. Efter milstolpen kan en transaktion kopplas till itemets bilagor, så att det går att se vilket kvitto som hör till vilken kostnad. Besluten står i [[ADR-0109 Bilagor på transaktioner]], som ersätter beslutet *Inga kvitton på kostnadsraden* i [[ADR-0016 Kostnadsregistrering]].

**Ordningen:** en rak följd, 570, 571, 572, 573. Issuerna är skapade i GitHub (#1960–#1963) och sammanfattade här. GitHub-issuerna är bindande.

---

### 570. Kopplingen mellan transaktion och bilaga

GitHub #1960. Efteråt finns `item_transaction_attachment`, och skrivningarna i webben och i `/transactions` tar emot `attachment_ids` med regeln om samma item. `MoveAttachment` tar bort kopplingarna.

**Läs:** [[ADR-0109 Bilagor på transaktioner]], [[Items och organisation]] § item_transaction_attachment

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** docs-issuen #1959

### 571. Kopplingen i API-svaren, MCP, exporten och pärmen

GitHub #1961. Efteråt bär transaktionens svar `attachments` och bilagans svar `transactions`, `transactions_create` och `transactions_update` tar emot `attachment_ids`, exporten bär `attachment_ulids` och pärmen namnger bilagorna.

**Läs:** [[ADR-0109 Bilagor på transaktioner]] § Riktning 10 och 11, [[ADR-0087 MCP-server för agenter]] § Riktning 15

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `mcp` Agents can link a transaction to the item's documents with `attachment_ids`, and see the linked documents on the transaction.

**Beror på:** 570

### 572. Documents i transaktionsformuläret

GitHub #1962. Efteråt har formuläret på itemets flik *Finances* avsnittet *Documents* med *Upload* och *Select existing*. Uppladdningen sker före sparandet.

**Läs:** [[ADR-0109 Bilagor på transaktioner]] § Riktning 4 och 12

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` You can attach receipts and other documents to a transaction — upload them in the form or pick ones already on the item.

**Beror på:** 570, 571

### 573. Bilagorna i Finances och transaktionerna på bilagan

GitHub #1963. Efteråt står de kopplade bilagornas filnamn som länkar under beskrivningen på itemets flik, på containerns sida och på `/finances`, och bilagefliken, containerns *Documents* och visaren visar bilagans transaktioner.

**Läs:** [[ADR-0109 Bilagor på transaktioner]] § Riktning 12

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Linked documents show under each transaction in Finances, and a document shows which transactions it belongs to.

**Beror på:** 571, 572
