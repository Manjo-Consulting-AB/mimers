#!/usr/bin/env python3
"""Läser en issue mot ruttabellen och pekar ut filer rutan saknar.

Steg 3 i svaret på issue 83 (PR #392). De två första stegen — omfångsläget
`spårad` och att granskningen slutar döma om rutan — gör en trasig ruta
billigare att leva med. Den här filen försöker i stället låta bli att skriva
den trasiga rutan: den körs av kön INNAN implementationssessionen startar, och
säger vad rutan verkar sakna medan det fortfarande kostar en kommentar att
rätta, inte tre granskningsvarv.

**Varför en ruta för en designissue blir fel** står i omfangsruta.py: rutan
skrivs ur valvet, och valvet vet vilka filer som finns — inte vilken av dem som
serverar en skärm. Den kopplingen står i `routes/`, och den går att läsa
maskinellt. Issue 83:s ruta listade `ContainerController.php`; rutten
`GET /containers/{container}` bärs av `ItemController::index()`.

Två halvor, med olika säkerhet:

1. **Den mekaniska.** Varje URL, ruttnamn och sidkomponent issuen faktiskt
   NÄMNER slås upp i ruttabellen, och kontrollern (plus de Inertia-sidor den
   renderar) jämförs med rutan. Deterministiskt: ingen modell, inga
   bedömningar, och den fäller inget — den skriver en rad. Att en nämnd rutt
   bärs av en fil som ligger `Out of scope` är den skarpaste signalen, men inte
   ett bevis: en issue får nämna en rutt som ren destination utan att vilja röra
   den. Därför en rad att läsa, inte en grind att passera.
2. **Den bedömande.** Issue 83:s egen `Klart när`-punkt — "att öppna en
   container sätter sessionsnyckeln" — nämner ingen rutt alls, och den
   mekaniska halvan hade därför gått förbi den. Vilken fil som utför "att öppna
   en container" är en bedömning, alltså en modell, inte ett skript. Den här
   filen bygger frågan (`bygg_modellfraga`) och verifierar svaret
   (`fynd_ur_modellsvar`); själva anropet görs av kön (ko/flode.py), som
   äger modellanropen. Modellen föreslår, skriptet kontrollerar: en fil som
   inte finns på disk eller som redan täcks av rutan kastas. Frågan binder inte
   modellen till ruttabellen, och det är med flit: PR #398 (issue 84) föll på tre
   filer, varav två — `app/Actions/Container/CreateContainer.php` och
   `resources/js/data/categoryPresets.js` — inte serverar någon URL och alltså
   inte står i tabellen. Precisionen kommer ur att svaret verifieras mot
   filsystemet, inte ur att frågan är snäv.

Ett tredje, lika mekaniskt villkor kom ur M66-retron (2026-11-20): en ny
notistyp. PR #1422 (issue 406, `agent.deleted`), PR #1448 (issue 412,
`versioning.skipped`) och PR #1425 (issue 409, `agent.access_lost`) rörde
samma sju filer — modellen, `NotificationPreferences`, `NotificationTarget`,
`lang/en/notiser.php`, mejlmallen, `NotificationRow.vue` och `SprakTest` — och
rutan missade dem i alla tre; i 406 kostade det åtta deklarationer. Villkoret
(`notistypfynd`) är att ett bakåtciterat `x.y` är en ny notistyp när fyra
mekaniska led håller med: formen är `x.y` och inte en filändelse, modellen
(`app/Models/Notification.php`) har den inte som `TYPE_`-konstant, issuen talar
om notiser (eller så är namnrymden en modellen redan använder), och appens egen
källkod känner inte igen den. De två sista leden är det som skiljer den från
allt annat en issue skriver `x.y` om: ruttnamn, felkoder, kolumnnamn,
språknycklar och filnamn står redan i koden, och en deploy-issue som nämner
`os.symlink` talar inte om notiser. Mätt mot repots ~400 issuekroppar
2026-11-20 gav villkoret 14 träffar; formen och modellens konstanter allena
hade gett 44, och med källkodsledet men utan notisordet 39.

Därtill läslistan (`lasfynd`, M21-retron): det `Läs` pekar på slås upp i
trädet kön grenar ur. En ADR som ligger på en omergad gren, eller en rubrik
som aldrig fanns, syns då före sessionen och inte i dess frågeavsnitt.

Linten upplyser, men i läget `fast` stoppar den kön när rutan bevisligen säger
emot issuen (`stoppar`, M124): en Out of scope-motsägelse, en ny notistyp vars
kedja saknas i rutan, eller `cross-module`. I läget `spårad` går det att
deklarera sig till en fil, så där är linten fortfarande bara en upplysning.
Modellfynden, som är en bedömning, stoppar aldrig — en felaktig bedömning får
inte kosta en byggares tid.

Ruttfilerna skriver sina URI:er i full längd (inga `Route::prefix`-grupper i
det här repot per 2026-09-18, bara `middleware()->group`), så parsningen kan
vara enkel. Skulle en prefixgrupp införas kommer rutterna i den att ha fel URI
här — då är det den här docstringen som ljuger, och `rutter()` som ska lagas.
`routes/api.php` serveras under `/api`, satt i bootstrap/app.php.

Körs av kön (.github/scripts/ko/flode.py), och för hand medan en issue
skrivs:
    python3 .github/scripts/omfangslint.py --issue 387
    python3 .github/scripts/omfangslint.py --fil issue.md
"""
import argparse
import json
import os
import re
import subprocess
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import omfangsruta as o

REPO_ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

RUTTFILER = (("routes/web.php", ""), ("routes/api.php", "/api"))

# Route::get('/uri', [X::class, 'metod']) och Route::get('/uri', X::class).
# Verben räknas upp i stället för \w+ - `Route::middleware(...)` och
# `Route::redirect(...)` ska inte läsas som rutter till en kontroller.
RUTTRAD = re.compile(
    r"Route::(?P<metod>get|post|put|patch|delete|options|any|match)\(\s*"
    r"'(?P<uri>[^']*)'\s*,\s*"
    r"(?:\[\s*(?P<klass>[A-Za-z_]\w*)::class\s*,\s*'(?P<action>[^']+)'\s*\]"
    r"|(?P<invokerbar>[A-Za-z_]\w*)::class)",
)
NAMN = re.compile(r"->name\('([^']+)'\)")
IMPORT = re.compile(r"^use\s+(App\\[\w\\]+);", re.MULTILINE)
INERTIA = re.compile(r"Inertia::render\(\s*'([^']+)'")
# Sökvägsliknande tokens i issuen: /settings/security, /containers/{container}.
URL_I_TEXT = re.compile(r"(?<![\w/])(/[a-z0-9][a-z0-9\-/]*(?:\{[a-z_]+\}[a-z0-9\-/]*)*)")
# Ruttnamn står alltid i bakåtcitat i issuerna: `containers.show`.
NAMN_I_TEXT = re.compile(r"`([a-z][a-z0-9_-]*(?:\.[a-z0-9_-]+)+)`")
KLART_NAR_PUNKT = re.compile(r"^\s*-\s*\[[ xX]\]\s*(.+?)\s*$", re.MULTILINE)

