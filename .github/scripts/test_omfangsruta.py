#!/usr/bin/env python3
"""Enhetstester för omfangsruta.py - ren python3, inget pytest.

Samma form som test_ko.py och av samma skäl (issue 259,
beslut 11): stdlib-`assert` och ett `if __name__ == "__main__"`-block. Modulen
går att importera utan sidoeffekter - allt som kör ett kommando ligger i
`main()`.

Det som prövas är rutans läge och deklarationen, alltså regeln som infördes
efter issue 83 (PR #392): `bedom_fil()` är hela ordningen mellan `In scope`, ett
beviljat undantag, `Out of scope` och en deklarerad fil, och den ordningen är
det som avgör om en PR fälls. `omfangslage()` prövas särskilt på att den faller
tillbaka på `fast` - en axel som inte går att läsa ska routa till banan med MER
kontroll, inte mindre (se docs/Process/Lärdomar.md om extract_risk_class()).

Körs av CI (.github/workflows/ci.yml, steget "Pipelinens egna enhetstester")
och lokalt med:
    python3 .github/scripts/test_omfangsruta.py
"""
import io
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import omfangsruta as o


INNANFOR = ["app/Support/Frontend/ActiveContainer.php", "tests/Feature/Frontend/**"]
UTANFOR = ["app/Models/**", "lang/**"]


def _bedom(fil, deklarerade=(), lage="fast", undantag=()):
    return o.bedom_fil(fil, INNANFOR, UTANFOR, list(undantag), list(deklarerade), lage)


# =====================================================================
# omfangslage() - fältet i issuen
# =====================================================================

def test_lage_saknas_ger_fast():
    """Issues skrivna innan fältet fanns beter sig exakt som förut."""
    assert o.omfangslage("### In scope\n\n```\napp/**\n```\n") == "fast"


def test_lage_sparad_lases():
    kropp = "### Omfångsläge\n\nspårad\n\n### ambiguity\n\nlow\n"
    assert o.omfangslage(kropp) == o.OMFANGSLAGE_SPARAD


def test_lage_sparad_utan_diakriter_lases():
    """`sparad` utan å duger - formuläret ger å, en handskriven issue kanske inte."""
    assert o.omfangslage("### Omfångsläge\n\nsparad\n") == o.OMFANGSLAGE_SPARAD


def test_lage_fast_lases_explicit():
    assert o.omfangslage("### Omfångsläge\n\nfast\n") == "fast"


def test_tomt_svar_ger_fast():
    """GitHubs `_No response_` är inte ett läge, och får inte vidga rutan."""
    assert o.omfangslage("### Omfångsläge\n\n_No response_\n") == "fast"


def test_felstavat_lage_ger_fast():
    """Fail-closed: det som inte går att läsa ger den strängare banan."""
    assert o.omfangslage("### Omfångsläge\n\nspårbar-ish\n") == "fast"


# =====================================================================
# deklarerade_sokvagar() - markören i PR-kroppen
# =====================================================================

def test_deklaration_lases_ur_kodblock():
    kropp = (
        "## Omfångsrutan\n\n"
        "Utanför rutan:\n```\napp/Http/Controllers/ItemController.php\n```\n"
    )
    assert o.deklarerade_sokvagar(kropp) == ["app/Http/Controllers/ItemController.php"]


def test_deklaration_i_loptext_raknas_inte():
    """Stelheten är poängen - PR #231 visar vad en fri form kostar."""
    kropp = "Utanför rutan ligger app/Http/Controllers/ItemController.php, men den behövs.\n"
    assert o.deklarerade_sokvagar(kropp) == []


def test_ingen_markor_ger_tom_lista():
    assert o.deklarerade_sokvagar("## Sammanfattning\n\nInget särskilt.\n") == []


def test_mallens_exempel_i_html_kommentar_raknas_inte():
    """PR-mallen visar formen med ett exempel, och halvifyllda mallar är
    normalfallet - exemplet får aldrig bli en verklig deklaration."""
    mall = io.open(
        os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))),
                     "pull_request_template.md"),
        encoding="utf-8",
    ).read()
    assert o.deklarerade_sokvagar(mall) == []


def test_deklaration_utanfor_kommentar_lases_i_samma_kropp():
    """Och den riktiga deklarationen läses ändå, med mallens kommentar kvar."""
    kropp = (
        "<!--\nUtanför rutan:\n```\napp/Exempel.php\n```\n-->\n\n"
        "Utanför rutan:\n```\napp/Http/Controllers/ItemController.php\n```\n"
    )
    assert o.deklarerade_sokvagar(kropp) == ["app/Http/Controllers/ItemController.php"]


