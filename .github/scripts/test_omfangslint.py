#!/usr/bin/env python3
"""Enhetstester för omfangslint.py - ren python3, inget pytest.

Samma form som repots övriga pipelinetester. Fixturen är issue 83:s riktiga
ruta och `Klart när`-punkter (GitHub-issue #387), alltså fallet hela steg 3
finns för - inklusive den dokumenterade gränsen: den mekaniska halvan är TYST
där, eftersom issuen inte nämner rutten som bär punkten. Att det står som ett
test och inte bara i en docstring är poängen; skulle någon senare tro att den
mekaniska halvan räcker, säger testet emot.

Körs av CI (.github/workflows/ci.yml, steget "Pipelinens egna enhetstester")
och lokalt med:
    python3 .github/scripts/test_omfangslint.py
"""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import omfangslint as l
import omfangsruta as o

ROT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))

# Issue 83 (#387), ordagrant i de delar linten läser.
ISSUE_83 = """### Mål

Kontexten sätts av att användaren öppnar en container, inte av att hon trycker
"gör aktiv" i listan.

### In scope

```shell
app/Support/Frontend/ActiveContainer.php
app/Http/Controllers/ActiveContainerController.php
app/Http/Controllers/ContainerController.php
app/Http/Middleware/HandleInertiaRequests.php
routes/web.php
resources/js/pages/Containers/Index.vue
tests/Feature/Frontend/AktivContainerTest.php
```

### Out of scope

```shell
app/Models/**
app/Policies/**
lang/**
resources/js/layouts/**
docs/**
```

### Omfångsläge

fast

### Klart när

- [ ] `PUT /containers/{container}/active` finns inte längre
- [ ] att öppna en container sätter sessionsnyckeln till containerns ULID
- [ ] propen `activeContainer` delas fortfarande ut
- [ ] hela testsviten är grön
"""


def _analys(kropp):
    return l.analysera(kropp, ROT)


# =====================================================================
# Ruttabellen
# =====================================================================

def test_ruttabellen_lases_utan_att_appen_startar():
    """Statisk parsning är hela poängen: linten ska gå i en fräsch worktree
    utan vendor/, utan .env och utan APP_KEY."""
    tabell = l.rutter(ROT)
    assert len(tabell) > 100, f"orimligt få rutter: {len(tabell)}"


def test_rutterna_bakom_containern_pekar_pa_ratt_kontroller():
    """Det enda faktum hela steg 3 vilar på: ruttabellen kopplar URL:en till
    filen. Sedan issue 89 (ADR-0039) svarar översikten på containerns egen URL
    och itemlistan på `…/items` — kanariefågeln bevakar den kopplingen, inte en
    historisk."""
    tabell = l.rutter(ROT)

    oversikt = [r for r in tabell if r.metod == "get" and l._nyckel(r.uri) == "/containers/{}"]
    assert oversikt, "GET /containers/{container} hittades inte i ruttabellen"
    assert oversikt[0].fil == "app/Http/Controllers/ContainerController.php", oversikt[0].fil
    assert oversikt[0].action == "show", oversikt[0].action

    lista = [r for r in tabell if r.metod == "get" and l._nyckel(r.uri) == "/containers/{}/items"]
    assert lista, "GET /containers/{container}/items hittades inte i ruttabellen"
    assert lista[0].fil == "app/Http/Controllers/ItemController.php", lista[0].fil
    assert lista[0].action == "index", lista[0].action


def test_api_rutter_far_sitt_prefix():
    tabell = l.rutter(ROT)
    assert any(r.uri.startswith("/api/") for r in tabell)


def test_inertiasidor_kopplas_till_kontrollern():
    tabell = l.rutter(ROT)
    traff = [r for r in tabell if r.fil == "app/Http/Controllers/ItemController.php"]
    assert any(s.startswith("resources/js/pages/Containers/Items/") for r in traff for s in r.sidor)


# =====================================================================
# Den mekaniska halvan
# =====================================================================

def test_namnd_rutt_utanfor_rutan_ger_fynd():
    kropp = ISSUE_83.replace(
        "- [ ] hela testsviten är grön",
        "- [ ] `/settings/security` nås från navigeringen\n- [ ] hela testsviten är grön",
    )
    mekaniska, _, _, _ = _analys(kropp)
    assert any("SecurityController" in rad for rad in mekaniska), mekaniska


def test_namnd_rutt_i_rutan_ger_inget_fynd():
    kropp = ISSUE_83.replace(
        "app/Http/Controllers/ActiveContainerController.php",
        "app/Http/Controllers/ActiveContainerController.php\napp/Http/Controllers/**",
    )
    mekaniska, _, _, _ = _analys(kropp)
    assert mekaniska == [], mekaniska