# Filerna en notistyp rör, i den ordning M66-retron listade dem. Det är inte
# en gissning: PR #1422 (406), #1448 (412) och #1425 (409) ändrade alla sju,
# och bara den mellersta hade dem i rutan. Glöms `NotificationRow.vue` visas
# notisen med reservtexten i klockan - det hände 409.
NOTISTYP_FILER = (
    "app/Models/Notification.php",
    "app/Support/Notification/NotificationPreferences.php",
    "app/Support/Notification/NotificationTarget.php",
    "lang/en/notiser.php",
    "resources/views/mail/notification.blade.php",
    "resources/js/components/NotificationRow.vue",
    "tests/Feature/Frontend/SprakTest.php",
)
NOTISTYP_MODELL = "app/Models/Notification.php"
NOTISTYP_KONSTANT = re.compile(r"const\s+TYPE_[A-Z0-9_]+\s*=\s*'([^']+)'")
# En notistyp skrivs `x.y`: två ord, båda minst två tecken. Formen utesluter
# platshållaren `x.y` i den här issuen, versionsnummer (`v1.2`) och JSON-nycklar
# (`data.0`), som annars hade varit kandidater.
NOTISTYP_I_TEXT = re.compile(r"`([a-z][a-z0-9_-]+)\.([a-z][a-z0-9_-]+)`")
# En issue som introducerar en notistyp talar om notiser; gör den inte det är
# ett okänt `x.y` något annat - en symbol ur ett annat språk (`os.symlink`,
# `shutil.rmtree`) eller en platshållare. Undantaget är namnrymder modellen
# redan använder, som `agent.example`: de räknas som notistyper utan stödord.
NOTISORD = re.compile(r"notis|notifikation|notification", re.IGNORECASE)
# `ci.yml`, `composer.json`, `kon.py`, `staging.yml`: en
# filändelse är inget notistypnamn, hur mycket den än liknar `x.y`.
FILANDEL = frozenset((
    "php", "vue", "js", "ts", "tsx", "jsx", "md", "yml", "yaml", "json", "css",
    "sh", "py", "txt", "lock", "xml", "sql", "ini", "conf", "env", "html",
    "svg", "scss", "neon", "nix", "png", "jpg", "jpeg", "gif", "pdf", "jsonl",
    "log", "toml", "cjs", "mjs", "csv", "zip", "gz",
))
# Källkoden en ny notistyp måste vara okänd för. Det är det ledet som skiljer
# den från ruttnamn (`containers.show`), felkoder (`agent.forbidden`),
# kolumnnamn (`container.currency`) och språknycklar (`create.heading`) - alla
# skrivs `x.y`, alla står redan i koden, och ingen av dem är en notistyp.
# Retro M69-M99 (2026-11-28): fyra falska larm (PR #1547, #1550, #1556, #1605)
# kom av att issuen själv använde `x.y` som felkod, ruttnamn eller kolumn.
# Ett `x.y` är ingen ny notistyp när varje förekomst står i ett sådant
# sammanhang: en rad med `"code"`, felkod, error code eller ordet code; en rad
# med route('..'), rutt eller route; eller (tillägg, issue 1520) en rad om en
# kolumn eller migration. En enda förekomst utan sammanhang håller typen kvar.
# Undantagen (arkitektsvar på #1796) bygger alla på att issuen själv visar att
# `x.y` är något annat än en notistyp, och gäller bara raden de står på:
#   - felkod:   `"code"`, felkod, error code, code, `nekas med`, `denied with`
#               eller en 4xx-status på raden - en felkod är ingen händelse.
#   - ruttnamn: route(..), rutt, route, eller namn i ruttabellen.
#   - `_at`:    `y` slutar på `_at` - en tidsstämpel, aldrig ett particip.
#   - kolumn:   kolumn, column, migration, tabell, table på raden (ordgräns).
#   - nekande:  "inte en notistyp", "not a notification", "ingen ny notis".
#   - sökväg:   `/` direkt före eller efter namnet, eller en filändelse efter.
#   - säkerhetslogg: säkerhetslogg, security_log, audit_log eller händelselogg -
#               en händelse i loggen, inte en notistyp.
# Regel 3 gäller över alla: `agent.deleted` (#1422) och `versioning.skipped`
# (#1448) ger fortfarande rader (fixtures/issue-1393.md, issue-1405.md).
FELKODSRAD = re.compile(
    r"\"code\"|felkod|error code|\bcode\b|nekas med|denied with|\b4\d\d\b",
    re.IGNORECASE,
)
RUTTNAMNSRAD = re.compile(r"route\(|\brutt|\broute", re.IGNORECASE)
KOLUMNRAD = re.compile(r"\bkolumn|\bcolumn|\bmigration|\btabell|\btable\b", re.IGNORECASE)
# Issuen säger själv att det inte är en notistyp (issue 1582), eller använder
# namnet som sista segment i en sökväg (`/help/context/container.sharing`).
NEKARAD = re.compile(
    r"inte\s+(?:en\s+)?notistyp|not\s+(?:a\s+)?notification|ingen\s+ny\s+notis",
    re.IGNORECASE,
)
SAKERHETSLOGG_RAD = re.compile(
    r"säkerhetslogg|security_log|audit_log|händelselogg", re.IGNORECASE
)
SOKVAGSFILANDELSER = "php|vue|md|js|json|yml|yaml"
DATAMODELLKATALOG = os.path.join("docs", "Datamodell")
RUBRIKRAD = re.compile(r"^#{1,6}\s+(.+?)\s*$")
KALLKATALOGER = ("app", "routes", "database", "lang", "resources", "config")
KALLANDELSER = (".php", ".js", ".ts", ".tsx", ".jsx", ".vue", ".json", ".css",
                ".xml", ".yml", ".yaml", ".neon")


