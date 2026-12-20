"""Prompterna och svarsformen för granskare och arkitekt."""
from .konfig import PR_KROPP_FIL, UNDANTAGSMARKOR, omfangsruta

KROPPSINSTRUKTION = f"""

När du är klar: skriv PR-beskrivningen till filen {PR_KROPP_FIL} i arbetsträdets rot
(kön läser den och tar bort den). Tre rubriker, i den här ordningen, skrivna för en
granskare som inte sett ditt arbete:

## Sammanfattning
Vilka filer som ändrades och varför, vilka av issuens numrerade beslut som följdes, och
varje avvikelse med skäl. Ett befintligt prov under tests/ som namnger en fil i 'In scope'
följer med rutan och nämns här. I läget `spårad` deklareras övriga filer utanför rutan här,
under en rad som är exakt `Utanför rutan:` följd av ett kodblock med en sökväg per rad.

## Frågor och antaganden
Står svaret inte i issuens läslista: skriv frågan här i stället för att gissa i koden, och
lista varje antagande du ändå gjort. Behöver du en fil utanför 'In scope' i läget `fast`:
lämna den orörd och fråga här. 'Inga.' är ett giltigt svar.

## Processnotering
En rad: vad kostade mer än det borde? 'Inget.' är giltigt, men skriv det.

Git och gh är spärrade för dig - kön committar, pushar och öppnar PR:en."""

SCOPE_REGEL = """Omfångsrutan är bindande och prövas av CI. Ett befintligt prov under tests/ som
namnger en fil i 'In scope' följer med rutan. Står issuen i läget `fast` och du behöver en
annan fil: lämna den orörd och fråga under '## Frågor och antaganden'. I läget `spårad`:
ändra filen och deklarera den under 'Utanför rutan:' i PR-beskrivningen."""


def bygg(issue_kropp, omfangsnotis, tidigare_fel):
    p = f"Lös följande issue för vårt projekt.\n\n{issue_kropp}{omfangsnotis}\n\n{SCOPE_REGEL}"
    if tidigare_fel:
        p += f"\n\n=== TIDIGARE FÖRSÖK FÖLL ===\n{tidigare_fel}\nAnalysera felet och rätta koden."
    return p + KROPPSINSTRUKTION


def atgarda(issue_kropp, fynd, kalla):
    return (f"Åtgärda fynden nedan från {kalla} av din lösning på den här issuen. Ändra bara "
            f"det som krävs för fynden.\n\n=== ISSUEN ===\n{issue_kropp}\n\n=== FYND ===\n{fynd}\n\n"
            f"{SCOPE_REGEL}\n\nGäller ett fynd PR-beskrivningen: skriv hela den nya beskrivningen "
            f"till {PR_KROPP_FIL} med samma tre rubriker. Rör den inte annars.\n"
            "Git och gh är spärrade för dig - kön committar och pushar.")


GRANSKNINGSSCHEMA = {
    "type": "object",
    "properties": {
        "utfall": {"type": "string", "enum": ["godkänd", "omtag", "eskalera", "issue-fel"]},
        "utlatande": {"type": "string", "description": "Vad du granskade och varför du kom fram till utfallet."},
        "fynd": {"type": "array", "items": {"type": "string"},
                 "description": "Konkreta fynd implementeraren kan åtgärda utan att fråga."},
        "iakttagelser": {"type": "array", "items": {"type": "string"},
                         "description": "Det du noterat som inte är fynd. Påverkar inte utfallet. Får vara tom."},
        "uppfoljningar": {"type": "array", "items": {
            "type": "object",
            "properties": {"rubrik": {"type": "string"},
                           "beskrivning": {"type": "string"}},
            "required": ["rubrik", "beskrivning"]},
            "description": "Fel eller luckor som PR:en avslöjar men som kräver en egen issue. Får vara tom."},
        "fragor": {"type": "array", "items": {
            "type": "object",
            "properties": {"fraga": {"type": "string"}, "svar": {"type": "string"},
                           "kraver_arkitekt": {"type": "boolean"}},
            "required": ["fraga", "svar", "kraver_arkitekt"]}},
    },
    "required": ["utfall", "utlatande", "fynd", "iakttagelser", "uppfoljningar", "fragor"],
}


_OMGRANSKNINGSREGEL = """

=== DETTA ÄR EN OMGRANSKNING ===
PR:en har granskats förut. Pröva om de förra fynden är åtgärdade och om ändringen sedan
förra granskningen bär något nytt fel. Hela diffen står med för sammanhangets skull.
Ett fynd får ge `omtag` bara om (a) ett förra fynd inte är åtgärdat, eller (b) felet ligger
i en rad som ändrats sedan förra granskningen. Andra nya iakttagelser skriver du i
`iakttagelser`. De påverkar inte utfallet. Ett säkerhetsfel eller risk för dataförlust i
oförändrad kod ger `eskalera`, inte `omtag`."""