def test_rutt_som_ligger_out_of_scope_pekas_ut_sarskilt():
    """Den skarpaste signalen: issuen säger emot sig själv innan bygget börjat."""
    kropp = ISSUE_83.replace("docs/**", "docs/**\napp/Http/Controllers/Settings/**").replace(
        "- [ ] hela testsviten är grön",
        "- [ ] `/settings/security` nås från navigeringen\n- [ ] hela testsviten är grön",
    )
    mekaniska, _, _, _ = _analys(kropp)
    assert any("Out of scope" in rad for rad in mekaniska), mekaniska


def test_mekaniska_halvan_ar_tyst_pa_issue_83():
    """Den dokumenterade gränsen. Issue 83 nämner bara rutten som TAS BORT, och
    den ligger i rutan; punkten om att öppna en container nämner ingen rutt
    alls. Därför finns den bedömande halvan."""
    mekaniska, _, _, _ = _analys(ISSUE_83)
    assert mekaniska == [], mekaniska


def test_ingen_lasbar_ruta_ger_ingen_analys():
    mekaniska, fraga, innanfor, _ = _analys("### Mål\n\nNågot.\n")
    assert (mekaniska, fraga, innanfor) == ([], None, [])


# =====================================================================
# Notistyperna
# =====================================================================
#
# M66-retron 2026-11-20: PR #1422 (406), #1448 (412) och #1425 (409) rörde
# samma sju filer, och rutan missade dem i alla tre. Villkoret är mekaniskt:
# ett `x.y` som varken är en filändelse eller en TYPE_-konstant, som issuen
# talar om som en notistyp, och som källkoden inte känner igen - en rad per fil
# rutan inte täcker.

NOTISTYP_KROPP = """### Mål

En ny notistyp skickas när något händer.

### In scope

```
.github/scripts/omfangslint.py
```

### Klart när

- [ ] `agent.example` skickas en gång per användare
"""


def test_ny_notistyp_ger_en_rad_per_fil_rutan_saknar():
    """PR #1448 (412) saknade `NotificationTarget.php` i rutan; PR #1425 (409)
    saknade `NotificationRow.vue`, och notisen visades med reservtexten."""
    mekaniska, _, _, _ = _analys(NOTISTYP_KROPP)
    assert any("NotificationTarget.php" in rad for rad in mekaniska), mekaniska
    assert any("NotificationRow.vue" in rad for rad in mekaniska), mekaniska
    assert len(mekaniska) == len(l.NOTISTYP_FILER), mekaniska


def test_ny_notistyp_i_en_ny_namnrymd_ger_rad():
    """Issue 412 introducerade `versioning.skipped` - en typ vars namnrymd inte
    fanns i modellen sedan förut. Utan notisordet hade den gått förbi, och det
    var just det fallet PR #1448 missade."""
    kropp = NOTISTYP_KROPP.replace("agent.example", "webhook.failed")
    mekaniska, _, _, _ = _analys(kropp)
    assert len(mekaniska) == len(l.NOTISTYP_FILER), mekaniska


def test_notistypens_filer_som_rutan_tacker_ger_ingen_rad():
    kropp = NOTISTYP_KROPP.replace(
        ".github/scripts/omfangslint.py",
        "app/Support/Notification/**\ntests/Feature/Frontend/SprakTest.php",
    )
    mekaniska, _, _, _ = _analys(kropp)
    assert not any("NotificationTarget" in rad for rad in mekaniska), mekaniska
    assert len(mekaniska) == len(l.NOTISTYP_FILER) - 3, mekaniska


def test_befintlig_notistyp_ger_ingen_rad():
    """Klart när 2: typen finns redan som TYPE_-konstant i modellen."""
    mekaniska, _, _, _ = _analys(NOTISTYP_KROPP.replace("agent.example", "agent.deleted"))
    assert mekaniska == [], mekaniska


def test_ruttnamn_filnamn_och_felkoder_ar_inga_notistyper():
    """Utan det ledet hade varje issue som nämner `containers.show` eller
    `agent.forbidden` fått sju rader om notiser - de skrivs `x.y` allihop och
    står redan i koden, men ingen av dem är en notistyp."""
    kropp = NOTISTYP_KROPP.replace(
        "- [ ] `agent.example` skickas en gång per användare",
        "- [ ] `containers.show`, `composer.json` och `agent.forbidden` nämns",
    )
    mekaniska, _, _, _ = _analys(kropp)
    notisrader = [rad for rad in mekaniska if any(fil in rad for fil in l.NOTISTYP_FILER)]
    assert notisrader == [], notisrader


def test_okant_x_y_utan_notisord_ar_ingen_notistyp():
    """Issue 659 nämner `os.symlink` och `shutil.rmtree`; ingen av dem finns i
    källkoden, men ingen av dem är en notistyp och issuen talar inte om
    notiser. Utan det ledet hade en deploy-issue fått sju rader om notiser."""
    kropp = NOTISTYP_KROPP.replace(
        "En ny notistyp skickas när något händer.",
        "Deployen anropar `os.symlink` och `shutil.rmtree`.",
    ).replace(
        "- [ ] `agent.example` skickas en gång per användare",
        "- [ ] `os.symlink` används",
    )
    mekaniska, _, _, _ = _analys(kropp)
    assert mekaniska == [], mekaniska