class Rutt:
    def __init__(self, metod, uri, klass, action, namn, fil, sidor):
        self.metod = metod
        self.uri = uri
        self.klass = klass
        self.action = action
        self.namn = namn
        self.fil = fil
        self.sidor = sidor

    def __repr__(self):
        return f"<{self.metod.upper()} {self.uri} -> {self.fil}::{self.action or '__invoke'}>"

    def filer(self):
        return [self.fil] + list(self.sidor)


def klassfil(fqcn: str) -> str:
    """`App\\Http\\Controllers\\ItemController` -> `app/Http/Controllers/ItemController.php`."""
    delar = fqcn.split("\\")
    return os.path.join("app", *delar[1:]) + ".php"


def inertiasidor(controllerfil: str, rot: str) -> list[str]:
    """Sidkomponenterna kontrollern renderar, som sökvägar under resources/js/pages.

    Sidnamnet är kontraktet mellan rutten och komponenten (routes/web.php säger
    det själv i sin ingress), så en issue som ändrar vad en skärm visar rör
    nästan alltid båda - och rutan behöver därför nämna båda.
    """
    absolut = os.path.join(rot, controllerfil)
    if not os.path.exists(absolut):
        return []
    with open(absolut, encoding="utf-8") as f:
        innehall = f.read()
    sidor = []
    for namn in dict.fromkeys(INERTIA.findall(innehall)):
        sokvag = f"resources/js/pages/{namn}.vue"
        if os.path.exists(os.path.join(rot, sokvag)):
            sidor.append(sokvag)
    return sidor


def rutter(rot: str = REPO_ROOT) -> list[Rutt]:
    """Ruttabellen, läst statiskt ur routes/*.php.

    Statiskt och inte `php artisan route:list --json`: linten ska gå att köra
    innan `composer install`, utan .env och utan APP_KEY - alltså också i en
    fräsch worktree och i CI. Priset är att formerna nedan måste kännas igen en
    och en; vinsten är att den inte kan falla på att appen inte startar.
    """
    tabell: list[Rutt] = []
    for relativ, prefix in RUTTFILER:
        absolut = os.path.join(rot, relativ)
        if not os.path.exists(absolut):
            continue
        with open(absolut, encoding="utf-8") as f:
            kalla = f.read()

        importer = {fqcn.split("\\")[-1]: fqcn for fqcn in IMPORT.findall(kalla)}
        sidcache: dict[str, list[str]] = {}

        for traff in RUTTRAD.finditer(kalla):
            klass = traff.group("klass") or traff.group("invokerbar")
            fqcn = importer.get(klass)
            if not fqcn:
                continue
            fil = klassfil(fqcn)
            if fil not in sidcache:
                sidcache[fil] = inertiasidor(fil, rot)

            # Namnet står på samma sats, alltså före nästa Route::-anrop.
            svans = kalla[traff.end():traff.end() + 400]
            nasta = svans.find("Route::")
            if nasta != -1:
                svans = svans[:nasta]
            namntraff = NAMN.search(svans)

            uri = traff.group("uri")
            if not uri.startswith("/"):
                uri = "/" + uri
            tabell.append(Rutt(
                metod=traff.group("metod"),
                uri=(prefix + uri).rstrip("/") or "/",
                klass=klass,
                action=traff.group("action"),
                namn=namntraff.group(1) if namntraff else None,
                fil=fil,
                sidor=sidcache[fil],
            ))
    return tabell


def _nyckel(uri: str) -> str:
    """URI:n med parameternamnen borttagna, så `/c/{container}` och `/c/{id}`
    jämförs som samma rutt - issuen skriver sällan av parameternamnet exakt."""
    return re.sub(r"\{[^}]*\}", "{}", uri.rstrip("/")) or "/"


def namnda_rutter(kropp: str, tabell: list[Rutt]) -> list[tuple[str, Rutt]]:
    """(referensen som stod i issuen, rutten den syftar på) - utan dubletter."""
    trafffar: list[tuple[str, Rutt]] = []
    sedda: set[tuple[str, int]] = set()

    per_uri: dict[str, list[Rutt]] = {}
    per_namn: dict[str, Rutt] = {}
    for rutt in tabell:
        per_uri.setdefault(_nyckel(rutt.uri), []).append(rutt)
        if rutt.namn:
            per_namn[rutt.namn] = rutt

    for url in dict.fromkeys(URL_I_TEXT.findall(kropp)):
        for rutt in per_uri.get(_nyckel(url), []):
            if (url, id(rutt)) not in sedda:
                sedda.add((url, id(rutt)))
                trafffar.append((url, rutt))

    for namn in dict.fromkeys(NAMN_I_TEXT.findall(kropp)):
        rutt = per_namn.get(namn)
        if rutt and (namn, id(rutt)) not in sedda:
            sedda.add((namn, id(rutt)))
            trafffar.append((namn, rutt))

    return trafffar


def notistyper_i_modellen(rot: str = REPO_ROOT) -> set[str]:
    """Värdena på `TYPE_`-konstanterna i app/Models/Notification.php.

    Modellen har medvetet ingen `TYPES`-lista (issue 30 § Beslut 4), så
    konstanterna är den enda samlade sanningen om vilka typer som finns.
    Saknas filen - en fräsch worktree där allt ännu inte är utcheckat - blir
    svaret tomt, och då kan ingen nämnd typ kännas igen. Det är rätt håll att
    fela åt: en rad för mycket kostar en läsning, en rad för litet kostar en
    deklaration.
    """
    sokvag = os.path.join(rot, NOTISTYP_MODELL)
    if not os.path.exists(sokvag):
        return set()
    with open(sokvag, encoding="utf-8") as f:
        return set(NOTISTYP_KONSTANT.findall(f.read()))


def kalltexten(rot: str = REPO_ROOT) -> str:
    """Appens egen källkod som en enda text.

    Används bara för att avgöra om ett `x.y` issuen nämner redan finns i koden
    i någon annan roll. Läses i ett svep först när det finns kandidater, och
    bara ur de kataloger som bär appens beteende - docs/ står utanför med
    flit: valvet beskriver typer som ännu inte är byggda, och en notistyp
    skriven i en ADR är fortfarande en ny notistyp.
    """
    bitar: list[str] = []
    for katalog in KALLKATALOGER:
        for mapp, _, namn in os.walk(os.path.join(rot, katalog)):
            for n in namn:
                if not n.endswith(KALLANDELSER):
                    continue
                try:
                    with open(os.path.join(mapp, n), encoding="utf-8", errors="replace") as f:
                        bitar.append(f.read())
                except OSError:
                    continue
    return "\n".join(bitar)