# =====================================================================
# bedom_fil() - ordningen mellan de fyra utfallen
# =====================================================================

def test_andringsloggens_post_ar_inte_kod():
    assert o.kodfiler(["resources/changelog/v0.50.0.md"]) == []


def test_andringsloggens_post_slapper_inte_kod_bredvid():
    assert o.kodfiler(
        ["resources/changelog/v0.50.0.md", "resources/js/app.js"]
    ) == ["resources/js/app.js"]


def test_fil_i_rutan_ar_ok_i_bada_lagena():
    for lage in ("fast", o.OMFANGSLAGE_SPARAD):
        assert _bedom("tests/Feature/Frontend/SkalTest.php", lage=lage)[0] == "ok"


def test_odeklarerad_fil_faller_i_sparat_lage():
    """Tripwiren mot en session som vandrar är kvar i det spårade läget."""
    utfall, text = _bedom("app/Http/Controllers/ItemController.php",
                          lage=o.OMFANGSLAGE_SPARAD)
    assert utfall == "brott"
    assert o.DEKLARATIONSMARKOR in text


def test_deklarerad_fil_slapps_igenom_i_sparat_lage():
    utfall, text = _bedom(
        "app/Http/Controllers/ItemController.php",
        deklarerade=["app/Http/Controllers/ItemController.php"],
        lage=o.OMFANGSLAGE_SPARAD,
    )
    assert utfall == "deklarerad"
    assert "omfångsdrift" in text


def test_deklarerad_fil_faller_i_fast_lage():
    """Deklarationen vidgar ingenting där issuen inte bett om det."""
    assert _bedom(
        "app/Http/Controllers/ItemController.php",
        deklarerade=["app/Http/Controllers/ItemController.php"],
        lage="fast",
    )[0] == "brott"


def test_out_of_scope_faller_aven_deklarerad():
    """Out of scope är ett beslut, inte en gissning - det går inte att
    deklarera sig förbi det."""
    utfall, text = _bedom(
        "app/Models/Container.php",
        deklarerade=["app/Models/Container.php"],
        lage=o.OMFANGSLAGE_SPARAD,
    )
    assert utfall == "brott"
    assert "Out of scope" in text


def test_beviljat_undantag_slapps_igenom_i_bada_lagena():
    undantag = [("app/Http/Controllers/ItemController.php", "https://example/1")]
    for lage in ("fast", o.OMFANGSLAGE_SPARAD):
        utfall, text = _bedom("app/Http/Controllers/ItemController.php",
                              lage=lage, undantag=undantag)
        assert utfall == "beviljad"
        assert "arkitektsvaret" in text


# =====================================================================
# undantag_ur_kommentar() - arkitektsvarets markör
# =====================================================================

def test_undantag_lases_med_rak_markor():
    kropp = ("### Opus 5 - arkitektsvar på kvarstående fynd\n\n"
             "Beviljat undantag från omfångsrutan:\n```\napp/Support/Notification/LocaleResolver.php\n```\n"
             f"\n{o.ARKITEKTSVAR_MARKOR}\n")
    assert o.undantag_ur_kommentar(kropp) == ["app/Support/Notification/LocaleResolver.php"]


def test_undantag_lases_med_markor_i_fetstil():
    """PR #436: markören i fetstil, en tom rad, sedan kodblocket - kön körde om CI, grinden såg inget."""
    kropp = ("### Opus 5 - arkitektsvar på Frågor och antaganden\n\n"
             "**Beviljat undantag från omfångsrutan:**\n\n```\nresources/css/app.css\n```\n"
             f"\n{o.ARKITEKTSVAR_MARKOR}\n")
    assert o.undantag_ur_kommentar(kropp) == ["resources/css/app.css"]


def test_undantag_kraver_pipelinens_markor():
    """Rubrik och markör räcker inte: alla kommentarer postas under samma konto,
    och en agent som härmar formen ur tråden ska inte kunna bevilja sig själv."""
    kropp = ("### Opus 5 - arkitektsvar på kvarstående fynd\n\n"
             "Beviljat undantag från omfångsrutan:\n```\napp/Models/Item.php\n```\n")
    assert o.undantag_ur_kommentar(kropp) == []