def test_notistypfil_out_of_scope_pekas_ut_sarskilt():
    kropp = NOTISTYP_KROPP.replace(
        "### In scope",
        "### Out of scope\n\n```\nlang/**\n```\n\n### In scope",
    )
    mekaniska, _, _, _ = _analys(kropp)
    rader = [rad for rad in mekaniska if "lang/en/notiser.php" in rad]
    assert len(rader) == 1 and "**Out of scope**" in rader[0], mekaniska


# Retro M69-M99 (2026-11-28): fyra falska larm. Kropparna är riktiga issuer
# (fixtures/), och provas mot en tom rot: i repot idag står namnen redan i
# koden, vilket skulle dölja larmet provet finns för att fånga.
def _tom_rot():
    import tempfile
    return tempfile.mkdtemp()


def _notisrader(kropp, rot=None):
    mekaniska, _, _, _ = l.analysera(kropp, rot or _tom_rot())
    return [rad for rad in mekaniska if any(fil in rad for fil in l.NOTISTYP_FILER)]


def test_falska_notislarm_ur_m69_m99_ger_inga_rader():
    for nummer in (1520, 1523, 1534, 1582):
        sokvag = os.path.join(os.path.dirname(os.path.abspath(__file__)), "fixtures", f"issue-{nummer}.md")
        with open(sokvag, encoding="utf-8") as f:
            assert _notisrader(f.read()) == [], nummer


def _fixture(nummer):
    sokvag = os.path.join(os.path.dirname(os.path.abspath(__file__)), "fixtures", f"issue-{nummer}.md")
    with open(sokvag, encoding="utf-8") as f:
        return f.read()


def test_sakerhetsloggens_handling_ar_ingen_notistyp():
    """#2013:s Mål: `trusted_contact.added` skrivs i säkerhetsloggen, och
    `trusted_contact.transfer_conflict` nekas med - två felkällor för linten."""
    assert _notisrader(_fixture(2013)) == []


def test_nekas_med_och_4xx_ar_felkoder_ingen_notistyp():
    """#2011:s Mål: inloggning nekas med `auth.account_closed`, och
    säkerhetsloggen får `account.deceased_confirmed`."""
    assert _notisrader(_fixture(2011)) == []
    for rad in ("inloggning nekas med `auth.account_closed`",
                "the call is denied with `auth.account_closed`",
                "svaret ger 403 `auth.account_closed`"):
        assert l.FELKODSRAD.search(rad), rad


def test_agent_example_utan_ratt_notisfil_ger_fortfarande_rad():
    rader = _notisrader(NOTISTYP_KROPP)
    assert any("NotificationTarget.php" in rad for rad in rader), rader


def test_typ_pa_rad_med_felkod_ar_ingen_notistyp():
    kropp = NOTISTYP_KROPP.replace("`agent.example` skickas en gång per användare",
                                   "felkod `billing.failed` returneras vid avslag")
    assert _notisrader(kropp) == []


def test_route_help_context_ar_ingen_notistyp():
    kropp = NOTISTYP_KROPP.replace("`agent.example` skickas en gång per användare",
                                   "länken använder route('help.context') och `help.context`")
    assert _notisrader(kropp) == []


def test_typ_med_en_rad_utan_sammanhang_ger_rad_trots_felkodsrad():
    kropp = NOTISTYP_KROPP.replace(
        "- [ ] `agent.example` skickas en gång per användare",
        "- [ ] `agent.example` skickas en gång per användare\n- [ ] felkod `agent.example` loggas",
    )
    assert _notisrader(kropp) != []


TILLAGG_SAMMANHANG = [
    "kolumnen `agent.example` finns redan",
    "migration lägger `agent.example`",
    "`agent.example` är inte en notistyp",
    "tidsstämpeln `agent.example_at` sätts",
    "tabellen `agent.example` finns",
    "the table `agent.example` exists",
    "`agent.example` är ingen ny notis",
    "`agent.example` is not a notification",
    "filen `app/agent.example/x.php` ändras",
    "se `agent.example.md`",
]


def test_tillagg_stanger_bara_sin_egen_rad():
    """Varje undantag utöver felkod/ruttnamn gäller bara raden det står på:
    en äkta förekomst på en annan rad håller typen kvar."""
    for sammanhang in TILLAGG_SAMMANHANG:
        kropp = NOTISTYP_KROPP.replace(
            "- [ ] `agent.example` skickas en gång per användare",
            "- [ ] `agent.example` skickas en gång per användare\n- [ ] " + sammanhang,
        )
        assert any("NotificationTarget.php" in rad for rad in _notisrader(kropp)), sammanhang