def _sokvagsled(namn: str, rad: str) -> bool:
    """`x.y` ingår i en sökväg: `/` före eller efter, eller en filändelse efter."""
    n = re.escape(namn)
    return bool(re.search(rf"/{n}(?![\w.])|(?<![\w.]){n}/|(?<![\w.]){n}\.(?:{SOKVAGSFILANDELSER})\b", rad)
                or re.search(rf"/{n}(?=[`'\s]|$)", rad))


def _forklarad_av_sammanhang(namn: str, kropp: str, ruttnamn: set[str]) -> bool:
    """Sant när varje rad som nämner `namn` ger det en annan roll än notistyp."""
    # `user.totp_confirmed_at`: en tidsstämpelkolumn, aldrig en händelse (issue 1520).
    if namn in ruttnamn or namn.endswith("_at"):
        return True
    rader = [rad for rad in kropp.splitlines() if f"`{namn}`" in rad or f"'{namn}'" in rad]
    return bool(rader) and all(
        FELKODSRAD.search(rad) or RUTTNAMNSRAD.search(rad)
        or KOLUMNRAD.search(rad) or NEKARAD.search(rad)
        or SAKERHETSLOGG_RAD.search(rad) or _sokvagsled(namn, rad)
        for rad in rader
    )


def datamodellens_kolumner(rot: str = REPO_ROOT) -> set[str]:
    """`tabell.kolumn` för varje kolumn under docs/Datamodell/ (issue #3000).

    Ett avsnitt hör till tabellen rubriken namnger och slutar vid nästa rubrik.
    Bara tabellerna med `Kolumn` först i huvudet räknas, så att felkoder och
    värdelistor i samma avsnitt inte blir kolumner. En rad får bära flera:
    `| created_at, updated_at |`. Saknas katalogen blir svaret tomt, och då
    står larmet kvar - samma håll att fela åt som i `notistyper_i_modellen`.
    """
    kolumner: set[str] = set()
    for mapp, _, namn in os.walk(os.path.join(rot, DATAMODELLKATALOG)):
        for n in namn:
            if not n.endswith(".md"):
                continue
            with open(os.path.join(mapp, n), encoding="utf-8") as f:
                rader = f.read().splitlines()
            tabell, i_kolumntabell = None, False
            for rad in rader:
                rubrik = RUBRIKRAD.match(rad)
                if rubrik:
                    tabell, i_kolumntabell = rubrik.group(1).strip("`"), False
                elif not rad.startswith("|"):
                    i_kolumntabell = False
                else:
                    cell = rad.split("|")[1].strip()
                    if cell == "Kolumn":
                        i_kolumntabell = True
                    elif i_kolumntabell:
                        kolumner.update(f"{tabell}.{k.strip(' `')}" for k in cell.split(","))
    return kolumner


def nya_notistyper(kropp: str, rot: str = REPO_ROOT) -> list[str]:
    """Notistyperna issuen nämner som modellen inte har som `TYPE_`-konstant.

    Fem filter, i ordning: formen (`x.y`, inte en filändelse), modellens
    konstanter, datamodellens kolumner (`account.discount_code`), att issuen talar om notiser (eller att namnrymden redan är en
    notistypnamnrymd — `agent.example` behöver inget `notis` i kroppen), och
    källkoden. De två sista är det som gör villkoret användbart: utan dem hade
    varje issue som nämner `containers.show`, `agent.forbidden` eller
    `os.symlink` fått sju rader om notiser. Mätt mot repots ~400 issuekroppar
    2026-11-20 gav hela villkoret 14 träffar; formen + konstanterna allena gav
    44 och formen + konstanterna + källkoden 39.
    """
    kandidater = [
        f"{namnrymd}.{handelse}"
        for namnrymd, handelse in dict.fromkeys(NOTISTYP_I_TEXT.findall(kropp))
        if handelse not in FILANDEL
    ]
    kanda = notistyper_i_modellen(rot)
    kandidater = [namn for namn in kandidater if namn not in kanda]
    if kandidater:
        kolumner = datamodellens_kolumner(rot)
        kandidater = [namn for namn in kandidater if namn not in kolumner]
    if not kandidater:
        return []

    rymder = {namn.split(".")[0] for namn in kanda}
    talar_om_notiser = NOTISORD.search(kropp) is not None
    kandidater = [
        namn for namn in kandidater
        if talar_om_notiser or namn.split(".")[0] in rymder
    ]
    if not kandidater:
        return []

    ruttnamn = {r.namn for r in rutter(rot) if r.namn}
    kandidater = [
        namn for namn in kandidater
        if not _forklarad_av_sammanhang(namn, kropp, ruttnamn)
    ]
    if not kandidater:
        return []

    kod = kalltexten(rot)
    return [namn for namn in kandidater if namn not in kod]


def notistypfynd(kropp: str, innanfor: list[str], utanfor: list[str],
                 rot: str = REPO_ROOT) -> list[str]:
    """Filerna en ny notistyp rör, som rutan inte täcker — en rad per fil.

    En notistyp rör samma sju filer varje gång, och en ruta som glömmer en av
    dem kostar antingen en deklaration eller en notis som visas med
    reservtexten i klockan (PR #1425). Därför skrivs hela listan ut när en typ
    är ny, inte bara den fil som råkade stå i `Klart när`.

    `In scope` räknas som täckning; ligger filen i stället i `Out of scope` är
    det en motsägelse som förtjänar den skarpare formuleringen — samma två
    utfall som den mekaniska halvan ger för rutter.
    """
    nya = nya_notistyper(kropp, rot)
    if not nya:
        return []

    namn = ", ".join(f"`{n}`" for n in nya)
    vad = f"notistypen {namn}" if len(nya) == 1 else f"notistyperna {namn}"
    fynd: list[str] = []
    for fil in NOTISTYP_FILER:
        if any(o.matchar(fil, m) for m in innanfor):
            continue
        traffad_utanfor = [m for m in utanfor if o.matchar(fil, m)]
        if traffad_utanfor:
            fynd.append(
                f"- `{fil}` rörs av {vad}, som issuen nämner men `{NOTISTYP_MODELL}` inte "
                f"känner — men filen ligger **Out of scope** ({', '.join(traffad_utanfor)}). "
                f"En ny notistyp behöver den ändå: ska typen skapas säger issuen emot sig själv."
            )
        else:
            fynd.append(
                f"- `{fil}` rörs av {vad}, som issuen nämner men `{NOTISTYP_MODELL}` inte "
                f"har som `TYPE_`-konstant, och matchar ingen glob i `In scope`."
            )
    return fynd


