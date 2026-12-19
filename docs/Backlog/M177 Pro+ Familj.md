# M177 · Pro+ Familj

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-19 ur Tonys beslut att Pro+ ska kunna delas av upp till fem personer, som i 1Password Family. När milstolpen är klar kan den som betalar för Pro+ bjuda in upp till fyra personer. Var och en behåller sitt eget konto, familjen delar på 50 GB, och betalaren kan sätta ett tak per medlem. Den som lämnar, eller vars betalare säger upp, går till Free enligt reglerna som redan gäller.

**Läget i dag, verifierat 2026-12-19:** `Account::currentPlan()` läser bara kontots egen `subscription`. `Entitlements::assertStorageWithinLimit()` och `assertMetadataWithinLimit()` prövar ett kontos `usage_counter` mot kontots egen plan. Det finns ingen tabell för familjer. Inbjudan per mejl med accept finns för betrodda kontakter (`App\Actions\TrustedContact\AddTrustedContact` och `AcceptTrustedContactInvitation`), och den är förlagan här. `StartDowngrade` anropas inte automatiskt av något i dag. Betalflödet mot Paddle finns inte.

**Ordningen:** en docs-issue (791) och sex implementationsissues (792–797), i en rak följd där varje väntar på den före. GitHub-numren är #2556 till #2562, i samma ordning, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0128 Pro+ Familj]]. Att familjen delar abonnemang men inte konto, potten på 50 GB, taket per medlem, att den som lämnar går till Free och hur en medlem med egen prenumeration hanteras är Tonys beslut. Hur det byggs är utformat av Claude. Priset är inte bestämt.

---

### 791. Familjen i valvet

GitHub #2556. Docs-issue. ADR-0128, tillägget i ADR-0086, avsnitten i [[Planer och kvoter]] och [[Konton och åtkomst]], frågan om priset i [[Tankar]], den här milstolpen och raderna i [[ADR-index]] och [[Backlog]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 792. Familjens tabeller

GitHub #2557. Tabellerna `family_member` och `family_invitation` med modeller, och plannyckeln `family_members` (4 för Pro+, 0 för andra planer).

**Läs:** [[Planer och kvoter]] § family_member

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 791

### 793. Planen och potten följer familjen

GitHub #2558. En medlem får betalarens plan. Kvotprövningen jämför hela familjens förbrukning med potten och medlemmens egen förbrukning med medlemmens tak.

**Läs:** [[ADR-0128 Pro+ Familj]] § Utformat av Claude

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 792

### 794. Inbjudan, anslutning och utträde

GitHub #2559. Betalaren bjuder in, sätter tak och tar bort medlemmar. Mottagaren accepterar via länken i mejlet, och en medlem kan lämna själv. Utträdet är en action som de andra issuerna återanvänder.

**Läs:** [[ADR-0128 Pro+ Familj]] § Utformat av Claude

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 793

### 795. Familjen upphör med betalarens plan

GitHub #2560. Ett nattligt jobb avslutar familjer vars betalare inte längre har Pro+. Radering av konto eller person kör utträdet, och medlemskapet räknas som en aktiv prenumeration i livscykeln.

**Läs:** [[ADR-0128 Pro+ Familj]] § Utformat av Claude

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 794

### 796. Familjen i inställningarna

GitHub #2561. Sidan `/settings/family`. Betalaren ser medlemmarna och potten, bjuder in, sätter tak och tar bort. En medlem ser vem som betalar, potten och sitt tak, och kan lämna.

**Läs:** [[ADR-0128 Pro+ Familj]] § Beslut

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` Pro+ can now be shared with up to four family members. Everyone keeps their own account, and you share the 50 GB of storage.

**Beror på:** 795

### 797. Prissidan och hjälpen

GitHub #2562. Prissidan och planvyn får raden om familjen. Hjälpen får en artikel om familjen, och artikeln om skillnaden mellan Pro och Pro+ nämner den. Priset ändras inte.

**Läs:** [[ADR-0128 Pro+ Familj]] § Beslut

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 796