def granska(issue_kropp, diff, pr_kropp, arkitektsvar, forra_fynd="", delta=None):
    """`delta` är diffen sedan förra granskningen; är den None granskas allt."""
    forra, regel = "", ""
    if delta is not None:
        forra = ("\n\n=== FÖRRA GRANSKNINGENS FYND ===\n"
                 f"{forra_fynd or '(förra granskningen lämnade inga fynd)'}"
                 "\n\n=== ÄNDRAT SEDAN FÖRRA GRANSKNINGEN ===\n"
                 f"{delta or '(inga ändrade rader)'}")
        regel = _OMGRANSKNINGSREGEL
    tidigare = f"\n\n=== ARKITEKTENS SVAR I TRÅDEN ===\n{arkitektsvar}" if arkitektsvar else ""
    las = omfangsruta.avsnitt(issue_kropp, "Läs").strip() or "(issuen har ingen läslista)"
    return f"""Granska PR:en nedan mot issuen, som är kontraktet. Lita inte på PR-beskrivningens
redogörelse för vad koden gör - läs diffen. Ändra inga filer.

=== ISSUEN ===
{issue_kropp}

=== LÄSLISTAN ===
{las}

=== PR-BESKRIVNINGEN ===
{pr_kropp}

=== DIFFEN ===
{diff}{forra}{tidigare}

=== SÅ HÄR GRANSKAR DU ===
0. Öppna och läs varje dokument i läslistan innan du bedömer något. Du står i repot: en
   `[[Namn]]` är Obsidian-länken till docs/**/Namn.md, och `§ Rubrik` eller "Riktning N"
   anger avsnittet. Pröva besluten och Klart när mot dokumenten, inte mot PR-beskrivningen
   eller issuens sammanfattning av dem. Skriv i utlåtandet vilka dokument du läste.
1. Gå igenom issuens 'Klart när'-punkter en och en och peka ut det namngivna test som bevisar
   var och en. En punkt utan test är ett fynd.
2. Kontrollera att issuens numrerade beslut följs, och att varje avvikelse är motiverad.
3. Omfångsrutan ägs av CI (omfangsruta.py), inte av dig. En fil utanför 'In scope' nämner du
   på en rad i utlåtandet; den påverkar inte utfallet. Beställ aldrig en ändring i en fil
   utanför rutan.
4. Sedan det vanliga: säkerhet, samtidighet, felhantering, datamodell.
5. Svara på varje punkt under '## Frågor och antaganden' i PR-beskrivningen (fältet `fragor`,
   tomt om avsnittet är 'Inga.'). `kraver_arkitekt` är sant när svaret varken står i issuen
   eller läslistan, och alltid när implementeraren ber om undantag från omfångsrutan. Två
   sorters filer är inte en undantagsbegäran: ett befintligt prov som namnger en fil i
   'In scope', och i läget `spårad` en fil deklarerad under 'Utanför rutan:'.
6. Det du noterar som inte är ett fynd, till exempel något som issuens egna föreskrifter ger
   upphov till, skriver du i `iakttagelser` (tom lista om inget). De påverkar inte utfallet.
7. Det som kräver en egen issue skriver du i `uppfoljningar`: ett fel eller en lucka som
   PR:en avslöjar men som ligger utanför issuens omfång. Det gäller också när implementeraren
   under Frågor och antaganden föreslår en egen issue och du håller med. Något som
   implementeraren kan åtgärda i rutan är ett fynd, inte en uppföljning. Samma sak ska inte
   stå både i `iakttagelser` och i `uppfoljningar`. Varje post har en `rubrik` (en mening)
   och en `beskrivning` (vad som är fel, var, och varför det inte hör till den här PR:en).
   En tom lista är det vanliga svaret.

Utfall:
- `godkänd`: inga fynd kvar.
- `omtag`: fynd som implementeraren kan åtgärda i koden. Lista dem i `fynd`.
- `eskalera`: något kräver ett arkitekturbeslut som varken issuen eller läslistan ger.
- `issue-fel`: issuen säger emot sig själv eller går inte att genomföra som skriven.{regel}"""


ARKITEKTSCHEMA = {
    "type": "object",
    "properties": {
        "svar": {"type": "string", "description": "Ditt svar, konkret nog att agera på."},
        "kraver_kodandring": {"type": "boolean"},
        "undantag": {"type": "array", "items": {"type": "string"},
                     "description": "Sökvägar utanför omfångsrutan du beviljar. Tom om inga."},
    },
    "required": ["svar", "kraver_kodandring", "undantag"],
}

_ARKITEKTROLL = """Du är projektets arkitekt. Svara direkt och konkret, med hänvisning till rätt
ADR eller Datamodell-fil, så att en implementerare kan agera utan att fråga igen. Du står i
repot och får läsa docs/. Ändra inga filer.

Behöver svaret en fil utanför issuens omfångsruta: lista den i `undantag` (bevilja aldrig fler
än svaret kräver). `kraver_kodandring` är sant när koden i PR:en måste ändras."""


def arkitekt(issue_kropp, diff, fraga):
    return (f"{_ARKITEKTROLL}\n\n=== ISSUEN ===\n{issue_kropp or '(PR:en pekar inte ut någon issue.)'}"
            f"\n\n=== DIFFEN ===\n{diff}\n\n=== FRÅGAN ===\n{fraga}")


def arkitektkommentar(rubrik, svar, markor):
    """Kommentaren med arkitektens svar, i den form omfangsruta.py läser."""
    text = f"### {rubrik}\n{svar['svar'].strip()}"
    if svar.get("undantag"):
        text += f"\n\n{UNDANTAGSMARKOR}\n```\n" + "\n".join(svar["undantag"]) + "\n```"
    return f"{text}\n\n{markor}"