def mekaniska_fynd(kropp: str, innanfor: list[str], utanfor: list[str],
                   tabell: list[Rutt], rot: str = REPO_ROOT) -> list[str]:
    """Filer som bär något issuen nämner men som rutan inte täcker.

    Två villkor, båda deterministiska: en nämnd rutt (uppslagen i tabellen) och
    en nämnd ny notistyp (se `notistypfynd`). Båda ger rader att läsa, ingen av
    dem fäller något.
    """
    fynd: list[str] = []
    rapporterade: set[str] = set()

    for referens, rutt in namnda_rutter(kropp, tabell):
        for fil in rutt.filer():
            if fil in rapporterade or any(o.matchar(fil, m) for m in innanfor):
                continue
            rapporterade.add(fil)
            traffad_utanfor = [m for m in utanfor if o.matchar(fil, m)]
            vad = f"`{rutt.metod.upper()} {rutt.uri}`" if referens.startswith("/") else f"`{referens}`"
            if traffad_utanfor:
                fynd.append(
                    f"- `{fil}` bär {vad}, som issuen nämner — men filen ligger "
                    f"**Out of scope** ({', '.join(traffad_utanfor)}). Nämns rutten bara som "
                    f"en destination är det i sin ordning; ska beteendet bakom den ändras "
                    f"säger issuen emot sig själv."
                )
            else:
                fynd.append(f"- `{fil}` bär {vad}, som issuen nämner, men matchar ingen glob i `In scope`.")
    return fynd + notistypfynd(kropp, innanfor, utanfor, rot)


def klart_nar_punkter(kropp: str) -> list[str]:
    return [t.strip() for t in KLART_NAR_PUNKT.findall(o.avsnitt(kropp, "Klart när")) if t.strip()]


def ruttabell_text(tabell: list[Rutt]) -> str:
    rader = []
    for rutt in tabell:
        sidor = f" [{', '.join(rutt.sidor)}]" if rutt.sidor else ""
        rader.append(f"{rutt.metod.upper():6} {rutt.uri} -> {rutt.fil}::{rutt.action or '__invoke'}{sidor}")
    return "\n".join(rader)


def bygg_modellfraga(kropp: str, innanfor: list[str], tabell: list[Rutt]) -> str | None:
    """Frågan till modellen: vilken fil utför varje `Klart när`-punkt?

    Medvetet smal. Modellen får inte koden, bara punkterna, rutabellen och
    rutan, och ombeds svara med sökvägar - inte med en bedömning av issuen.
    Ju mindre den har att tycka om, desto mindre finns att hallucinera, och
    fynd_ur_modellsvar() kastar ändå det som inte finns på disk.
    """
    punkter = klart_nar_punkter(kropp)
    if not punkter:
        return None
    punktlista = "\n".join(f"{i}. {text}" for i, text in enumerate(punkter, 1))
    return (
        "Du kontrollerar en issues omfångsruta INNAN någon börjar bygga. Du ska inte "
        "skriva kod, inte bedöma issuen och inte föreslå en lösning.\n\n"
        "Frågan är EN: bär någon av punkterna nedan en fil som inte täcks av rutan?\n\n"
        f"=== KLART NÄR ===\n{punktlista}\n\n"
        f"=== IN SCOPE (globbar) ===\n" + "\n".join(innanfor) + "\n\n"
        f"=== RUTTABELL (URI -> kontrollerfil::metod [Inertia-sidor]) ===\n"
        f"{ruttabell_text(tabell)}\n\n"
        "Gå igenom punkterna en och en och fråga dig vilken BEFINTLIG fil som måste "
        "ändras för att punkten ska bli sann. Är den filen täckt av en glob i In scope: "
        "hoppa över punkten, den är i sin ordning.\n\n"
        "Svara med enbart rader på formen\n"
        "SAKNAS: <sökväg> — punkt <nummer>\n"
        "en per fil, eller ordet INGA om varje punkt täcks av rutan. Ingen annan text.\n"
        "Ruttabellen är din utgångspunkt, inte din gräns: bär punkten en fil som inte "
        "serverar en URL - en Action, en delad datamodul, en komponent - så skriv den, "
        "men bara om du är säker på att den redan finns i repot. Gissa aldrig en sökväg. "
        "Är du osäker på en punkt, hoppa över den: rutan gäller ändå, och grinden "
        "kontrollerar den ändå."
    )


SAKNAS_RAD = re.compile(r"^\s*SAKNAS:\s*`?([^\s`—-]+)`?\s*(?:[—-]\s*(.*))?$", re.MULTILINE)


OUT_OF_SCOPE_MARKOR = "**Out of scope**"


def fynd_ur_modellsvar(svar: str, innanfor: list[str], rot: str = REPO_ROOT,
                       utanfor=()) -> list[str]:
    """Modellens rader, minus allt skriptet kan motbevisa.

    Tre filter, i ordning: filen ska finnas på disk (annars är den gissad),
    den ska inte redan täckas av rutan (modellen läser inte globbar lika noga
    som fnmatch), och samma fil rapporteras en gång. Kvar blir bara påståenden
    som är sanna om filsystemet och falska om rutan - alltså precis de fynd
    linten finns för.
    """
    fynd: list[str] = []
    sedda: set[str] = set()
    for sokvag, motivering in SAKNAS_RAD.findall(svar):
        sokvag = sokvag.strip().strip("`")
        if sokvag in sedda:
            continue
        sedda.add(sokvag)
        if not os.path.exists(os.path.join(rot, sokvag)):
            continue
        if any(o.matchar(sokvag, m) for m in innanfor):
            continue
        svans = f" — {motivering.strip()}" if motivering and motivering.strip() else ""
        traffad_utanfor = [m for m in utanfor if o.matchar(sokvag, m)]
        if traffad_utanfor:
            fynd.append(
                f"- `{sokvag}` verkar bära en `Klart när`-punkt men ligger {OUT_OF_SCOPE_MARKOR} "
                f"({', '.join(traffad_utanfor)}) — issuen säger emot sig själv. Filen går inte "
                f"att deklarera; rätta issuen eller fråga.{svans}"
            )
            continue
        fynd.append(f"- `{sokvag}` verkar bära en `Klart när`-punkt men matchar ingen glob i `In scope`{svans}")
    return fynd


BLAST_RADIUS_ETIKETT = "blast_radius"
CROSS_MODULE = "cross-module"