def test_undantag_kraver_arkitektrubrik():
    """En begäran om undantag som citerar markören är inte ett beviljande (PR #386)."""
    kropp = ("### Begäran om arkitekturbeslut\n\n"
             "Beviljat undantag från omfångsrutan:\n```\ntests/Feature/Utlaning/UtlaningsnotisTest.php\n```\n"
             f"\n{o.ARKITEKTSVAR_MARKOR}\n")
    assert o.undantag_ur_kommentar(kropp) == []


def test_undantag_kraver_markoren_pa_egen_rad():
    kropp = ("### Arkitektsvar\n\nJag skriver Beviljat undantag från omfångsrutan: i löptext.\n"
             "```\napp/Models/Item.php\n```\n"
             f"\n{o.ARKITEKTSVAR_MARKOR}\n")
    assert o.undantag_ur_kommentar(kropp) == []


def test_deklaration_som_glob_matchar_undertradet():
    """Samma matchning som rutan själv använder, inte en egen."""
    assert _bedom(
        "app/Support/Item/Status.php",
        deklarerade=["app/Support/Item/**"],
        lage=o.OMFANGSLAGE_SPARAD,
    )[0] == "deklarerad"


# =====================================================================
# olasbar_deklaration() - PR #469 deklarerade i fetstil och punktlista
# =====================================================================

def test_deklarationsmarkor_i_fetstil_lases():
    kropp = "**Utanför rutan:**\n```\nroutes/console.php\n```\n"
    assert o.deklarerade_sokvagar(kropp) == ["routes/console.php"]


def test_deklaration_som_punktlista_ar_olasbar_och_sags_ut():
    """PR #469:s form, ordagrant i sina delar: sakligt rätt, maskinellt oläsbar."""
    kropp = (
        "**Utanför rutan** (issuen står i läget `spårad`, så ändringen görs och "
        "deklareras här):\n\n"
        "- `routes/console.php` — krävs av \"Klart när\" punkt 9.\n"
        "- `tests/Feature/Missbruk/RattsligSparrTest.php` — krävs av samma punkt.\n"
    )
    assert o.deklarerade_sokvagar(kropp) == []
    assert o.olasbar_deklaration(kropp)


def test_lasbar_deklaration_ar_inte_olasbar():
    kropp = "Utanför rutan:\n```\nroutes/console.php\n```\n"
    assert not o.olasbar_deklaration(kropp)


def test_mallens_kommentar_ger_ingen_olasbar_deklaration():
    """En halvifylld mall nämner markören i sin HTML-kommentar - det är inte ett försök."""
    kropp = "<!--\nUtanför rutan:\n```\napp/Exempel.php\n```\n-->\n\n## Kontroller\n"
    assert not o.olasbar_deklaration(kropp)


# =====================================================================
# globbar() - en kommentar efter sökvägen på en kodblocksrad (PR #723)
# =====================================================================

def test_kommentar_efter_tva_blanksteg_skars_bort():
    text = "```\napp/Http/Controllers/TodoController.php        (bara konstanten)\n```"
    assert o.globbar(text) == ["app/Http/Controllers/TodoController.php"]


def test_parentes_efter_ett_blanksteg_skars_bort():
    text = "```\ntests/Feature/Frontend/TodovyTest.php (grupprovet: 2026-06-20 blir this_week)\n```"
    assert o.globbar(text) == ["tests/Feature/Frontend/TodovyTest.php"]


def test_ett_blanksteg_i_filnamnet_behalls():
    """Valvets filnamn bär blanksteg - ett ensamt avslutar inte sökvägen."""
    assert o.globbar("```\ndocs/00 Index.md\n```") == ["docs/00 Index.md"]


def test_katalograd_med_filnamn_under_slas_ihop():
    """Formen ur #2540 / #786: katalogen på en rad, filerna på raderna under."""
    text = (
        "```\n"
        "resources/js/components/\n"
        "UiTabs.vue\n"
        "tests/Feature/Frontend/\n"
        "FlikradTest.php\n"
        "ItemflikTest.php\n"
        "```"
    )
    assert o.globbar(text) == [
        "resources/js/components/UiTabs.vue",
        "tests/Feature/Frontend/FlikradTest.php",
        "tests/Feature/Frontend/ItemflikTest.php",
    ]


def test_katalograd_utan_filnamn_under_blir_hela_katalogen():
    text = "```\napp/Actions/Trash/\nroutes/web.php\n```"
    assert o.globbar(text) == ["app/Actions/Trash/", "routes/web.php"]


def test_bart_filnamn_forst_blir_som_i_dag():
    text = "```\npackage.json\napp/Models/\n```"
    assert o.globbar(text) == ["package.json", "app/Models/"]


