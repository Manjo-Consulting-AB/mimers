# M157 · Strukturen vid ägarbyte

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-13. Efter milstolpen får säljarens nya container vid ett ägarbyte en kopia av originalets kategorier, taggar och fält. De items säljaren behåller behåller sin kategori, sina taggar och sin fältdata. Köparens container är orörd.

**Läget i dag, verifierat mot koden 2026-12-13:** `AcceptOwnershipTransfer::lyftUtBehallnaItems()` nollställer `category_id` och raderar `item_tag` för de behållna itemen (beslut 11 i issue 39b). `item_field`, `item_field_value` och `item_field_point` rörs inte.

**Ordningen:** en docs-issue (720) och två implementationsissues: 721 kategorier och taggar, 722 fälten. Docs-issuen är #2373 och implementationsissuerna #2374 och #2375, skapade utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0125 Det säljaren behåller vid ägarbyte]].

---

### 720. Beslutet i valvet

GitHub #2373. Docs-issue: ADR-0125, den här milstolpen, stycket i [[Konton och åtkomst]] § ownership_transfer och raderna i [[ADR-index]] och [[Backlog]].

**Läs:** [[Konton och åtkomst]] § ownership_transfer

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 721. Kategorier och taggar följer med

GitHub #2374. Efteråt får säljarens nya container en kopia av kategoriträdet och taggarna, och de behållna itemen och deras transaktioner kopplas om till kopiorna.

**Läs:** [[ADR-0125 Det säljaren behåller vid ägarbyte]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 720, 719

### 722. Fälten följer med

GitHub #2375. Efteråt får säljarens nya container en kopia av containerfälten, de behållna itemens värden och serier kopplas om till kopiorna, och itemens egna fält flyttas.

**Läs:** [[ADR-0125 Det säljaren behåller vid ägarbyte]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 721