def stoppar(kropp: str, mekaniska: list[str], lage: str) -> str | None:
    """Skälet att kön inte ska bygga issuen i läget `fast`, annars None.

    Bara `fast` stoppas: i `spårad` går det att deklarera sig till en fil. Tre
    mekaniska villkor, alla lästa ur issuen innan någon börjat bygga:

    - en rad i `mekaniska` bär `OUT_OF_SCOPE_MARKOR` — rutan säger emot issuen;
    - en rad kommer från `notistypfynd` — en ny notistyp vars kedja saknas;
    - `blast_radius` är `cross-module` — ändringen rör kod andra bygger på.

    Modellfynden är en bedömning och når aldrig hit; de står kvar som en
    upplysning. Ett fel i linten når heller aldrig hit — `flode.omfangsnotis`
    fångar det och ger None, så en trasig lint inte stoppar kön.
    """
    if lage == o.OMFANGSLAGE_SPARAD:
        return None
    if any(OUT_OF_SCOPE_MARKOR in rad for rad in mekaniska):
        return ("en fil som bär det issuen beskriver ligger i `Out of scope`, "
                "alltså säger rutan emot issuen")
    # `notistypfynd` är de enda raderna som talar om en notistyp utan kedja.
    if any("notistyp" in rad.lower() for rad in mekaniska):
        return "issuen nämner en ny notistyp, men filerna i dess kedja saknas i rutan"
    if (o.avsnitt(kropp, BLAST_RADIUS_ETIKETT).strip().strip("`").strip().lower()
            == CROSS_MODULE):
        return "ändringen är `cross-module` och går inte att rymma i läget `fast`"
    return None


# Läslistans två former: en wikilänk, eller en sökväg från repots rot. Båda
# kan följas av `§ Rubrik` och en parentes. Sökvägen får innehålla mellanslag
# (`docs/ADR/ADR-0044 Användarens dag.md`), så den avgränsas av filändelsen.
LAS_WIKILANK = re.compile(r"\[\[([^\]|#]+)(?:[|#][^\]]*)?\]\](?:\s*§\s*([^(\[\n]+))?")
LAS_SOKVAG = re.compile(
    r"^(?:[-*]\s+)?`?(?P<sokvag>[\w.][\w./ -]*?\.(?:md|php|vue|js|ts|py|yml|yaml|json|css|sh))`?"
    r"(?:\s*§\s*(?P<rubrik>[^(\n]+))?"
)
MD_RUBRIK = re.compile(r"^(?:#{1,6}\s+(.+?)|\*\*(.+?)\*\*.*?)\s*$", re.MULTILINE)
# `§ Beslut och § Konsekvenser`, `§ 101, § 102`, `§ Beslut — stycket om …`:
# hänvisningen delas bara på `§`. Resten av varje del kan vara en läsanvisning
# (`— särskilt stycket om …`), så en del godtas när den BÖRJAR med en rubrik i
# filen — inte när den är lika med en.
DELSLUT = re.compile(r"(?:,|\s+och)\s*$")


def _rubriktext(text: str) -> str:
    return text.replace("`", "").replace("*", "").strip().rstrip(".:").casefold()


def _rubriker_i_hanvisning(hanvisning: str) -> list[str]:
    """`Beslut och § Konsekvenser — varför …` -> ["beslut", "konsekvenser — varför …"]."""
    delar = []
    for del_ in hanvisning.split("§"):
        del_ = _rubriktext(DELSLUT.sub("", del_.strip()))
        if del_:
            delar.append(del_)
    return delar


def _har_rubrik(fil: str, hanvisning: str) -> bool:
    """Börjar hänvisningen med en rubrik — eller ett fetstilat tabellnamn, som
    datamodellen skriver sina tabeller — i filen? Milstolpefilerna skriver
    `### 133. Knappen visar …` och läslistan `§ 133`; en delad issue skriver
    `§ 57a` mot rubriken `57.`, eftersom delningen bara finns i GitHub."""
    with open(fil, encoding="utf-8") as f:
        rubriker = [_rubriktext(a or b) for a, b in MD_RUBRIK.findall(f.read())]
    kandidater = {hanvisning}
    numrerad = re.match(r"^(\d+)[a-z]?(?=\W|$)", hanvisning)
    if numrerad:
        kandidater.add(numrerad.group(1))
    for sokt in kandidater:
        for r in rubriker:
            if not r:
                continue
            if r == sokt or any(r.startswith(sokt + tecken) for tecken in " .,:"):
                return True
            if sokt.startswith(r) and (len(sokt) == len(r) or not sokt[len(r)].isalnum()):
                return True
    return False


def _valvets_filer(rot: str) -> dict[str, str]:
    """Filnamn utan `.md` -> sökväg, för allt under docs/. Wikilänkarna är
    namnbaserade (CLAUDE.md § Kartan över valvet)."""
    filer: dict[str, str] = {}
    for katalog, _, namn in os.walk(os.path.join(rot, "docs")):
        for n in namn:
            if n.endswith(".md"):
                filer.setdefault(n[:-3], os.path.join(katalog, n))
    return filer


def lasfynd(kropp: str, rot: str = REPO_ROOT) -> list[str]:
    """Det läslistan pekar på men som inte finns i det träd kön grenar ur.

    Tredje träffen i Lärdomar § Bekräftat, posten om `Notification::TYPES`:
    issuetexten citerar en tidigare issues plan i stället för dess utfall. M13
    pekade på två ADR:er som låg på en omergad gren, issue 92 på en rubrik som
    aldrig fanns, och issue 133 (PR #520) på ADR-0044 en timme innan den
    mergades. Deterministiskt — filen och rubriken finns eller finns inte.
    """
    valvet = _valvets_filer(rot)
    fynd: list[str] = []
    for rad in o.avsnitt(kropp, "Läs").splitlines():
        rad = rad.strip()
        if not rad or rad.startswith("```"):
            continue
        mal: list[tuple[str, str | None, str]] = []
        for namn, rubrik in LAS_WIKILANK.findall(rad):
            namn = namn.strip()
            fil = valvet.get(namn)
            if fil is None and os.path.exists(os.path.join(rot, namn)):
                fil = os.path.join(rot, namn)  # [[AGENTS.md]] - en fil i roten
            mal.append((f"[[{namn}]]", fil, rubrik))
        if not mal:
            traff = LAS_SOKVAG.match(rad)
            if traff and "/" in traff.group("sokvag"):
                sokvag = traff.group("sokvag").strip()
                absolut = os.path.join(rot, sokvag)
                mal.append((f"`{sokvag}`", absolut if os.path.exists(absolut) else None,
                            traff.group("rubrik") or ""))
        for visning, fil, rubrik in mal:
            rubrik = (rubrik or "").strip()
            if fil is None:
                fynd.append(f"- {visning} finns inte på `main`.")
            elif rubrik and fil.endswith(".md"):
                for namn in _rubriker_i_hanvisning(rubrik):
                    if not _har_rubrik(fil, namn):
                        fynd.append(f"- {visning} finns, men inte rubriken `§ {namn}`.")
    return fynd