def test_regel_3_agent_deleted_och_versioning_skipped_ger_rader():
    """#1422 (issue 1393) och #1448 (issue 1405), som kropparna såg ut före typerna."""
    fix = os.path.join(os.path.dirname(os.path.abspath(__file__)), "fixtures")
    for nummer in (1393, 1405):
        with open(os.path.join(fix, f"issue-{nummer}.md"), encoding="utf-8") as f:
            assert _notisrader(f.read()) != [], nummer


def _kolumnrot():
    """En rot med en notistyp i namnrymden `account` och en datamodell."""
    import tempfile
    rot = tempfile.mkdtemp()
    for sokvag, text in {
        "app/Models/Notification.php": "const TYPE_X = 'account.closed';\n",
        "docs/Datamodell/Konton.md": (
            "## account\n\n| Kolumn | Typ |\n|---|---|\n| discount_code | VARCHAR |\n"
            "| created_at, updated_at | |\n\n| Kod | Not |\n|---|---|\n| nagot_annat | |\n"
            "\n## user\n\n| Kolumn | Typ |\n|---|---|\n| nagot_nytt | |\n"
        ),
    }.items():
        os.makedirs(os.path.dirname(os.path.join(rot, sokvag)), exist_ok=True)
        with open(os.path.join(rot, sokvag), "w", encoding="utf-8") as f:
            f.write(text)
    return rot


def test_kolumn_i_datamodellen_ar_ingen_notistyp():
    """Issue #3000: `account.discount_code` på en rad utan ordet kolumn."""
    rot = _kolumnrot()
    kropp = NOTISTYP_KROPP.replace("agent.example", "account.discount_code")
    assert l.nya_notistyper(kropp, rot) == []


def test_okant_namn_i_en_tabells_namnrymd_ar_fortfarande_en_notistyp():
    """Varken en annan tabells kolumn eller en rad i en annan sorts tabell räknas."""
    rot = _kolumnrot()
    for namn in ("account.nagot_nytt", "account.nagot_annat"):
        kropp = NOTISTYP_KROPP.replace("agent.example", namn)
        assert l.nya_notistyper(kropp, rot) == [namn]


# =====================================================================
# Den bedömande halvan
# =====================================================================

def test_modellfragan_bar_faktumet_modellen_behover():
    _, fraga, _, _ = _analys(ISSUE_83)
    assert fraga is not None
    assert "att öppna en container sätter sessionsnyckeln" in fraga
    assert "/containers/{container} -> app/Http/Controllers/ContainerController.php::show" in fraga
    assert "app/Support/Frontend/ActiveContainer.php" in fraga


def test_ingen_modellfraga_utan_klart_nar():
    kropp = ISSUE_83.split("### Klart när")[0]
    _, fraga, _, _ = _analys(kropp)
    assert fraga is None


def test_modellsvar_ger_fynd_for_fil_utanfor_rutan():
    _, _, innanfor, _ = _analys(ISSUE_83)
    svar = "SAKNAS: app/Http/Controllers/ItemController.php — punkt 2\n"
    fynd = l.fynd_ur_modellsvar(svar, innanfor, ROT)
    assert len(fynd) == 1 and "ItemController" in fynd[0], fynd


def test_modellsvar_som_pekar_in_i_rutan_kastas():
    _, _, innanfor, _ = _analys(ISSUE_83)
    svar = "SAKNAS: app/Http/Controllers/ContainerController.php — punkt 2\n"
    assert l.fynd_ur_modellsvar(svar, innanfor, ROT) == []


def test_fil_utanfor_ruttabellen_overlever_om_den_finns():
    """PR #398 (issue 84) är fallet: punkten "kategorimallen väljs uttryckligen"
    bärs av `resources/js/data/categoryPresets.js`, som inte serverar någon URL
    och alltså inte står i ruttabellen. Filen raderades i #1751, så provet
    använder nu `resources/js/composables/useRelativeDate.js`, som också
    saknar URL. En instruktion som band modellen till
    tabellen hade gjort just den punkten omöjlig att rapportera - och
    existenskontrollen nedan är ändå det som stoppar en påhittad sökväg."""
    _, _, innanfor, _ = _analys(ISSUE_83)
    svar = "SAKNAS: resources/js/composables/useRelativeDate.js — punkt 2\n"
    fynd = l.fynd_ur_modellsvar(svar, innanfor, ROT)
    assert len(fynd) == 1 and "useRelativeDate" in fynd[0], fynd


def test_modellfragan_binder_inte_modellen_till_ruttabellen():
    _, fraga, _, _ = _analys(ISSUE_83)
    assert "inte din gräns" in fraga


def test_pahittad_sokvag_kastas():
    """Modellen föreslår, filsystemet avgör."""
    _, _, innanfor, _ = _analys(ISSUE_83)
    svar = "SAKNAS: app/Http/Controllers/OppnaContainerController.php — punkt 2\n"
    assert l.fynd_ur_modellsvar(svar, innanfor, ROT) == []