def test_katalograd_med_glob_slas_ihop_med_filnamn():
    text = "```\nlang/*/\nui.php\n```"
    assert o.globbar(text) == ["lang/*/ui.php"]


# =====================================================================
# prov_foljer_rutan() - ett befintligt prov som namnger en fil i rutan
# =====================================================================

RUTA = ["app/Actions/Schedule/ListTodo.php", "resources/js/pages/Containers/Tasks.vue", "app/Models/**"]


def test_prov_som_laser_vyn_som_text_foljer():
    kalla = "file_get_contents(resource_path('js/pages/Containers/Tasks.vue'))"
    assert o.prov_foljer_rutan("tests/Feature/Frontend/ContainerflikTest.php", RUTA, kalla) == \
        "resources/js/pages/Containers/Tasks.vue"


def test_prov_som_importerar_klassen_foljer():
    kalla = "use App\\Actions\\Schedule\\ListTodo;"
    assert o.prov_foljer_rutan("tests/Feature/Uppgift/TodoTest.php", RUTA, kalla) == \
        "app/Actions/Schedule/ListTodo.php"


def test_nytt_prov_foljer_inte():
    assert o.prov_foljer_rutan("tests/Feature/Uppgift/NyttTest.php", RUTA, None) is None


def test_prov_som_inte_namnger_rutan_foljer_inte():
    assert o.prov_foljer_rutan("tests/Feature/Uppgift/TodoTest.php", RUTA, "use App\\Models\\Item;") is None


def test_bara_prov_kan_folja():
    kalla = "use App\\Actions\\Schedule\\ListTodo;"
    assert o.prov_foljer_rutan("app/Http/Controllers/TodoController.php", RUTA, kalla) is None


def test_foljande_prov_slapps_igenom_i_laget_fast():
    utfall, text = o.bedom_fil("tests/Feature/Uppgift/TodoTest.php", INNANFOR, UTANFOR, [], [], "fast",
                               "app/Support/Frontend/ActiveContainer.php")
    assert utfall == "följer", (utfall, text)


def test_out_of_scope_gar_fore_ett_foljande_prov():
    utfall, _ = o.bedom_fil("lang/en/ui.php", INNANFOR, UTANFOR, [], [], "fast", "app/Models/Item.php")
    assert utfall == "brott"


def test_namn_for_fil_ger_sokvagen_under_resources_js():
    namn = o.namn_for_fil("resources/js/components/FlashMessage.vue")
    assert "components/FlashMessage.vue" in namn, namn
    assert "js/components/FlashMessage.vue" in namn, namn


def test_grinden_foljer_prov_som_skriver_sokvagen_under_resources_js():
    traff = o.prov_foljer_rutan("tests/Feature/Frontend/DesignsystemTest.php",
                                ["resources/js/components/FlashMessage.vue"],
                                "bär inga råa färgklasser i components/FlashMessage.vue")
    assert traff == "resources/js/components/FlashMessage.vue", traff


def _kor_main(filer, gren="docs/foo", kropp=""):
    """Kör main() med andrade_filer() ersatt; ger (exit, stdout)."""
    original = o.andrade_filer
    o.andrade_filer = lambda bas: list(filer)
    miljo = {"PR_BODY": kropp, "HEAD_REF": gren, "BASE_SHA": "x"}
    gammalt = {k: os.environ.get(k) for k in miljo}
    os.environ.update(miljo)
    stdout = sys.stdout
    sys.stdout = ut = io.StringIO()
    try:
        kod = o.main()
    finally:
        sys.stdout = stdout
        o.andrade_filer = original
        for k, v in gammalt.items():
            if v is None:
                os.environ.pop(k, None)
            else:
                os.environ[k] = v
    return kod, ut.getvalue()


def test_kod_utan_issue_pa_annan_gren_faller():
    kod, ut = _kor_main(["resources/js/x.vue", "docs/a.md"])
    assert kod == 1, kod
    assert "::error" in ut, ut


def test_docs_och_github_utan_issue_ger_varning():
    kod, ut = _kor_main(["docs/a.md", ".github/x.yml", ".claude/s.json", "AGENTS.md", "CLAUDE.md"])
    assert kod == 0, kod
    assert "::warning" in ut and "::error" not in ut, ut


def test_varje_kodkatalog_faller():
    for katalog in ("app", "bootstrap", "config", "database", "lang",
                    "public", "resources", "routes", "tests"):
        kod, _ = _kor_main([f"{katalog}/x.php"])
        assert kod == 1, katalog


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