PROV_PER_FIL = 10

# Provet läser en hel katalog som text (`File::allFiles(resource_path('js'))`).
# M69–M99-retron: 12 av 22 PR:er med prov utanför rutan föll på GenomgangTest.
KATALOGLAESNING = re.compile(
    r"(?:allFiles|glob|Finder::create\(\)->files\(\)->in|RecursiveDirectoryIterator)\(\s*"
    r"(resource_path|app_path|base_path|database_path|lang_path)\(\s*(?:['\"]([^'\"]*)['\"])?"
)
# Finder mot en rot i en variabel (`->in($roten.'/app')`), utan Laravels
# hjälpare. NamnordningKallkodTest skriver så, och #2968 föll på det först i CI.
FINDERLAESNING = re.compile(
    r"(?:\(\s*new\s+Finder(?:\(\))?\s*\)|Finder::create\(\))\s*->\s*files\(\)\s*->\s*in\(\s*"
    r"\$\w+\s*\.\s*['\"]/((?:app|resources|database|lang)(?:/[^'\"]*)?)['\"]"
)
KATALOGROT = {"resource_path": "resources", "app_path": "app", "database_path": "database",
              "lang_path": "lang", "base_path": ""}


def last_katalog(text: str) -> list[str]:
    """Kataloger (relativt repots rot) som provtexten läser i sin helhet."""
    kataloger = []
    anrop = [(KATALOGROT[funktion], arg) for funktion, arg in KATALOGLAESNING.findall(text)]
    anrop += [("", arg) for arg in FINDERLAESNING.findall(text)]
    for rotkatalog, arg in anrop:
        arg = (arg or "").strip("/")
        if "*" in arg:
            arg = arg.rsplit("/", 1)[0] if "/" in arg.split("*")[0] else ""
        katalog = "/".join(d for d in (rotkatalog, arg) if d)
        if katalog:  # base_path() utan underkatalog är hela repot: ingen vakt, bara brus
            kataloger.append(katalog)
    return kataloger


def vaktprov(innanfor: list[str], rot: str = REPO_ROOT) -> list[str]:
    """Prov under tests/ som läser en hel katalog som rymmer en fil i `In scope`.

    Ett prov som redan står i rutan, eller som namnger en fil i rutan (då får
    det raden från `foljande_prov`), räknas inte. Sökvägarna returneras
    sorterade; `rapport` skriver dem på en enda rad, med filnamnen utan sökväg.
    M119 visade varför: tio till tjugo rader om vaktprov dränkte signalen som
    spelade roll (Lärdomar § Observerat).
    """
    konkreta = [m for m in innanfor if not any(t in m for t in "*?[") and not m.endswith("/")]
    filer = []
    for katalog, _, namn in os.walk(os.path.join(rot, o.PROVKATALOG)):
        for n in namn:
            if not n.endswith(".php"):
                continue
            fil = os.path.relpath(os.path.join(katalog, n), rot).replace(os.sep, "/")
            if any(o.matchar(fil, m) for m in innanfor):
                continue
            with open(os.path.join(katalog, n), encoding="utf-8", errors="replace") as f:
                text = f.read()
            if o.prov_foljer_rutan(fil, innanfor, text):
                continue
            traff = sorted({k for k in last_katalog(text) for m in konkreta if m.startswith(k + "/")})
            if traff:
                filer.append(fil)
    return sorted(filer)


def foljande_prov(innanfor: list[str], rot: str = REPO_ROOT) -> list[str]:
    """Befintliga prov under tests/ som namnger en fil i `In scope`.

    Samma villkor som grinden (`prov_foljer_rutan` i omfangsruta.py), inte ett
    nytt: sessionen får veta i förväg vad som annars faller först i fulla
    sviten. Ett prov som redan matchar en glob i rutan räknas inte. En rad per
    prov, sorterad på sökväg - utom för en fil som namnges av fler än
    PROV_PER_FIL prov (`lang/en/ui.php`): den får en enda rad med antalet, så
    att den inte dränker provet som spelar roll för en annan fil.
    """
    traffar: list[tuple[str, str]] = []
    for katalog, _, namn in os.walk(os.path.join(rot, o.PROVKATALOG)):
        for n in namn:
            if not n.endswith(".php"):
                continue
            fil = os.path.relpath(os.path.join(katalog, n), rot).replace(os.sep, "/")
            if any(o.matchar(fil, m) for m in innanfor):
                continue
            with open(os.path.join(katalog, n), encoding="utf-8", errors="replace") as f:
                traff = o.prov_foljer_rutan(fil, innanfor, f.read())
            if traff:
                traffar.append((fil, traff))
    per_fil: dict[str, int] = {}
    for _, traff in traffar:
        per_fil[traff] = per_fil.get(traff, 0) + 1
    rader: list[tuple[str, str]] = []
    for fil, traff in traffar:
        if per_fil[traff] <= PROV_PER_FIL:
            rader.append((fil, f"- `{fil}` namnger `{traff}`"))
    for traff, antal in per_fil.items():
        if antal > PROV_PER_FIL:
            rader.append((traff, f"- `{traff}` namnges av {antal} prov"))
    return [rad for _, rad in sorted(rader)]


PROV_PA_RADEN = 10
ALLTID_FORST = "GenomgangTest.php"


def riktade_prov(innanfor: list[str], rot: str = REPO_ROOT) -> list[str]:
    """Prov som bara ryms i rutan genom en glob och läser en av dess filer.

    `foljande_prov` och `vaktprov` svarar på vad som måste deklareras och hoppar
    därför över allt rutan täcker. Vad som bör köras först är en annan fråga, och
    med `tests/Feature/**` i rutan blev svaret tystnad: GenomgangTest fällde
    #2784, #2891, #2894 och #2897. Ett prov som står utskrivet i `In scope`
    hoppas över. Ordningen är GenomgangTest, proven som namnger en fil i rutan
    och sist de som läser en hel katalog.
    """
    konkreta = [m for m in innanfor if not any(t in m for t in "*?[") and not m.endswith("/")]
    namnger: list[str] = []
    vakter: list[str] = []
    for katalog, _, namn in os.walk(os.path.join(rot, o.PROVKATALOG)):
        for n in namn:
            if not n.endswith(".php"):
                continue
            fil = os.path.relpath(os.path.join(katalog, n), rot).replace(os.sep, "/")
            if fil in innanfor or not any(o.matchar(fil, m) for m in innanfor):
                continue
            with open(os.path.join(katalog, n), encoding="utf-8", errors="replace") as f:
                text = f.read()
            if o.prov_foljer_rutan(fil, innanfor, text):
                namnger.append(fil)
            elif any(m.startswith(k + "/") for k in last_katalog(text) for m in konkreta):
                vakter.append(fil)
    return sorted(sorted(namnger) + sorted(vakter),
                  key=lambda fil: os.path.basename(fil) != ALLTID_FORST)