def test_inga_ger_inga_fynd():
    _, _, innanfor, _ = _analys(ISSUE_83)
    assert l.fynd_ur_modellsvar("INGA", innanfor, ROT) == []


def test_samma_fil_rapporteras_en_gang():
    _, _, innanfor, _ = _analys(ISSUE_83)
    svar = ("SAKNAS: app/Http/Controllers/ItemController.php — punkt 2\n"
            "SAKNAS: app/Http/Controllers/ItemController.php — punkt 3\n")
    assert len(l.fynd_ur_modellsvar(svar, innanfor, ROT)) == 1


# =====================================================================
# Rapporten
# =====================================================================

def test_tyst_rapport_nar_inget_hittades():
    assert l.rapport([], [], "fast") is None


def test_rapporten_namner_deklarationen_i_sparat_lage():
    text = l.rapport(["- `x`"], [], o.OMFANGSLAGE_SPARAD)
    assert o.DEKLARATIONSMARKOR in text and text.startswith(l.RUBRIK)


def test_rapporten_namner_inte_deklarationen_i_fast_lage():
    text = l.rapport(["- `x`"], [], "fast")
    assert o.DEKLARATIONSMARKOR not in text


def test_modellfynd_out_of_scope_pekas_ut_som_motsagelse():
    svar = "SAKNAS: app/Http/Controllers/ItemController.php — punkt 2\n"
    fynd = l.fynd_ur_modellsvar(svar, ["docs/**"], ROT, utanfor=["app/Http/Controllers/**"])
    assert len(fynd) == 1, fynd
    assert "**Out of scope**" in fynd[0] and "går inte att deklarera" in fynd[0], fynd
    assert "app/Http/Controllers/**" in fynd[0] and "punkt 2" in fynd[0], fynd


def test_modellfynd_utan_utanfor_ar_oforandrat():
    svar = "SAKNAS: app/Http/Controllers/ItemController.php — punkt 2\n"
    fynd = l.fynd_ur_modellsvar(svar, ["docs/**"], ROT)
    assert fynd == l.fynd_ur_modellsvar(svar, ["docs/**"], ROT, utanfor=["resources/**"])
    assert len(fynd) == 1 and "matchar ingen glob i `In scope`" in fynd[0], fynd
    assert "Out of scope" not in fynd[0] and "går inte att deklarera" not in fynd[0], fynd


_OOS = "- `x` verkar bära en `Klart när`-punkt men ligger **Out of scope** (y) — issuen säger emot sig själv."


def test_rapporten_foreslar_ingen_deklaration_for_bara_out_of_scope():
    text = l.rapport([], [_OOS], o.OMFANGSLAGE_SPARAD)
    assert "Utanför rutan:" not in text and o.DEKLARATIONSMARKOR not in text, text


def test_rapporten_undantar_out_of_scope_vid_blandade_fynd():
    text = l.rapport([], [_OOS, "- `z` verkar bära en `Klart när`-punkt men matchar ingen glob i `In scope`"],
                     o.OMFANGSLAGE_SPARAD)
    assert "Utanför rutan:" in text and "utom filerna under Out of scope" in text, text


# =====================================================================
# Stoppet i läget fast (M124)
# =====================================================================

def test_stoppar_pa_out_of_scope_i_fast_lage():
    mekaniska = [f"- `x` {l.OUT_OF_SCOPE_MARKOR} (docs/**)"]
    assert l.stoppar("### blast_radius\n\ncontained\n", mekaniska, "fast")


def test_stoppar_pa_ny_notistyp_i_fast_lage():
    mekaniska, _, _, lage = _analys(NOTISTYP_KROPP)
    assert mekaniska and lage == "fast", (mekaniska, lage)
    assert l.stoppar(NOTISTYP_KROPP, mekaniska, lage), mekaniska


def test_stoppar_pa_cross_module_i_fast_lage():
    assert l.stoppar("### blast_radius\n\ncross-module\n", [], "fast")


def test_stoppar_inte_i_sparad_lage():
    kropp = "### blast_radius\n\ncross-module\n"
    mekaniska = [f"- `x` {l.OUT_OF_SCOPE_MARKOR} (docs/**)"]
    assert l.stoppar(kropp, mekaniska, o.OMFANGSLAGE_SPARAD) is None


def test_stoppar_inte_utan_fynd_i_fast_lage():
    assert l.stoppar("### blast_radius\n\ncontained\n", [], "fast") is None


def test_modellfynd_stoppar_aldrig():
    rad = ("- `app/Http/Controllers/ItemController.php` verkar bära en `Klart när`-punkt "
           "men matchar ingen glob i `In scope`")
    assert l.stoppar("### blast_radius\n\ncontained\n", [rad], "fast") is None


