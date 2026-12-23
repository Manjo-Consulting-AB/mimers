# ADR-0135 Inställningarnas indelning

**Status:** Antagen 2026-12-23 · Ändrar platsen för familjesidan i [[ADR-0128 Pro+ Familj]] och för raderingen i [[ADR-0045 Radering av konto och person]] · Bygger på [[ADR-0085 Profilen bär personkontot]] · [[ADR-index]]

Tony 2026-12-23: Plan och Familj hör ihop och ska ligga under samma rad. Tony godkände också resten av förslaget. Detaljerna är utformade av Claude, och Tony har inte godkänt dem punkt för punkt.

## Kontext

Inställningsmenyn har vuxit till tio rader utan indelning. Familj är en egen rad, fast Pro+ och Familj är samma plan. För den som saknar Pro+ är sidan bara en mening och en länk till Plan. Exporten av kontot ligger på Profil och raderingen på Säkerhet, så den som raderar ser inte att det går att exportera först.

## Beslut

### 1. Menyn har tre grupper

| Grupp | Rader |
|---|---|
| You / Du | Profile, Security, Notifications |
| Account / Konto | Plan, Storage, Templates, Transfers |
| Connections / Kopplingar | Agents, Webhooks |

Grupperna har synliga rubriker, också i den hopfällda menyn på mobilen. Adresserna ändras inte.

### 2. Familjen är ett avsnitt på plansidan

Avsnittet ligger direkt efter *Nuvarande plan*. `/settings/family` leder vidare dit, eftersom skickade mejl länkar till adressen. En medlem ser vem som betalar i stället för ett pris. Lagring är kvar som egen sida, för där städar man filer.

Förklaringen av nedgraderingen är hopfälld, utom när kontot är fryst eller ligger över gränsen för Free.

### 3. Säkerhet handlar om inloggningen först

Lösenord, tvåfaktor och passkeys ligger i följd, och betrodda kontakter ligger sist. Notisen om en begäran från en betrodd kontakt leder direkt till avsnittet.

### 4. Profil samlar det som hör ihop

Ordningen är profilbild, namn, språk och region, personkonto, e-postadress, dashboardens bild och sist *Your data* / *Dina data* med exporten före raderingen. Raderingens steg och spärrar ändras inte.

## Alternativ

**Behålla Familj som egen rad och visa den bara för Pro+.** Valdes bort: en medlem skulle fortfarande se planen på en sida och vem som betalar på en annan.

**Slå ihop också Lagring med Plan.** Valdes bort: sidan blir för lång, och städningen är ett eget arbete.

Se [[M188 Inställningarna i ordning]].