RUBRIK = "### Omfångslinten"


def vaktprovsrad(vakter: list[str]) -> str:
    """Vaktproven på en rad: antalet och filnamnen utan sökväg."""
    namn = ", ".join(os.path.basename(f) for f in vakter)
    return (f"- {len(vakter)} vaktprov läser hela kataloger i rutan som text: {namn} "
            "— kör dem riktat före hela sviten")


def riktad_provrad(prov: list[str]) -> str:
    """Proven rutan redan rymmer, på en rad med högst PROV_PA_RADEN filnamn."""
    namn = ", ".join(os.path.basename(f) for f in prov[:PROV_PA_RADEN])
    if len(prov) > PROV_PA_RADEN:
        namn += f" och {len(prov) - PROV_PA_RADEN} till"
    return (f"- {len(prov)} prov som redan ryms i rutan och inte behöver deklareras läser "
            f"dess filer: {namn} — kör dem riktat före hela sviten")


def rapport(mekaniska: list[str], modellfynd: list[str], lage: str,
            lasluckor: list[str] | None = None, prov: list[str] | None = None,
            vakter: list[str] | None = None,
           riktade: list[str] | None = None) -> str | None:
    """Kommentaren, eller None när det inte finns något att säga.

    Tyst när rutan ser hel ut. En lint som skriver en kommentar på varje issue
    slutar läsas, precis som en grind som är röd på allt slutar betyda något
    (se ci.yml om ordbudgeten). `vakter` skrivs som en enda rad — M119:s
    kommentarer hade tio till tjugo rader vaktprov, och signalen drunknade.
    """
    if not any((mekaniska, modellfynd, lasluckor, prov, vakter, riktade)):
        return None
    rader = [RUBRIK, ""]
    if lasluckor:
        rader += ["**Läslistan pekar på något som inte finns på `main`:**", ""] + lasluckor + [
            "", "Ligger dokumentet på en gren som ännu inte är mergad — merga den först, "
            "annars bygger sessionen mot en plan den inte kan läsa.", ""]
    if prov or vakter or riktade:
        provrader = list(prov or [])
        if vakter:
            provrader.append(vaktprovsrad(vakter))
        if riktade:
            provrader.append(riktad_provrad(riktade))
        rader += ["**Befintliga prov som namnger en fil i rutan:**", ""] + provrader + [""]
        if prov or vakter:
            rader += ["De följer med rutan i grinden och bör köras riktat innan hela sviten.", ""]
    if not mekaniska and not modellfynd:
        return "\n".join(rader).rstrip()
    rader += ["Rutan verkar sakna filer som bär det issuen beskriver. "
              "Linten fäller ingenting — den läser koden innan sessionen startar, "
              "så att rutan går att rätta medan det kostar en redigering.", ""]
    if mekaniska:
        rader += ["**Nämnda rutter och notistyper, upplösta mot koden:**", ""] + mekaniska + [""]
    if modellfynd:
        rader += ["**`Klart när`-punkter utan en fil i rutan:**", ""] + modellfynd + [""]
    out_of_scope = [OUT_OF_SCOPE_MARKOR in rad for rad in mekaniska + modellfynd]
    if lage == o.OMFANGSLAGE_SPARAD and all(out_of_scope):
        pass  # Grinden fäller Out of scope även i `spårad`: ingen deklaration att föreslå.
    elif lage == o.OMFANGSLAGE_SPARAD:
        undantag = " — utom filerna under Out of scope" if any(out_of_scope) else ""
        rader.append("Issuen står i läget `spårad`: behövs en av filerna ändå går den att "
                     f"deklarera i PR-kroppen under `Utanför rutan:`{undantag}. Vidga gärna rutan här "
                     "i stället — en deklaration räknas som omfångsdrift i retron.")
    else:
        rader.append("Issuen står i läget `fast`: en fil utanför rutan går inte att "
                     "deklarera sig till. Antingen hör filerna hemma i rutan, eller så gör "
                     "de det inte — och då är det bra att det står här i förväg.")
    return "\n".join(rader)


def analysera(kropp: str, rot: str = REPO_ROOT) -> tuple[list[str], str | None, list[str], str]:
    """(mekaniska fynd, frågan till modellen, In scope-globbarna, omfångsläget)."""
    innanfor = o.globbar(o.avsnitt(kropp, "In scope"))
    utanfor = o.globbar(o.avsnitt(kropp, "Out of scope"))
    lage = o.omfangslage(kropp)
    if not innanfor:
        return [], None, [], lage
    tabell = rutter(rot)
    return (mekaniska_fynd(kropp, innanfor, utanfor, tabell, rot),
            bygg_modellfraga(kropp, innanfor, tabell), innanfor, lage)


def main() -> int:
    parser = argparse.ArgumentParser(description="Läs en issue mot ruttabellen.")
    parser.add_argument("--issue", help="issuenummer att hämta med gh")
    parser.add_argument("--fil", help="fil med issuekroppen i stället för --issue")
    parser.add_argument("--fraga", action="store_true",
                        help="skriv ut frågan till modellen i stället för rapporten")
    args = parser.parse_args()

    if args.fil:
        with open(args.fil, encoding="utf-8") as f:
            kropp = f.read()
    elif args.issue:
        kropp = json.loads(subprocess.run(
            ["gh", "issue", "view", args.issue, "--json", "body"],
            capture_output=True, text=True, check=True, cwd=REPO_ROOT,
        ).stdout)["body"]
    else:
        parser.error("--issue eller --fil krävs")

    mekaniska, fraga, innanfor, lage = analysera(kropp)
    if args.fraga:
        print(fraga or "(inga Klart när-punkter att fråga om)")
        return 0

    text = rapport(mekaniska, [], lage, lasfynd(kropp), foljande_prov(innanfor),
                   vaktprov(innanfor), riktade_prov(innanfor))
    print(text or "Rutan täcker varje rutt och notistyp issuen nämner. Den bedömande halvan körs av kön.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
