# ADR-0134 Ordningen i listor och bokstäverna i sökningen

**Status:** Antagen 2026-12-22 · Bygger på [[ADR-0114 Format för tal och datum]] · Kompletterar [[ADR-0122 Relevans i sökningen]] · [[ADR-index]]

## Kontext

Databasen jämför text med `utf8mb4_unicode_ci`, där *å* och *ä* är lika med *a* och *ö* är lika med *o*. Tony såg 2026-12-22 att *Ångpanna* därför står bland A i stället för efter Z. Det gäller nästan alla listor som sorteras på namn, inte bara sökningen. Listor som sorteras i PHP följer i stället teckenkoderna, så samma namn kan stå på olika ställen i två listor.

Samma likhet gör att *får* hittar *far*. Det är bra för den som skriver *angpanna*, men en träff med rätt bokstäver kan hamna efter en med fel.

## Beslut

Tony godkände riktningen 2026-12-22. Tekniken är utformad av Claude.

### 1. Ordningen följer användarens format

| `format_locale` | Ordning |
|---|---|
| `sv-SE`, `fi-FI` | svensk: å, ä, ö efter z |
| `nb-NO`, `da-DK` | dansk: æ, ø, å efter z |
| `es-ES` | spansk: ñ efter n |
| övriga | den internationella, som förut |

Har användaren inte valt format avgör appens språk: svenska ger svensk ordning, engelska den internationella. Servern läser aldrig webbläsarens språk ([[ADR-0114 Format för tal och datum]] § 2), så en användare med appen på engelska väljer svensk ordning genom att välja det svenska formatet i profilen.

### 2. Regeln bor på ett ställe

`App\Support\Sort\NameOrder` väljer ordningen, både för en fråga i databasen och för en samling i PHP. Ett prov stoppar en ny lista som sorterar ett namn utan den. Kolumnernas egen teckenordning ändras inte.

### 3. Sidbrytningen följer samma ordning

En markör som bär ett namn jämförs med samma ordning som listan sorteras i. Annars kan *Visa fler* hoppa över eller upprepa en rad.

### 4. Sökningen hittar lika mycket som förut

*får* hittar fortfarande *far*, och *angpanna* hittar *Ångpanna*. Innehåller sökordet en bokstav utanför a–z kommer träffar med exakt de bokstäverna före de andra, oavsett rang. Inom varje grupp gäller rangen i [[ADR-0122 Relevans i sökningen]] § 3.

## Konsekvenser

- Databasen kan inte läsa ordningen ur ett index när den väljs per fråga. Listorna är små, en container eller ett konto i taget, så det märks inte.
- Två namn som databasen räknar som lika i ett unikt index, till exempel taggarna *får* och *far*, krockar som förut.

## Alternativ

**Byta teckenordning på hela databasen.** Alla tabeller måste byggas om, ordningen blir svensk för alla och reglerna för vilka namn som är lika ändras.

**Bara hitta exakta bokstäver.** Då hittar den som skriver utan prickar ingenting.