# =====================================================================
# Läslistan
# =====================================================================

def _las(*rader):
    return "### Läs\n\n```\n" + "\n".join(rader) + "\n```\n\n### In scope\n\n```\nx\n```\n"


def test_las_befintliga_mal_ger_inga_fynd():
    kropp = _las(
        "docs/Backlog/M21 Uppgifterna i vardagen.md § 133",
        "[[ADR-0042 Designsystemet]] § Beslut och § Konsekvenser",
        "docs/ADR/ADR-0044 Användarens dag.md § Beslut",
        "app/Models/User.php (preferredTimezone, today)",
        "[[AGENTS.md]]",
    )
    assert l.lasfynd(kropp, ROT) == [], l.lasfynd(kropp, ROT)


def test_las_saknad_fil_pekas_ut():
    # Issue 133 (PR #520) läste ADR-0044 en timme innan den mergades.
    fynd = l.lasfynd(_las("docs/ADR/ADR-9999 Finns inte.md § Beslut", "lang/xx/ui.php"), ROT)
    assert len(fynd) == 2 and "ADR-9999" in fynd[0] and "lang/xx/ui.php" in fynd[1], fynd


def test_las_saknad_wikilank_pekas_ut():
    fynd = l.lasfynd(_las("[[ADR-9999 Finns inte]]"), ROT)
    assert fynd and "finns inte" in fynd[0], fynd


def test_las_saknad_rubrik_pekas_ut():
    # Issue 92 (PR #417) pekade på en rubrik som aldrig fanns.
    fynd = l.lasfynd(_las("[[Scheman och uppgifter]] § Förekomster"), ROT)
    assert fynd and "förekomster" in fynd[0], fynd


def test_las_rubrik_med_kolon_efter_hanvisningen_godtas():
    """Issue #3000: `## Tillägg 2026-12-25: En kampanjlänk …`."""
    import tempfile
    with tempfile.NamedTemporaryFile("w", suffix=".md", encoding="utf-8") as f:
        f.write("## Tillägg 2026-12-25: En kampanjlänk visar det nedsatta priset\n")
        f.flush()
        assert l._har_rubrik(f.name, "tillägg 2026-12-25")
        assert not l._har_rubrik(f.name, "tillägg 2026-12-2")


def test_las_delad_issue_och_lasanvisning_godtas():
    # `§ 57a` pekar på rubriken `57.`; allt efter rubriken är en läsanvisning.
    kropp = _las(
        "[[M10 Webbfrontend]] § 57a",
        "docs/ADR/ADR-0017 Missbruksvektorer.md § 4 Ägarbytesbonusen — vektorn och motmedlet",
        "[[ADR-0042 Designsystemet]] § Bildernas avvikelser",
    )
    assert l.lasfynd(kropp, ROT) == [], l.lasfynd(kropp, ROT)


def test_rapporten_bar_lasluckor_utan_rutfynd():
    text = l.rapport([], [], "fast", ["- `docs/x.md` finns inte på `main`."])
    assert text.startswith(l.RUBRIK) and "Läslistan" in text and "Rutan verkar" not in text


def _prov_rot(filer: dict[str, str]):
    import tempfile
    katalog = tempfile.TemporaryDirectory()
    for sokvag, text in filer.items():
        full = os.path.join(katalog.name, sokvag)
        os.makedirs(os.path.dirname(full), exist_ok=True)
        with open(full, "w", encoding="utf-8") as f:
            f.write(text)
    return katalog


def test_prov_som_namnger_en_fil_i_rutan_pekas_ut():
    with _prov_rot({"tests/Feature/XTest.php": "resource_path('js/pages/X.vue')"}) as rot:
        rader = l.foljande_prov(["resources/js/pages/X.vue"], rot)
    assert rader == ["- `tests/Feature/XTest.php` namnger `resources/js/pages/X.vue`"], rader


def test_prov_som_redan_star_i_rutan_pekas_inte_ut():
    with _prov_rot({"tests/Feature/XTest.php": "resource_path('js/pages/X.vue')"}) as rot:
        assert l.foljande_prov(["resources/js/pages/X.vue", "tests/Feature/XTest.php"], rot) == []
        # Globben: ingen rad att deklarera, men provet nämns att köra.
        innanfor = ["resources/js/pages/X.vue", "tests/Feature/**"]
        assert l.foljande_prov(innanfor, rot) == []
        assert l.riktade_prov(innanfor, rot) == ["tests/Feature/XTest.php"]


