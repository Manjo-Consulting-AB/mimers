# M106 · Snabbare CI

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-29. Efter milstolpen kör CI testsviten parallellt, PHPStan med en resultatcache och Pint bara mot PR:ens filer. En implementations-PR bör ta omkring 4 minuter i stället för 8½. Agentmaskinen kör `composer test`, `composer lint` och `composer analyse` precis som förut. Besluten står i [[ADR-0107 Snabbare CI utan att belasta agentmaskinen]].

**Ordningen:** en rak följd, 555, 556. Båda ändrar `ci.yml`. 557 ändrar bara `composer.json` och kan komma när som helst efter docs-issuen. Docs-issuen är GitHub #1869 (557 har docs-issuen #1898). Issuerna är skapade i GitHub (#1870–#1871 och #1899) och sammanfattade här. GitHub-issuerna är bindande.

**Efter milstolpen** mäts tiden igen. Ett urval av prov utifrån täckningen tas upp bara om CI fortfarande är för långsam (ADR-0107 § Medvetet utanför).

---

### 555. CI kör testsviten parallellt

GitHub #1870. Efteråt kör steget `Tester` i `ci.yml` `php artisan test --parallel` för en vanlig PR. Prov som skriver till en fast sökväg under `storage/` isoleras med `ParallelTesting::token()` bara när token finns. `composer test` är oförändrat. Lägger till dev-paketet `brianium/paratest`.

**Läs:** [[ADR-0107 Snabbare CI utan att belasta agentmaskinen]] Riktning 1, 2 och 5

**Axlar:** `ambiguity` high · `blast_radius` cross-module · `risk_class` none

**Användartext:** —

**Beror på:** docs-issuen #1869

### 556. PHPStan med cache och Pint mot diffen i CI

GitHub #1871. Efteråt återställer `ci.yml` PHPStans resultatcache före *Statisk analys*, `mariadb.yml` värmer den på `main`, och *Kodstandard* kör Pint bara mot PR:ens filer, utom när `pint.json` eller `composer.lock` ändras. Composer-skripten är oförändrade.

**Läs:** [[ADR-0107 Snabbare CI utan att belasta agentmaskinen]] Riktning 3, 4 och 5

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 555

### 557. Composers tidsgräns för testsviten är 900 s

GitHub #1899. Efteråt är `config.process-timeout` i `composer.json` 900 i stället för 300. Gränsen är ändlig, och skarvarna `--shard=1/2` och `--shard=2/2` står kvar. `TestsvitensTidsgransTest` låser 900, att gränsen inte är avstängd och att sviten är delad.

**Läs:** [[ADR-0107 Snabbare CI utan att belasta agentmaskinen]] Riktning 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** docs-issuen #1898