def test_glob_ger_en_rad_med_namngivande_prov_och_vaktprov():
    filer = {"tests/Feature/XTest.php": "resource_path('js/pages/X.vue')",
             "tests/Feature/ATest.php": "File::allFiles(resource_path('js'))",
             "tests/Feature/AnnatTest.php": "annat"}
    innanfor = ["resources/js/pages/X.vue", "tests/Feature/**"]
    with _prov_rot(filer) as rot:
        assert l.vaktprov(innanfor, rot) == []
        riktade = l.riktade_prov(innanfor, rot)
    text = l.rapport([], [], "fast", None, [], [], riktade)
    assert ("- 2 prov som redan ryms i rutan och inte behöver deklareras läser dess filer: "
            "XTest.php, ATest.php — kör dem riktat före hela sviten") in text, text
    assert "Befintliga prov som namnger en fil i rutan" in text, text
    assert "De följer med rutan" not in text and "Rutan verkar" not in text, text


def test_utskrivet_prov_namns_inte_trots_glob():
    with _prov_rot({"tests/Feature/XTest.php": "resource_path('js/pages/X.vue')"}) as rot:
        innanfor = ["resources/js/pages/X.vue", "tests/Feature/XTest.php", "tests/Feature/**"]
        assert l.riktade_prov(innanfor, rot) == []


def test_fler_an_tio_prov_kapas_och_genomgang_star_forst():
    filer = {f"tests/Feature/S{i:02d}Test.php": "resource_path('js/pages/X.vue')" for i in range(11)}
    filer["tests/Feature/Frontend/GenomgangTest.php"] = "File::allFiles(resource_path('js'))"
    with _prov_rot(filer) as rot:
        riktade = l.riktade_prov(["resources/js/pages/X.vue", "tests/Feature/**"], rot)
    rad = l.riktad_provrad(riktade)
    tio = ", ".join(["GenomgangTest.php"] + [f"S{i:02d}Test.php" for i in range(9)])
    assert rad.startswith("- 12 prov ") and f": {tio} och 2 till — " in rad, rad


def test_cli_skriver_raden_for_prov_som_ryms_genom_glob():
    ut = _kor_cli("### In scope\n\n```\nresources/js/components/CostTable.vue\ntests/Feature/**\n```\n")
    assert "prov som redan ryms i rutan" in ut and "GenomgangTest.php" in ut, ut


def test_prov_utan_namn_ur_rutan_pekas_inte_ut():
    with _prov_rot({"tests/Feature/XTest.php": "annat"}) as rot:
        assert l.foljande_prov(["resources/js/pages/X.vue"], rot) == []


def test_glob_i_rutan_ger_inga_prov():
    with _prov_rot({"tests/Feature/XTest.php": "app/Models/**"}) as rot:
        assert l.foljande_prov(["app/Models/**"], rot) == []


def test_rapporten_bar_prov_utan_rutfynd():
    text = l.rapport([], [], "fast", None, ["- `tests/XTest.php` namnger `app/X.php`"])
    assert text.startswith(l.RUBRIK) and "Befintliga prov som namnger en fil i rutan" in text
    assert "Rutan verkar sakna" not in text and "Utanför rutan:" not in text


def test_fil_med_fler_an_tio_prov_ger_en_rad_med_antalet():
    filer = {f"tests/Feature/S{i:02d}Test.php": "lang/en/ui.php" for i in range(11)}
    filer["tests/Feature/DesignTest.php"] = "components/FlashMessage.vue"
    with _prov_rot(filer) as rot:
        rader = l.foljande_prov(["lang/en/ui.php", "resources/js/components/FlashMessage.vue"], rot)
    assert rader == [
        "- `lang/en/ui.php` namnges av 11 prov",
        "- `tests/Feature/DesignTest.php` namnger `resources/js/components/FlashMessage.vue`",
    ], rader


def test_tio_prov_listas_ett_och_ett():
    filer = {f"tests/Feature/S{i:02d}Test.php": "lang/en/ui.php" for i in range(10)}
    with _prov_rot(filer) as rot:
        assert len(l.foljande_prov(["lang/en/ui.php"], rot)) == 10


def test_foljande_prov_pekar_ut_designsystemtest_for_flashmessage():
    rader = l.foljande_prov(["resources/js/components/FlashMessage.vue"], ROT)
    assert any("tests/Feature/Frontend/DesignsystemTest.php" in rad for rad in rader), rader


def test_vaktprov_som_laser_hela_katalogen_pekas_ut():
    filer = {"tests/Feature/GTest.php": "foreach (File::allFiles(resource_path('js')) as $f) {}",
             "tests/Feature/ATest.php": "File::allFiles(app_path())"}
    with _prov_rot(filer) as rot:
        vakter = l.vaktprov(["resources/js/components/CostTable.vue"], rot)
    assert vakter == ["tests/Feature/GTest.php"], vakter


def test_finder_mot_en_rot_i_en_variabel_kanns_igen():
    """#2968: NamnordningKallkodTest missades och föll först i CI."""
    for start in ("(new Finder)", "(new Finder())", "Finder::create()"):
        for katalog in ("app", "resources", "database", "lang", "app/Models"):
            text = f"{start}->files()->in($roten.'/{katalog}')->name('*.php')"
            assert l.last_katalog(text) == [katalog], (text, l.last_katalog(text))
    assert l.last_katalog("(new Finder)->files()->in($roten.'/tests')") == []
    assert l.last_katalog("(new Finder)->files()->in($roten.'/application')") == []
    with _prov_rot({"tests/Feature/GTest.php":
                    "foreach ((new Finder)->files()->in($roten.'/app')->name('*.php') as $f) {}"}) as rot:
        assert l.vaktprov(["app/Models/X.php"], rot) == ["tests/Feature/GTest.php"]
        assert l.vaktprov(["resources/js/X.vue"], rot) == []


def test_namnordningsprovet_pekas_ut_nar_rutan_ror_app():
    vakter = l.vaktprov(["app/Console/Commands/Mimers.php"], ROT)
    assert "tests/Feature/Sortering/NamnordningKallkodTest.php" in vakter, vakter


def test_vaktproven_skrivs_pa_en_rad_med_antalet_och_filnamnen():
    """M119: tio till tjugo rader vaktprov dränkte signalen. Filnamnen står
    utan sökväg, antalet först."""
    filer = {"tests/Feature/GTest.php": "File::allFiles(resource_path('js'))",
             "tests/Feature/ATest.php": "File::allFiles(resource_path('js'))"}
    with _prov_rot(filer) as rot:
        vakter = l.vaktprov(["resources/js/components/X.vue"], rot)
        text = l.rapport([], [], "fast", None, None, vakter)
    assert "- 2 vaktprov läser hela kataloger i rutan som text: " \
           "ATest.php, GTest.php — kör dem riktat före hela sviten" in text, text
    assert "tests/Feature" not in text, text


def test_vaktprov_i_rutan_eller_utan_traff_ger_ingen_rad():
    filer = {"tests/Feature/GTest.php": "File::allFiles(resource_path('js'))"}
    with _prov_rot(filer) as rot:
        assert l.vaktprov(["resources/js/X.vue", "tests/Feature/GTest.php"], rot) == []
        assert l.vaktprov(["app/Models/X.php", "lang/en/ui.php"], rot) == []


def test_prov_som_namnger_filen_far_inte_ocksa_vaktrad():
    filer = {"tests/Feature/GTest.php":
             "File::get(resource_path('js/components/X.vue')); File::allFiles(resource_path('js'))"}
    with _prov_rot(filer) as rot:
        assert len(l.foljande_prov(["resources/js/components/X.vue"], rot)) == 1
        assert l.vaktprov(["resources/js/components/X.vue"], rot) == []


def test_costtable_ger_vaktrad_for_genomgang_och_ikoner():
    rader = "\n".join(l.vaktprov(["resources/js/components/CostTable.vue"], ROT))
    assert "GenomgangTest.php" in rader, rader
    assert "IkonerTest.php" in rader, rader


def test_vaktprov_andrar_inte_avslutningskoden():
    _kor_cli("### In scope\n```shell\nresources/js/components/CostTable.vue\n```\n")  # check=True


def _kor_cli(kropp):
    import subprocess
    import tempfile
    with tempfile.NamedTemporaryFile("w", suffix=".md", delete=False, encoding="utf-8") as f:
        f.write(kropp)
    try:
        return subprocess.run(
            [sys.executable, os.path.join(ROT, ".github/scripts/omfangslint.py"), "--fil", f.name],
            capture_output=True, text=True, check=True, cwd=ROT,
        ).stdout
    finally:
        os.unlink(f.name)


def test_cli_namnger_provet_som_haller_ci_yml_utanfor_ci():
    kropp = "### In scope\n\n```\n.github/workflows/ci.yml\n```\n"
    ut = _kor_cli(kropp)
    assert "tests/Feature/Drift/BeroendegranskningTest.php" in ut, ut


def test_cli_skriver_lasluckorna():
    ut = _kor_cli(_las("docs/ADR/ADR-9999 Finns inte.md § Beslut"))
    assert "ADR-9999" in ut and "Läslistan" in ut, ut


if __name__ == "__main__":
    testfunktioner = [
        (namn, func) for namn, func in sorted(globals().items())
        if namn.startswith("test_") and callable(func)
    ]

    lyckade = 0
    misslyckade = []
    for namn, func in testfunktioner:
        try:
            func()
        except AssertionError as e:
            misslyckade.append((namn, str(e)))
            print(f"✗ {namn}: {e}")
        except Exception as e:
            misslyckade.append((namn, f"{type(e).__name__}: {e}"))
            print(f"✗ {namn} (oväntat fel): {e}")
        else:
            lyckade += 1
            print(f"✓ {namn}")

    print(f"\n{lyckade}/{len(testfunktioner)} tester gröna.")
    if misslyckade:
        print(f"{len(misslyckade)} misslyckade:")
        for namn, fel in misslyckade:
            print(f"  - {namn}: {fel}")
        sys.exit(1)
