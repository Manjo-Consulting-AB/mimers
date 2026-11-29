#!/usr/bin/env -S python3 -u
"""Plockar äldsta öppna GitHub-issue och kör den genom Deepseek -> (vid fel) Sonnet,
med Sonnet-review på varje PR oavsett risk_class innan merge - automatisk oavsett
axel så länge systemet är i förproduktion utan testare (se ADR-0026, uppföljning
2026-09-05). En obesvarad fråga i PR-kroppen eskaleras smalt till Opus
(arkitekten) i stället för att gå direkt till Tony - se run_opus_answer(). Se
ADR-0025/0026 (uppföljning 2026-09-03, 2026-09-05)/0027.

Varje körning börjar med att svara på Tonys egna arkitektfrågor: en öppen PR med
etiketten `fraga:arkitekt` får sin sista mänskliga kommentar besvarad av Opus -
med diffen den här gången - innan issue-kön betas av. Se besvara_arkitektfragor().
Direkt därefter körs `atgarda:arkitektsvar`: Tony sätter den etiketten själv när
han bedömer att ett postat arkitektsvar ska genomföras, och åtgärdsloopen kör
det svaret som fynd och mergar automatiskt vid godkänt. Se atgarda_arkitektsvar().

Körs i en isolerad git worktree (../mimers-worktrees/<gren>), inte i huvudarbetsträdet -
se ADR-0026: Docker valdes bort just för att batch-agenter redan körs isolerat i worktrees.
"""
import subprocess
import json
import sys
import os
import re
import fcntl
import signal
import shutil
import tempfile
import time
from datetime import datetime, timedelta, timezone
from zoneinfo import ZoneInfo

# Ovillkorligen oskiftad utskrift - relevant oavsett hur skriptet startas
# (shebangens -u gäller bara vid direkt körning, inte `python3 script.py`).
# Utan den flushas print()-loggen aldrig till disk innan en kill -9, vilket
# gjorde det första skarpa testet (issue #91) blint för hur långt körningen
# hunnit.
sys.stdout.reconfigure(line_buffering=True)
sys.stderr.reconfigure(line_buffering=True)


sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import omfangslint  # noqa: E402  - samma katalog, ingen paketstruktur
import omfangsruta  # noqa: E402  - samma katalog
import granskningsspar  # noqa: E402  - samma katalog
import pr_kroppen  # noqa: E402  - samma katalog; CI:s grind för retro-fälten


def is_peak_hour() -> bool:
    """Sant under DeepSeeks peak hours (UTC, vardagar) - vi vill inte köra mot
    dem då. Två fönster: 01:00-03:59 och 06:00-09:59 UTC, måndag-fredag."""
    now = datetime.now(timezone.utc)
    is_weekday = now.weekday() < 5  # 0 = måndag ... 6 = söndag
    hour = now.hour

    if is_weekday:
        if 1 <= hour < 4:
            return True
        if 6 <= hour < 10:
            return True

    return False


def avbryt_vid_peak():
    """Avbryter en körning som kan starta DeepSeek när det är peak-tid.

    Låg fram till 2026-09-05 på modulnivå, före låset och oavsett läge. Sedan
    arkitektbanan finns (besvara_arkitektfragor) duger inte det: den kör Opus,
    inte DeepSeek, och en fråga Tony ställer 07:15 en vardag ska inte ligga
    obesvarad till 10:00 UTC för en kvot den aldrig rör. Varje bana som kan
    starta DeepSeek kallar den här i stället - arkitektbanan gör det inte.
    """
    if is_peak_hour():
        print("Hoppar över körning: Peak hours pågår (UTC).")
        sys.exit(0)

REPO_ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
# Syskon till repot, inte under det: Claude Code läser CLAUDE.md i varje katalog
# ovanför arbetskatalogen, så en worktree inuti huvudcheckouten ger agenten två versioner.
WORKTREE_BASE = os.path.join(os.path.dirname(REPO_ROOT), "mimers-worktrees")
LOCK_PATH = os.path.join(REPO_ROOT, ".claude", "process-next-issue.lock")
GH_REPO = "Manjo-Consulting-AB/mimers"

# Kortaste granskningsutlåtande som får bära ett godkännande. Se run_review().
# Den första granskningen går igenom hela diffen och blir alltid lång. Ett
# uppföljningsvarv som bekräftar att ett enda fynd är åtgärdat är legitimt
# kort - samma tröskel på båda kastade ett giltigt godkännande på PR #162
# (241 tecken) och brände sedan tre åtgärdsvarv på ett "fynd" som i själva
# verket var godkännandet. Därav två trösklar. Det tappade svaret som
# heuristiken faktiskt finns för ("review:approved satt på #113.") är en
# rad på ~30 tecken och fastnar fortfarande i den lägre.
MIN_GRANSKNINGSTEXT = 400
MIN_GRANSKNINGSTEXT_UPPFOLJNING = 150

# Lägsta andel kvar av Anthropic-kontots rullande 5-timmarsfönster för att
# påbörja ett nytt issue. Se usage_ok_to_proceed().
MIN_USAGE_REMAINING = 0.15

# Etiketten Tony sätter på en PR för att lyfta en egen fråga till arkitekten.
# ASCII av samma skäl som `svar:kodandring-kravs`: etikettnamnet går genom
# gh:s REST-sökväg, och ett `å` där är en percent-kodning som inte tillför
# något. Se besvara_arkitektfragor().
ARKITEKT_LABEL = "fraga:arkitekt"

# Varje kommentar pipelinen själv postar inleds med en `### `-rubrik
# (granskningsanalys, verifieringsvarv, arkitektsvar, CI-notis). Frågan från
# en människa gör det inte - det är hela skillnaden arkitektbanan behöver för
# att veta var i tråden frågan börjar. Se arkitektfraga_ur_kommentarer().
MASKINKOMMENTAR_PREFIX = "### "

# Etiketten Tony sätter på en PR för att låta åtgärdsloopen köra på Opus
# senaste arkitektsvar, i stället för att köra --resume-pr i en terminal.
# Speglar ARKITEKT_LABEL: den frågar, den här agerar på svaret. Se
# atgarda_arkitektsvar().
ATGARDA_LABEL = "atgarda:arkitektsvar"

# Etiketten pipelinen sätter själv medan åtgärdsloopen körs på ett arkitektsvar.
# ATGARDA_LABEL tas bort direkt (fail-closed, se atgarda_arkitektsvar()), och
# utan den här stod PR:en i 25 minuter utan ett enda spår av att något hänt -
# ingen etikett, ingen kommentar, ingen notis (PR #192, 2026-09-05). Den sätts
# vid start och tas bort i alla utgångar.
PAGAR_LABEL = "atgarda:pagar"

# Första raden i beskedet om att en väntande ATGARDA_LABEL ligger still över
# peak hours. Dubbelt använd: som rubrik när det postas, och som markör för att
# det redan är postat. Se peak_besked_atgarda().
PEAK_BESKED_RUBRIK = "### Åtgärdsloopen väntar på peak hours"

# Etiketten granskaren sätter själv på en PR när den har triagerat PR-kroppens
# "## Frågor och antaganden" och inget av punkterna krävde ett arkitekturbeslut
# - se ska_eskalera_till_arkitekt() och bygg_granskningsprompt(). Till skillnad
# från ARKITEKT_LABEL och ATGARDA_LABEL, som är Tonys egna vägar TILL
# arkitekten, är den här granskningens väg FÖRBI arkitekten: satt av modellen
# själv, efter samma etikett-mönster som review:approved (se run_review()s
# docstring om varför en label och inte fritext).
ARKITEKTFRAGA_BESVARAD = "fraga:besvarad"

# Osynlig markör sist i varje arkitektsvar pipelinen själv postar. omfangsruta.py
# godtar ett beviljat undantag bara i en kommentar som bär den, eftersom rubriken
# ensam kan skrivas av vem som helst med `gh` - alla kommentarer postas under samma
# konto. Speglad, inte importerad, av samma skäl som UNDANTAGSMARKOR nedan.
ARKITEKTSVAR_MARKOR = "<!-- mimers-pipeline: arkitektsvar -->"

# Bortre gräns för ett enskilt modellanrop (DeepSeek, Sonnet, Opus). Ett normalt
# anrop tar minuter, en hel implementation sällan över en halvtimme. Taket finns
# för det anrop som aldrig kommer tillbaka: utan det håller körningen flock:en för
# evigt, och varje cron-körning därefter skriver bara "lock upptagen" och avslutar
# - kön står still utan en enda notis. Med taket blir det en krasch, och en krasch
# har redan sin väg till Tony.
AGENT_TIMEOUT = 90 * 60

# Bortre gräns för att vänta in CI (`gh pr checks --watch`). CI tar ~4 minuter; en
# körning som står i kö i en halvtimme är ett problem hos GitHub, inte ett skäl att
# hålla låset.
CI_VANT_TIMEOUT = 30 * 60

# Hur länge en commit utan en enda registrerad check-run väntas in innan läget
# läses som "inga checkar". Actions registrerar körningen inom sekunder efter en
# push, men inte alltid före kön frågar: PR #1413 mergeprövades 19:50:30 och
# fick sina check-runs 19:51:02. Kortare än CI_VANT_TIMEOUT, så att en commit
# som aldrig får CI inte håller låset en halvtimme.
CI_REGISTRERING_TIMEOUT = 10 * 60
CI_POLL_INTERVALL = 15

# CI-stegen mergespärren kan åtgärda själv. Namnen måste vara exakt de i
# .github/workflows/ci.yml - test_process_next_issue.py vaktar det.
CI_STEG_OMFANG = "Diffen ligger innanför omfångsrutan"
CI_STEG_TESTER = "Tester"

# När sviten är röd redan på main kan inget issue bli klart: varje försök fälls av
# samma fel, och CI på PR:en blir röd av samma skäl. Kön pausar då i stället för
# att bränna försök, och tillståndet sparas här så att nästa cron-körning inte
# kör om samma prövning var tionde minut. Se stanna_pa_rod_bas().
BAS_ROD_TILLSTAND = os.path.join(os.path.dirname(os.path.dirname(os.path.dirname(
    os.path.abspath(__file__)))), ".claude", "bas-rod.json")
BAS_ROD_PAUS = 60 * 60

# =====================================================================
# KONFIGURATION & HJÄLPFUNKTIONER
# =====================================================================

def pushover_prio_och_ljud(message):
    """Prio och ljud efter meddelandets inledande emoji: 🚨/⚠️ kräver Tony, ✅ är godkänd/mergad."""
    if message.startswith(("🚨", "⚠️")):
        return "1", "tugboat"
    if message.startswith("✅"):
        return "0", "magic"
    return "-1", None


def send_pushover(message):
    """Anropar det lokala skriptet ~/.local/bin/notify-tony säkert utan skal-exekvering."""
    script_path = os.path.expanduser("~/.local/bin/notify-tony")
    prio, ljud = pushover_prio_och_ljud(message)
    try:
        subprocess.run([script_path, message, "Claude", prio, ljud or ""], check=True)
    except Exception as e:
        print(f"⚠️ Kunde inte skicka Pushover-notis via {script_path}: {e}")


# Linux vägrar exekvera ett kommando där ett enskilt argument är längre än
# MAX_ARG_STRLEN (32 sidor = 128 KiB, hårdkodat i kärnan, går inte att höja med
# ulimit). Överskridet argument ger execve() E2BIG, som Python rapporterar som
# "[Errno 7] Argument list too long" - ett fel som pekar ut kommandot men inte
# vilket argument som var för långt. Gränsen speglas här bara för att kunna ge
# den upplysningen; ingen prompt får längre gå via argv (se call_claude_direct()).
MAX_ARG_STRLEN = 128 * 1024


def run_cmd(args, check=True, capture_output=True, cwd=None, env=None, input=None,
            timeout=None):
    """Kör terminalkommandon säkert (utan shell=True).

    `input` skickas på processens stdin i stället för som argument. Det är enda
    vägen för text som kan bli stor (prompter med hela PR-diffen i): argv har en
    hård längdgräns per argument, stdin har ingen.

    `timeout` är opt-in, aldrig förvalt. De flesta anropen här är agentkörningar
    som lagligen tar 20-40 minuter, och ett globalt tak hade dödat dem mitt i.
    Taket sätts därför bara av git_natverk() på de git-kommandon som rör
    objektlagret eller nätet - de enda som kan blockera tyst för evigt (se
    GIT_NATVERK_TIMEOUT).
    """
    for arg in args:
        if len(arg) > MAX_ARG_STRLEN:
            raise Exception(
                f"Argumentet till '{args[0]}' är {len(arg)} tecken - över kärnans "
                f"gräns på {MAX_ARG_STRLEN}. Skicka texten på stdin via run_cmd(..., "
                f"input=...) i stället. Argumentets början: {arg[:200]!r}"
            )
    try:
        result = subprocess.run(args, text=True, capture_output=capture_output,
                                cwd=cwd, env=env, input=input, timeout=timeout)
    except subprocess.TimeoutExpired:
        # subprocess.run() dödar barnet innan den reser det här, så inget
        # git-kommando lever kvar och håller objektlagrets lås.
        raise TimeoutError(
            f"Kommando tog över {timeout} s och dödades: {' '.join(args)}"
        )
    if check and result.returncode != 0:
        cmd_str = " ".join(args)
        # Både stdout OCH stderr med, plus koden. `claude -p` skriver sina egna
        # fel på stdout och bara connector-varningen på stderr; en rapport som
        # bara visade stderr pekade därför ut ett autentiseringsfel som inte
        # fanns, varje gång anropet dog av något annat (issue #430, 2026-09-22).
        raise Exception(
            f"Kommando misslyckades: {cmd_str} (kod {result.returncode})"
            f"\nUT: {(result.stdout or '').strip()[-2000:]}"
            f"\nFEL: {(result.stderr or '').strip()[-2000:]}"
        )
    return result


# =====================================================================
# OBJEKTLAGRETS UNDERHÅLL
# =====================================================================
# Repot ligger på en NFS-mount från NAS:en (192.168.1.16:/volume1/tonygit),
# monterad `hard`. Två konsekvenser styr koden nedan:
#
#   1. Varje LÖST git-objekt är en egen filöppning över nätet. `git push` läser
#      hela objektlagret i `pack-objects` INNAN den skriver ut "Counting
#      objects", så kostnaden är linjär i antalet lösa objekt - och osynlig i
#      terminalen medan den pågår.
#   2. `hard` betyder att en trög NAS aldrig ger ett fel. Git blockerar och
#      återförsöker i stället, utan utskrift och utan bortre gräns.
#
# Tillsammans gav de issue 71b:s hängning. Gits egen auto-gc går först vid 6700
# lösa objekt (gc.auto) och hann aldrig slå till: 70 issues byggde 4781 lösa
# objekt utan att en enda gc körts sedan klonen 2026-08-29, och pushen tog
# ~600 s. En `git gc` packade ihop dem till 480 och tog pushen till 0,7 s.
#
# Taket är satt långt under gits eget: en gc här kostar ~100 s och behöver
# därför köras ofta och billigt, inte sällan och dyrt.
LOSA_OBJEKT_TAK = 1200

# Bortre gräns för de git-kommandon som rör nätet eller objektlagret. Tilltaget
# att rymma en normal push med marginal - det är den tysta blockeringen som ska
# fångas, inte en långsam men framåtskridande överföring.
GIT_NATVERK_TIMEOUT = 300


def rakna_losa_objekt():
    """Uppskattar antalet lösa objekt i objektlagret.

    Samma heuristik som gits egen auto-gc: räkna EN fanout-katalog och
    multiplicera med 256. Ett fullständigt `find` över .git/objects kostar
    tusentals stat()-anrop över NFS - just den kostnad vi är här för att
    undvika - medan det här är en enda katalogläsning.
    """
    fanout = os.path.join(REPO_ROOT, ".git", "objects", "17")
    try:
        return len(os.listdir(fanout)) * 256
    except OSError:
        return 0


def underhall_objektlagret(tvinga=False):
    """Packar ihop lösa objekt så att nästa `git push` inte hänger sig.

    Körs medan låset hålls och innan någon worktree finns, alltså utan
    samtidiga git-processer. `git gc` utan `--prune=now` behåller
    onåbara objekt i två veckor och räknar alla worktrees HEAD som rötter,
    så pågående arbete i mimers-worktrees/ kan inte skadas.
    """
    losa = rakna_losa_objekt()
    if not tvinga and losa < LOSA_OBJEKT_TAK:
        return False
    print(f"--> Packar ihop objektlagret (~{losa} lösa objekt)...")
    res = run_cmd(["git", "gc", "--quiet"], check=False, cwd=REPO_ROOT,
                  timeout=GIT_NATVERK_TIMEOUT)
    if res.returncode != 0:
        # Underhåll får aldrig fälla körningen: en misslyckad gc gör pushen
        # långsam, inte omöjlig.
        print(f"  ⚠ `git gc` misslyckades ({res.returncode}): {res.stderr.strip()}")
        return False
    print(f"  ✓ Objektlagret packat (~{rakna_losa_objekt()} lösa objekt kvar).")
    return True


def git_natverk(args, cwd, check=True):
    """Kör ett git-kommando som rör nätet/objektlagret med tak och ETT omförsök.

    Timeoutar det första försöket är den överlägset vanligaste orsaken att
    objektlagret svällt med lösa objekt (se LOSA_OBJEKT_TAK). Omförsöket
    föregås därför av en gc - det åtgärdar orsaken i stället för att bara
    hoppas på bättre tur, och gör pipelinen självläkande utan Tony.

    Noteras bör att `--no-verify` INTE hör hit: repot har inga egna hooks
    (bara .git/hooks/*.sample), så flaggan döljer ingenting utan skulle bara
    stänga av framtida hooks tyst.
    """
    try:
        return run_cmd(args, check=check, cwd=cwd, timeout=GIT_NATVERK_TIMEOUT)
    except TimeoutError as e:
        print(f"  ⚠ {e}")
        print("  ↻ Troligen ett svällt objektlager på NFS-mounten - packar och försöker igen.")
        underhall_objektlagret(tvinga=True)
        return run_cmd(args, check=check, cwd=cwd, timeout=GIT_NATVERK_TIMEOUT)


# Markören omfangsruta.py letar efter i arkitektsvaren. Speglad här i stället för
# importerad: omfangsruta.py körs i Actions och det här skriptet på VPS:en, och en
# importkoppling mellan dem vore en ny felkälla i bägge riktningar. Drift fångas i
# stället av test_process_next_issue.py, som importerar båda och jämför.
UNDANTAGSMARKOR = "Beviljat undantag från omfångsrutan:"


def beviljar_undantag(svar):
    """Beviljar det här arkitektsvaret ett undantag från omfångsrutan?

    Ren funktion, avsiktligt: hela beslutet är "står markören i texten", och
    formen är lika stel som omfangsruta.py:s egen läsning av den.
    """
    return UNDANTAGSMARKOR in (svar or "")


def kora_om_ci_efter_undantag(pr_number, svar):
    """Starta om CI när ett arkitektsvar beviljar undantag från omfångsrutan.

    omfangsruta.py läser beviljade undantag ur PR:ens kommentarer *vid körning*.
    Ett undantag som postas efter den sista körningen ändrar därför ingenting:
    steget står kvar rött, och med auto-merge på `review:approved` (ADR-0026,
    uppföljning 2026-09-05) hinner mergen före nästa körning. Det har hänt tre
    gånger - issue 223 (PR #231, M6, se omfangsruta.py:s docstring), och issue 72
    (PR #284) och 73 (PR #285) i M11, där Opus skrev instruktionen "Kör om CI"
    rakt ut i svaret och ingen gjorde det.

    Felar omkörningen är det inte värt att fälla PR-flödet på: grinden var röd
    redan, och värsta utfallet är det vi hade förut. Därför bara en varning.

    Returnerar id:t på den omstartade körningen, eller None.
    """
    if not beviljar_undantag(svar):
        return None

    print(f"--> Arkitektsvaret beviljar undantag från omfångsrutan - kör om CI på #{pr_number}.")
    return kor_om_ci(pr_number)


def kor_om_ci(pr_number):
    """Kör om de fallerade jobben i grenens senaste CI-körning och vänta tills
    omkörningen syns. Returnerar körningens id, eller None om den inte gick att
    starta.

    Väntan behövs för att anroparen ofta ska läsa CI direkt efteråt: `gh pr
    checks --watch` direkt efter `gh run rerun` kan hinna se den gamla, röda
    slutsatsen innan GitHub registrerat omkörningen, och svarar då rött utan
    att vänta.
    """
    try:
        gren = json.loads(run_cmd(["gh", "pr", "view", pr_number, "--json", "headRefName"],
                                  cwd=REPO_ROOT).stdout)["headRefName"]
        korningar = json.loads(run_cmd(
            ["gh", "run", "list", "--workflow", "ci.yml", "--branch", gren, "-L", "1",
             "--json", "databaseId"], cwd=REPO_ROOT).stdout)
        if not korningar:
            print("⚠️ Ingen CI-körning på grenen - grinden läser undantaget först vid nästa push.")
            return None
        korning = str(korningar[0]["databaseId"])
        run_cmd(["gh", "run", "rerun", korning, "--failed"], cwd=REPO_ROOT)
    except Exception as e:
        print(f"⚠️ Kunde inte köra om CI på #{pr_number}: {e}")
        return None

    for _ in range(12):
        status = run_cmd(["gh", "api", f"repos/{GH_REPO}/actions/runs/{korning}", "--jq", ".status"],
                         check=False, cwd=REPO_ROOT).stdout.strip()
        if status and status != "completed":
            return korning
        time.sleep(5)
    print(f"⚠️ Omkörningen {korning} syntes inte inom en minut - läser CI ändå.")
    return korning


def kapa_felutskrift(text, grans):
    """Kortar en felutskrift till högst ungefär `grans` tecken och behåller
    både början och slutet.

    Att bara ta början, som förr, tappade det viktigaste: rott-pa-basen.sh och
    Pest skriver sin sammanfattning sist. Issue 109 (#450) fick fyra försök med
    bara fillistan och första gröna filens testrader - aldrig vilka filer som
    fälldes eller att en markör fanns. Svansen får den större delen.
    """
    text = text or ""
    if len(text) <= grans:
        return text
    huvud = grans // 4
    svans = grans - huvud
    utelamnat = len(text) - huvud - svans
    return f"{text[:huvud]}\n[... {utelamnat} tecken utelämnade ...]\n{text[-svans:]}"


STEG_ANALYS = "analys"
STEG_TESTER = "tester"
STEG_ROTT_PA_BASEN = "rott-pa-basen"
STEG_BYGGE = "bygge"

# Katalogerna testforutsattningar.php jämför manifestets mtime mot. Speglade här
# i stället för importerade - skriptet är PHP och körs av `composer test`, det
# här skriptet är python och körs av kön. Drift fångas av
# test_process_next_issue.py, som jämför listan med skriptets.
BYGGKALLOR = ("resources/js", "resources/css")


def bygget_ar_inaktuellt(rot):
    """Är den byggda frontenden äldre än källorna, eller saknas den?

    Ren funktion, avsiktligt: hela beslutet är en mtime-jämförelse mot
    public/build/manifest.json, och den ska gå att pröva utan processanrop.

    Speglar testforutsattningar.php. Sedan issue 1152 (#1206) fäller det
    skriptet hela sviten när en fil under resources/js/ eller resources/css/
    är nyare än manifestet. Kön satte förr bara upp miljön en gång, i
    `composer setup`; varje försök som redigerade en .vue-fil efteråt föll
    därför innan ett enda prov körts, och utfallet avgjordes av i vilken
    ordning agenten råkade bygga (issue #1222, #1273). Kön äger miljön och
    håller därför bygget färskt i stället - skriptet i sig ska fortsatt säga
    till, inte laga (se dess docblock).

    Saknat manifest är samma fel som ett inaktuellt: UtrullningsartefaktTest
    läser filen. is_file och getmtime följer länkar, precis som PHP-varianten;
    followlinks speglar dess FOLLOW_SYMLINKS.
    """
    manifest = os.path.join(rot, "public", "build", "manifest.json")
    if not os.path.isfile(manifest):
        return True

    manifest_tid = os.path.getmtime(manifest)
    for katalog in BYGGKALLOR:
        sokvag = os.path.join(rot, katalog)
        if not os.path.isdir(sokvag):
            continue
        for katalog_rot, _, filer in os.walk(sokvag, followlinks=True):
            for fil in filer:
                try:
                    if os.path.getmtime(os.path.join(katalog_rot, fil)) > manifest_tid:
                        return True
                except OSError:
                    # En bruten länk eller en fil som hann försvinna säger
                    # ingenting om bygget; resten av trädet får avgöra.
                    continue

    return False


def run_local_tests(cwd):
    """
    Kvalitetsgrind: Pint (auto-fix, aldrig ett skäl att fela), PHPStan
    (composer analyse), frontendbygget när det är inaktuellt (npm run build),
    testsviten (composer test), och rott-pa-basen.sh -
    bevisar att nya/ändrade tester faktiskt är röda på baskommiten, annars
    bevisar en avbockad "Klart när"-punkt ingenting (se 13b i
    [[deepseek-shadow-run-results]]). Körs vid varje försök i FAS 1/2 och
    varje varv i granskningens åtgärdsloop - fel ska in i nästa försöks
    prompt, inte upptäckas först vid PR:en eller i CI, som inte ens blockerar
    merge på den här GitHub-planen.

    rott-pa-basen.sh behöver en committad HEAD att diffa mot basen. Committar
    därför tillfälligt och backar den (soft reset, rör varken index eller
    arbetsträd) oavsett utfall - STEG 5:s enda riktiga commit ska vara
    opåverkad.

    Returnerar (passed: bool, output: str, steg: str). `steg` säger vilket led
    som fällde - STEG_ANALYS, STEG_BYGGE, STEG_TESTER eller STEG_ROTT_PA_BASEN
    - och är tom när allt är grönt. Anroparen behöver skilja dem åt: bara ett
    rött testsvitsled kan bero på att sviten är röd redan på main (se
    sviten_ar_rod_pa_basen()), och ett rött byggled är agentens kod, inte
    basen.
    """
    run_cmd(["composer", "fix"], check=False, cwd=cwd)

    analyse = run_cmd(["composer", "analyse"], check=False, cwd=cwd)
    if analyse.returncode != 0:
        output = (analyse.stdout or "") + "\n" + (analyse.stderr or "")
        return False, f"PHPStan (composer analyse) hittade fel:\n{output}", STEG_ANALYS

    # Frontenden byggs bara i `composer setup`, en gång vid bootstrap. Utan
    # den här kontrollen faller varje försök som rör resources/ på
    # testforutsattningar.php - efter att agenten redan gjort sitt arbete
    # (issue #1222, #1273). Ett rött bygge returneras som eget led så att
    # agenten får byggets utskrift och inte ett förvirrande testfel.
    if bygget_ar_inaktuellt(cwd):
        print("--> Frontenden är äldre än resources/ - bygger om innan sviten körs...")
        bygge = run_cmd(["npm", "run", "build"], check=False, cwd=cwd)
        if bygge.returncode != 0:
            output = (bygge.stdout or "") + "\n" + (bygge.stderr or "")
            return False, f"Frontendbygget (npm run build) misslyckades:\n{output}", STEG_BYGGE

    res = run_cmd(["composer", "test"], check=False, cwd=cwd)
    if res.returncode != 0:
        return False, (res.stdout or "") + "\n" + (res.stderr or ""), STEG_TESTER

    # Den tillfälliga commiten behövs bara för att få ocommittat arbete in i
    # HEAD. Har agenten committat själv ligger ändringarna redan där, och
    # rott-pa-basen kan köras rakt av - att som förr returnera tidigt på ett
    # rent arbetsträd hade tyst hoppat över hela grinden i just det fallet.
    status = run_cmd(["git", "status", "--porcelain"], cwd=cwd).stdout.strip()
    tillfallig_commit = bool(status)
    if tillfallig_commit:
        run_cmd(["git", "add", "."], cwd=cwd)
        run_cmd(["git", "commit", "-m", "Tillfällig commit för rott-pa-basen-kontroll"], cwd=cwd)

    # Allt mellan den tillfälliga commiten och återställningen står i try: ett
    # nätfel i fetchen (eller något annat som reser) lämnade annars
    # "Tillfällig commit" kvar i grenens historik, och STEG 5 pushade den.
    try:
        git_natverk(["git", "fetch", "origin", "main"], cwd=cwd)
        base_sha = run_cmd(["git", "merge-base", "HEAD", "origin/main"], cwd=cwd).stdout.strip()
        head_sha = run_cmd(["git", "rev-parse", "HEAD"], cwd=cwd).stdout.strip()
        if head_sha == base_sha:
            # Varken arbetsträd eller commits skiljer sig från basen - rott-pa-basen
            # har inget nytt/ändrat test att pröva. Om det här var det enda försöket
            # fångar STEG 5:s egen "ingen ändring alls"-kontroll det separat.
            return True, "", ""

        rott_res = run_cmd(
            ["bash", ".github/scripts/rott-pa-basen.sh"], check=False, cwd=cwd,
            env={**os.environ, "BASE_SHA": base_sha},
        )
    finally:
        if tillfallig_commit:
            run_cmd(["git", "reset", "--soft", "HEAD~1"], cwd=cwd)

    rott_ok = (rott_res.returncode == 0)
    rott_output = (rott_res.stdout or "") + "\n" + (rott_res.stderr or "")
    if not rott_ok:
        return (False,
                f"Nya/ändrade tester är gröna redan på basen (rott-pa-basen.sh):\n{rott_output}",
                STEG_ROTT_PA_BASEN)

    return True, "", ""


# Basträden som rott-pa-basen.sh och sviten_ar_rod_pa_basen() bygger. Båda
# städar efter sig, men inte om processen dödas (kill -9, timeout) - och ett
# kvarlämnat träd är hundratals MB. Prefixen är till för stada_bastrad().
BASTRAD_PREFIX = ("mimers-rott-", "mimers-bas-")
BASTRAD_MAXALDER = 2 * AGENT_TIMEOUT


def lana_vendor(kalla, mal):
    """Ger basträdet en vendor utan att kopiera den: hårdlänkar kostar inget
    utrymme. Det som skrivs i vendor kopieras däremot på riktigt, annars
    skriver det rakt igenom till worktreens vendor: vendor/composer/ och
    vendor/autoload.php skrivs om av `composer dump-autoload` och pekar ut
    vilken app/ klasserna laddas ur, och Pest lägger sin resultatcache i
    pestphp/pest/.temp. Samma lista som i rott-pa-basen.sh. Går
    hårdlänkningen inte, blir det en vanlig kopia."""
    if run_cmd(["cp", "-al", kalla, mal], check=False).returncode == 0:
        for egen in ("composer", "autoload.php", os.path.join("pestphp", "pest", ".temp")):
            run_cmd(["rm", "-rf", os.path.join(mal, egen)])
            if os.path.exists(os.path.join(kalla, egen)):
                run_cmd(["cp", "-r", os.path.join(kalla, egen), os.path.join(mal, egen)])
    else:
        run_cmd(["rm", "-rf", mal])
        run_cmd(["cp", "-r", kalla, mal])


def stada_bastrad(kataloger=None, nu=None):
    """Tar bort basträd som blivit kvar efter en dödad körning. Körs medan
    låset hålls, så inget av dem kan tillhöra en pågående körning här; åldern
    skyddar ändå ett träd som någon kör för hand just nu.

    /tmp gås också igenom: före #727 låg träden där, och rott-pa-basen.sh:s
    hette bara tmp.XXXXXXXXXX. Sådana känns igen på att de innehåller
    skriptet själv - ingen annan tmp-katalog gör det.
    """
    kataloger = kataloger or [WORKTREE_BASE, tempfile.gettempdir()]
    nu = nu or time.time()
    for katalog in kataloger:
        try:
            namn = os.listdir(katalog)
        except OSError:
            continue
        for n in namn:
            sokvag = os.path.join(katalog, n)
            vart = n.startswith(BASTRAD_PREFIX) or (
                n.startswith("tmp.")
                and os.path.isfile(os.path.join(sokvag, ".github", "scripts", "rott-pa-basen.sh")))
            if not vart or not os.path.isdir(sokvag) or os.path.islink(sokvag):
                continue
            try:
                if nu - os.path.getmtime(sokvag) < BASTRAD_MAXALDER:
                    continue
            except OSError:
                continue
            print(f"  🧹 Tar bort kvarlämnat basträd {sokvag}")
            shutil.rmtree(sokvag, ignore_errors=True)


def rensa_phpstan_cache(katalog=None):
    """Raderar PHPStans cache i /tmp innan kön börjar på en ny issue.

    /tmp på agentmaskinen är tmpfs, alltså RAM, och PHPStans tmpDir är förvalet
    sys_get_temp_dir()/phpstan. Varje worktree har egna absoluta sökvägar, så
    ingen gammal post återanvänds och cachen växer bara: på ett dygn nådde den
    714 MB i en container med 2 GB, och earlyoom dödade kön (#1840, #1876).
    Att förlora cachen kostar inget - den byggs om i den nya worktreen.

    Får aldrig kasta: ett fel loggas och körningen fortsätter. Saknas
    katalogen görs ingenting och inget skrivs.
    """
    katalog = katalog or os.path.join(tempfile.gettempdir(), "phpstan")
    try:
        if not os.path.isdir(katalog):
            return
        storlek = 0
        for rot, _, filer in os.walk(katalog):
            for fil in filer:
                try:
                    storlek += os.lstat(os.path.join(rot, fil)).st_size
                except OSError:
                    pass
        shutil.rmtree(katalog, ignore_errors=True)
        print(f"  🧹 Rensade PHPStan-cachen i /tmp ({round(storlek / (1024 * 1024))} MB)")
    except Exception as e:
        print(f"  ⚠️ Kunde inte rensa PHPStan-cachen i {katalog}: {e}")


def sviten_ar_rod_pa_basen(worktree_path):
    """Kör testsviten på baskommiten, utan någon av försökets ändringar.

    Finns för att "sviten är röd" hittills alltid lästs som "försöket är fel".
    Issue 136 (PR #522) visar vad det kostar när det inte stämmer: fem testfiler
    räknade sina förväntade datum ur serverns UTC-dygn medan produkten räknade
    användarens, så sviten var röd på main mellan 22:00 och 24:00 UTC. Körningen
    22:44 fick tre DeepSeek-försök med prompten "Tidigare kodförsök misslyckades",
    och felen låg i precis det område issuen ändrade - omöjliga att skilja från
    en regression utan att köra om dem utan issuens kod.

    Samma teknik som rott-pa-basen.sh: basens träd exporteras med `git archive`
    (en worktree skulle dela objektdatabas och index med försöket), vendor och
    den byggda frontenden lånas från försökets worktree när låsfilen är
    oförändrad. Katalogen ligger bredvid worktreen, inte i /tmp: /tmp har några
    hundra MB ledigt och vendor ensam är större (issue 229, #727). På samma
    filsystem kan vendor hårdlänkas i stället för att kopieras - se
    lana_vendor().

    Felar öppet: kan prövningen inte göras, eller fälls sviten av att miljön inte
    är uppsatt (testforutsattningar.php) i stället för av ett test, returneras
    "inte röd" - utfallet blir då exakt det kön hade innan kontrollen fanns.

    Returnerar (rod: bool, bas_sha: str, utskrift: str).
    """
    bas_sha = ""
    tmp = tempfile.mkdtemp(prefix=BASTRAD_PREFIX[1],
                           dir=os.path.dirname(os.path.abspath(worktree_path)))
    try:
        bas_sha = run_cmd(["git", "merge-base", "HEAD", "origin/main"],
                          cwd=worktree_path).stdout.strip()
        print(f"--> Sviten är röd - prövar den på basen {bas_sha[:8]} utan försökets ändringar...")
        arkiv = os.path.join(tmp, "bas.tar")
        run_cmd(["git", "archive", "--output", arkiv, bas_sha], cwd=worktree_path)
        run_cmd(["tar", "-xf", arkiv, "-C", tmp])
        os.remove(arkiv)

        vendor = os.path.join(worktree_path, "vendor")
        las_oforandrad = run_cmd(["git", "diff", "--quiet", bas_sha, "--", "composer.lock"],
                                 check=False, cwd=worktree_path).returncode == 0
        if las_oforandrad and os.path.isdir(vendor):
            lana_vendor(vendor, os.path.join(tmp, "vendor"))
            run_cmd(["composer", "dump-autoload", "--quiet", "--no-interaction", "--no-scripts"], cwd=tmp)
        else:
            run_cmd(["composer", "install", "--prefer-dist", "--no-interaction", "--no-progress",
                     "--quiet", "--no-scripts"], cwd=tmp)

        bygge = os.path.join(worktree_path, "public", "build")
        if os.path.isdir(bygge):
            run_cmd(["cp", "-r", bygge, os.path.join(tmp, "public", "build")])

        # Node-proven importerar komponenternas källa och behöver node_modules.
        # Symlänk, inte kopia: node_modules läses bara, och en kopia vore
        # hundratals MB till. Issue 193 (#645): utan den föll tio prov med
        # ERR_MODULE_NOT_FOUND och en frisk main dömdes röd.
        moduler = os.path.join(worktree_path, "node_modules")
        npm_las_oforandrad = run_cmd(["git", "diff", "--quiet", bas_sha, "--", "package-lock.json"],
                                     check=False, cwd=worktree_path).returncode == 0
        if npm_las_oforandrad and os.path.isdir(moduler):
            os.symlink(moduler, os.path.join(tmp, "node_modules"))
        shutil.copy(os.path.join(tmp, ".env.example"), os.path.join(tmp, ".env"))
        run_cmd(["php", "artisan", "key:generate", "--quiet"], cwd=tmp)

        res = run_cmd(["composer", "test"], check=False, cwd=tmp, timeout=AGENT_TIMEOUT)
        utskrift = (res.stdout or "") + "\n" + (res.stderr or "")
        if res.returncode == 0:
            print("  ✓ Sviten är grön på basen - felet hör till försöket.")
            return False, bas_sha, ""
        if "Testmiljön är inte uppsatt" in utskrift or "ERR_MODULE_NOT_FOUND" in utskrift:
            print("  ⚠ Basens testmiljö gick inte att sätta upp - kan inte avgöra, fortsätter som förut.")
            return False, bas_sha, ""
        print("  ✗ Sviten är röd även på basen.")
        return True, bas_sha, utskrift
    except Exception as e:
        print(f"  ⚠ Kunde inte pröva sviten på basen: {e}. Fortsätter som förut.")
        return False, bas_sha, ""
    finally:
        shutil.rmtree(tmp, ignore_errors=True)


def las_bas_rod_tillstand():
    """Sparat tillstånd från den senaste röda basen, eller {} om inget finns."""
    try:
        with open(BAS_ROD_TILLSTAND, encoding="utf-8") as f:
            return json.load(f)
    except (OSError, ValueError):
        return {}


def bas_rod_paus_galler(tillstand, main_sha, nu):
    """Ska kön stå still för att main var röd nyss?

    Ren funktion. Pausen gäller bara samma main-commit och bara BAS_ROD_PAUS
    sekunder: har main flyttat kan felet vara lagat, och en röd bas som beror
    på klockan (issue 136) blir grön av sig själv. Ett tillstånd som inte går
    att läsa pausar ingenting.
    """
    sha = tillstand.get("sha")
    tid = tillstand.get("tid")
    if not sha or not main_sha or not isinstance(tid, (int, float)):
        return False
    return sha == main_sha and 0 <= nu - tid < BAS_ROD_PAUS


def bas_rod_paus_pagar():
    """Läser tillståndet och mains aktuella commit - se bas_rod_paus_galler()."""
    tillstand = las_bas_rod_tillstand()
    if not tillstand:
        return False
    res = git_natverk(["git", "ls-remote", "origin", "refs/heads/main"], cwd=REPO_ROOT, check=False)
    main_sha = (res.stdout or "").split()[0] if (res.stdout or "").split() else ""
    return bas_rod_paus_galler(tillstand, main_sha, time.time())


def stanna_pa_rod_bas(issue_num, worktree_path, branch_name, bas_sha, utskrift):
    """Pausa kön för att sviten är röd på main - inte för att issuen är svår.

    Issuen märks inte `needs-human`: den har inte gjort något fel, och en
    klockberoende röd bas blir grön av sig själv. Den lämnas som vilken
    obehandlad issue som helst, och nästa körning efter BAS_ROD_PAUS tar den från
    början. Kommentar och notis postas bara första gången för en given
    main-commit, så att en bas som är röd i två timmar inte ger en notis var
    tionde minut.
    """
    forra = las_bas_rod_tillstand()
    ny = forra.get("sha") != bas_sha
    try:
        os.makedirs(os.path.dirname(BAS_ROD_TILLSTAND), exist_ok=True)
        with open(BAS_ROD_TILLSTAND, "w", encoding="utf-8") as f:
            json.dump({"sha": bas_sha, "tid": time.time()}, f)
    except OSError as e:
        print(f"  ⚠ Kunde inte spara tillståndet för röd bas: {e}")

    cleanup_worktree(worktree_path, branch_name)
    run_cmd(["gh", "issue", "edit", issue_num, "--remove-label", "in-progress"],
            check=False, cwd=REPO_ROOT)
    if ny:
        run_cmd(["gh", "issue", "comment", issue_num, "--body",
                 f"### Kön pausar: testsviten är röd på main\n"
                 f"Sviten föll i första försöket, och samma svit är röd på baskommiten "
                 f"`{bas_sha[:8]}` utan en rad av försökets kod. Felet hör alltså inte till "
                 f"den här issuen, och inget försök kan bli grönt förrän main är det. Kön "
                 f"försöker igen om {BAS_ROD_PAUS // 60} minuter, eller direkt när main får en ny "
                 f"commit. Issuen är inte märkt `needs-human`.\n\n"
                 f"Svansen av basens körning:\n```\n{kapa_felutskrift(utskrift, 3000)}\n```"],
                check=False, cwd=REPO_ROOT)
        send_pushover(f"⏸️ Testsviten är röd på main ({bas_sha[:8]}) - kön pausar. "
                      f"Issue #{issue_num} väntar, nytt försök om {BAS_ROD_PAUS // 60} min.")
    sys.exit(0)


def call_deepseek(prompt, cwd):
    """
    Kör DeepSeek V4-Flash via ~/.local/bin/claude-subagent, som sätter
    ANTHROPIC_BASE_URL mot den lokala LiteLLM-proxyn INNAN claude --model haiku
    anropas. Detta är den enda vägen som faktiskt routar till DeepSeek - ett
    direkt `claude --model haiku`-anrop använder orkestrerarens egna
    ANTHROPIC_BASE_URL (obefintlig -> riktig Anthropic Haiku, 5-7x dyrare).

    Prompten går på stdin, av samma skäl som i call_claude_direct(). Wrappern
    är ett `exec claude ... "$@"`, så stdin når claude orört.
    """
    print("--> Startar DeepSeek via claude-subagent...")
    cmd = [
        os.path.expanduser("~/.local/bin/claude-subagent"),
        "-p",
        "--permission-mode", "bypassPermissions",
        "--output-format", "text",
    ]
    # Ett omtag, av en enda anledning: earlyoom. Burken har 2 GB och en full
    # swap, och när minnet går under 10 % SIGTERM:ar earlyoom den feta
    # processen - ofta LiteLLM-proxyn (~340 MiB), ibland claudes node. Anropet
    # dör då mitt i, utan eget felmeddelande, och pipelinen kraschade på det
    # (issue #430, 2026-09-22). Wrappern reser proxyn igen i början av nästa
    # anrop, så omtaget räcker. Går det inte andra gången heller är det ett
    # riktigt fel och undantaget bär nu både stdout och koden.
    # Ett anrop som timeoutar tas inte om: det är inte earlyooms signatur (den
    # dödar snabbt), och ett andra varv på samma tak hade dubblat väntan.
    for forsok in (1, 2):
        result = run_cmd(cmd, check=False, cwd=cwd, input=prompt, timeout=AGENT_TIMEOUT)
        if result.returncode == 0:
            return result.stdout
        print(f"  ⚠ claude-subagent slutade med kod {result.returncode}.")
        print(f"     UT:  {(result.stdout or '').strip()[-500:]}")
        print(f"     FEL: {(result.stderr or '').strip()[-500:]}")
        if forsok == 1:
            print("  -> Omtag 2/2 (wrappern reser proxyn först)...")
    raise Exception(
        f"claude-subagent misslyckades två gånger (kod {result.returncode}). "
        f"Kolla om earlyoom dödade proxyn: "
        f"journalctl --since '-1h' | grep earlyoom"
        f"\nUT: {(result.stdout or '').strip()[-2000:]}"
        f"\nFEL: {(result.stderr or '').strip()[-2000:]}"
    )


def call_claude_direct(model, prompt, cwd):
    """
    Kör Sonnet/Opus direkt (inte via claude-subagent - den är hårdkodad till
    --model haiku). Kräver att '~/.claude/settings.json' har en permissions.allow-
    rad för exakt detta kommando, annars stannar den oövervakade cron-körningen
    på permission-klassificeraren. Se ADR-0026: eskalering körs oövervakad, inte
    med mänsklig tillsyn i realtid, vilket kräver den explicita allow-listningen.

    Prompten skickas på stdin, inte som `-p <prompt>`. Argv har en hård gräns på
    128 KiB per argument (MAX_ARG_STRLEN), och granskningsprompten bär hela
    `gh pr diff` - en stor PR sprängde gränsen och hela åtgärdsloopen dog på
    "[Errno 7] Argument list too long" innan modellen ens anropades. Det hände
    upprepade gånger och krävde varje gång att Tony satte `atgarda:arkitektsvar`
    på nytt. stdin har ingen motsvarande gräns, så prompten kan inte längre bli
    för stor för att skickas. Behåll formen: allow-raden i settings.json matchar
    prefixet `claude -p --model <modell> --permission-mode bypassPermissions`,
    och ett återinfört promptargument skulle både bryta matchningen och ta
    tillbaka kraschen.

    Körs mot `claude` direkt, inte via `headroom wrap` - headroom-proxyn gjorde
    mer skada än nytta i den oövervakade cron-körningen (dödade hela maskinen
    2026-09-20 som permanent proxy, och krånglade med minne per eskalering
    2026-09-21) och är borttagen ur de automatiserade anropen.
    """
    print(f"--> Startar {model}...")
    cmd = [
        "claude",
        "-p",
        "--model", model,
        "--permission-mode", "bypassPermissions",
        "--output-format", "text",
        # Måste stå sist: allow-raden i settings.json matchar prefixet upp
        # till "bypassPermissions" med en trailing wildcard, se docstringen
        # ovan.
        "--setting-sources", "user,project",
    ]
    overbelastad = 0
    vantat = 0
    while True:
        result = run_cmd(cmd, check=False, cwd=cwd, input=prompt, timeout=AGENT_TIMEOUT)
        if result.returncode == 0:
            return result.stdout
        utskrift = f"{result.stdout or ''}\n{result.stderr or ''}"
        paus = sessionsgransens_vantan(utskrift, datetime.now(timezone.utc))
        if paus is not None and vantat + paus <= MAX_SESSIONSVANTAN:
            print(f"  ⏸ Sessionsgränsen - väntar {paus // 60} min och tar om samma anrop.")
            send_pushover(f"⏸️ {model}: sessionsgränsen. Väntar {paus // 60} min och tar om anropet.")
            time.sleep(paus)
            vantat += paus
            continue
        if paus is None and OVERBELASTAD.search(utskrift) and overbelastad < len(OVERBELASTAD_PAUSER):
            paus = OVERBELASTAD_PAUSER[overbelastad]
            overbelastad += 1
            print(f"  ⏸ API:et är överbelastat - omtag {overbelastad}/{len(OVERBELASTAD_PAUSER)} om {paus} s.")
            time.sleep(paus)
            continue
        raise Exception(
            f"Kommando misslyckades: {' '.join(cmd)} (kod {result.returncode})"
            f"\nUT: {(result.stdout or '').strip()[-2000:]}"
            f"\nFEL: {(result.stderr or '').strip()[-2000:]}"
        )


# Byggaren väljs per issue med en etikett: `model:sonnet` eller `model:opus`.
# Utan etikett bygger DeepSeek som förut. Kön kör en issue i taget oavsett
# modell - samma princip för alla byggare, så ingen session behöver starta
# egna parallella agenter för att få Sonnet eller Opus att bygga (2026-11-15:
# parallella subagenter tömde VPS:ens 2 GB och earlyoom dödade sessionerna).
# Sätts av _process_in_worktree(); --resume-pr och arkitektsvaren bygger
# vidare med DeepSeek eftersom de inte läser issuens etiketter.
BYGGARE = "deepseek"
BYGGARE_NAMN = {"deepseek": "DeepSeek", "sonnet": "Sonnet", "opus": "Opus"}
ESKALERING = {"deepseek": "sonnet", "sonnet": "opus", "opus": None}


def valj_byggare(labels):
    """Opus före Sonnet före DeepSeek. Ren funktion av etikettlistan."""
    if "model:opus" in labels:
        return "opus"
    if "model:sonnet" in labels:
        return "sonnet"
    return "deepseek"


def vantar_pa_peak(labels, peak):
    """Sant när issuen byggs med DeepSeek och det är peak hours. Ren funktion."""
    return peak and valj_byggare(labels) == "deepseek"


def atgardsvarv_for(byggare):
    """Tre varv med byggaren, sedan ett med nästa modell uppåt om det finns."""
    varv = [(BYGGARE_NAMN[byggare], byggare)] * 3
    nasta = ESKALERING[byggare]
    if nasta:
        varv.append((BYGGARE_NAMN[nasta], nasta))
    return varv


def anropa_byggare(byggare, prompt, cwd):
    if byggare == "deepseek":
        return call_deepseek(prompt, cwd)
    return call_claude_direct(byggare, prompt, cwd)


# Två fel hos modell-API:et säger själva att de går över, och båda blev
# `needs-human` med en stillastående kö: sessionsgränsen under issue 139 (#517,
# tre timmar och fyrtiosju minuter till Tony såg det) och `529 Overloaded` under
# issue 178 (#604). Se docs/Process/Lärdomar.md § Bekräftat. Att vänta i
# processen i stället för att släppa issuen behåller worktreen och allt arbete
# fram till anropet - en omstart från nästa kökörning gör om implementationen.
#
# Kön är seriell och håller låset medan den väntar, så väntan kostar inget annat
# arbete. Taket är fönstrets längd plus marginal: en gräns som inte släpper inom
# den har inte den form felet påstod, och då är det ett fel för en människa.
OVERBELASTAD = re.compile(r"API Error: 5\d\d|\b529\b|overloaded", re.IGNORECASE)
OVERBELASTAD_PAUSER = (60, 300, 900)
SESSIONSGRANS = re.compile(
    r"hit your (?:session|usage) limit.*?resets\s+(?:at\s+)?"
    r"(?P<timme>\d{1,2})(?::(?P<minut>\d{2}))?\s*(?P<ampm>[ap]m)?"
    r"(?:\s*\((?P<zon>[^)]+)\))?",
    re.IGNORECASE | re.DOTALL,
)
SESSIONSGRANS_UTAN_TID = 30 * 60
SESSIONSGRANS_MARGINAL = 2 * 60
MAX_SESSIONSVANTAN = 5 * 60 * 60 + 15 * 60


def sessionsgransens_vantan(utskrift, nu):
    """Sekunder att vänta på en sessionsgräns, eller None om utskriften inte är en.

    Tiden läses ur felet (*"resets 1:30pm (UTC)"*). Går klockslaget inte att
    läsa - okänd tidszon, annan form - väntas en halvtimme i taget, och taket i
    call_claude_direct() avgör när det får ta slut.
    """
    traff = SESSIONSGRANS.search(utskrift or "")
    if not traff:
        if re.search(r"hit your (?:session|usage) limit", utskrift or "", re.IGNORECASE):
            return SESSIONSGRANS_UTAN_TID
        return None
    timme = int(traff["timme"])
    minut = int(traff["minut"] or 0)
    ampm = (traff["ampm"] or "").lower()
    if ampm == "pm" and timme != 12:
        timme += 12
    elif ampm == "am" and timme == 12:
        timme = 0
    try:
        namn = (traff["zon"] or "UTC").strip()
        zon = timezone.utc if namn.upper() == "UTC" else ZoneInfo(namn)
    except Exception:
        return SESSIONSGRANS_UTAN_TID
    if timme > 23 or minut > 59:
        return SESSIONSGRANS_UTAN_TID
    lokalt = nu.astimezone(zon)
    aterstart = lokalt.replace(hour=timme, minute=minut, second=0, microsecond=0)
    if aterstart <= lokalt:
        aterstart += timedelta(days=1)
    return int((aterstart - lokalt).total_seconds()) + SESSIONSGRANS_MARGINAL


def usage_ok_to_proceed():
    """Vakt mot att påbörja ett issue när Anthropic-kontots rullande
    5-timmarsfönster snart är slut - en Sonnet-granskning eller
    Opus-eskalering mitt i issuet skulle annars kunna avbrytas halvvägs.

    Kollen görs med ett minimalt Sonnet-anrop vars stream-json-utdata
    innehåller en rate_limit_event-rad. Kommandots prefix (fram till och med
    bypassPermissions) måste vara identiskt med call_claude_direct()s -
    ändra bara svansen, annars matchar ingen allow-rad i
    ~/.claude/settings.json och den oövervakade cron-körningen stannar på
    permission-klassificeraren. Därför går prompten på stdin här också, trots
    att "ok" aldrig kan bli för lång: prefixet ska vara ett och samma. Körs
    mot `claude` direkt, se motiveringen i call_claude_direct().
    """
    cmd = [
        "claude",
        "-p",
        "--model", "sonnet",
        "--permission-mode", "bypassPermissions",
        "--output-format", "stream-json",
        "--verbose",
        "--max-turns", "1",
    ]
    try:
        result = run_cmd(cmd, check=False, input="ok", timeout=300)
    except TimeoutError as e:
        print(f"⚠️ Usage-kollen svarade inte ({e}) - fortsätter ändå.")
        return True
    for line in result.stdout.splitlines():
        try:
            event = json.loads(line)
        except json.JSONDecodeError:
            continue
        if event.get("type") == "rate_limit_event":
            # Formatet är CLI:ns, inte vårt. Byter det form ska vakten falla
            # tillbaka på samma "fortsätt ändå" som när eventet saknas - inte
            # krascha körningen med ett KeyError innan den ens börjat.
            try:
                utilization = float(
                    event["rate_limit_info"]["unifiedWindows"]["five_hour"]["utilization"])
            except (KeyError, TypeError, ValueError):
                print("⚠️ rate_limit_event hade oväntad form - fortsätter ändå.")
                return True
            remaining = 1 - utilization
            if remaining < MIN_USAGE_REMAINING:
                print(f"⏸️ Endast {remaining:.0%} kvar av 5-timmarsfönstret "
                      f"(kräver minst {MIN_USAGE_REMAINING:.0%}). Hoppar över den här körningen.")
                return False
            return True

    print("⚠️ Kunde inte läsa usage-status (ingen rate_limit_event i svaret) - fortsätter ändå.")
    return True


def bygg_granskningsprompt(issue_body, diff, uppfoljning=False, fragor="", pr_number=None):
    """Granskningsprompten: issuen och diffen, inte diffen ensam.

    Fram till 2026-09-02 fick granskaren bara `gh pr diff`. Den kunde därför
    varken pricka av issuens "Klart när"-punkter - alltså definitionen av att
    inget missats - eller veta vad omfångsrutan tillät. Följden syntes i M2:
    fyra av åtta filer utanför rutan beställdes av granskningen själv (fynd 8-9
    på PR #104, fynd 2 på #109, fynd 5 på #111). Fynden var sakligt riktiga och
    ändå regelbrott, för granskaren kunde inte se rutan.

    `uppfoljning` styr slutvarvet efter en åtgärdsloop: samma underlag, men
    uttryckligen en ny granskning i stället för en efterlevnadskontroll.

    Punkt 3 om omfångsrutan säger sedan issue 83 (PR #392) uttryckligen att
    granskaren inte äger rutan. Där gjorde granskningen allt rätt - prickade av
    alla sju "Klart när"-punkter mot namngivna tester, verifierade de fyra
    bindande besluten, hittade inget i säkerhet eller samtidighet - och höll
    ändå inne `review:approved` på en enda sak: en fil utanför rutan, som
    `omfangsruta.py` redan hade fällt maskinellt. Utlåtandet var alltså en dyr
    omskrivning av ett skriptutfall, och eftersom godkännandet uteblev kostade
    beslutet ett helt nytt granskningsvarv över samma diff efter att arkitekten
    svarat. De två utfallen är olika frågor: etiketten säger att KODEN är rätt,
    grinden att RUTAN är det, och `pr_far_mergas()` kräver båda - ingen PR med
    röd ruta kan mergas på ett godkännande. Att låta granskaren avstå
    godkännandet för rutans skull köper alltså ingen säkerhet, bara ett varv.

    `fragor` är PR-kroppens '## Frågor och antaganden' (oppna_fragor()) - tom
    sträng när avsnittet saknas eller bara var "Inga." Är den satt bjuds
    granskaren, som redan har issuen och läslistan framför sig, in att triagera
    frågorna i SAMMA varv i stället för att de per automatik går till Opus i
    los_fraga_och_merga() (issue 259). En dämpare, inte en klassificerare:
    kan granskaren svara på en punkt utan att koden behöver ändras sätter den
    ARKITEKTFRAGA_BESVARAD, annars sätter den ingenting och frågan eskalerar
    som förut. Tom `fragor` ger en teckenidentisk prompt med innan - det är
    själva regressionsskyddet för att den här ändringen inte stör den vanliga
    granskningen.

    `pr_number` krävs så fort `fragor` är satt: kommandot som sätter etiketten
    måste bära det riktiga PR-numret, precis som run_review() redan gör för
    review:approved. Fram till den här ändringen stod bokstavligen
    `<PR-numret>` i prompten med en instruktion om att fylla i det - och en
    modell skriver av en platshållare bokstavligt lika ofta som den fyller i
    den, så etiketten sattes aldrig, tyst, och utfallet såg ut som att
    granskaren avstod (samma tysta felklass som resten av filen är fail-closed
    mot). `fragor` utan `pr_number` reser därför ValueError direkt här, vid
    promptbygget - hellre en högljudd krasch på anropsstället, som pekar rakt
    på den rad som glömde skicka med numret, än att tyst falla tillbaka på
    platshållaren igen eller tyst hoppa över frågeblocket (då skulle etiketten
    aldrig kunna sättas, vilket är precis den brist den här issuen fixar).
    """
    inledning = (
        "Du gör en avslutande granskning av en PR vars tidigare fynd ska vara åtgärdade. "
        "Det här är INTE en avprickning av att fynden är fixade - det är en ny granskning "
        "av hela lösningen som den ser ut nu. Åtgärderna kan ha infört något nytt."
        if uppfoljning else
        "Gör en noggrann säkerhets- och arkitekturgranskning av lösningen nedan."
    )
    fragor_block = ""
    if fragor:
        if pr_number is None:
            raise ValueError(
                "bygg_granskningsprompt() fick 'fragor' utan 'pr_number' - "
                "kommandot som sätter ARKITEKTFRAGA_BESVARAD kan inte byggas "
                "utan ett riktigt PR-nummer. Anropsstället måste skicka med det."
            )
        fragor_block = (
            f"=== FRÅGOR OCH ANTAGANDEN FRÅN IMPLEMENTERAREN ===\n{fragor}\n\n"
            f"Gå igenom varje punkt i frågeavsnittet ovan och svara på den utifrån issuen "
            f"och läslistan.\n"
            f"Sätt etiketten `{ARKITEKTFRAGA_BESVARAD}` om och bara om varje punkt antingen "
            f"har ett svar du hittade i issuen eller läslistan, eller är ett antagande du "
            f"bekräftar som riktigt - och inget av svaren kräver en ändring i koden.\n"
            f"Kräver en punkt ett arkitekturbeslut som varken issuen eller läslistan ger, "
            f"sätt INTE etiketten. Den frågan går då till arkitekten i stället, och det är "
            f"rätt utfall - inte ett misslyckande.\n"
            f"En begäran om undantag från omfångsrutan - en ändrad fil utanför 'In scope' "
            f"som implementeraren ber att få behålla - är ALLTID ett sådant arkitekturbeslut, "
            f"även när du håller med i sak. Bara ett arkitektsvar kan bevilja undantaget så "
            f"att CI:s omfångsgrind släpper igenom filen; din bekräftelse gör det inte, och "
            f"sätter du etiketten når frågan aldrig arkitekten (PR #522). Sätt INTE etiketten "
            f"då, och skriv din bedömning i svaret så att arkitekten får den.\n"
            f"Två sorters filer utanför 'In scope' är INTE en begäran om undantag, för "
            f"grinden släpper igenom dem själv: ett befintligt prov under tests/ som "
            f"namnger en fil i 'In scope', och - när issuen står i läget `spårad` - en "
            f"fil som PR-kroppen deklarerar under 'Utanför rutan:'. Nämner "
            f"implementeraren bara sådana filer behandlar du punkten som besvarad.\n"
            f"Kräver en punkt en kodändring är den ett vanligt fynd i din numrerade lista "
            f"nedan, inte en etikett.\n"
            f"Vid minsta tvekan: sätt inte etiketten.\n"
            f"Skriv dina svar i din avslutande text, under rubriken "
            f"'## Frågor och antaganden — hanterade', en punkt per fråga.\n"
            f"Sätt etiketten (REST-API:et, av samma skäl som review:approved - se "
            f"instruktionen du får nedan) INNAN du skriver den avslutande texten, inte "
            f"efter:\n"
            f"gh api repos/{GH_REPO}/issues/{pr_number}/labels -f "
            f"\"labels[]={ARKITEKTFRAGA_BESVARAD}\"\n\n"
        )
    return (
        f"{inledning}\n\n"
        f"=== ISSUEN, som är kontraktet ===\n{issue_body}\n\n"
        f"=== HELA DIFFEN ===\n{diff}\n\n"
        f"{fragor_block}"
        f"=== SÅ HÄR GRANSKAR DU ===\n"
        f"1. Gå igenom issuens 'Klart när'-punkter en och en och peka ut vilket "
        f"namngivet test som bevisar var och en. En punkt utan test är ett fynd - "
        f"det är den enda kontrollen av att inget missats.\n"
        f"2. Kontrollera att issuens numrerade beslut faktiskt följs, och att varje "
        f"avvikelse är motiverad i PR-kroppen.\n"
        f"3. Omfångsrutan ägs av .github/scripts/omfangsruta.py, inte av dig. Ligger en "
        f"ändrad fil utanför 'In scope' skriver du EN rad om vilken fil det är och om "
        f"ändringen i sig är riktig - och håller ALDRIG inne review:approved för rutans "
        f"skull. Etiketten säger att koden är rätt; grinden säger att rutan är rätt, och "
        f"mergespärren kräver båda, så en PR med röd ruta mergas inte för att du "
        f"godkände koden. Är ändringen utanför rutan dessutom sakligt fel är den ett "
        f"vanligt fynd som vilket annat. Beställ ALDRIG en ändring i en fil som ligger "
        f"utanför rutan - be i så fall om att den bryts ut till en egen issue, eftersom "
        f"en sådan beställning bara gör PR:en röd.\n"
        f"4. Sedan det vanliga: säkerhet, samtidighet, felhantering, datamodell.\n\n"
        f"Har du fynd, skriv dem som en numrerad lista - konkret nog att en annan "
        f"implementerare kan åtgärda dem utan att fråga dig något mer."
    )


def backa_trasig_egen_commit(worktree_path, branch_name, head_fore, head_efter, round_num):
    """Backar en commit åtgärdsagenten gjorde själv och som föll på testgrinden.

    Loopen pushar först EFTER att sviten gått grönt - men en agent som kör
    `git commit` och `git push` inne i sin egen session har redan hunnit
    förbi den grinden. Gjorde den det och sviten sedan är röd blev utfallet
    förut: loggen skrev "Åtgärden bröt testsviten", varvet räknades som
    misslyckat, och commiten låg kvar - både i arbetsträdet, där nästa varv
    byggde vidare på den, och på PR:en, där den blev det Tony fick ärva.

    Det hände på issue 292 (PR #299) 2026-09-13: sista varvets Sonnet
    committade och pushade en revert som gjorde sviten röd, loopen tog slut,
    och PR:ens head var en commit pipelinen själv nyss dömt ut. Ingenting i
    tråden sa det.

    --force-with-lease, inte --force: står något annat än den utdömda
    commiten på origin har någon annan skrivit under tiden, och då är det
    inte vår commit att backa. Misslyckas pushen är arbetsträdet ändå
    återställt, vilket är den viktigare halvan - nästa varv ska inte bygga
    vidare på en känt trasig commit.
    """
    if head_efter == head_fore:
        return

    print(f"  ↩ {head_efter[:8]} bröt sviten - backar den och återställer arbetsträdet.")
    run_cmd(["git", "reset", "--hard", head_fore], cwd=worktree_path)

    fjarr = run_cmd(["git", "ls-remote", "origin", f"refs/heads/{branch_name}"],
                    check=False, cwd=worktree_path).stdout.split()
    if not fjarr or fjarr[0] != head_efter:
        return

    print(f"  ↩ Commiten hann till origin - backar även {branch_name} på PR:en.")
    res = git_natverk(["git", "push", "--force-with-lease", "origin",
                       f"{head_fore}:refs/heads/{branch_name}"],
                      check=False, cwd=worktree_path)
    if res.returncode != 0:
        print(f"  ⚠ Kunde inte backa {branch_name} på origin: {res.stderr}")


ATGARDSVARV_RUBRIK = "## Åtgärdsvarv"


def atgardsvarv_i_kropp(kropp, varv, modell, sha, filer, innanfor):
    """Lägger en rad om åtgärdsvarvet sist i avsnittet `## Åtgärdsvarv`.

    PR-kroppen skrivs en gång, av bygg_pr_kropp(), och rördes aldrig av
    åtgärdsvarven - tre gånger (#797, #801, #892) sa den att en fil inte rörts
    medan ett varv ändrat den. Vilka filer ett varv ändrade är ett faktum
    skriptet har; prosan går inte att kontrollera. Filer som ingen glob i
    `innanfor` täcker markeras `(utanför In scope)`.

    Ren funktion. Står `sha` redan i avsnittet returneras kroppen oförändrad.
    Avsnittet läggs sist, efter `## Processnotering`, så att innehall_under()
    och oppna_fragor() läser samma text som förut.
    """
    kropp = kropp or ""
    kort = sha[:8]
    traff = re.search(rf"^{re.escape(ATGARDSVARV_RUBRIK)}[ \t]*$", kropp, flags=re.M)
    if traff and f"`{kort}`" in kropp[traff.end():]:
        return kropp

    def fil_text(fil):
        ute = not any(omfangsruta.matchar(fil, m) for m in innanfor)
        return f"`{fil}`" + (" (utanför In scope)" if ute else "")

    rad = f"- Varv {varv} ({modell}, `{kort}`): " + ", ".join(fil_text(f) for f in filer)
    if traff is None:
        return kropp.rstrip("\n") + f"\n\n{ATGARDSVARV_RUBRIK}\n\n{rad}\n"
    rest = kropp[traff.end():]
    nasta = re.search(r"^##[ \t]+", rest, flags=re.M)
    slut = traff.end() + (nasta.start() if nasta else len(rest))
    fore = kropp[:slut].rstrip("\n")
    efter = kropp[slut:]
    return fore + "\n" + rad + "\n" + (("\n" + efter) if efter else "")


def skriv_atgardsvarv_i_kropp(pr_number, varv, modell, head_fore, issue_body, worktree_path):
    """Skriver varvets filer i PR-kroppen. Fail-open: ett fel skrivs ut och
    fäller inte varvet, som kor_omfangslint(). Körs efter commit och före push -
    CI körs på `edited` och concurrency-gruppen i ci.yml avbryter den körningen
    när pushen kommer direkt efter, medan en redigering efter pushen hade
    avbrutit körningen på den nya commiten."""
    try:
        filer = [f for f in run_cmd(["git", "diff", "--name-only", head_fore, "HEAD"],
                                     cwd=worktree_path).stdout.splitlines() if f.strip()]
        if not filer:
            return
        sha = run_cmd(["git", "rev-parse", "HEAD"], cwd=worktree_path).stdout.strip()
        innanfor = omfangsruta.globbar(omfangsruta.avsnitt(issue_body, "In scope"))
        kropp = json.loads(run_cmd(["gh", "pr", "view", pr_number, "--json", "body"],
                                    cwd=worktree_path).stdout).get("body") or ""
        ny = atgardsvarv_i_kropp(kropp, varv, modell, sha, filer, innanfor)
        if ny != kropp:
            run_cmd(bygg_kroppsuppdatering(pr_number, ny), cwd=worktree_path)
    except Exception as fel:
        print(f"  ⚠ Kunde inte skriva åtgärdsvarvet i PR-kroppen: {fel}. Fortsätter.")


def run_findings_fix_loop(issue_body, pr_number, branch_name, worktree_path, findings, fragor="",
                          verifiering="granskning"):
    """
    Åtgärdar `findings` (Opus ursprungliga fynd, eller en tidigare
    Sonnet-avvisning), testar, committar, pushar till den befintliga PR:en,
    och Sonnet verifierar smalt att just de fynden är åtgärdade - tre varv med
    DeepSeek, och om alla tre misslyckas ett fjärde och sista varv där Sonnet
    själv gör åtgärden i stället för att bara verifiera den. Tanken är att en
    stympad DeepSeek-lösning inte ska gå raka vägen till eskalering när
    modellen som redan har hela kontexten (samma Sonnet som skrev fyndet) kan
    ha bättre förutsättningar att lösa det själv.

    Sonnets APPROVE är slutgiltigt, ingen ny Opus-omgång här. Delad mellan
    huvudflödet (STEG 5, high risk) och --resume-pr, så det bara finns en
    implementation av loopen att hålla korrekt.

    `fragor` skickas vidare till bygg_granskningsprompt(..., uppfoljning=True)
    så att en PR som hade en obesvarad fråga kvar när åtgärdsloopen startade
    fortsätter att bjuda in granskaren att triagera den på varje verifieringsvarv
    - annars förlorar en PR som råkade ha fynd sin chans att slippa Opus (issue
    259). Förvalet "" gäller de tre anropen som kör efter frågesteget redan är
    avgjort (atgarda_arkitektsvar(), resume_pr(), Opus-svarsbanan i
    los_fraga_och_merga()); bara huvudflödets anrop i STEG 5 skickar något annat.

    `verifiering="ci"` är för rött CI (atgarda_rott_ci()): fynden kommer från CI,
    och efter pushen verifierar CI på den nya commiten i stället för Sonnet -
    `gron` är löst, `rod` ger nästa varv med CI:s nya fynd, allt annat olöst.
    Förvalet "granskning" är dagens beteende för alla andra anrop.

    Returnerar (resolved: bool, findings: str) - findings är den senaste
    avvisningstexten om inte löst, annars oförändrad.
    """
    varv = atgardsvarv_for(BYGGARE)
    for round_num, (agent_namn, modell) in enumerate(varv, start=1):
        print(f" -> Åtgärdsvarv {round_num}/{len(varv)} ({agent_namn})...")
        kalla_text = ("CI på din egen lösning på detta issue" if verifiering == "ci"
                      else "en kodgranskning av din egen lösning på detta issue")
        fix_prompt = (
            f"Åtgärda följande fynd från {kalla_text}:\n\n"
            f"{issue_body}\n\n"
            f"{'CI:s' if verifiering == 'ci' else 'Granskningens'} fynd att åtgärda:\n{findings}\n\n"
            f"Ändra koden i arbetsträdet så att varje fynd är löst. Uppfinn inget nytt - lös "
            f"bara det som listas.\n\n"
            f"Gäller ett fynd PR-kroppen: redigera bara de avsnitt fyndet nämner. "
            f"`## Frågor och antaganden` och `## Processnotering` ska stå kvar med exakt "
            f"de rubrikerna - CI fäller PR:en annars."
        )
        head_fore = run_cmd(["git", "rev-parse", "HEAD"], cwd=worktree_path).stdout.strip()
        kropp_fore = run_cmd(["gh", "pr", "view", pr_number, "--json", "body", "-q", ".body"],
                             check=False, cwd=worktree_path).stdout
        anropa_byggare(modell, fix_prompt, worktree_path)
        # Före "inga ändringar"-kontrollen: ett varv som bara skrev om kroppen
        # rör ingen fil, och har ändå kunnat tappa ett retro-fält (PR #1425).
        vakta_retrofalten(pr_number, kropp_fore, worktree_path)

        # Agenten kan svara utan att röra en enda fil (missförstod fyndet,
        # eller trodde felaktigt att det redan var löst). `git commit` kraschar
        # då hela pipelinen med "nothing to commit" - fånga det innan dess och
        # låt varvet räknas som ett misslyckat försök i stället för en krasch.
        #
        # Den kan också ha committat själv: PR #163 fick sin åtgärd som en egen
        # commit av agenten, varpå arbetsträdet var rent och alla fyra varven
        # bokfördes som "inga ändringar" trots att fynden var lösta. Ett rent
        # arbetsträd ensamt betyder alltså inte att inget hänt - HEAD måste
        # också stå kvar.
        status = run_cmd(["git", "status", "--porcelain"], cwd=worktree_path).stdout.strip()
        head_efter = run_cmd(["git", "rev-parse", "HEAD"], cwd=worktree_path).stdout.strip()
        if not status and head_efter == head_fore:
            print(f"  ⚠ {agent_namn} gjorde inga ändringar på varv {round_num}.")
            findings = (
                f"{findings}\n\nFörra åtgärdsförsöket ändrade inga filer alls - agenten "
                f"verkar inte ha förstått vad som skulle göras, eller trodde felaktigt att "
                f"det redan var löst. Peka ut exakt fil och rad för varje kvarstående fynd."
            )
            continue

        if head_efter != head_fore:
            print(f"  i {agent_namn} committade själv på varv {round_num} - behåller den commiten.")

        passed, test_output, _ = run_local_tests(cwd=worktree_path)
        if not passed:
            print(f"  ✗ Åtgärden bröt testsviten på varv {round_num}.")
            findings = f"{findings}\n\nÅtgärden bröt testsviten:\n```\n{kapa_felutskrift(test_output, 1500)}\n```"
            backa_trasig_egen_commit(worktree_path, branch_name, head_fore, head_efter, round_num)
            continue

        # Bara det agenten lämnade ocommittat ska bli en ny commit. Har den
        # committat själv, och Pint inte ändrat något ovanpå, finns inget kvar
        # att committa - och ett ovillkorligt `git commit` kraschar då på
        # "nothing to commit", precis den krasch guarden ovan finns för.
        run_cmd(["git", "add", "."], cwd=worktree_path)
        staged = run_cmd(["git", "diff", "--cached", "--name-only"], cwd=worktree_path).stdout.strip()
        if staged:
            run_cmd(["git", "commit", "-m", f"Åtgärda granskningsfynd, varv {round_num} ({agent_namn})"], cwd=worktree_path)
        skriv_atgardsvarv_i_kropp(pr_number, round_num, agent_namn, head_fore, issue_body, worktree_path)
        git_natverk(["git", "push", "origin", branch_name], cwd=worktree_path)
        pushed_sha = run_cmd(["git", "rev-parse", "HEAD"], cwd=worktree_path).stdout.strip()
        if not wait_for_pr_head(pr_number, pushed_sha, worktree_path):
            print(f"  ⚠ PR:ens head hann inte synka mot commit {pushed_sha[:8]} - läser diffen ändå.")

        if verifiering == "ci":
            lage = vanta_in_ci(pushed_sha)
            print(f"  CI på {pushed_sha[:8]} efter varv {round_num}: {lage}.")
            if lage == "gron":
                return True, findings
            if lage == "rod":
                findings = ci_fynd(pushed_sha)
                continue
            return False, (f"CI på {pushed_sha[:8]} blev aldrig klart (läge: {lage}) efter varv "
                           f"{round_num}. Loopen kan inte avgöra om felen är lösta.\n\n{findings}")

        # Slutvarvet är en ny granskning, inte en efterlevnadskontroll. Tidigare
        # fick Sonnet bara fynden plus diffen och frågan "är samtliga fynd
        # åtgärdade?" - en åtgärd som löste fyndet och bröt något annat gick då
        # igenom, eftersom ingen tittade på det andra. Sonnet får nu hela issuen
        # och hela den slutliga diffen, och får uttryckligen resa nya fynd.
        new_diff = run_cmd(["gh", "pr", "diff", pr_number], cwd=worktree_path).stdout
        check_prompt = (
            f"{bygg_granskningsprompt(issue_body, new_diff, uppfoljning=True, fragor=fragor, pr_number=pr_number)}\n\n"
            f"=== FYND SOM SKULLE ÅTGÄRDAS I DET HÄR VARVET ===\n{findings}\n\n"
            f"Börja med att avgöra om vart och ett av dem är löst. Fortsätt sedan med "
            f"den nya granskningen enligt punkterna ovan - godkänn bara om båda delarna "
            f"är rena."
        )
        approved, sonnet_check, tappad = run_review(
            "sonnet", check_prompt, pr_number, worktree_path,
            min_text=MIN_GRANSKNINGSTEXT_UPPFOLJNING,
        )
        if tappad:
            # Etiketten satt men texten är borta. Ett tappat utlåtande är inte
            # fynd: skickas det in i nästa varvs fix_prompt får åtgärdsagenten
            # ett godkännande att "åtgärda" och gör följdriktigt ingenting
            # (PR #162 brände tre varv så). Läs om granskningen en gång i
            # stället - håller den inte andra gången går PR:en till Tony.
            print("  ↻ Utlåtandet tappat - läser om granskningen en gång.")
            approved, sonnet_check, tappad = run_review(
                "sonnet", check_prompt, pr_number, worktree_path,
                min_text=MIN_GRANSKNINGSTEXT_UPPFOLJNING,
            )

        granskningsspar.posta_spar(pr_number, "godkänd" if approved else "omtag", "Sonnet 5",
                                   f"Verifiering av åtgärdsvarv {round_num}\n{sonnet_check}",
                                   repo=GH_REPO)

        if approved:
            return True, findings
        if tappad:
            return False, (
                f"{sonnet_check}\n\nGranskningens utlåtande tappades två gånger i rad på "
                f"varv {round_num}. Loopen kan inte avgöra om fynden är lösta, och vägrar "
                f"gissa - PR:en behöver läsas av en människa."
            )
        findings = sonnet_check

    return False, findings


def har_label(pr_number, label):
    """Sant om `label` sitter på PR:en just nu - ett enda `gh pr view --json
    labels`-anrop delat av run_review() (`review:approved`) och
    run_opus_answer() (`svar:kodandring-kravs`) i stället för att båda skriver
    exakt samma läsning och tolkning var för sig.

    Skälet är konkret, inte kosmetiskt: samma "gjorde agenten något"-kontroll
    fanns på tre ställen i den här filen, och fixen i PR #163 träffade bara ett
    av dem (issue #172) - den tredje kopian upptäcktes inte förrän en riktig
    körning gick fel på den. En delad hjälpare kan bara vara fel på ett ställe,
    så nästa etikett-läsning som behövs (issue 259: `fraga:besvarad`) läggs här
    i stället för att bli en tredje egen kopia av samma `gh`-anrop.
    """
    pr = json.loads(run_cmd(["gh", "pr", "view", pr_number, "--json", "labels"], cwd=REPO_ROOT).stdout)
    return any(l["name"] == label for l in pr["labels"])


# PR-nummer -> den commit ett godkännande i den här körningen gavs på. Se
# pr_far_mergas(). Bara det här processlivet: en PR som godkändes i en tidigare
# körning faller tillbaka på tidslinjen i godkannandet_galler_koden().
GRANSKAD_SHA = {}


def run_review(model, review_prompt, pr_number, worktree_path, min_text=MIN_GRANSKNINGSTEXT):
    """
    Kör en granskning och avgör godkännande via en GitHub-label modellen själv
    sätter som sista åtgärd - inte genom att tolka fritext. En label är alltid
    exakt samma token oavsett hur modellen formulerar sig i övrigt (sett i
    praktiken: en granskning som skrev "Full suite: 405 tester...\\n\\nAPPROVE"
    lästes fel av ett strikt första-ord-krav, och "DISAPPROVE" hade kunnat
    matcha ett för löst substrängs-sök). Modellen kör redan gh-kommandon med
    fulla rättigheter (bypassPermissions) för sin egen kodändring, så det
    extra kommandot kostar inget nytt förtroende.

    Labeln nollställs innan anropet (frånvaro = inte godkänt = säkrast
    default), så en tidigare varvs label aldrig läcker in i det här beslutet.

    Använder gh:s REST-API (`gh api .../labels`), inte `gh pr edit --add-label` /
    `--remove-label` - det senare går via en GraphQL-mutation som i det här
    repot alltid svarar med ett fel om att "Projects (classic)" fasas ut
    (repository.pullRequest.projectCards), trots att inget projekt är
    inblandat. Felet gjorde att en modell som körde --add-label rimligen drog
    slutsatsen att labeln inte satt (och rapporterade det ärligt i sin
    granskningskommentar) - fast den faktiskt gjorde det ibland. REST-API:et
    har ingen sådan bieffekt och svarar rent.

    Returnerar (approved: bool, review_text: str, tappad: bool). `tappad` är
    sant när modellen satte etiketten men texten är för kort för att bära
    godkännandet. Då är utlåtandet borta, inte negativt - anroparen får inte
    behandla texten som fynd att åtgärda.
    """
    run_cmd(["gh", "api", "--method", "DELETE", f"repos/{GH_REPO}/issues/{pr_number}/labels/review:approved"],
             check=False, cwd=REPO_ROOT)
    GRANSKAD_SHA.pop(str(pr_number), None)
    # Commiten granskningen läser. Anroparen har redan väntat in PR:ens head och
    # läst diffen mot den, så det här är den kod ett godkännande gäller - se
    # pr_far_mergas().
    granskad = run_cmd(["gh", "pr", "view", pr_number, "--json", "headRefOid", "-q", ".headRefOid"],
                       check=False, cwd=REPO_ROOT).stdout.strip()

    full_prompt = (
        f"{review_prompt}\n\n"
        f"Gör din granskning. Om och bara om koden är godkänd utan kvarstående "
        f"anmärkningar, kör detta kommando (REST-API:et, inte 'gh pr edit "
        f"--add-label' - det senare ger alltid ett ofarligt men förvirrande "
        f"GraphQL-fel om 'Projects (classic)' i det här repot) INNAN du skriver "
        f"ditt slutgiltiga svar, inte efter:\n"
        f"gh api repos/{GH_REPO}/issues/{pr_number}/labels -f \"labels[]=review:approved\"\n"
        f"Kör INTE det kommandot om du har några fynd kvar.\n\n"
        f"Avsluta alltid med skriven text som sammanfattar vad du granskade och "
        f"varför - godkänt eller inte. Bara den sista textturen sparas i loggen; "
        f"ett verktygsanrop utan text efter sig försvinner spårlöst."
    )
    review_text = call_claude_direct(model, full_prompt, cwd=worktree_path)

    approved = har_label(pr_number, "review:approved")

    # En granskning utan text är tappad, inte kortfattad. `--output-format text`
    # sparar bara sista textturen, så ett verktygsanrop efter analysen åt upp
    # den: Opus granskning av PR #113 blev raden "review:approved satt på #113."
    # och ingenting mer. Etiketten satt, alltså mergades PR:en - på ett
    # granskningsutlåtande som inte längre fanns. Att etiketten är kvar men
    # texten borta är exakt det fallet ett tomt svar inte får godkänna.
    if approved and len(review_text.strip()) < min_text:
        notera = (
            f"Granskningen godkände men lämnade bara {len(review_text.strip())} tecken text "
            f"(minst {min_text} krävs). Utlåtandet är tappat, inte kort - "
            f"godkännandet räknas inte."
        )
        print(f"!! {notera}")
        run_cmd(["gh", "api", "--method", "DELETE",
                 f"repos/{GH_REPO}/issues/{pr_number}/labels/review:approved"],
                check=False, cwd=REPO_ROOT)
        return False, f"{review_text}\n\n_{notera}_", True

    if approved and granskad:
        GRANSKAD_SHA[str(pr_number)] = granskad
    return approved, review_text, False


MIN_OPUS_SVAR = 80


def run_opus_answer(issue_body, fragor, pr_number, worktree_path):
    """Eskalerar PR-kroppens '## Frågor och antaganden' till Opus - arkitekten -
    i stället för att stanna hela PR:en hos Tony för varje fråga en implementerare
    skrev. Se docs/Tankar.md / retro-anteckningen 2026-09-02: M3:s PR:er kom
    tillbaka till Tony med frågor som Opus, inte Tony, är rätt instans att svara på.

    Token-snålt med vilje: Opus får issuen och frågetexten, INTE diffen eller
    hela PR:en - att läsa och hantera koden är granskningens jobb (run_review),
    inte den här funktionens. Samma etikett-mönster som run_review() använder
    för APPROVE, av samma skäl (se den funktionens docstring): fritext är inte
    ett tillförlitligt facit för om ett svar kräver en kodändring.

    Returnerar (svar: str, kraver_kodandring: bool).
    """
    run_cmd(["gh", "api", "--method", "DELETE",
             f"repos/{GH_REPO}/issues/{pr_number}/labels/svar:kodandring-kravs"],
            check=False, cwd=REPO_ROOT)

    prompt = (
        "Du är projektets arkitekt. En implementerande agent hittade inte svaret på "
        "frågan/frågorna nedan i issuens läslista och gissade inte - den frågade i "
        "stället, precis som den ska. Svara direkt och konkret på varje punkt, med "
        "hänvisning till rätt ADR eller Datamodell-fil där det är relevant, så att "
        "en implementerare kan agera på svaret utan att fråga igen.\n\n"
        "Läs INTE koden, diffen eller PR:en - det är inte din uppgift här, bara att "
        "ta det arkitekturbeslut frågan efterfrågar utifrån issuen och dokumentationen.\n\n"
        "Behöver ditt svar en fil som ligger utanför issuens omfångsruta - typiskt "
        "en helt ny fil som `Out of scope` aldrig var skriven för att förbjuda - så "
        "bevilja undantaget uttryckligen och maskinläsbart: skriv en rad som är exakt "
        "`Beviljat undantag från omfångsrutan:` och direkt under den ett kodblock med "
        "en sökväg per rad. CI:s omfångsgrind läser bara den formen. En beviljning i "
        "löptext ser den inte, och då fälls PR:en av den order du just gav - se issue "
        "223 (PR #231), som mergades röd på exakt de två filer arkitekten beordrat. "
        "Bevilja aldrig fler filer än svaret kräver.\n\n"
        f"=== ISSUEN ===\n{issue_body}\n\n"
        f"=== FRÅGOR OCH ANTAGANDEN FRÅN IMPLEMENTERAREN ===\n{fragor}\n\n"
        "Avsluta med att avgöra om ditt svar kräver en ändring i den redan skrivna "
        "koden. Om ja, kör detta kommando (REST-API:et, inte 'gh pr edit --add-label' "
        "- se skälet i granskningsinstruktionen du känner till) INNAN du skriver ditt "
        "slutgiltiga svar, inte efter:\n"
        f"gh api repos/{GH_REPO}/issues/{pr_number}/labels -f \"labels[]=svar:kodandring-kravs\"\n"
        "Kör INTE det kommandot om svaret bara är en klargöring utan kodpåverkan.\n\n"
        "Avsluta alltid med skriven text som är ditt svar - bara den sista textturen "
        "sparas i loggen."
    )
    svar = call_claude_direct("opus", prompt, cwd=worktree_path)

    kraver_kodandring = har_label(pr_number, "svar:kodandring-kravs")

    if len(svar.strip()) < MIN_OPUS_SVAR:
        # Samma fail-closed-resonemang som run_review(): ett tappat svar (bara
        # ett verktygsanrop, ingen text efter) ska inte tolkas som "inget att
        # göra" bara för att labeln råkar saknas.
        svar = (
            f"{svar}\n\n_Svaret var bara {len(svar.strip())} tecken - för kort för att "
            f"lita på. Behandlas som att kodändring krävs._"
        )
        kraver_kodandring = True

    return svar, kraver_kodandring


def arkitektkommentar(rubrik, svar):
    """Kroppen för ett arkitektsvar pipelinen postar: rubrik, svar och
    ARKITEKTSVAR_MARKOR sist. Alla tre arkitektbanorna går hit, så att ingen av
    dem glömmer markören - utan den läser omfångsgrinden inget undantag."""
    return f"### {rubrik}\n{svar}\n\n{ARKITEKTSVAR_MARKOR}"


def arkitektfraga_ur_kommentarer(comments):
    """Frågan är den obrutna svansen av mänskliga kommentarer sist i tråden.

    Pipelinen postar bara `### `-rubricerade kommentarer (MASKINKOMMENTAR_PREFIX),
    så allt efter den sista sådana är skrivet av en människa. Att läsa svansen i
    stället för bara den allra sista kommentaren gör att Tony kan skriva frågan i
    två omgångar innan han sätter etiketten - och att läsa den i stället för hela
    tråden gör att en granskningsanalys på tiotusen tecken aldrig hamnar i
    arkitektens prompt.

    Tar man om en redan besvarad PR börjar svansen efter arkitektsvaret, som
    också är en `### `-kommentar. En gammal fråga kan alltså inte besvaras två
    gånger av misstag.
    """
    svans = []
    for c in reversed(comments):
        text = (c.get("body") or "").strip()
        if not text:
            continue
        if text.splitlines()[0].startswith(MASKINKOMMENTAR_PREFIX):
            break
        svans.append(text)
    return "\n\n".join(reversed(svans)).strip()


def bygg_arkitektprompt(issue_body, pr_titel, pr_diff, fraga):
    """Arkitektprompten för en fråga Tony ställt på en PR - med diffen.

    Skild från run_opus_answer()s prompt med flit. Den svarar på en fråga en
    implementerare ställde INNAN någon läst koden, och är blind för diffen just
    därför: frågan är "vilket fält", inte "varför blev det så här". Tonys frågor
    kommer från andra hållet - han står i en färdig PR och undrar över något i
    den - och ett arkitektsvar som inte får se koden svarar då bredvid.
    """
    issue_del = (
        f"=== ISSUEN PR:EN GENOMFÖR ===\n{issue_body}\n\n"
        if issue_body else
        "=== ISSUEN PR:EN GENOMFÖR ===\n(PR:en pekar inte ut något issue - bedöm utifrån diffen.)\n\n"
    )
    return (
        "Du är projektets arkitekt. Tony har läst PR:en nedan och ställt en fråga "
        "om den. Svara direkt och konkret, med hänvisning till rätt ADR eller "
        "Datamodell-fil där det är relevant. Är svaret ett beslut: fatta det, och "
        "skriv ut vad det innebär för koden som redan står i diffen.\n\n"
        "Du står i repot och får läsa dokumentationen under docs/ för att svara. "
        "Ändra INGA filer, kör inga tester och öppna ingen PR - din enda uppgift "
        "är svaret.\n\n"
        "Behöver ditt svar en fil som ligger utanför issuens omfångsruta - typiskt "
        "en helt ny fil som `Out of scope` aldrig var skriven för att förbjuda - så "
        "bevilja undantaget uttryckligen och maskinläsbart: skriv en rad som är exakt "
        "`Beviljat undantag från omfångsrutan:` och direkt under den ett kodblock med "
        "en sökväg per rad. CI:s omfångsgrind läser bara den formen. En beviljning i "
        "löptext ser den inte, och då fälls PR:en av den order du just gav - se issue "
        "223 (PR #231), som mergades röd på exakt de två filer arkitekten beordrat. "
        "Bevilja aldrig fler filer än svaret kräver.\n\n"
        f"{issue_del}"
        f"=== PR: {pr_titel} ===\n{pr_diff}\n\n"
        f"=== TONYS FRÅGA ===\n{fraga}\n\n"
        "Avsluta med skriven text som är ditt svar - bara den sista textturen "
        "sparas i loggen."
    )


def besvara_arkitektfraga(pr_number):
    """Besvarar en enskild PR:s arkitektfråga: läs frågan, ta bort etiketten,
    fråga Opus, posta svaret.

    Etiketten tas bort FÖRE Opus-anropet, inte efter. Kraschar körningen
    däremellan blir svaret uteblivet - men alternativet, att ta bort den efter,
    gör en krasch till en fråga som ställs om var tionde minut i all evighet.
    Ett uteblivet svar syns; en loop mot Opus gör det inte förrän räkningen kommer.

    Svaret postas som PR-kommentar, inte i en Claude Code-session: frågan och
    svaret ska stå kvar bredvid varandra i tråden för nästa granskningsvarv och
    för retron.
    """
    pr = json.loads(run_cmd(
        ["gh", "pr", "view", pr_number, "--json", "number,title,body,state,comments,headRefName"],
        cwd=REPO_ROOT).stdout)

    if pr["state"] != "OPEN":
        print(f"--> PR #{pr_number} är {pr['state']} - hoppar över.")
        return

    fraga = arkitektfraga_ur_kommentarer(pr["comments"])

    run_cmd(["gh", "api", "--method", "DELETE",
             f"repos/{GH_REPO}/issues/{pr_number}/labels/{ARKITEKT_LABEL}"],
            check=False, cwd=REPO_ROOT)

    if not fraga:
        print(f"--> PR #{pr_number} bär {ARKITEKT_LABEL} men har ingen mänsklig "
              f"kommentar sist i tråden - inget att svara på.")
        run_cmd(["gh", "pr", "comment", pr_number, "--body",
                 f"### Arkitektfrågan hittades inte\nPR:en bar `{ARKITEKT_LABEL}`, men sist i "
                 f"tråden står ingen mänsklig kommentar - bara pipelinens egna. Skriv frågan "
                 f"som en kommentar (utan `### `-rubrik) och sätt etiketten igen."],
                cwd=REPO_ROOT)
        send_pushover(f"❓ PR #{pr_number}: {ARKITEKT_LABEL} satt, men ingen fråga att läsa.")
        return

    print(f"--> Arkitektfråga på PR #{pr_number} - eskalerar till Opus...")
    pr_diff = run_cmd(["gh", "pr", "diff", pr_number], cwd=REPO_ROOT).stdout

    issue_body = ""
    m = re.search(r"Closes #(\d+)", pr.get("body") or "", re.IGNORECASE)
    if m:
        res = run_cmd(["gh", "issue", "view", m.group(1), "--json", "body"],
                      check=False, cwd=REPO_ROOT)
        if res.returncode == 0:
            issue_body = json.loads(res.stdout)["body"] or ""

    svar = call_claude_direct(
        "opus", bygg_arkitektprompt(issue_body, pr["title"], pr_diff, fraga), cwd=REPO_ROOT)

    if len(svar.strip()) < MIN_OPUS_SVAR:
        # Samma fail-closed-resonemang som run_review() och run_opus_answer():
        # ett tappat svar ska synas som ett tappat svar, inte som ett kort svar.
        # Etiketten sätts INTE tillbaka - då blir en modell som konsekvent tappar
        # svaret en loop mot Opus var tionde minut.
        print(f"--> Opus svar var bara {len(svar.strip())} tecken - lämnar över till Tony.")
        send_pushover(f"🚨 PR #{pr_number}: Opus arkitektsvar var för kort ({len(svar.strip())} tecken) - läs själv.")
    else:
        send_pushover(f"🏛️ PR #{pr_number}: arkitektsvar från Opus postat.")

    run_cmd(["gh", "pr", "comment", pr_number, "--body",
             arkitektkommentar("Opus 5 - arkitektsvar på din fråga", svar)], cwd=REPO_ROOT)

    korning = kora_om_ci_efter_undantag(pr_number, svar)

    # Ett beviljat undantag på en köns egen, redan godkända PR är det sista som
    # stod i vägen. Förut kördes CI om och sedan hände ingenting: issuen stod
    # kvar på `needs-human` tills Tony mergade för hand. Mergen går genom samma
    # spärr som alla andra (godkännande på HEAD, grön CI, bunden till commiten).
    # Andra PR:er (retro, process, skuld) mergar Tony själv, som förut.
    if (korning and pr["headRefName"].startswith("feature/issue-")
            and har_label(pr_number, "review:approved")):
        print(f"--> Undantaget beviljat och PR #{pr_number} är godkänd - väntar in CI och mergar.")
        if merga_om_tillatet(pr_number):
            send_pushover(f"✅ PR #{pr_number} mergad efter beviljat undantag från omfångsrutan.")
        else:
            print(f"--> PR #{pr_number} mergades inte - spärren står kvar, se loggen ovan.")


def besvara_arkitektfragor(pr_number=None):
    """Triage före issue-kön: öppna PR:er med `fraga:arkitekt` får sitt svar först.

    Finns för att en fråga Tony vill ställa arkitekten inte ska kräva en egen
    Claude Code-session. Kommentar + etikett räcker; cronen plockar upp den inom
    tio minuter. Banan kör Opus och rör varken DeepSeek eller issue-kön, därför
    ingen peak-vakt (avbryt_vid_peak) - men den delar lås med kön, så ett issue
    som redan körs får svaret att vänta in det. Det är avsiktligt: sekventiellt
    är begripligt, parallellt är två agenter i samma repo.

    Ett fel på en PR stoppar inte de andra och inte kön - den här körningens
    huvuduppgift är fortfarande att beta av issues.
    """
    if pr_number:
        nummer = [str(pr_number)]
    else:
        res = run_cmd(["gh", "pr", "list", "--state", "open", "--label", ARKITEKT_LABEL,
                       "--limit", "10", "--json", "number"], check=False, cwd=REPO_ROOT)
        if res.returncode != 0:
            print(f"⚠️ Kunde inte lista PR:er med {ARKITEKT_LABEL}: {res.stderr}")
            return
        nummer = [str(pr["number"]) for pr in json.loads(res.stdout)]

    for n in nummer:
        try:
            besvara_arkitektfraga(n)
        except Exception as e:
            print(f"⚠️ Arkitektfrågan på PR #{n} kunde inte besvaras: {e}")
            send_pushover(f"🚨 PR #{n}: arkitektfrågan kraschade: {e}")


def satt_label(pr_number, label):
    """Sätter en etikett på en PR. check=False: en etikett som inte kunde sättas
    (labeln borttagen ur repot, nätverksglapp) får inte fälla en körning som
    annars hade gjort jobbet - den är en statusmarkör, inte ett villkor.

    REST (`gh api .../labels`), inte `gh pr edit --add-label`, av exakt samma
    skäl som run_review() redan skriver ut för granskningsmodellen: varje
    `gh pr edit` mot en PR i det här repot går via en GraphQL-mutation som
    alltid svarar med felet om att "Projects (classic)" fasas ut
    (repository.pullRequest.projectCards). Med check=False blev det ett tyst
    fel här - etiketten sattes ibland, ibland inte, och ingen loggrad
    skvallrade. Se ta_bort_label() nedan, som redan gick via REST."""
    run_cmd(["gh", "api", f"repos/{GH_REPO}/issues/{pr_number}/labels",
             "-f", f"labels[]={label}"],
            check=False, cwd=REPO_ROOT)


def ta_bort_label(pr_number, label):
    """Tar bort en etikett från en PR. check=False av samma skäl som satt_label(),
    plus att GitHub svarar 404 när etiketten inte satt där - vilket är det
    normala när städningen körs två gånger."""
    run_cmd(["gh", "api", "--method", "DELETE",
             f"repos/{GH_REPO}/issues/{pr_number}/labels/{label}"],
            check=False, cwd=REPO_ROOT)


# Rubrikerna på pipelinens EGNA notiser som råkar innehålla ordet "arkitektsvar".
# De postas i samma tråd som svaret och får aldrig läsas som ett arkitektsvar -
# annars kör åtgärdsloopen sin egen felnotis som fynd nästa gång etiketten sätts.
# Konstanter i stället för strängar på postningsstället, så att en omformulerad
# rubrik inte tyst slutar filtreras. test_process_next_issue.py vaktar kopplingen.
NOTIS_INGET_ARKITEKTSVAR = "Hittade inget arkitektsvar"
NOTIS_LOOPEN_STARTAD = "Åtgärdsloopen startad på arkitektsvaret"
NOTIS_INTE_ATGARDAT = "Arkitektsvaret blev inte åtgärdat"
NOTIS_MERGESPARR = "Mergespärren slog till efter arkitektsvar"
PIPELINENS_ARKITEKTNOTISER = (
    NOTIS_INGET_ARKITEKTSVAR,
    NOTIS_LOOPEN_STARTAD,
    NOTIS_INTE_ATGARDAT,
    NOTIS_MERGESPARR,
)

# Vad som gör en rubrik till ett arkitektsvar. Medvetet bredare än den exakta
# rubrik pipelinen själv skriver: arkitekten är ibland en människa eller en
# Claude Code-session som formulerar sin egen rubrik ("## Arkitektsvar på de
# tre frågorna" på PR #310). Matchningen är skiftlägesokänslig - det var just
# versalen i "Arkitektsvar" som fällde PR #310.
ARKITEKTSVAR_RUBRIK = re.compile(r"arkitektsvar|arkitektens svar|svar från arkitekt")


def rubrikrad(body):
    """Kommentarens rubrik: första icke-tomma raden, utan markdown-dekor och i
    gemener. Tom sträng när kommentaren är tom.

    Första *icke-tomma* raden, inte första raden: en kommentar som börjar med
    en blankrad har en rubrik lika fullt, och GitHubs webbformulär lägger dit
    en då och då.
    """
    for rad in (body or "").splitlines():
        rad = rad.strip().lstrip("#*>").strip().strip("*").strip()
        if rad:
            return rad.lower()
    return ""


def ar_arkitektsvar(body):
    """Är den här kommentaren ett arkitektsvar åtgärdsloopen ska köra på?

    Ren funktion, testad direkt: hela beslutet ligger i rubriken, och det var
    här PR #310 gick fel.
    """
    rubrik = rubrikrad(body)
    if not rubrik or not ARKITEKTSVAR_RUBRIK.search(rubrik):
        return False
    return not any(rubrik.startswith(notis.lower()) for notis in PIPELINENS_ARKITEKTNOTISER)


def senaste_arkitektsvar(comments):
    """Den senast postade arkitektsvar-kommentaren i tråden - från
    ARKITEKT_LABEL-banan ("... arkitektsvar på din fråga"), från eskaleringen av
    '## Frågor och antaganden' ("... arkitektsvar på Frågor och antaganden"),
    eller från en arkitekt som skrev sin egen rubrik. Alla är samma roll
    (arkitekten) som svarar på en fråga; vilken väg som ställde den spelar ingen
    roll för vad åtgärdsloopen ska göra med svaret. Se atgarda_arkitektsvar().
    """
    for c in reversed(comments):
        if ar_arkitektsvar(c.get("body")):
            return c["body"]
    return ""


def hamta_issue_for_pr(pr_number, pr_body):
    """'Closes #N' i PR-beskrivningen -> issuets nummer, titel och body.
    Delad av find_pr_context() och atgarda_arkitektsvar()."""
    m = re.search(r"Closes #(\d+)", pr_body or "", re.IGNORECASE)
    if not m:
        raise Exception(f"Hittade ingen 'Closes #N' i PR #{pr_number}s beskrivning - vet inte vilket issue det hör till.")
    issue_num = m.group(1)
    issue = json.loads(run_cmd(["gh", "issue", "view", issue_num, "--json", "title,body"], cwd=REPO_ROOT).stdout)
    return issue_num, issue["title"], issue["body"]


def atgarda_arkitektsvar(pr_number):
    """Kör åtgärdsloopen (DeepSeek x3 + Sonnet) med Opus senaste arkitektsvar
    som fynd, sedan väntar in CI och mergar automatiskt (ADR-0026, uppföljning
    2026-09-05) - allt utlöst av en etikett i stället för --resume-pr i en
    terminal.

    Ingen egen kraver_kodandring-klassificering här, till skillnad från
    run_opus_answer(): Tony sätter etiketten själv, efter att redan ha läst
    svaret och bedömt att det ska köras - modellen behöver inte gissa det
    en gång till.

    Etiketten tas bort FÖRE åtgärdsloopen körs, av samma fail-closed-skäl som
    besvara_arkitektfraga(): en krasch ska ge en PR som fastnar synligt hos
    Tony, inte en loop som kör om samma svar var tionde minut.

    Att den tas bort först betyder att banan måste kvittera själv. Loopen tar
    20-40 minuter (composer setup, fyra åtgärdsvarv, testsvit, CI) och satte
    tidigare inget spår förrän den var klar: PR #192 såg död ut i 25 minuter
    trots att den arbetade hela tiden. Därför en kvittenskommentar, en notis och
    PAGAR_LABEL vid start - och PAGAR_LABEL bort igen i varje utgång.
    """
    pr = json.loads(run_cmd(
        ["gh", "pr", "view", pr_number, "--json", "number,title,body,state,headRefName,comments"],
        cwd=REPO_ROOT).stdout)

    if pr["state"] != "OPEN":
        print(f"--> PR #{pr_number} är {pr['state']} - hoppar över.")
        ta_bort_label(pr_number, ATGARDA_LABEL)
        return

    ta_bort_label(pr_number, ATGARDA_LABEL)

    svar = senaste_arkitektsvar(pr["comments"])
    if not svar:
        # Rubrikerna med i avslaget: utan dem säger notisen bara "hittade inget"
        # och den som läser kan inte se VARFÖR svaret inte räknades. PR #310 stod
        # en dag på ett avslag som såg ut att ljuga - svaret fanns, men rubriken
        # hette "## Arkitektsvar ..." och matchningen var skiftlägeskänslig.
        rubriker_lasta = "\n".join(
            f"- `{(rubrikrad(c.get('body')) or '(tom kommentar)')[:120]}`"
            for c in reversed(pr["comments"])
        ) or "- (tråden är tom)"
        print(f"--> PR #{pr_number} bär {ATGARDA_LABEL} men har inget arkitektsvar i tråden.")
        run_cmd(["gh", "pr", "comment", pr_number, "--body",
                 f"### {NOTIS_INGET_ARKITEKTSVAR}\nPR:en bar `{ATGARDA_LABEL}`, men ingen kommentar i "
                 f"tråden har en rubrik som säger att den är ett arkitektsvar. Rubriken (första "
                 f"icke-tomma raden) måste innehålla *arkitektsvar*, *arkitektens svar* eller "
                 f"*svar från arkitekt* - skiftläge spelar ingen roll.\n\nRubriker jag läste, "
                 f"nyast först:\n{rubriker_lasta}\n\nÄr svaret redan postat: döp om rubriken och "
                 f"sätt `{ATGARDA_LABEL}` igen. Saknas svaret: be arkitekten först med "
                 f"`{ARKITEKT_LABEL}`."],
                cwd=REPO_ROOT)
        send_pushover(f"❓ PR #{pr_number}: {ATGARDA_LABEL} satt, men inget arkitektsvar att köra på.")
        return

    issue_num, issue_title, issue_body = hamta_issue_for_pr(pr_number, pr["body"])
    branch_name = pr["headRefName"]

    # Kvittensen postas innan något långsamt startar, och innan något som kan
    # krascha: syns den inte i tråden har banan aldrig kommit igång, och det är
    # i sig svaret på "vad hände med min etikett?".
    satt_label(pr_number, PAGAR_LABEL)
    run_cmd(["gh", "pr", "comment", pr_number, "--body",
             f"### {NOTIS_LOOPEN_STARTAD}\n`{ATGARDA_LABEL}` plockad, "
             f"`{PAGAR_LABEL}` satt. Kör senaste arkitektsvaret som fynd genom fyra "
             f"åtgärdsvarv (DeepSeek x3, sedan Sonnet) och mergar automatiskt om CI blir "
             f"grönt. Tar normalt 20-40 minuter; nästa kommentar här är utfallet."],
            cwd=REPO_ROOT)
    send_pushover(f"🔧 PR #{pr_number}: åtgärdsloopen igång på arkitektsvaret (~20-40 min).")

    print(f"--> Kör åtgärdsloopen på PR #{pr_number} med arkitektsvaret som fynd...")
    try:
        worktree_path = setup_worktree_for_existing_branch(branch_name)
        print("--> Bootstrappar worktree (composer setup)...")
        run_cmd(["composer", "setup"], cwd=worktree_path)

        try:
            resolved, _ = run_findings_fix_loop(issue_body, pr_number, branch_name, worktree_path, svar)
        except (Exception, KeyboardInterrupt) as e:
            avbruten = isinstance(e, KeyboardInterrupt)
            cleanup_worktree(worktree_path, branch_name)
            run_cmd(["gh", "pr", "comment", pr_number, "--body",
                     f"### Åtgärdsloopen {'avbröts manuellt' if avbruten else 'kraschade'}\n"
                     f"{'Körningen avbröts med ^C.' if avbruten else f'Felet: `{e}`'} Inget mergades. "
                     f"Sätt `{ATGARDA_LABEL}` igen för ett nytt försök."],
                    cwd=REPO_ROOT)
            send_pushover(f"🚨 {ATGARDA_LABEL} på PR #{pr_number} {'avbrutet manuellt (^C)' if avbruten else f'kraschade: {e}'}")
            if avbruten:
                raise
            return

        if not resolved:
            run_cmd(["gh", "pr", "comment", pr_number, "--body",
                     f"### {NOTIS_INTE_ATGARDAT}\nFyra åtgärdsvarv räckte inte - "
                     "issuet är märkt `needs-human`."], cwd=REPO_ROOT)
            eskalera(issue_num, pr_number, worktree_path, branch_name,
                      "Arkitektsvaret krävde en kodändring som inte blev löst inom åtgärdsloopen.")
            return

        print("--> Åtgärdat - väntar in CI innan automatisk merge...")
        if (merga_om_tillatet(pr_number)
                or hantera_mergesparr(issue_num, issue_body, pr_number, pr["body"],
                                      branch_name, worktree_path)):
            send_pushover(f"✅ Issue #{issue_num} ('{issue_title}') mergad efter arkitektsvar, PR #{pr_number}!")
            cleanup_worktree(worktree_path, branch_name)
        else:
            run_cmd(["gh", "pr", "comment", pr_number, "--body",
                     f"### {NOTIS_MERGESPARR}\nÅtgärdsloopen löste fynden, men "
                     "antingen blev CI inte grönt eller så saknades `review:approved` vid "
                     "mergetillfället. Mergar inte automatiskt."], cwd=REPO_ROOT)
            eskalera(issue_num, pr_number, worktree_path, branch_name,
                     f"Åtgärdat men {mergesparr_orsak(pr_number)}.")
    finally:
        # Också vid sys.exit() ur eskalera() och vid ^C: statusetiketten får
        # aldrig bli kvar och påstå att något fortfarande kör. En merged PR
        # svarar 404 på borttagningen, vilket ta_bort_label() sväljer.
        ta_bort_label(pr_number, PAGAR_LABEL)


def peak_besked_atgarda():
    """Talar om, en gång per PR, att en väntande ATGARDA_LABEL ligger stilla för
    att peak hours pågår.

    Peakfönstren är 01-04 och 06-10 UTC på vardagar (is_peak_hour). Sätter Tony
    etiketten 07:15 händer ingenting förrän 10:00, och utan det här beskedet
    ser det ut precis som en trasig etikett - vilket var hela problembilden
    kring PR #192. Beskedet postas som kommentar och räknas som postat därefter,
    så en PR som väntar hela fönstret inte får en kommentar var tionde minut.
    """
    res = run_cmd(["gh", "pr", "list", "--state", "open", "--label", ATGARDA_LABEL,
                   "--limit", "10", "--json", "number,comments"], check=False, cwd=REPO_ROOT)
    if res.returncode != 0:
        print(f"⚠️ Kunde inte lista PR:er med {ATGARDA_LABEL}: {res.stderr}")
        return

    for pr in json.loads(res.stdout):
        nummer = str(pr["number"])
        if any((c.get("body") or "").startswith(PEAK_BESKED_RUBRIK) for c in pr.get("comments") or []):
            continue
        print(f"--> PR #{nummer} väntar på att peak hours ska ta slut - postar besked.")
        run_cmd(["gh", "pr", "comment", nummer, "--body",
                 f"{PEAK_BESKED_RUBRIK}\nEtiketten `{ATGARDA_LABEL}` är sedd, men åtgärdsloopen "
                 f"kör DeepSeek och startar inte under peak hours (vardagar 01-04 och 06-10 UTC). "
                 f"Den startar av sig själv vid nästa cron-körning efter fönstret."],
                cwd=REPO_ROOT)
        send_pushover(f"⏸️ PR #{nummer}: {ATGARDA_LABEL} väntar på att peak hours ska ta slut.")


def atgarda_arkitektsvar_alla(pr_number=None):
    """Triage: öppna PR:er med ATGARDA_LABEL får åtgärdsloopen körd på Opus
    senaste arkitektsvar, före issue-kön. Till skillnad från
    besvara_arkitektfragor() kör den här DeepSeek, så anroparen måste kalla
    avbryt_vid_peak() innan den här funktionen - se STARTPUNKT.

    Ett fel på en PR stoppar inte de andra och inte kön, av samma skäl som
    besvara_arkitektfragor().
    """
    if pr_number:
        nummer = [str(pr_number)]
    else:
        res = run_cmd(["gh", "pr", "list", "--state", "open", "--label", ATGARDA_LABEL,
                       "--limit", "10", "--json", "number"], check=False, cwd=REPO_ROOT)
        if res.returncode != 0:
            print(f"⚠️ Kunde inte lista PR:er med {ATGARDA_LABEL}: {res.stderr}")
            return
        nummer = [str(pr["number"]) for pr in json.loads(res.stdout)]

    for n in nummer:
        try:
            atgarda_arkitektsvar(n)
        except Exception as e:
            print(f"⚠️ {ATGARDA_LABEL} på PR #{n} kunde inte köras: {e}")
            send_pushover(f"🚨 PR #{n}: {ATGARDA_LABEL} kraschade: {e}")


def extract_risk_class(issue_body):
    """
    risk_class är ett dropdown-fält i issue-formuläret (low/medium/high), inritat
    i body-texten som '### risk_class\\n\\nhigh' - inte en GitHub-label.

    Issues skrivna innan mallen fanns (t.ex. #91-93, migrerade ur backloggfilerna
    2026-08-31) bär axeln som en Markdown-tabellrad i stället: '| `risk_class` |
    `elevated` |'. Den gamla tvågradiga skalan (none/elevated) normaliseras till
    den nya tregradiga (ADR-0027 § Alternativ diskuterade aldrig en mellannivå,
    men 'elevated' beskrevs uttryckligen som "läses rad för rad" - samma
    innebörd som 'high' har nu, inte 'medium').
    """
    body = issue_body or ""

    m = re.search(r"^#{2,4}\s*risk_class\s*\n+\s*(\S+)", body, re.MULTILINE | re.IGNORECASE)
    if not m:
        m = re.search(r"`risk_class`\s*\|\s*`([^`]+)`", body, re.IGNORECASE)

    if not m:
        # Felar stängt. Tidigare gav en oläsbar axel "low", alltså automatisk merge
        # utan att någon läser diffen - den bana som har minst kontroll, vald av ett
        # regex som inte träffade. Samma fail-open-klass som omfångsrutans grind, och
        # issue-mallen säger själv "vid tvekan: elevated". Se docs/Process/Lärdomar.md.
        # Sedan ADR-0026:s uppföljning 2026-09-05 mergas även 'high' automatiskt
        # efter godkännande, så värdet styr i dag bara loggning och notiser - men
        # det är rätt värde den dag gaten för manuell merge återinförs.
        print("!! risk_class gick inte att läsa ur issuen - kör som 'high'.")
        return "high"

    value = m.group(1).strip().lower()
    legacy_map = {"none": "low", "elevated": "high"}
    return legacy_map.get(value, value)


SAKNAT_AVSNITT = "_Modellen skrev inte det här avsnittet._"


def laga_retrofalt(kropp, fore=""):
    """Återställer PR-mallens två retro-fält så att pr_kroppen.py släpper igenom
    kroppen. Ren funktion; returnerar kroppen oförändrad när båda fälten finns.

    Rotorsaken bakom återkommande röda `PR-kroppen bär processnoteringen`
    (PR #281, #370, #420, #1372, #1425) är att CI-grinden var den enda som
    kontrollerade fälten - efter att kroppen redan skrivits om. Två vägar dit:

    1. En agent skriver om kroppen själv med `gh api` och tappar ett avsnitt.
       PR #1425: granskaren sa att kroppen inte motsvarade diffen, åtgärdsvarv
       3 skrev om den från början och `## Processnotering` försvann.
    2. Rubriken är felstavad. PR #1372 skrev `## Processnoteringen`;
       bygg_pr_kropp() jämförde med en delsträng och såg den som närvarande,
       medan pr_kroppen.py kräver exakt rubrik.

    Lagningen använder pr_kroppen.innehall_under(), alltså samma test som
    CI. Två kontroller som mäter olika saker var precis felet i väg 2. I
    ordning:

    - en rubrik som börjar med fältnamnet (`## Processnoteringen`,
      `## Processnotering:`) döps om till den exakta;
    - ett fält som saknas eller är tomt får tillbaka texten från `fore`, alltså
      kroppen innan agenten körde. Den har ingen annan än agenten rört, och
      text som agenten själv skrev i fältet behålls alltid;
    - finns inget att återställa skrivs SAKNAT_AVSNITT, en synlig lucka i
      stället för en tom rubrik (se bygg_pr_kropp()).

    Ett fält som saknas helt läggs före `## Åtgärdsvarv` om det avsnittet finns
    (som atgardsvarv_i_kropp() lägger sist), annars sist.
    """
    kropp = kropp or ""
    for rubrik in pr_kroppen.RUBRIKER:
        if pr_kroppen.innehall_under(kropp, rubrik):
            continue
        if pr_kroppen.innehall_under(kropp, rubrik) is None:
            kropp = re.sub(rf"^##[ \t]+{re.escape(rubrik)}\S*[^\n]*$", f"## {rubrik}",
                           kropp, count=1, flags=re.M | re.I)
            if pr_kroppen.innehall_under(kropp, rubrik):
                continue
        text = pr_kroppen.innehall_under(fore or "", rubrik) or SAKNAT_AVSNITT
        tom = re.search(rf"^##[ \t]+{re.escape(rubrik)}[ \t]*$", kropp, flags=re.M)
        if tom is not None:
            kropp = kropp[:tom.end()] + f"\n\n{text}\n" + kropp[tom.end():]
            continue
        avsnitt = f"## {rubrik}\n\n{text}\n\n"
        atg = re.search(rf"^{re.escape(ATGARDSVARV_RUBRIK)}[ \t]*$", kropp, flags=re.M)
        if atg is not None:
            kropp = kropp[:atg.start()] + avsnitt + kropp[atg.start():]
        else:
            kropp = kropp.rstrip("\n") + "\n\n" + avsnitt.rstrip("\n") + "\n"
    return kropp


def vakta_retrofalten(pr_number, fore, cwd):
    """Läser PR-kroppen efter ett agentanrop och lagar retro-fälten mot `fore`,
    kroppen före anropet. Fail-open som skriv_atgardsvarv_i_kropp(): ett fel
    skrivs ut och fäller inte varvet - CI-grinden finns kvar bakom.

    Anropas efter varje agentanrop som har en öppen PR: agenten har
    bypassPermissions och kan skriva om kroppen hur den vill, och det är inget
    en prompt kan förbjuda bort (se laga_retrofalt())."""
    try:
        kropp = json.loads(run_cmd(["gh", "pr", "view", pr_number, "--json", "body"],
                                    cwd=cwd).stdout).get("body") or ""
        lagad = laga_retrofalt(kropp, fore)
        if lagad != kropp:
            print(f"  ⚠ PR #{pr_number}: agenten tappade ett retro-fält i PR-kroppen - återställer det.")
            run_cmd(bygg_kroppsuppdatering(pr_number, lagad), cwd=cwd)
    except Exception as fel:
        print(f"  ⚠ Kunde inte vakta retro-fälten i PR-kroppen: {fel}. Fortsätter.")


PR_KROPP_FIL = ".pr-kropp.md"


def las_pr_kropp_fil(worktree_path, stdout_text):
    """Returnerar texten bygg_pr_kropp() ska utgå från, och tar bort filen.

    Byggaren körs med `claude -p --output-format text` och fortsätter svara på
    notiser från sina bakgrundsbevakningar efter sammanfattningen; svaren
    hamnade i PR-kroppen (#1547, #1790 m.fl.). Därför ber summary_instruction
    om kroppen i PR_KROPP_FIL. Finns den används den och stdout förbigås; saknas
    den (eller är tom) används stdout, med en rad i loggen.

    Filen tas alltid bort så att den inte följer med i commiten och inte får
    arbetsträdet att se ändrat ut för tomma-diff-kontrollen."""
    sokvag = os.path.join(worktree_path, PR_KROPP_FIL)
    text = ""
    if os.path.isfile(sokvag):
        try:
            with open(sokvag, encoding="utf-8") as f:
                text = f.read().strip()
        except (OSError, UnicodeDecodeError) as e:
            print(f"!! Kunde inte läsa {PR_KROPP_FIL}: {e}")
        try:
            os.remove(sokvag)
        except OSError:
            pass
    if text:
        return text
    print(f"!! {PR_KROPP_FIL} saknades eller var tom - PR-kroppen byggs från stdout.")
    return stdout_text


def bygg_pr_kropp(issue_num, agent_summary):
    """PR-kroppen: Closes-raden, modellens sammanfattning, och en synlig lucka
    där en obligatorisk rubrik saknas.

    agent_summary är modellens egen slutsammanfattning (se summary_instruction).
    Tidigare skrevs den rakt av, och var den tom blev kroppen bara "Closes #N" -
    tre av M2:s tio PR:er fick en kropp på exakt tio tecken. Värre: kön rör
    aldrig .github/pull_request_template.md, så `Frågor och antaganden` och
    `Processnotering` fanns i noll respektive tre av tio. De två fälten är
    punkt 1 och 6 i retrons bevismängd, och en milstolpe utan dem går inte att
    utvärdera i efterhand.

    Saknas en rubrik skrivs den ut som en tom rubrik med en markering, i stället
    för att utelämnas. En lucka som syns i PR:en kan åtgärdas; en som inte finns
    i texten går inte att skilja från ett "Inget." - vilket är exakt samma
    fail-open-fel som omfångsrutans grind gjorde. Se docs/Process/Lärdomar.md.

    Retro-fälten kontrolleras av laga_retrofalt(), med samma test som CI.
    Tidigare räckte det att rubriken fanns som delsträng, och PR #1372:s
    `## Processnoteringen` gick igenom här men föll i CI.
    """
    delar = [f"Closes #{issue_num}"]
    text = (agent_summary or "").strip()
    if text:
        delar.append(text)
    if not re.search(r"^##[ \t]+Sammanfattning[ \t]*$", text, flags=re.M | re.I):
        delar.append(f"## Sammanfattning\n\n{SAKNAT_AVSNITT}")
        print("!! PR-kroppen saknar den obligatoriska rubriken ## Sammanfattning")

    kropp = "\n\n".join(delar)
    lagad = laga_retrofalt(kropp)
    if lagad != kropp:
        print("!! PR-kroppen saknade ett retro-fält eller stavade rubriken fel - lagat.")
    return lagad


def bygg_kroppsuppdatering(pr_number, body):
    """argv:n som skriver om en PR-kropp - REST, inte `gh pr edit --body`.

    `gh pr edit` går via en GraphQL-mutation som i det här repot alltid felar
    med "Projects (classic) is being deprecated"
    (repository.pullRequest.projectCards), trots att inget projekt är
    inblandat. run_review() dokumenterade det redan för etiketterna, men
    lagningen av den saknade Closes-raden (PR #263) skrevs som ett
    `gh pr edit --body` ändå - och kraschade hela körningen för issue #291:
    kroppen uppdaterades aldrig, omfangsruta.py fällde CI på PR #297 för en
    saknad Closes-rad, och issuen landade på 'needs-human'. Samma
    generaliseringsmiss som retron redan noterat: fixen fanns på ett ställe,
    inte på alla som delar felet.

    REST-endpointen rör inga projektkort och svarar rent. Returnerar argv i
    stället för att köra - så att formen kan testas utan att något nätanrop
    sker (test_process_next_issue.py testar bara rena funktioner)."""
    return ["gh", "api", "--method", "PATCH", f"repos/{GH_REPO}/pulls/{pr_number}",
            "-f", f"body={body}"]


def sakerstall_closes_rad(pr_body, issue_num):
    """Lägger till `Closes #<issue_num>` överst om den saknas, annars None.

    Skyddar bara PR:er öppnade via bygg_pr_kropp() ovan - en agent som öppnar
    PR:en själv (se `existing`-grenen i _process_in_worktree) kan skriva
    vilken kropp den vill, och gjorde det för PR #262 (issue #254): en egen
    "## Sammanfattning"-mall utan Closes-raden. Utfallet var att
    omfangsruta.py fällde CI och issue #254 landade hos Tony för att lägga
    till en rad vars värde redan står i branchnamnet - exakt det
    pr_kroppen.py:s docstring varnar för att låta ett skript missa.
    """
    if re.search(rf"Closes #{issue_num}\b", pr_body or "", re.IGNORECASE):
        return None
    return f"Closes #{issue_num}\n\n" + (pr_body or "")


INGA_FRAGOR = {"inga", "inga.", "inget", "inget.", "nej", "nej.", "-", "n/a"}


def oppna_fragor(pr_body):
    """Texten under '## Frågor och antaganden', om den inte är ett tomt svar.

    Fältet finns för att en implementerare som inte hittar svaret ska fråga i
    stället för att gissa i koden - men i M2 läste ingen det. PR #108 skrev
    "uteslut det från PR:en eller ta ställning separat" om en fil utanför
    omfångsrutan och mergades tretton sekunder senare, eftersom
    `risk_class: none` gick raka vägen till automatisk merge. AGENTS.md §
    Omfångsrutan säger "stanna och fråga i PR:en", och en bana som mergar innan
    någon kan svara gör den regeln omöjlig att följa.

    Returnerar frågetexten (sanningsvärde True) eller "" när den är tom. Saknas
    rubriken helt blockerar den inget - bygg_pr_kropp() skriver alltid ut den, så
    det fallet är en handskriven PR, och de mergar Tony ändå.
    """
    m = re.search(r"^##\s*Frågor och antaganden\s*$(.*?)(?=^##\s|\Z)",
                  pr_body or "", re.MULTILINE | re.DOTALL)
    if not m:
        return ""
    text = m.group(1).strip()
    # Kursiv markering från bygg_pr_kropp() betyder att modellen inte skrev
    # avsnittet alls - det är inte samma sak som "Inga.", och ska stanna PR:en.
    if not text:
        return ""
    return "" if text.strip("*_ ").lower() in INGA_FRAGOR else text


def ska_eskalera_till_arkitekt(fragor, labels):
    """Avgör om PR-kroppens '## Frågor och antaganden' ska nå Opus, eller om
    granskaren redan triagerat bort den.

    En dämpare, inte en klassificerare (issue 259, beslut 1): oppna_fragor()
    är kvar som den enda triggern, oförändrad - den här funktionen lägger bara
    till ett andra villkor. Opus anropas när frågetexten finns OCH etiketten
    ARKITEKTFRAGA_BESVARAD saknas. Saknas frågetexten, saknas etiketten, är
    etiketten fel stavad (`fraga:arkitekt`, `besvarad` och liknande räknas
    inte), eller har PR:en aldrig granskats: eskalera. Grinden kan alltså bara
    bli mildare av något som aktivt hänt - att granskaren satte etiketten -
    aldrig av att något uteblivit. Samma fail-closed-resonemang som
    `review:approved` i run_review()s docstring.

    Ren funktion med flit, och den enda som testas för det här beslutet: hela
    avgörandet ska gå att läsa och testa på ett ställe, i stället för en
    inline-if med två villkor på anropsstället i los_fraga_och_merga().
    """
    return bool(fragor) and ARKITEKTFRAGA_BESVARAD not in labels


def arkitektsvar_pa_oppen_fraga(issue_body, pr_number, pr_body, worktree_path, rubrik,
                                underlag_fran_ci=""):
    """Eskalerar PR-kroppens obesvarade '## Frågor och antaganden' till Opus och
    postar svaret - eller returnerar None om det inte finns något att eskalera.

    Utbruten ur los_fraga_och_merga() för att ha EN implementation av
    eskaleringen, inte två. Anropas från två håll, och de två hållen är hela
    poängen med funktionen:

      1. MERGE-steget, efter ett godkännande (los_fraga_och_merga) - den
         ursprungliga banan.
      2. GRANSKNINGS-steget, när åtgärdsloopen INTE fick något godkänt
         (run_review_flow) - banan som saknades.

    Att den saknades på (2) är felet den här funktionen finns för att laga.
    Åtgärdsloopen kan bara ändra kod, men bygg_granskningsprompt() beordrar
    uttryckligen granskaren att lämna fynd som ingen kodändring får lösa:
    "Beställ ALDRIG en ändring i en fil som ligger utanför rutan - be i så
    fall om att den bryts ut till en egen issue." Ett sådant fynd kräver ett
    arkitektbeslut, och fram till nu fanns ingen väg från det fyndet till
    arkitekten: granskaren avslog, loopen brände fyra varv på något ingen
    kodändring kunde lösa, och eskalera() lämnade issuen på needs-human med
    kön blockerad.

    Sett i praktiken på issue 292 (PR #299), 2026-09-13: granskaren skrev tre
    varv i rad att `tests/Feature/Missbruk/RegistreringsIpTest.php` låg utanför
    rutan och att det "kräver ett arkitektsvar - inte en kodändring från mig".
    Rutan var en rad för kort: filen assertar den redirect issuens Beslut 2
    byter. Undantagsvägen (`Beviljat undantag från omfångsrutan:`) fanns redan
    och hade löst det på ett varv - men bara Tony kunde nå den, för hand.

    Ett tredje håll sedan PR #522: MERGESPÄRREN, när omfångsgrinden är det
    enda som föll (hantera_mergesparr). Då skickas grindens felrader med som
    `underlag_fran_ci`, och dämparen `fraga:besvarad` gäller inte - en röd
    omfångsgrind är i sig beviset på att frågan krävde ett arkitektbeslut,
    oavsett vad granskaren bedömde.

    Returnerar (svar, kraver_kodandring) när Opus svarade, annars None.
    """
    fragor = oppna_fragor(pr_body)
    if underlag_fran_ci:
        fragor = (
            f"{fragor or '(PR-kroppen har inget frågeavsnitt - implementeraren motiverade inte filerna.)'}"
            f"\n\n=== OMFÅNGSGRINDEN I CI FÄLLDE PR:EN PÅ DET HÄR ===\n{underlag_fran_ci}\n\n"
            "Granskningen har godkänt koden; det enda som står i vägen för mergen är rutan. "
            "Avgör om filerna ska beviljas som undantag, eller om ändringarna i dem ska backas."
        )
    else:
        pr = json.loads(run_cmd(["gh", "pr", "view", pr_number, "--json", "labels"],
                                cwd=REPO_ROOT).stdout)
        labels = [label["name"] for label in pr["labels"]]
        if not ska_eskalera_till_arkitekt(fragor, labels):
            return None

    try:
        granskningsspar.posta_spar(pr_number, "eskalerad", "Kön",
                                   "Eskalerad till arkitekten: obesvarad fråga eller omfångsgrind "
                                   "som ingen kodändring löser.", repo=GH_REPO)
    except Exception as e:  # spåret får aldrig stoppa flödet
        print(f"?? Kunde inte posta eskaleringsspåret på PR #{pr_number}: {e}")

    opus_svar, kraver_kodandring = run_opus_answer(issue_body, fragor, pr_number, worktree_path)
    run_cmd(["gh", "pr", "comment", pr_number, "--body", arkitektkommentar(rubrik, opus_svar)],
            cwd=REPO_ROOT)

    # Beviljar svaret ett undantag måste CI läsa om kommentarerna, annars står
    # omfångsgrinden kvar röd på en fil arkitekten just släppt igenom.
    kora_om_ci_efter_undantag(pr_number, opus_svar)

    return opus_svar, kraver_kodandring


def ar_granskningskommentar(body):
    """Granskningskommentar: spårets markör, eller den äldre rubriken med
    `Granskningsanalys` på första raden."""
    body = body or "\n"
    return granskningsspar.ar_sparkommentar(body) or "Granskningsanalys" in body.splitlines()[0]


def eskalera(issue_num, pr_number, worktree_path, branch_name, skal, exit_code=1):
    """Lämna över till Tony: etikett, pushover, städa worktreen, avsluta.

    Samlad på ett ställe därför att varje utgång ur granskningen måste göra
    exakt de fyra sakerna. PR #104 mergades i M2 utan `review:approved` för att
    en av vägarna ut inte gjorde dem.
    """
    run_cmd(["gh", "issue", "edit", issue_num, "--remove-label", "in-progress", "--add-label", "needs-human"],
             cwd=REPO_ROOT)
    try:
        granskningsspar.posta_spar(pr_number, "eskalerad", "Kön",
                                   f"Eskalerad till Tony: {skal}", repo=GH_REPO)
    except Exception as e:  # spåret får aldrig hindra själva överlämningen
        print(f"?? Kunde inte posta eskaleringsspåret på PR #{pr_number}: {e}")
    send_pushover(f"🚨 Issue #{issue_num}: {skal} PR #{pr_number} kräver dig.")
    cleanup_worktree(worktree_path, branch_name)
    sys.exit(exit_code)


def setup_worktree(branch_name):
    os.makedirs(WORKTREE_BASE, exist_ok=True)
    worktree_path = os.path.join(WORKTREE_BASE, branch_name.replace("/", "-"))
    git_natverk(["git", "fetch", "origin", "main"], cwd=REPO_ROOT)
    ta_bort_worktree(worktree_path)
    run_cmd(["git", "branch", "-D", branch_name], check=False, cwd=REPO_ROOT)
    run_cmd(["git", "worktree", "add", worktree_path, "-b", branch_name, "origin/main"], cwd=REPO_ROOT)
    return worktree_path


def setup_worktree_for_existing_branch(branch_name):
    """Som setup_worktree, men checkar ut en redan pushad branch (en öppen PR:s
    HEAD) i stället för att grena en ny från origin/main. Används av --resume-pr."""
    os.makedirs(WORKTREE_BASE, exist_ok=True)
    worktree_path = os.path.join(WORKTREE_BASE, branch_name.replace("/", "-"))
    git_natverk(["git", "fetch", "origin", branch_name], cwd=REPO_ROOT)
    ta_bort_worktree(worktree_path)
    run_cmd(["git", "branch", "-D", branch_name], check=False, cwd=REPO_ROOT)
    run_cmd(["git", "worktree", "add", worktree_path, "-b", branch_name, f"origin/{branch_name}"], cwd=REPO_ROOT)
    return worktree_path


def ta_bort_worktree(worktree_path):
    """Ta bort worktreen, även när git inte längre känner igen den.

    Issue 536: earlyoom dödade agenten, städningen lämnade `.env`, `vendor/`
    och `node_modules/` kvar utan git-koppling. `worktree remove` rör inte en
    oregistrerad katalog, så varje följande `worktree add` föll på att sökvägen
    fanns och kön stod på `needs-human` utan att något behövde en människa.
    """
    run_cmd(["git", "worktree", "remove", "--force", worktree_path], check=False, cwd=REPO_ROOT)
    if os.path.isdir(worktree_path):
        shutil.rmtree(worktree_path, ignore_errors=True)
    run_cmd(["git", "worktree", "prune"], check=False, cwd=REPO_ROOT)


def cleanup_worktree(worktree_path, branch_name):
    ta_bort_worktree(worktree_path)
    run_cmd(["git", "branch", "-D", branch_name], check=False, cwd=REPO_ROOT)


def godkannandet_galler_koden(pr_number):
    """Sitter `review:approved` på den kod som faktiskt ligger på grenen?

    Etiketten bär ingen commit. Läsningen i pr_far_mergas() är färsk i TID - den
    sker i samma andetag som mergen - men inte mot KOD, och det är två olika
    saker. Issue 221 (PR #229, M6) visar skillnaden i tidslinjen: `labeled
    review:approved` 18:37:09, `committed` 19:12:49, `head_ref_force_pushed`
    19:12:53. Grenens samtliga commits byttes ut 35 minuter efter godkännandet
    och etiketten satt kvar. En ny granskning två minuter senare fann att
    session 2 var oimplementerad och att PR-kroppen beskrev ändringar som inte
    fanns i diffen. Hade kön nått mergen i det fönstret hade den mergat ett
    godkännande vars kod ingen granskare sett.

    Villkoret är deterministiskt: kom en `committed` eller `head_ref_force_pushed`
    efter den senaste `labeled review:approved`, gäller godkännandet inte HEAD.

    Tidslinjen läses sida för sida (`--paginate` med `--jq '.[]'`, en händelse
    per rad). Förr lästes den i ett stycke och, när det inte gick att tolka,
    bara första sidan om 100 händelser - i en lång tråd alltså just inte de
    senaste commitarna. Den här kontrollen används bara när körningen inte själv
    vet vilken commit som granskades (se GRANSKAD_SHA och pr_far_mergas()).

    Felar öppet med en varning, inte stängt: kan tidslinjen inte läsas blir
    utfallet det kön hade innan kontrollen fanns. En trasig API-läsning ska inte
    låsa kön, men den ska heller inte tiga - se docs/Process/Lärdomar.md om
    grindar som inte kan skilja "inget att göra" från "jag tittade åt fel håll".
    """
    res = run_cmd(["gh", "api", "--paginate", "--jq", ".[]",
                   f"repos/{GH_REPO}/issues/{pr_number}/timeline?per_page=100"],
                  check=False, cwd=REPO_ROOT)
    if res.returncode != 0:
        print(f"?? Kunde inte läsa tidslinjen för PR #{pr_number}: {res.stderr.strip()} "
              "- kan inte avgöra om godkännandet gäller HEAD. Fortsätter.")
        return True
    try:
        handelser = [json.loads(rad) for rad in res.stdout.splitlines() if rad.strip()]
    except json.JSONDecodeError:
        print(f"?? Tidslinjen för PR #{pr_number} gick inte att tolka - fortsätter.")
        return True

    utfall = godkannande_foraldrat(handelser)
    if utfall is None:
        print(f"?? Hittade ingen `labeled review:approved` i tidslinjen för PR "
              f"#{pr_number}, trots att etiketten sitter - fortsätter.")
        return True
    if utfall:
        godkant, handelse, nar = utfall
        print(f"!! PR #{pr_number}: `review:approved` sattes {godkant}, men grenen "
              f"fick `{handelse}` {nar}. Godkännandet gäller inte den kod som "
              "ligger på HEAD - mergar inte. Kör granskningen igen på den nya "
              "commiten (issue 221 / PR #229, se docs/Process/Lärdomar.md).")
        return False
    return True


def godkannande_foraldrat(handelser):
    """Ren halva av godkannandet_galler_koden(): None om tidslinjen saknar ett
    godkännande, () om det står sig, annars (godkänt, händelse, när) för den
    första commit eller force-push som kom efter det senaste godkännandet."""
    godkant = ""
    for h in handelser:
        if h.get("event") == "labeled" and (h.get("label") or {}).get("name") == "review:approved":
            godkant = max(godkant, h.get("created_at") or "")
    if not godkant:
        return None
    for h in handelser:
        if h.get("event") not in ("committed", "head_ref_force_pushed"):
            continue
        nar = h.get("created_at") or ((h.get("committer") or {}).get("date") or "")
        if nar and nar > godkant:
            return (godkant, h["event"], nar)
    return ()


def pr_far_mergas(pr_number, head_sha=""):
    """Den enda spärren före merge: `review:approved` sitter på PR:en, och CI är
    grönt. Båda merge-ställena går genom den här funktionen, så det finns ett
    ställe att hålla korrekt - inte tre som glider isär (se PR #163 och issue
    #172, där samma kontroll fanns på tre ställen och bara ett blev lagat).

    Etikettkravet låg fram till 2026-09-07 i .github/workflows/granskning.yml.
    Den grinden var ett eget jobb som körde i sex sekunder och debiterades som
    en hel minut, 181 gånger på en vecka: 793 minuter i månaden för en
    API-fråga som kön ändå kan ställa gratis. Den var dessutom svagare än det
    här: en check speglar etikettläget vid *körningen*, och en etikett som togs
    bort efteråt syntes inte - därav omläsningsknepet som stod här förut.
    Läsningen sker nu i samma andetag som mergen, mot API:et, och kan inte vara
    inaktuell. Att grinden var en check spelade heller ingen roll för
    verkställigheten: repot har ingen branch protection (privat repo på
    gratisplanen, Pipeline.md § Branch protection), så det enda som någonsin
    stoppat en merge är den här kön.

    Kön mergar bara sina egna implementations-PR:er. Kravet är därför
    ovillkorligt här, till skillnad från i workflowen, som fick undanta
    retro-, process- och skuldgrenar eftersom den körde på varje PR - även
    dem Tony mergar för hand.

    `gh pr merge` mergar direkt om den inte hindras, oavsett om Actions ens
    hunnit starta (PR #112, ren race: mergad 14:25:32, testjobbet klart
    14:27:01). "no checks reported" strax efter en push betyder att Actions
    inte registrerat körningen än, inte att inga checkar finns - då väntar vi
    och försöker igen i stället för att läsa det som grönt. Samma race bytte
    form i PR #1413: `gh pr checks --watch` läste den förra commitens avbrutna
    checkar som rött. CI läses därför numera ur check-runs för just head_sha
    (vanta_in_ci()), aldrig ur PR:en.
    """
    pr = json.loads(run_cmd(["gh", "pr", "view", pr_number, "--json", "labels"],
                            cwd=REPO_ROOT).stdout)
    if not any(label["name"] == "review:approved" for label in pr["labels"]):
        print("!! PR:en saknar `review:approved` vid mergetillfället - mergar inte. "
              "Varje implementations-PR ska läsas av en granskningsmodell innan den "
              "mergas (ADR-0026).")
        return False

    # Vet körningen själv vilken commit den godkände räcker en jämförelse, och
    # den är exakt. Tidslinjen är reserven för godkännanden från en tidigare
    # körning (en PR som återupptas via en etikett).
    granskad = GRANSKAD_SHA.get(str(pr_number))
    if granskad and head_sha:
        if granskad != head_sha:
            print(f"!! PR #{pr_number}: godkännandet gavs på {granskad[:8]}, men HEAD är "
                  f"{head_sha[:8]}. Godkännandet gäller inte den kod som ligger på grenen - "
                  "mergar inte.")
            return False
    elif not godkannandet_galler_koden(pr_number):
        return False

    if not head_sha:
        head_sha = run_cmd(["gh", "pr", "view", pr_number, "--json", "headRefOid", "-q", ".headRefOid"],
                           check=False, cwd=REPO_ROOT).stdout.strip()
    if not head_sha:
        print(f"!! Kunde inte läsa HEAD för PR #{pr_number} - mergar inte.")
        return False

    lage = vanta_in_ci(head_sha)
    if lage == "gron":
        return True
    if lage == "rod":
        print(f"!! CI är rött på {head_sha[:8]} - mergar inte.")
    else:
        print(f"!! CI på {head_sha[:8]} blev inte klar (läge: {lage}) - mergar inte.")
    return False


def senaste_per_namn(checkar):
    """Den senaste check-runnen per checknamn (högst id = skapad sist).

    `filter=latest` räcker inte: det väljer senaste försöket per check suite,
    och varje `edited`-händelse på PR:en startar en ny workflow-körning - en
    egen suite - som avbryter den förra via concurrency-regeln. De avbrutna
    ligger kvar på samma commit (sett på PR #1413 efter tre kroppsredigeringar:
    två cancelled och en success för `test` på samma SHA).
    """
    senaste = {}
    for c in checkar:
        namn = c.get("name")
        if namn not in senaste or (c.get("id") or 0) > (senaste[namn].get("id") or 0):
            senaste[namn] = c
    return list(senaste.values())


def ci_lage(sha):
    """Läget för CI på exakt `sha`, läst ur check-runs för just den commiten.
    Ren läsning, ingen väntan.

    Returnerar "gron", "rod", "pagar" (någon check-run är inte klar), "saknas"
    (inga check-runs registrerade än) eller "olasbar".

    Bara den senaste körningen per checknamn räknas (senaste_per_namn()): en
    cancelled eller röd körning som ersatts av en nyare räknas inte. Checkar från en äldre
    commit räknas aldrig, eftersom frågan ställs mot `sha` och inte mot PR:en.
    Det är skillnaden mot `gh pr checks`, som läste den gamla commitens
    avbrutna checkar som rött innan Actions registrerat den nya (PR #1413).
    """
    res = run_cmd(["gh", "api", f"repos/{GH_REPO}/commits/{sha}/check-runs?filter=latest&per_page=100"],
                  check=False, cwd=REPO_ROOT)
    if res.returncode != 0:
        return "olasbar"
    try:
        checkar = senaste_per_namn(json.loads(res.stdout).get("check_runs") or [])
    except (ValueError, AttributeError):
        return "olasbar"
    if not checkar:
        return "saknas"
    if any(c.get("status") != "completed" for c in checkar):
        return "pagar"
    if all(c.get("conclusion") in ("success", "skipped", "neutral") for c in checkar):
        return "gron"
    return "rod"


def vanta_in_ci(sha):
    """Väntar tills CI på `sha` är klar och returnerar ci_lage():s slutliga svar.

    Ersätter `gh pr checks --watch`, som tittar på PR:en i stället för på en
    commit. Strax efter en push har den nya commiten inga check-runs än, och då
    svarade `--watch` med den förra commitens checkar - avbrutna av
    concurrency-regeln, alltså rött - och kön eskalerade en PR vars CI blev
    grön nio minuter senare (PR #1413). Samma race som PR #112, i ny form.

    "saknas" och "olasbar" väntas in i högst CI_REGISTRERING_TIMEOUT, "pagar" i
    högst CI_VANT_TIMEOUT räknat från början. Bara "gron" och "rod" är svar;
    allt annat efter taket betyder att CI aldrig blev klar.
    """
    start = time.monotonic()
    while True:
        lage = ci_lage(sha)
        if lage in ("gron", "rod"):
            return lage
        gatt = time.monotonic() - start
        tak = CI_VANT_TIMEOUT if lage == "pagar" else CI_REGISTRERING_TIMEOUT
        if gatt >= tak:
            return lage
        time.sleep(CI_POLL_INTERVALL)


def oppen_pr_for_gren(branch_name, cwd=None):
    """Numret på en öppen PR med `branch_name` som head, annars None."""
    res = run_cmd(["gh", "pr", "list", "--head", branch_name, "--state", "open", "--json", "number"],
                  check=False, cwd=cwd or REPO_ROOT)
    prs = json.loads(res.stdout) if res.returncode == 0 and res.stdout.strip() else []
    return str(prs[0]["number"]) if prs else None


def issue_ar_oppen(issue_num):
    """Är issuet fortfarande öppet? Går det inte att läsa svarar vi ja - då
    gör kön som förut, i stället för att kasta ett färdigt bygge.

    Issue #1865: Tony mergade den befintliga PR:en (#1897) medan kön byggde om
    issuet från början, och kön öppnade ändå en dubblett (#1901) åtta minuter
    efter att issuet stängts.
    """
    res = run_cmd(["gh", "issue", "view", str(issue_num), "--json", "state", "-q", ".state"],
                  check=False, cwd=REPO_ROOT)
    if res.returncode != 0:
        print(f"!! Kunde inte läsa status för issue #{issue_num} - antar öppet.")
        return True
    return res.stdout.strip() != "CLOSED"


def ta_bort_in_progress_efter_merge(pr_number):
    """Stänger mergen issuet via `Closes #N` sitter `in-progress` kvar på ett
    stängt issue för alltid. Ta bort den; misslyckas det är det bara kosmetik."""
    body = run_cmd(["gh", "pr", "view", str(pr_number), "--json", "body", "-q", ".body"],
                   check=False, cwd=REPO_ROOT).stdout or ""
    m = re.search(r"Closes #(\d+)", body, re.IGNORECASE)
    if m:
        run_cmd(["gh", "issue", "edit", m.group(1), "--remove-label", "in-progress"],
                check=False, cwd=REPO_ROOT)


def merga_om_tillatet(pr_number):
    """pr_far_mergas() och mergen i ett, bundna till samma commit.

    HEAD läses FÖRE spärren och mergen görs med `--match-head-commit`: kommer en
    push mellan CI-läsningen och mergen vägrar GitHub, i stället för att merga
    kod som varken granskats eller testats. Utan bindningen fanns ett fönster
    på upp till en halvtimme (`gh pr checks --watch`) där det kunde hända.

    Returnerar True om PR:en mergades.
    """
    head_sha = run_cmd(["gh", "pr", "view", pr_number, "--json", "headRefOid", "-q", ".headRefOid"],
                       check=False, cwd=REPO_ROOT).stdout.strip()
    if not head_sha:
        print(f"!! Kunde inte läsa HEAD för PR #{pr_number} - mergar inte.")
        return False
    if not pr_far_mergas(pr_number, head_sha):
        return False
    res = run_cmd(["gh", "pr", "merge", pr_number, "--squash", "--match-head-commit", head_sha],
                  check=False, cwd=REPO_ROOT)
    if res.returncode != 0:
        print(f"!! `gh pr merge` vägrade: {(res.stderr or res.stdout or '').strip()}")
        return False
    ta_bort_in_progress_efter_merge(pr_number)
    return True


def misslyckade_ci_steg(sha):
    """Vilka CI-steg föll på `sha`, och vad de fallerade stegen skrev som fel?

    Returnerar (steg, anteckningar): steg är en lista av (check, stegnamn) -
    stegnamn None när checken föll utan att ett enskilt steg gjorde det -
    och anteckningar felraderna (`::error`) ur de fallerade checkarna.
    Omfångsgrindens rader namnger filerna utanför rutan, och det är just dem
    arkitekten behöver se.

    Felar mot "vet inte": går något inte att läsa blir svaret tomma listor,
    och klassa_ci_fel() gör det till "okand" - alltså samma väg till Tony som
    innan den här klassningen fanns.
    """
    try:
        res = run_cmd(["gh", "api", f"repos/{GH_REPO}/commits/{sha}/check-runs?per_page=100"],
                      cwd=REPO_ROOT)
        checkar = senaste_per_namn(json.loads(res.stdout).get("check_runs") or [])
        steg, anteckningar = [], []
        for c in checkar:
            if c.get("conclusion") in ("success", "skipped", "neutral"):
                continue
            jobb = run_cmd(["gh", "api", f"repos/{GH_REPO}/actions/jobs/{c['id']}"],
                           check=False, cwd=REPO_ROOT)
            fallna = []
            if jobb.returncode == 0:
                fallna = [st.get("name") for st in (json.loads(jobb.stdout).get("steps") or [])
                          if st.get("conclusion") == "failure"]
            steg.extend((c.get("name"), namn) for namn in (fallna or [None]))
            ann = run_cmd(["gh", "api", f"repos/{GH_REPO}/check-runs/{c['id']}/annotations"],
                          check=False, cwd=REPO_ROOT)
            if ann.returncode == 0:
                anteckningar.extend(a.get("message") or "" for a in json.loads(ann.stdout)
                                    if a.get("annotation_level") == "failure")
        return steg, anteckningar
    except Exception as e:
        print(f"?? Kunde inte läsa vilka CI-steg som föll: {e}")
        return [], []


def klassa_ci_fel(steg):
    """Vad för sorts rött är det? Ren funktion.

    "omfang"  - bara omfångsgrinden föll. Det är ett arkitekturbeslut, inte ett
                kodfel: arkitekten kan bevilja undantaget (PR #522, där
                granskaren bekräftade undantagsbegäran och frågan aldrig nådde
                arkitekten).
    "tester"  - bara teststeget föll. Sviten var grön lokalt före pushen, så
                det röda beror på något i CI:s miljö eller klocka.
    "annat"   - allt annat, och alla blandningar.
    "okand"   - inga fallerade steg gick att läsa.
    """
    if not steg:
        return "okand"
    namn = {stegnamn for _, stegnamn in steg}
    if namn == {CI_STEG_OMFANG}:
        return "omfang"
    if namn == {CI_STEG_TESTER}:
        return "tester"
    return "annat"


CI_FYND_GRANS = 6000


def plan_for_rott_ci(steg):
    """Vilken väg rött CI tar, som ordnad tupel. Ren funktion över samma `steg`
    som klassa_ci_fel() får.

    "arkitekt" - omfångsgrinden föll: ett beslut för arkitekten, inte ett kodfel.
    "kor_om"   - teststeget föll: sviten var grön lokalt, så kör om en gång.
    "atgarda"  - implementeraren får CI:s fel och rättar.

    Varje steg körs bara om CI fortfarande är rött efter det förra (se
    atgarda_rott_ci()). Tom tupel: inga lästa steg, och inget att åtgärda.
    """
    if not steg:
        return ()
    namn = {stegnamn for _, stegnamn in steg}
    if namn == {CI_STEG_OMFANG}:
        return ("arkitekt",)
    if namn == {CI_STEG_TESTER}:
        return ("kor_om", "atgarda")
    if CI_STEG_OMFANG in namn:
        return ("arkitekt", "atgarda")
    return ("atgarda",)


def formatera_ci_fynd(steg, anteckningar, loggar):
    """Fyndtexten implementeraren får när CI är rött. Ren funktion.

    `steg` och `anteckningar` kommer från misslyckade_ci_steg(), `loggar` är en
    lista (jobbnamn, loggtext). Loggutdragen kortas med kapa_felutskrift() så att
    hela texten håller sig kring CI_FYND_GRANS tecken. Texten är aldrig tom: går
    inget att läsa säger den det.
    """
    delar = [
        "Fynden kommer från CI, inte från en kodgranskning. CI kör `artisan test --parallel` "
        "(ADR-0107) medan den lokala sviten körs seriellt: ett prov som är grönt lokalt och "
        "rött i CI delar troligen tillstånd mellan processer (databas, filer, klocka, "
        "statiska variabler).",
    ]
    if steg:
        delar.append("Fallerade steg:\n" + "\n".join(
            f"- {check}: {stegnamn or '(checken föll utan ett enskilt steg)'}" for check, stegnamn in steg))
    rader = [a.strip() for a in anteckningar if a and a.strip()]
    if rader:
        delar.append("Felrader (::error):\n" + "\n".join(f"- {kapa_felutskrift(r, 300)}" for r in rader[:30]))
    loggar = [(namn, text) for namn, text in loggar if text and text.strip()]
    if not steg and not rader and not loggar:
        delar.append("Det gick inte att läsa något ur CI: varken fallerade steg, felrader eller "
                     "loggar. Kör sviten själv och leta efter vad som skiljer miljöerna åt.")
    kvar = CI_FYND_GRANS - sum(len(d) for d in delar)
    if loggar:
        per_logg = max(400, kvar // len(loggar))
        for namn, text in loggar:
            delar.append(f"Logg ur jobbet {namn}:\n```\n{kapa_felutskrift(text.strip(), per_logg)}\n```")
    return "\n\n".join(delar)


def fallerade_jobb(sha):
    """(id, namn) för varje check-run på `sha` som inte är grön. Felar mot tom lista."""
    try:
        res = run_cmd(["gh", "api", f"repos/{GH_REPO}/commits/{sha}/check-runs?per_page=100"],
                      cwd=REPO_ROOT)
        return [(c["id"], c.get("name"))
                for c in senaste_per_namn(json.loads(res.stdout).get("check_runs") or [])
                if c.get("conclusion") not in ("success", "skipped", "neutral")]
    except Exception as e:
        print(f"?? Kunde inte läsa vilka CI-jobb som föll: {e}")
        return []


def ci_fynd(sha):
    """Fyndtexten för ett omtag efter rött CI på `sha`: stegen, felraderna och ett
    loggutdrag per fallerat jobb. Formen ligger i formatera_ci_fynd()."""
    steg, anteckningar = misslyckade_ci_steg(sha)
    loggar = []
    for jobb_id, namn in fallerade_jobb(sha):
        log = run_cmd(["gh", "api", f"repos/{GH_REPO}/actions/jobs/{jobb_id}/logs"],
                      check=False, cwd=REPO_ROOT)
        if log.returncode == 0:
            loggar.append((namn, log.stdout))
    return formatera_ci_fynd(steg, anteckningar, loggar)


def pr_head(pr_number):
    return run_cmd(["gh", "pr", "view", pr_number, "--json", "headRefOid", "-q", ".headRefOid"],
                   check=False, cwd=REPO_ROOT).stdout.strip()


def rod_efter_omtag_orsak(pr_number):
    """Eskaleringens orsak när CI fortfarande inte är grönt efter omtaget."""
    head_sha = pr_head(pr_number)
    steg, _ = misslyckade_ci_steg(head_sha) if head_sha else ([], [])
    lista = ", ".join(sorted({f"{check}/{stegnamn or '-'}" for check, stegnamn in steg}))
    if lista:
        return f"CI fortfarande rött efter omtaget: {lista}"
    return "CI blev inte grönt efter omtaget (inga fallerade steg gick att läsa)"


def atgarda_rott_ci(issue_num, issue_body, pr_number, pr_body, branch_name, worktree_path):
    """Åtgärdar rött CI på PR:ens huvud efter planen i plan_for_rott_ci().
    Returnerar True om CI på huvudet är grönt efteråt.

    Utbruten ur hantera_mergesparr() så att granskningsbanan kan köra samma väg
    FÖRE granskningen (PR #1874: Sonnet godkände medan CI körde, och CI blev rött i
    två steg som ingen väg skickade tillbaka till implementeraren). Kontrollen av
    godkännandeetiketten hör till hantera_mergesparr() och följer inte med hit -
    före granskningen är PR:en inte godkänd än.

    Varje steg i planen körs bara om CI fortfarande är rött efter det förra. Är
    planen tom gäller den gamla vägen: vänta in CI och svara grön/inte grön.
    """
    head_sha = pr_head(pr_number)
    if not head_sha:
        return False
    steg, anteckningar = misslyckade_ci_steg(head_sha)
    plan = plan_for_rott_ci(steg)
    print(f"--> Rött CI: plan {plan or '(tom)'} för {steg}.")

    if not plan:
        # Inga lästa steg. Är CI inte rött är det något annat än ett fel som
        # spärrat (PR #1413: CI hann inte starta) - vänta in det.
        if ci_lage(head_sha) == "rod":
            return False
        print(f"--> CI på {head_sha[:8]} är inte rött - väntar in det.")
        return vanta_in_ci(head_sha) == "gron"

    lage = "rod"
    for i, atgard in enumerate(plan):
        if i and lage != "rod":
            break
        if atgard == "arkitekt":
            send_pushover(f"🏛️ Issue #{issue_num}: omfångsgrinden fällde PR #{pr_number} - frågar arkitekten.")
            svar, kraver_kodandring = arkitektsvar_pa_oppen_fraga(
                issue_body, pr_number, pr_body, worktree_path,
                "Opus 5 - arkitektsvar på omfångsgrinden",
                underlag_fran_ci="\n".join(anteckningar[:30]) or "(grinden lämnade inga felrader)",
            )
            # arkitektsvar_pa_oppen_fraga() har redan kört om CI om svaret beviljade.
            if beviljar_undantag(svar):
                pass
            elif kraver_kodandring:
                resolved, _ = run_findings_fix_loop(issue_body, pr_number, branch_name, worktree_path, svar)
                if not resolved:
                    return False
            else:
                return False
        elif atgard == "kor_om":
            run_cmd(["gh", "pr", "comment", pr_number, "--body",
                     "### CI körs om en gång\nTeststeget i CI föll, men sviten var grön lokalt "
                     "före pushen. Det pekar på något i CI:s miljö eller klocka snarare än i koden "
                     "(se PR #522). De fallerade jobben körs om en gång; faller de igen får "
                     "implementeraren CI:s fel."], cwd=REPO_ROOT)
            send_pushover(f"🔁 Issue #{issue_num}: teststeget föll i CI på PR #{pr_number} men var grönt lokalt - kör om en gång.")
            kor_om_ci(pr_number)
        else:
            # En röd bas förklarar bara ett rött teststeg.
            if CI_STEG_TESTER in {stegnamn for _, stegnamn in steg}:
                rod, bas_sha, bas_utskrift = sviten_ar_rod_pa_basen(worktree_path)
                if rod:
                    stanna_pa_rod_bas(issue_num, worktree_path, branch_name, bas_sha, bas_utskrift)
            send_pushover(f"🔁 Issue #{issue_num}: CI rött på PR #{pr_number}, startar omtag hos implementeraren.")
            resolved, _ = run_findings_fix_loop(issue_body, pr_number, branch_name, worktree_path,
                                                ci_fynd(head_sha), verifiering="ci")
            if not resolved:
                return False
        head_sha = pr_head(pr_number) or head_sha
        lage = vanta_in_ci(head_sha)
    return lage == "gron"


def mergesparr_orsak(pr_number):
    """Eskaleringens orsakstext, läst ur CI-läget på PR:ens HEAD.

    "CI blev rött" stod förut ovillkorligt, också när CI var grönt eller inte
    ens startat (PR #1413) - och skickade Tony att leta efter ett fel som inte
    fanns. Texten säger nu bara rött när check-runs på HEAD faktiskt är röda.
    """
    head_sha = run_cmd(["gh", "pr", "view", pr_number, "--json", "headRefOid", "-q", ".headRefOid"],
                       check=False, cwd=REPO_ROOT).stdout.strip()
    lage = ci_lage(head_sha) if head_sha else "olasbar"
    if lage == "rod":
        steg, _ = misslyckade_ci_steg(head_sha)
        lista = ", ".join(sorted({f"{check}/{stegnamn or '-'}" for check, stegnamn in steg}))
        return f"CI blev rött ({lista})" if lista else "CI blev rött"
    return (f"mergespärren slog till fast CI inte är rött (CI-läge på HEAD: {lage}) - "
            "se cron-loggen")


def hantera_mergesparr(issue_num, issue_body, pr_number, pr_body, branch_name, worktree_path):
    """Försök lösa en slagen mergespärr innan den når Tony. Returnerar True om
    PR:en blev mergad.

    Förut gick varje spärr till `eskalera()`, och eftersom kön är strikt FIFO
    stod hela kön still tills Tony kom - också när orsaken var något kön själv
    kunde ha åtgärdat. PR #522 är fallet: koden var godkänd, sviten grön, och
    det enda röda var omfångsgrinden på fem filer implementeraren bett om
    undantag för. Frågan nådde aldrig arkitekten, eftersom granskaren satt
    `fraga:besvarad`.

    Själva åtgärden bor i atgarda_rott_ci(), som granskningsbanan också kör före
    granskningen. Här ligger bara det som hör till ett godkännande: en PR utan
    `review:approved` går till Tony som förut, och har åtgärden ändrat PR:ens huvud
    efter den granskade commiten granskas ändringen en gång till innan mergen.
    """
    if not har_label(pr_number, "review:approved"):
        return False
    head_fore = pr_head(pr_number)
    if not atgarda_rott_ci(issue_num, issue_body, pr_number, pr_body, branch_name, worktree_path):
        return False
    head_efter = pr_head(pr_number)
    if head_efter and head_efter != head_fore:
        print(f"--> Omtaget ändrade huvudet ({head_fore[:8]} -> {head_efter[:8]}) - uppföljningsgranskning före mergen.")
        wait_for_pr_head(pr_number, head_efter, worktree_path)
        diff = run_cmd(["gh", "pr", "diff", pr_number], cwd=worktree_path).stdout
        godkand, granskning, _ = run_review(
            "sonnet",
            bygg_granskningsprompt(issue_body, diff, uppfoljning=True, pr_number=pr_number),
            pr_number, worktree_path, min_text=MIN_GRANSKNINGSTEXT_UPPFOLJNING,
        )
        granskningsspar.posta_spar(pr_number, "godkänd" if godkand else "omtag", "Sonnet 5",
                                   f"Uppföljning efter CI-omtag\n{granskning}", repo=GH_REPO)
        if not godkand:
            eskalera(issue_num, pr_number, worktree_path, branch_name,
                     "Uppföljningsgranskningen efter CI-omtaget godkände inte ändringen.")
    return merga_om_tillatet(pr_number)


def wait_for_pr_head(pr_number, expected_sha, cwd, tries=5, delay=2):
    """Väntar in att GitHub redovisar den nyss pushade committen som PR:ens
    head innan diffen läses tillbaka - annars kan `gh pr diff` visa en diff
    som ligger ett steg bakom den commit som just pushades.

    Sett i praktiken på PR #132: åtgärdsloopens Sonnet-verifiering av varv 1
    (kommentaren postades 52 s efter push) beskrev exakt det kodmönster
    varvet just hade tagit bort - alltså en läsning mot en diff som ännu inte
    hunnit spegla den pushade committen. Loopens tre kvarvarande varv fick då
    ett fynd som redan var åtgärdat, kunde aldrig hitta något att ändra, och
    hela PR:en eskalerades i onödan.

    `gh pr view --json headRefOid` är billigt jämfört med `gh pr diff` och ett
    direkt sätt att bekräfta synk innan den dyrare läsningen. Bäst-möjligt:
    om synken aldrig sker inom `tries` försök läses diffen ändå - en evig
    väntan här vore fel sorts försiktighet - men resultatet talar om att den
    kan vara stale så anroparen kan logga en varning.

    Returnerar True om headRefOid matchade `expected_sha` inom `tries` försök,
    annars False.
    """
    for attempt in range(tries):
        result = run_cmd(
            ["gh", "pr", "view", pr_number, "--json", "headRefOid", "-q", ".headRefOid"],
            check=False, cwd=cwd,
        )
        if result.stdout.strip() == expected_sha:
            return True
        if attempt < tries - 1:
            time.sleep(delay)
    return False


class DodadAvSignal(BaseException):
    """Processen fick en signal (SIGTERM) och ska städa som vid ett undantag.

    Python avslutas direkt på SIGTERM utan except/finally, så earlyoom lämnade
    in-progress och en halvfärdig worktree efter sig (#1840, #1876). Hanteraren
    gör signalen till ett undantag; subprocess.run dödar då sitt barn.

    Ärver BaseException av samma skäl som KeyboardInterrupt: ett brett
    `except Exception` ska inte svälja signalen och låta körningen fortsätta.
    """

    def __init__(self, nummer, namn):
        self.nummer = nummer
        self.namn = namn
        super().__init__(f"dödad av {namn}")


def hantera_sigterm(signum, frame):
    raise DodadAvSignal(signum, signal.Signals(signum).name)


def acquire_lock():
    os.makedirs(os.path.dirname(LOCK_PATH), exist_ok=True)
    lock_fd = open(LOCK_PATH, "w")
    try:
        fcntl.flock(lock_fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        print("🔒 En annan körning pågår redan (lock upptagen). Avbryter.")
        sys.exit(0)
    lock_fd.write(str(os.getpid()))
    lock_fd.flush()
    return lock_fd

# =====================================================================
# HUVUDFLÖDE (PIPELINE)
# =====================================================================

def process_next_issue(issue_number=None):
    # -----------------------------------------------------------------
    # STEG 1: HÄMTA ISSUET - ANTINGEN DET ABSOLUT ÄLDSTA ÖPPNA (STRIKT FIFO)
    # ELLER, VID --issue, ETT UTTRYCKLIGEN VALT ISSUE SOM GÅR FÖRE KÖN.
    # -----------------------------------------------------------------
    if issue_number is not None:
        res = run_cmd([
            "gh", "issue", "view", issue_number,
            "--json", "number,title,labels,body,state",
        ], cwd=REPO_ROOT, check=False)
        if res.returncode != 0:
            print(f"Kunde inte hämta issue #{issue_number}: {res.stderr}")
            sys.exit(1)
        issue = json.loads(res.stdout)
        if issue["state"] != "OPEN":
            print(f"Issue #{issue_number} är inte öppet (state: {issue['state']}).")
            sys.exit(1)
    else:
        res = run_cmd([
            "gh", "issue", "list",
            "--state", "open",
            "--label", "Build",
            "--search", "sort:created-asc",
            "--limit", "1",
            "--json", "number,title,labels,body",
        ], cwd=REPO_ROOT)
        issues = json.loads(res.stdout)

        if not issues:
            print("Kön är tom. Inga öppna issues att behandla.")
            sys.exit(0)

        issue = issues[0]
    issue_num = str(issue["number"])
    issue_title = issue["title"]
    issue_body = issue["body"]
    labels = [l["name"] for l in issue["labels"]]
    risk_class = extract_risk_class(issue_body)
    branch_name = f"feature/issue-{issue_num}"

    # Peak hours begränsar bara DeepSeek. En issue märkt model:sonnet/opus
    # byggs, åtgärdas och omfångsprövas av Claude hela vägen och kör dygnet
    # runt. Kön är strikt FIFO: står en DeepSeek-issue först väntar kön på
    # den, i stället för att en Sonnet-issue längre bak går förbi.
    if vantar_pa_peak(labels, is_peak_hour()):
        print("Hoppar över körning: Peak hours pågår (UTC) och issuen byggs med DeepSeek.")
        sys.exit(0)

    if "needs-human" in labels:
        print(f"🛑 KÖN ÄR BLOCKERAD: Issue #{issue_num} kräver mänsklig granskning ('needs-human').")
        sys.exit(0)

    # Undvik att dubbelköra ett issue som redan har en öppen PR - mergen är
    # synkron (repot saknar auto-merge på nuvarande GitHub-plan, se ADR), men en
    # misslyckad merge (konflikt, API-fel) kan ändå lämna issuet öppet. Kollas
    # oavsett etikett: needs-human ersätter in-progress, så när Tony tar bort
    # needs-human bär issuet ingen av dem fast PR:en står kvar (#1865 -> #1901).
    befintlig_pr = oppen_pr_for_gren(branch_name)
    if befintlig_pr:
        print(f"⏳ Issue #{issue_num} har redan en öppen PR (#{befintlig_pr}) som väntar på merge. Väntar.")
        sys.exit(0)

    if "in-progress" in labels:
        print(f"⚠️ Issue #{issue_num} är märkt 'in-progress' utan öppen PR - trolig avbruten körning.")
        run_cmd(["gh", "issue", "comment", issue_num, "--body",
                  "⚠️ Hittades märkt `in-progress` utan öppen PR vid nästa kökörning - troligen en avbruten session. Kräver mänsklig kontroll innan ny körning."],
                 cwd=REPO_ROOT)
        run_cmd(["gh", "issue", "edit", issue_num, "--remove-label", "in-progress", "--add-label", "needs-human"], cwd=REPO_ROOT)
        send_pushover(f"⚠️ Issue #{issue_num} var 'in-progress' utan öppen PR. Märkt needs-human.")
        sys.exit(0)

    if issue_number is None and bas_rod_paus_pagar():
        print("⏸️ Testsviten var röd på main nyss, och main har inte flyttat - väntar. "
              f"Se {BAS_ROD_TILLSTAND}.")
        sys.exit(0)

    if not usage_ok_to_proceed():
        sys.exit(0)

    rensa_phpstan_cache()

    print(f"\n==================================================")
    print(f" Påbörjar arbete med Issue #{issue_num}: {issue_title} (risk_class: {risk_class})")
    print(f"==================================================\n")

    send_pushover(f"🚀 Påbörjar Issue #{issue_num}: '{issue_title}' med {BYGGARE_NAMN[valj_byggare(labels)]}.")
    run_cmd(["gh", "issue", "edit", issue_num, "--add-label", "in-progress"], cwd=REPO_ROOT)

    worktree_path = setup_worktree(branch_name)

    try:
        print("--> Bootstrappar worktree (composer setup)...")
        run_cmd(["composer", "setup"], cwd=worktree_path)
        _process_in_worktree(issue_num, issue_title, issue_body, labels, risk_class, branch_name, worktree_path)
    except (Exception, KeyboardInterrupt, DodadAvSignal) as e:
        # KeyboardInterrupt ärver BaseException, inte Exception - fångas inte
        # av ett rent `except Exception`. En cron-körning skickar aldrig ^C,
        # men manuell testkörning gör det, och lämnade annars samma
        # in-progress/worktree-skräp som en riktig krasch.
        avbruten = isinstance(e, KeyboardInterrupt)
        dodad = isinstance(e, DodadAvSignal)
        rubrik = ("avbruten manuellt (^C)" if avbruten
                  else f"dödades av {e.namn}" if dodad
                  else f"kraschade oväntat: {e}")
        print(f"\n🚨 Processen {rubrik}")
        cleanup_worktree(worktree_path, branch_name)
        if dodad:
            kommentar = (f"⚠️ **Processen dödades av {e.namn}** (troligen earlyoom vid "
                         "minnesbrist på agentmaskinen, se `journalctl -u earlyoom`)")
        elif avbruten:
            kommentar = "⚠️ **Processen avbruten manuellt under körning (Ctrl-C)**"
        else:
            kommentar = f"⚠️ **Processen kraschade oväntat**\n\n```\n{str(e)[:2000]}\n```"
        run_cmd(["gh", "issue", "comment", issue_num, "--body", kommentar],
                 check=False, cwd=REPO_ROOT)
        run_cmd(["gh", "issue", "edit", issue_num, "--remove-label", "in-progress", "--add-label", "needs-human"],
                 check=False, cwd=REPO_ROOT)
        if dodad:
            send_pushover(f"🚨 PIPELINE DÖDAD av {e.namn} på Issue #{issue_num} (troligen earlyoom)")
        else:
            send_pushover(f"🚨 PIPELINE {'AVBRUTEN' if avbruten else 'KRASCHADE'} på Issue #{issue_num}: {e if not avbruten else 'manuellt'}")
        if avbruten:
            raise
        sys.exit(1)


OMFANGSLINT_INSTRUKTION = (
    "\n\nLinten ovan är en UPPLYSNING, inte ett tillstånd. Omfångsrutan är "
    "fortfarande bindande, och grinden kontrollerar den. Ett befintligt prov "
    "under tests/ som namnger en fil i 'In scope' följer med rutan i båda "
    "lägena - ändra det utan att fråga. Står issuen i läget "
    "`fast` och du behöver någon annan av filerna: lämna den orörd och skriv frågan "
    "under '## Frågor och antaganden'. Står den i läget `spårad`: ändra filen "
    "och deklarera den i PR-kroppen under 'Utanför rutan:', med en rad om "
    "vilken 'Klart när'-punkt som kräver den.\n"
)


def kor_omfangslint(issue_num, issue_body, worktree_path):
    """Läser issuen mot ruttabellen INNAN sessionen startar, och returnerar det
    som ska läggas till implementationsprompten (tom sträng när rutan ser hel ut).

    Steg 3 i svaret på issue 83 (PR #392): de två första stegen gör en trasig
    ruta billigare att leva med, det här steget försöker låta bli att skriva
    den. Hela motiveringen står i omfangslint.py.

    Fail-open i varje led. Kan ruttabellen inte läsas, kan modellen inte nås,
    eller svarar den något oläsbart, så fortsätter kön som förut - linten är en
    besparing, inte en grind, och ett falskt positivt utfall som stoppar arbetet
    kostar mer än det den ska spara.

    Modellanropet går genom call_deepseek, alltså en agent som HAR skrivrätt i
    worktreen trots att prompten bara ber om en lista. Därför mäts trädet före
    och efter: har något ändrats backas det, och linten säger ifrån. Att lita på
    att en agent avstår är samma sorts antagande som den här filen redan betalat
    för en gång (PR #163, agenten som committade och pushade själv).
    """
    try:
        mekaniska, fraga, innanfor, lage = omfangslint.analysera(issue_body, worktree_path)
    except Exception as fel:
        print(f"!! Omfångslinten kunde inte läsa ruttabellen: {fel}. Fortsätter utan den.")
        return ""

    modellfynd = []
    if fraga:
        head_fore = run_cmd(["git", "rev-parse", "HEAD"], cwd=worktree_path).stdout.strip()
        try:
            svar = anropa_byggare(BYGGARE, fraga, cwd=worktree_path)
            modellfynd = omfangslint.fynd_ur_modellsvar(
                svar, innanfor, worktree_path,
                utanfor=omfangslint.o.globbar(omfangslint.o.avsnitt(issue_body, "Out of scope")))
        except Exception as fel:
            print(f"!! Omfångslintens modellanrop misslyckades: {fel}. Kör vidare på den mekaniska halvan.")
        smutsigt = run_cmd(["git", "status", "--porcelain"], cwd=worktree_path).stdout.strip()
        head_efter = run_cmd(["git", "rev-parse", "HEAD"], cwd=worktree_path).stdout.strip()
        if smutsigt or head_efter != head_fore:
            print("!! Omfångslinten skulle inte röra arbetsträdet men gjorde det - backar.")
            run_cmd(["git", "reset", "--hard", head_fore], check=False, cwd=worktree_path)
            run_cmd(["git", "clean", "-fd"], check=False, cwd=worktree_path)

    # Läslistan och de följande proven delar ett fail-open-led: test_process_next_issue
    # låser antalet fångade fel i funktionen till tre.
    lasluckor, prov = [], []
    try:
        lasluckor = omfangslint.lasfynd(issue_body, worktree_path)
        prov = omfangslint.foljande_prov(innanfor, worktree_path)
    except Exception as fel:
        print(f"!! Omfångslinten kunde inte läsa läslistan eller befintliga prov: {fel}. Fortsätter utan dem.")

    text = omfangslint.rapport(mekaniska, modellfynd, lage, lasluckor, prov)
    if not text:
        print("--> Omfångslinten: rutan och läslistan täcker det issuen beskriver.")
        return ""

    print(f"--> Omfångslinten hittade {len(mekaniska) + len(modellfynd)} möjlig(a) lucka(or) i rutan "
          f"och {len(lasluckor)} i läslistan.")
    run_cmd(["gh", "issue", "comment", issue_num, "--body", text], check=False, cwd=REPO_ROOT)
    return f"\n\n=== OMFÅNGSLINTEN, körd innan du fick uppgiften ===\n{text}{OMFANGSLINT_INSTRUKTION}"


def ar_tomt_forsok(status, head_efter, bas):
    """True bara när ett FAS 1-försök inte lämnade något att testa.

    Ett rent arbetsträd räcker inte: agenten kör med bypassPermissions och kan
    committa själv (PR #163, issue #172/PR #187). Men HEAD ska jämföras med
    basen, inte med HEAD vid försökets början. DeepSeek committar ibland redan
    i försök 1 och faller sedan på miljön (issue #1222). I försök 2 och 3 står
    HEAD kvar på den commiten och det finns inget kvar att ändra - men
    försöket är inte tomt, och testerna måste köras. Jämfördes HEAD med
    försökets start räknades de som tomma, testerna kördes aldrig och kön
    eskalerade till Sonnet, som nollställde till basen och gjorde om arbetet.
    Samma sorts kontroll hade redan gett fel två gånger (PR #163,
    issue #172/PR #187).

    Ren funktion av (status, HEAD, bas) - prövas utan processanrop.
    """
    return not status and head_efter == bas


def _process_in_worktree(issue_num, issue_title, issue_body, labels, risk_class, branch_name, worktree_path):
    global BYGGARE
    BYGGARE = valj_byggare(labels)
    namn = BYGGARE_NAMN[BYGGARE]
    # -----------------------------------------------------------------
    # STEG 2: BYGGAREN (MAX 3 FÖRSÖK) - DeepSeek om issuen inte säger annat
    # -----------------------------------------------------------------
    deepseek_success = False
    last_error_output = ""
    error_history = ""

    summary_instruction = (
        "\n\nAvsluta ditt svar med tre rubriker, i den här ordningen. De blir "
        "PR-beskrivningen, så skriv dem för en granskare som inte har sett ditt "
        "arbete, inte för dig själv.\n\n"
        "'## Sammanfattning' - vilka filer som ändrades och varför, vilka av "
        "issuens numrerade beslut som följdes, och eventuella avvikelser från "
        "issuens instruktioner, i så fall varför.\n\n"
        "'## Frågor och antaganden' - hittade du inte svaret i issuens läslista, "
        "skriv frågan här i stället för att gissa i koden, och lista varje "
        "antagande du ändå tvingats göra. Ligger en ändrad fil utanför issuens "
        "'In scope', skriv vilken och varför här - utom i två fall, som inte är "
        "frågor och hör hemma under '## Sammanfattning': ett befintligt prov under "
        "tests/ som namnger en fil i 'In scope' (det följer med rutan, grinden "
        "släpper igenom det), och i läget `spårad` en fil du deklarerat under "
        "'Utanför rutan:'. 'Inga.' är ett giltigt svar.\n\n"
        "'## Processnotering' - en rad: vad kostade mer än det borde? Fel axel, "
        "för tunn läslista, otydlig omfångsruta, test som var svårt att skriva. "
        "'Inget.' är ett giltigt och vanligt svar, men skriv det aktivt. Det här "
        "fältet är det enda som överlever sessionen; det läses vid milstolpsretro.\n\n"
        f"Skriv de tre rubrikerna till filen {PR_KROPP_FIL} i arbetsträdets rot "
        "(den läses av kön som PR-beskrivning; committa den inte). Allt du "
        "skriver i svaret efter det ignoreras."
    )
    agent_summary = ""
    bas_provad = False

    omfangsnotis = kor_omfangslint(issue_num, issue_body, worktree_path)

    # Basen för FAS 1:s tomma-försök-kontroll. Räknas ut en gång, före
    # försöksloopen: en agent som rebasear eller hämtar origin/main ska inte
    # flytta vad som räknas som bas. Samma bas som Sonnet-eskaleringen
    # nollställer till.
    bas = run_cmd(["git", "merge-base", "HEAD", "origin/main"], cwd=worktree_path).stdout.strip()

    print(f"[FAS 1] Kodgenerering med {namn} (Max 3 försök)...")
    for attempt in range(1, 4):
        print(f" -> {namn} Försök {attempt}/3...")

        prompt = f"Lös följande issue för vårt projekt:\n\n{issue_body}{omfangsnotis}{summary_instruction}"
        if error_history:
            prompt += (
                f"\n\nTidigare kodförsök misslyckades i testerna med följande fel:\n"
                f"{error_history}\n"
                f"Analysera felet och korrigera projektkoden."
            )

        # Filen läses och tas bort här, före alla git status-kontroller.
        agent_summary = las_pr_kropp_fil(
            worktree_path, anropa_byggare(BYGGARE, prompt, cwd=worktree_path))
        print(f"  Agentens sammanfattning (försök {attempt}):\n{agent_summary}")

        # Görs innan run_local_tests(): en agent som inte rörde en fil ger en
        # tom `git status`, och run_local_tests() tolkar då avsaknaden av en
        # rott-pa-basen-kontroll att pröva som "gröna tester" (se dess
        # docstring). Utan den här kontrollen bröt loopen direkt på ett enda
        # no-op-försök och hoppade över både försök 2-3 och hela
        # Sonnet-eskaleringen i STEG 3 - upptäckt först i STEG 5:s egen
        # "ingen ändring alls"-kontroll, efter att hela pipelinen redan gett
        # upp på issuet.
        #
        # `git status` ensam räcker inte: agenten kör med bypassPermissions
        # och kan committa (eller committa OCH pusha OCH öppna en PR) själv,
        # exakt som run_findings_fix_loop() redan vet om (PR #163). Hände på
        # issue #172/PR #187 - DeepSeek löste och committade issuet på ett
        # tidigt försök, `git status` var därför rent, och loopen läste det
        # som "inga filer ändrades" utan att någonsin köra testerna.
        #
        # HEAD jämförs därför med basen, inte med HEAD vid försökets början:
        # committade DeepSeek redan i försök 1 och föll på miljön står HEAD
        # kvar på den commiten i försök 2 och 3, utan något kvar att ändra.
        # Jämförelsen mot försökets start räknade dem som tomma, körde aldrig
        # testerna och eskalerade till en Sonnet som nollställde till basen
        # och gjorde om arbetet (issue #1222).
        status = run_cmd(["git", "status", "--porcelain"], cwd=worktree_path).stdout.strip()
        head_efter = run_cmd(["git", "rev-parse", "HEAD"], cwd=worktree_path).stdout.strip()
        no_diff = ar_tomt_forsok(status, head_efter, bas)
        if no_diff:
            print(f"  ✗ Försök {attempt}: inga filer ändrades.")
            last_error_output = "Inga filer ändrades alls - lösningen uteblev."
            error_history += (
                f"\n--- Försök {attempt} ---\nDu svarade utan att ändra en enda fil i "
                f"arbetsträdet. Skriv faktisk kod som löser issuet.\n"
            )
            continue

        passed, test_output, steg = run_local_tests(cwd=worktree_path)
        if not passed and steg == STEG_TESTER and not bas_provad:
            # Första röda svitskörningen: är sviten röd redan på main är det
            # inte försökets fel, och inget av de följande försöken kan bli
            # grönt. Prövas en gång per issue - svaret ändras inte mellan
            # försöken, och en körning av sviten på basen kostar minuter.
            bas_provad = True
            rod, bas_sha, bas_utskrift = sviten_ar_rod_pa_basen(worktree_path)
            if rod:
                stanna_pa_rod_bas(issue_num, worktree_path, branch_name, bas_sha, bas_utskrift)
        if passed:
            print(f"  ✓ Tester GRÖNA med {namn}!")
            send_pushover(f"🧩 Issue #{issue_num}: {namn} löste testerna på försök {attempt}/3. Skapar PR...")
            deepseek_success = True
            break
        else:
            print(f"  ✗ Tester RÖDA på försök {attempt}.")
            last_error_output = test_output
            error_history += f"\n--- Försök {attempt} felutskrift ---\n{kapa_felutskrift(test_output, 3000)}\n"

    # -----------------------------------------------------------------
    # STEG 3: ESKALERING ETT STEG UPPÅT (EXAKT 1 FÖRSÖK)
    # DeepSeek -> Sonnet -> Opus. Opus har inget över sig: misslyckas Opus
    # stannar kön direkt.
    # -----------------------------------------------------------------
    if not deepseek_success:
        nasta = ESKALERING[BYGGARE]
        passed, test_output = False, last_error_output
        if nasta:
            nasta_namn = BYGGARE_NAMN[nasta]
            print(f"\n[FAS 2] {namn} misslyckades 3 gånger. Eskalerar till {nasta_namn}...")
            send_pushover(f"⚠️ {namn} misslyckades efter 3 försök på Issue #{issue_num}. Eskalerar till {nasta_namn}.")

            run_cmd(["gh", "issue", "edit", issue_num, "--remove-label", f"model:{BYGGARE}", "--add-label", f"model:{nasta}"], cwd=REPO_ROOT)

            # Tillbaka till basen, inte till HEAD. Byggaren kör med
            # bypassPermissions och committar ibland själv (PR #163, issue #172) -
            # `reset --hard HEAD` tog bara bort det ocommittade och lät
            # eskaleringen börja ovanpå tre underkända försök.
            bas = run_cmd(["git", "merge-base", "HEAD", "origin/main"], cwd=worktree_path).stdout.strip()
            run_cmd(["git", "reset", "--hard", bas], cwd=worktree_path)
            run_cmd(["git", "clean", "-fd"], cwd=worktree_path)

            eskaleringsprompt = (
                f"Lös följande issue:\n{issue_body}{omfangsnotis}\n\n"
                f"{namn} misslyckades tidigare med detta testfel:\n```\n{last_error_output}\n```\n\n"
                f"Analysera problemet och genomför lösningen.{summary_instruction}"
            )

            agent_summary = las_pr_kropp_fil(
                worktree_path, call_claude_direct(nasta, eskaleringsprompt, cwd=worktree_path))
            passed, test_output, _ = run_local_tests(cwd=worktree_path)

            if passed:
                send_pushover(f"🧩 Issue #{issue_num}: {nasta_namn} löste testerna efter {namn}s 3 försök. Skapar PR...")

        if not passed:
            print("\n[FAS 3] Tester fortfarande RÖDA. Stoppar hela kön!")

            cleanup_worktree(worktree_path, branch_name)

            comment_body = (
                f"⚠️ **Processen avbruten - Mänsklig granskning krävs**\n\n"
                f"- **{namn}:** Misslyckades efter 3 försök.\n"
                + (f"- **{BYGGARE_NAMN[nasta]}:** Misslyckades på försök 1.\n" if nasta else "")
                + f"\n"
                f"**Sista testfelet:**\n```\n{kapa_felutskrift(test_output, 3000)}\n```"
            )
            run_cmd(["gh", "issue", "comment", issue_num, "--body", comment_body], cwd=REPO_ROOT)
            run_cmd([
                "gh", "issue", "edit", issue_num,
                "--remove-label", "in-progress",
                "--remove-label", f"model:{nasta or BYGGARE}",
                "--add-label", "needs-human",
            ], cwd=REPO_ROOT)

            send_pushover(
                f"🚨 PIPELINE STOPPAD!\n"
                f"Issue #{issue_num} ('{issue_title}') misslyckades med {namn}" + (f" och {BYGGARE_NAMN[nasta]}" if nasta else "") + ".\n"
                f"Mänsklig granskning krävs. Kön är nu låst."
            )
            sys.exit(1)

    # -----------------------------------------------------------------
    # STEG 5: PUSH & REVIEW (BASERAT PÅ risk_class)
    # -----------------------------------------------------------------
    print("\n[FAS 4] Skapar Pull Request och analyserar risk...")

    # Tester gröna men agenten rörde inte en enda fil - hände utan att krascha
    # på "nothing to commit" i --resume-pr:s åtgärdsloop (samma klass av fel),
    # och skulle krascha lika ograciöst här. En PR utan diff är meningslös,
    # så det är en riktig needs-human-situation, inte en pipelinekrasch.
    #
    # Samma HEAD-kontroll som FAS 1/2 numera gör: ett rent arbetsträd betyder
    # inte att inget hände - agenten kan ha committat (eller committat OCH
    # pushat OCH öppnat en PR) själv. `agent_committed` fångar det förra;
    # PR-koll nedan fångar det senare (issue #172/PR #187).
    run_cmd(["git", "fetch", "origin", "main"], cwd=worktree_path)
    status = run_cmd(["git", "status", "--porcelain"], cwd=worktree_path).stdout.strip()
    base_sha = run_cmd(["git", "merge-base", "HEAD", "origin/main"], cwd=worktree_path).stdout.strip()
    head_sha = run_cmd(["git", "rev-parse", "HEAD"], cwd=worktree_path).stdout.strip()
    agent_committed = head_sha != base_sha

    if not status and not agent_committed:
        print("\n⚠️ Tester gröna men ingen fil ändrades - agenten hävdade en lösning utan diff.")
        cleanup_worktree(worktree_path, branch_name)
        run_cmd(["gh", "issue", "comment", issue_num, "--body",
                  "⚠️ **Processen avbruten - Mänsklig granskning krävs**\n\n"
                  "Testerna blev gröna, men agenten ändrade ingen fil alls. Antingen var "
                  "issuet redan löst av befintlig kod, eller så missförstod agenten uppgiften "
                  "utan att det syntes i testresultatet."],
                 cwd=REPO_ROOT)
        run_cmd(["gh", "issue", "edit", issue_num, "--remove-label", "in-progress", "--add-label", "needs-human"],
                 cwd=REPO_ROOT)
        send_pushover(f"🚨 Issue #{issue_num}: agenten gjorde inga ändringar trots gröna tester. Kräver granskning.")
        sys.exit(1)

    # Ocommittat kvar? Committa det. Har agenten redan committat allt själv
    # finns inget att lägga till - ett ovillkorligt commit hade kraschat på
    # "nothing to commit".
    if status:
        run_cmd(["git", "add", "."], cwd=worktree_path)
        run_cmd(["git", "commit", "-m", f"Fix #{issue_num}: {issue_title}"], cwd=worktree_path)
    if not issue_ar_oppen(issue_num):
        print(f"\n🛑 Issue #{issue_num} stängdes medan kön byggde - pushar inte och öppnar ingen PR.")
        cleanup_worktree(worktree_path, branch_name)
        run_cmd(["gh", "issue", "edit", issue_num, "--remove-label", "in-progress"],
                check=False, cwd=REPO_ROOT)
        send_pushover(f"🛑 Issue #{issue_num} stängdes under bygget - kön kastade bygget i stället för en dubblett-PR.")
        sys.exit(0)
    git_natverk(["git", "push", "origin", branch_name, "--force"], cwd=worktree_path)
    pushed_sha = run_cmd(["git", "rev-parse", "HEAD"], cwd=worktree_path).stdout.strip()

    # Agenten kan ha öppnat PR:en själv redan (samma bypassPermissions-åtkomst
    # som gör att den kan committa och pusha). Återanvänd den i stället för
    # att skapa en dublett.
    existing = oppen_pr_for_gren(branch_name, cwd=worktree_path)
    if existing:
        pr_number = existing
        print(f"--> Agenten hade redan öppnat PR #{pr_number} - återanvänder den i stället för en ny.")
        # pr_body sätts annars bara i else-grenen nedan (bygg_pr_kropp()). Har
        # agenten öppnat PR:en själv - vilket den här grenen finns just för att
        # hantera - är variabeln annars osatt, och koden lite längre ner
        # (oppna_fragor(pr_body), och pr_body som skickas in i
        # los_fraga_och_merga()) kraschar på UnboundLocalError. Läs kroppen
        # från GitHub i stället: frågeavsnittet i den är precis det
        # los_fraga_och_merga() (via oppna_fragor()) behöver för att veta om
        # PR:en har en obesvarad fråga att eskalera.
        pr_body = run_cmd(
            ["gh", "pr", "view", pr_number, "--json", "body", "-q", ".body"], cwd=worktree_path
        ).stdout

        lagad_kropp = sakerstall_closes_rad(pr_body, issue_num) or pr_body
        lagad_kropp = laga_retrofalt(lagad_kropp)
        if lagad_kropp != pr_body:
            print(f"--> Agentens PR-kropp saknade 'Closes #{issue_num}' eller ett retro-fält - lagar den.")
            pr_body = lagad_kropp
            run_cmd(bygg_kroppsuppdatering(pr_number, pr_body), cwd=worktree_path)
    else:
        pr_body = bygg_pr_kropp(issue_num, agent_summary)

        pr_number = skapa_pr(issue_num, issue_title, pr_body, branch_name, worktree_path)

    granska_och_merga(
        issue_num, issue_title, issue_body, pr_number, pr_body, risk_class,
        branch_name, worktree_path, pushed_sha=pushed_sha,
    )


def skapa_pr(issue_num, issue_title, pr_body, branch_name, cwd):
    """Öppnar PR:en och returnerar dess nummer.

    GitHubs GraphQL kan svara 504 på `gh pr create` fast PR:en faktiskt
    skapades på serversidan. Så kraschade issue #682 (PR #703, 2026-10-03):
    PR:en fanns, men felet gick rakt till undantagshanteraren, som städade
    worktreen och satte `needs-human` på en färdig, grön PR. Ett misslyckat
    anrop slås därför upp mot grenen innan det räknas som ett fel.
    """
    pr_res = run_cmd([
        "gh", "pr", "create",
        "--title", f"Fix #{issue_num}: {issue_title}",
        "--body", pr_body,
        # --head krävs explicit: `git push origin <branch>` (utan -u) pushar
        # branchen men sätter aldrig lokal upstream-tracking, och gh pr create
        # kan då inte avgöra head-branchen även om fjärr-branchen finns.
        "--head", branch_name,
    ], check=False, cwd=cwd)
    if pr_res.returncode == 0:
        # gh 2.23.0 saknar --json på pr create; kommandot skriver PR-URL:en på stdout.
        pr_url = pr_res.stdout.strip().splitlines()[-1]
        return pr_url.rstrip("/").split("/")[-1]

    for forsok in range(3):
        if forsok:
            time.sleep(10)
        lista = run_cmd(
            ["gh", "pr", "list", "--head", branch_name, "--state", "open", "--json", "number"],
            check=False, cwd=cwd,
        )
        if lista.returncode == 0 and json.loads(lista.stdout or "[]"):
            pr_number = str(json.loads(lista.stdout)[0]["number"])
            print(f"--> `gh pr create` föll (kod {pr_res.returncode}), men PR #{pr_number} "
                  f"finns på {branch_name} - fortsätter med den.")
            return pr_number

    raise Exception(
        f"Kommando misslyckades: gh pr create --head {branch_name} (kod {pr_res.returncode})"
        f"\nUT: {(pr_res.stdout or '').strip()[-2000:]}"
        f"\nFEL: {(pr_res.stderr or '').strip()[-2000:]}"
    )


def granska_och_merga(issue_num, issue_title, issue_body, pr_number, pr_body,
                      risk_class, branch_name, worktree_path, pushed_sha=None):
    """Granskningen och allt efter den: första läsningen, åtgärdsloopen vid fynd,
    arkitekteskaleringen och mergen.

    Utbruten ur STEG 5 för att `--granska` ska kunna köra exakt samma bana på en
    PR som redan finns. Skälet är konkret: när FAS 4 kraschade mellan
    PR-skapandet och den första granskningen (PR #312, Errno 7 på en prompt som
    gick i argv) fanns ingen väg tillbaka. `--resume-pr` och
    `--atgarda-arkitektsvar` läser båda fynd ur en granskningskommentar, och den
    hade aldrig postats - PR:en var färdigbyggd, CI-grön och oåtkomlig för varje
    startpunkt skriptet hade.

    Kopiera inte tillbaka den här banan in i STEG 5. Samma "gjorde agenten
    något"-kontroll låg en gång i tre kopior, och fixen i PR #163 träffade bara
    en av dem (issue #172) - se har_label()s docstring. En delad funktion kan
    bara vara fel på ett ställe.

    `pushed_sha` är sha:n huvudflödet just pushade och måste vänta in innan
    diffen läses. `--granska` läser en PR vars head redan står stilla och
    skickar därför inget.
    """
    # -----------------------------------------------------------------
    # GRANSKNING: varje PR får en läsare. Axeln väljer djup och modell.
    # -----------------------------------------------------------------
    # Fram till 2026-09-02 gick risk_class: low rakt till automatisk merge utan
    # att någon läste diffen - PR #108 mergades 13 sekunder efter att den
    # öppnades, PR #112 efter 5, och #108 bar då både en fil utanför
    # omfångsrutan och en uttrycklig fråga i sin egen kropp. ADR-0026 säger att
    # en bred elevated-bucket ska kosta en djupare läsning, inte avgöra om det
    # finns en läsare. En Sonnet-läsning ovanpå en issue som kostat 0,50 USD är
    # brus i den summan; den ogranskade banan kostade oss mer än så.
    #
    # Fram till 2026-09-03 granskade Opus risk_class: high. Uppföljningen i
    # ADR-0026 tog bort den grenen: issue-mallen tvingar redan fram ett fullt
    # kontrakt (numrerade beslut, läslista, omfångsruta, ett test per "Klart
    # när"-punkt), så granskningen är en efterlevnadskontroll mot det
    # kontraktet - inte ett nytt arkitekturomdöme. Sonnet läser samma prompt
    # Opus fick (bygg_granskningsprompt() skiljer aldrig på modell). Opus roll
    # är nu bara den smala eskaleringen i los_fraga_och_merga() för obesvarade
    # frågor - det är den uppgift som faktiskt kräver ett nytt omdöme.
    granskare = "sonnet"
    modellnamn = "Sonnet 5"
    print(f"--> risk_class: {risk_class} - granskas av {modellnamn}...")
    send_pushover(f"👀 Issue #{issue_num}: PR #{pr_number} skapad, granskas nu av {modellnamn} (risk_class: {risk_class}).")

    if pushed_sha and not wait_for_pr_head(pr_number, pushed_sha, worktree_path):
        print(f"  ⚠ PR:ens head hann inte synka mot commit {pushed_sha[:8]} - läser diffen ändå.")

    # Granskningen väntar in CI (issue 1876, ADR-0026 uppföljning 2026-11-29): PR
    # #1874 godkändes medan CI körde och blev sedan rött i två steg som ingen väg
    # skickade tillbaka till implementeraren. Rött CI är ett omtag hos
    # implementeraren, inte ett fynd för Tony. Före diffen nedan: ändrar omtaget
    # huvudet ska granskningen läsa det nya huvudets diff.
    ci_sha = pushed_sha or pr_head(pr_number)
    if ci_sha and vanta_in_ci(ci_sha) == "rod":
        if not atgarda_rott_ci(issue_num, issue_body, pr_number, pr_body, branch_name, worktree_path):
            eskalera(issue_num, pr_number, worktree_path, branch_name, rod_efter_omtag_orsak(pr_number))
    pr_diff = run_cmd(["gh", "pr", "diff", pr_number], cwd=worktree_path).stdout

    # Engångsnollställning av ARKITEKTFRAGA_BESVARAD för den här körningen,
    # före den FÖRSTA granskningen - inte i run_review(), som körs upp till fem
    # gånger per PR och skulle nollställa ett godkännande från ett tidigare
    # åtgärdsvarv. Sätter granskaren etiketten här, eller på ett senare varv,
    # ska den ligga kvar ända till los_fraga_och_merga() (issue 259, beslut 6).
    ta_bort_label(pr_number, ARKITEKTFRAGA_BESVARAD)
    fragor = oppna_fragor(pr_body)
    godkand, granskning, _ = run_review(
        granskare, bygg_granskningsprompt(issue_body, pr_diff, fragor=fragor, pr_number=pr_number), pr_number, worktree_path
    )
    granskningsspar.posta_spar(pr_number, "godkänd" if godkand else "omtag", modellnamn,
                               granskning, repo=GH_REPO)

    godkand_direkt = godkand
    if not godkand:
        print(f"--> {modellnamn} hittade fynd - startar åtgärdsloop ({', '.join(n for n, _ in atgardsvarv_for(BYGGARE))})...")
        send_pushover(f"🔁 Issue #{issue_num}: {modellnamn} hittade fynd på PR #{pr_number}, startar åtgärdsloop.")
        godkand, granskning = run_findings_fix_loop(
            issue_body, pr_number, branch_name, worktree_path, granskning, fragor=fragor
        )

        # Loopen kan bara ändra kod. Är det som blockerar i stället en fråga
        # ingen besvarat - typiskt "den här filen ligger utanför rutan, det
        # kräver ett arkitektbeslut, inte en kodändring från mig" - så brände
        # den fyra varv på något den aldrig kunde lösa. Fråga arkitekten INNAN
        # det når Tony, och kör loopen en gång till med svaret i handen.
        # Exakt samma eskalering som MERGE-steget gör efter ett godkännande;
        # den fattades bara här. Se arkitektsvar_pa_oppen_fraga() för fallet
        # som avslöjade det (issue 292 / PR #299).
        if not godkand:
            arkitektsvar = arkitektsvar_pa_oppen_fraga(
                issue_body, pr_number, pr_body, worktree_path,
                "Opus 5 - arkitektsvar på kvarstående fynd",
            )
            if arkitektsvar:
                opus_svar, _ = arkitektsvar
                print("--> Arkitektsvaret postat - kör åtgärdsloopen en sista gång med svaret som underlag...")
                send_pushover(
                    f"🏛️ Issue #{issue_num}: fynd kvarstod på PR #{pr_number}, arkitektsvar hämtat - loopen kör om."
                )
                godkand, granskning = run_findings_fix_loop(
                    issue_body, pr_number, branch_name, worktree_path,
                    f"{granskning}\n\n=== ARKITEKTSVAR PÅ DE HÄR FYNDEN ===\n{opus_svar}",
                )

        if not godkand:
            eskalera(
                issue_num, pr_number, worktree_path, branch_name,
                f"Fynd kvarstår efter åtgärdsloopen ({modellnamn} + tre DeepSeek-varv + ett Sonnet-varv).",
            )

    godkand_av = f"{modellnamn} direkt" if godkand_direkt else "Sonnet 5, efter åtgärdsvarv"

    los_fraga_och_merga(
        issue_num, issue_title, issue_body, pr_number, pr_body, risk_class,
        godkand_av, branch_name, worktree_path,
    )




def los_fraga_och_merga(issue_num, issue_title, issue_body, pr_number, pr_body,
                         risk_class, godkand_av, branch_name, worktree_path):
    """MERGE-steget: löser en eventuell obesvarad fråga via Opus, sedan automatisk
    merge när CI är grönt (oavsett risk_class - se ADR-0026, uppföljning
    2026-09-05). Delad mellan huvudflödet (STEG 5) och
    resume_question(), som återupptar exakt den här delen manuellt för en PR
    som redan fastnat på den gamla "Obesvarad fråga"-banan (dvs. skapad innan
    Opus-eskaleringen fanns).

    En obesvarad fråga i PR-kroppen stoppade tidigare hela PR:en hos Tony,
    oavsett axel - men frågorna är nästan alltid arkitekturfrågor ("vilket
    fält", "vilken tabell"), och det är Opus, inte Tony, som är projektets
    arkitekt (AGENTS.md § Omfångsrutan säger "stanna och fråga", inte "fråga
    Tony"). Eskalera dit i stället: Opus svarar smalt (issuen + frågan, inte
    diffen - se run_opus_answer), och kräver svaret en kodändring går den
    genom samma DeepSeek+Sonnet-loop som ett vanligt granskningsfynd. Bara om
    den loopen inte löser det, eller om Opus svar är tomt/tappat, når det Tony.

    Sedan issue 259 är Opus-anropet inte längre ovillkorligt av att frågan
    finns: bygg_granskningsprompt() bjuder redan in granskaren att triagera
    samma fråga i sitt eget varv, och satte den ARKITEKTFRAGA_BESVARAD där
    hoppar den här funktionen över Opus helt (ska_eskalera_till_arkitekt()).
    Etiketten är en dämpare på triggern, inte en ny trigger - saknas den, av
    vilken anledning som helst, eskalerar det precis som förut.
    """
    print("--> Kontrollerar om PR-kroppen har en obesvarad fråga att eskalera...")
    arkitektsvar = arkitektsvar_pa_oppen_fraga(
        issue_body, pr_number, pr_body, worktree_path,
        "Opus 5 - arkitektsvar på Frågor och antaganden",
    )
    if arkitektsvar:
        opus_svar, kraver_kodandring = arkitektsvar
        send_pushover(f"❓ Issue #{issue_num}: obesvarad fråga på PR #{pr_number}, eskalerad till Opus (arkitekt).")
        if kraver_kodandring:
            print("--> Opus svar kräver en kodändring - startar åtgärdsloop (DeepSeek + Sonnet)...")
            send_pushover(f"🔁 Issue #{issue_num}: Opus svar på PR #{pr_number} kräver en kodändring, startar åtgärdsloop.")
            godkand, granskning = run_findings_fix_loop(
                issue_body, pr_number, branch_name, worktree_path, opus_svar
            )
            if not godkand:
                eskalera(
                    issue_num, pr_number, worktree_path, branch_name,
                    f"Godkänd av {godkand_av}, men Opus svar på en PR-fråga kräver en "
                    f"kodändring som inte blev löst inom åtgärdsloopen.",
                )
            godkand_av = f"{godkand_av}; Opus-svar åtgärdat och verifierat av Sonnet 5"
        else:
            print("--> Opus svar kräver ingen kodändring - fortsätter mot merge.")

    # Fram till 2026-09-05 stoppade risk_class: high här för manuell merge hos
    # Tony (ADR-0026). Uppföljningen samma dag tar bort gaten: så länge systemet
    # inte är i produktion och inga testare är ombord är felkostnaden av en
    # godkänd men fel PR låg nog att en genomförd granskning räcker, oavsett
    # axel. Gaten återinförs inför produktionssättning/testare - se ADR-0026.
    print(f"--> risk_class: {risk_class}, godkänd av {godkand_av} - väntar in CI innan automatisk merge...")
    if merga_om_tillatet(pr_number):
        send_pushover(
            f"✅ Issue #{issue_num} ('{issue_title}') godkänd av {godkand_av} och mergad, PR #{pr_number}!"
        )
    elif hantera_mergesparr(issue_num, issue_body, pr_number, pr_body, branch_name, worktree_path):
        send_pushover(
            f"✅ Issue #{issue_num} ('{issue_title}') mergad efter att mergespärren åtgärdats, PR #{pr_number}!"
        )
    else:
        run_cmd(["gh", "pr", "comment", pr_number, "--body",
                  "### Mergespärren slog till efter godkännande\nGranskningen godkände PR:en, men "
                  "antingen blev CI inte grönt eller så satt inte `review:approved` kvar vid "
                  "mergetillfället, och felet var inte ett kön kan åtgärda själv. Mergar inte "
                  "automatiskt."],
                 cwd=REPO_ROOT)
        eskalera(
            issue_num, pr_number, worktree_path, branch_name,
            f"Godkänd av {godkand_av} men {mergesparr_orsak(pr_number)}.",
        )

    cleanup_worktree(worktree_path, branch_name)


def find_pr_context(pr_number):
    """Hämtar issue-numret ('Closes #N' i PR-beskrivningen), issuets titel och
    body, PR:ens branch, och den senast postade Opus-granskningens fynd -
    allt --resume-pr behöver för att återuppta åtgärdsloopen utan att köra om
    DeepSeeks första försök."""
    pr = json.loads(run_cmd(["gh", "pr", "view", pr_number, "--json", "headRefName,body,comments"], cwd=REPO_ROOT).stdout)
    branch_name = pr["headRefName"]
    issue_num, issue_title, issue_body = hamta_issue_for_pr(pr_number, pr.get("body"))

    # Granskningen kan vara Opus eller Sonnet sedan alla PR:er får en läsare -
    # leta på den gemensamma delen av rubriken, inte på modellnamnet.
    granskningar = [c["body"] for c in pr["comments"] if ar_granskningskommentar(c["body"])]
    if not granskningar:
        raise Exception(f"Hittade ingen granskningskommentar på PR #{pr_number} att återuppta från.")

    return issue_num, issue_title, issue_body, branch_name, granskningar[-1]


def granska_pr(pr_number):
    """Kör den FÖRSTA granskningen på en PR som redan finns, och fortsätter in i
    åtgärdsloopen och mergen precis som huvudflödet hade gjort.

    För en PR som blev skapad men aldrig granskad - FAS 4 kraschade i glappet
    mellan `gh pr create` och den första `run_review()`. Skillnaden mot
    --resume-pr är just den granskningskommentaren: --resume-pr återupptar
    ÅTGÄRDSLOOPEN och kräver därför fynd att åtgärda, medan den här banan är för
    PR:er där ingen granskning hunnit posta något alls. Kör den inte på en PR
    som redan har en granskningsanalys i tråden - då är --resume-pr rätt väg,
    och den här skulle läsa om diffen från noll och betala för det.
    """
    pr = json.loads(run_cmd(
        ["gh", "pr", "view", pr_number, "--json", "number,state,body,headRefName,comments"],
        cwd=REPO_ROOT).stdout)

    if pr["state"] != "OPEN":
        print(f"PR #{pr_number} är {pr['state']} - det finns inget att granska.")
        sys.exit(1)

    # Fail-closed mot dubbelgranskning: finns analysen redan är det --resume-pr
    # som gäller, och att köra vidare här skulle posta en andra förstagranskning
    # i samma tråd och starta om åtgärdsloopen från fynd som redan är åtgärdade.
    if any(ar_granskningskommentar(c["body"]) for c in pr["comments"]):
        print(f"PR #{pr_number} har redan en granskningsanalys i tråden - "
              f"använd --resume-pr {pr_number} i stället.")
        sys.exit(1)

    pr_body = pr["body"]
    branch_name = pr["headRefName"]
    issue_num, issue_title, issue_body = hamta_issue_for_pr(pr_number, pr_body)
    risk_class = extract_risk_class(issue_body)

    print(f"\n==================================================")
    print(f" Granskar PR #{pr_number} (Issue #{issue_num}: {issue_title})")
    print(f"==================================================\n")

    worktree_path = setup_worktree_for_existing_branch(branch_name)
    print("--> Bootstrappar worktree (composer setup)...")
    run_cmd(["composer", "setup"], cwd=worktree_path)

    try:
        granska_och_merga(
            issue_num, issue_title, issue_body, pr_number, pr_body, risk_class,
            branch_name, worktree_path,
        )
    except (Exception, KeyboardInterrupt) as e:
        avbruten = isinstance(e, KeyboardInterrupt)
        print(f"\n🚨 Granskningen {'avbruten manuellt (^C)' if avbruten else f'kraschade oväntat: {e}'}")
        cleanup_worktree(worktree_path, branch_name)
        send_pushover(f"🚨 --granska {pr_number} {'avbrutet' if avbruten else 'kraschade'}: {e if not avbruten else 'manuellt'}")
        if avbruten:
            raise
        sys.exit(1)


def resume_pr(pr_number):
    """Återupptar åtgärdsloopen för en befintlig PR vars Opus-granskning redan
    postats fynd på - t.ex. en PR skapad innan åtgärdsloopen fanns, eller en
    som körde slut på sina 4 varv (3 DeepSeek + 1 Sonnet) och du vill ge en ny
    chans efter att själv ha petat i något. Kör INTE om DeepSeeks första
    försök eller Opus första granskning - de har redan hänt och står kvar i
    PR:ens historik."""
    issue_num, issue_title, issue_body, branch_name, findings = find_pr_context(pr_number)
    print(f"\n==================================================")
    print(f" Återupptar PR #{pr_number} (Issue #{issue_num}: {issue_title})")
    print(f"==================================================\n")

    worktree_path = setup_worktree_for_existing_branch(branch_name)
    print("--> Bootstrappar worktree (composer setup)...")
    run_cmd(["composer", "setup"], cwd=worktree_path)

    try:
        print("--> Startar åtgärdsloop (3 varv DeepSeek, sedan 1 varv Sonnet, med Sonnet-verifiering)...")
        resolved, findings = run_findings_fix_loop(issue_body, pr_number, branch_name, worktree_path, findings)
    except (Exception, KeyboardInterrupt) as e:
        avbruten = isinstance(e, KeyboardInterrupt)
        print(f"\n🚨 Återupptagandet {'avbrutet manuellt (^C)' if avbruten else f'kraschade oväntat: {e}'}")
        cleanup_worktree(worktree_path, branch_name)
        send_pushover(f"🚨 --resume-pr {pr_number} {'avbrutet' if avbruten else 'kraschade'}: {e if not avbruten else 'manuellt'}")
        if avbruten:
            raise
        sys.exit(1)

    # Samma merge som varje annan bana sedan ADR-0026:s uppföljning 2026-09-05.
    # --resume-pr bad förut om en manuell merge, en kvarleva från tiden då
    # high-axeln mergades av Tony.
    if resolved and merga_om_tillatet(pr_number):
        send_pushover(f"✅ PR #{pr_number} (Issue #{issue_num}) mergad efter --resume-pr.")
    elif resolved:
        run_cmd(["gh", "issue", "edit", issue_num, "--remove-label", "in-progress", "--add-label", "needs-human"],
                 check=False, cwd=REPO_ROOT)
        send_pushover(f"🚨 PR #{pr_number} (Issue #{issue_num}): fynden åtgärdade via --resume-pr, men mergespärren slog till.")
    else:
        run_cmd(["gh", "issue", "edit", issue_num, "--remove-label", "in-progress", "--add-label", "needs-human"],
                 check=False, cwd=REPO_ROOT)
        send_pushover(f"🚨 PR #{pr_number} (Issue #{issue_num}): fynd kvarstår efter --resume-pr:s åtgärdsloop.")

    cleanup_worktree(worktree_path, branch_name)


def resume_question(pr_number):
    """Återupptar en PR som fastnade på den gamla "Obesvarad fråga"-banan -
    dvs. skapad innan run_opus_answer() fanns, så dess `## Frågor och
    antaganden` aldrig nådde Opus utan gick direkt till Tony (se PR #131,
    issue #130). Körs INTE i det normala flödet - bara som manuell
    återupptagning av en PR som redan står med `needs-human` av exakt den
    anledningen.

    Tar bort ARKITEKTFRAGA_BESVARAD innan los_fraga_och_merga() anropas (issue
    259, beslut 8). Kör Tony den här flaggan manuellt är hela poängen att
    arkitekten faktiskt ska svara - en etikett som blev kvar från en tidigare,
    ovetande körning får inte tysta det via ska_eskalera_till_arkitekt()."""
    pr = json.loads(run_cmd(["gh", "pr", "view", pr_number, "--json", "headRefName,body"], cwd=REPO_ROOT).stdout)
    pr_body = pr["body"] or ""
    branch_name = pr["headRefName"]

    m = re.search(r"Closes #(\d+)", pr_body, re.IGNORECASE)
    if not m:
        raise Exception(f"Hittade ingen 'Closes #N' i PR #{pr_number}s beskrivning - vet inte vilket issue det hör till.")
    issue_num = m.group(1)

    issue = json.loads(run_cmd(["gh", "issue", "view", issue_num, "--json", "title,body"], cwd=REPO_ROOT).stdout)
    issue_title, issue_body = issue["title"], issue["body"]
    risk_class = extract_risk_class(issue_body)

    fragor = oppna_fragor(pr_body)
    if not fragor:
        print(f"PR #{pr_number} har ingen obesvarad fråga att lösa - inget att göra.")
        return

    print(f"\n==================================================")
    print(f" Återupptar PR #{pr_number} (Issue #{issue_num}: {issue_title}) - obesvarad fråga")
    print(f"==================================================\n")

    worktree_path = setup_worktree_for_existing_branch(branch_name)
    print("--> Bootstrappar worktree (composer setup)...")
    run_cmd(["composer", "setup"], cwd=worktree_path)

    godkand_av = "Sonnet 5 (tidigare granskning, PR återupptagen för obesvarad fråga)"

    ta_bort_label(pr_number, ARKITEKTFRAGA_BESVARAD)

    try:
        los_fraga_och_merga(
            issue_num, issue_title, issue_body, pr_number, pr_body, risk_class,
            godkand_av, branch_name, worktree_path,
        )
    except (Exception, KeyboardInterrupt) as e:
        avbruten = isinstance(e, KeyboardInterrupt)
        print(f"\n🚨 Återupptagandet {'avbrutet manuellt (^C)' if avbruten else f'kraschade oväntat: {e}'}")
        cleanup_worktree(worktree_path, branch_name)
        send_pushover(f"🚨 --resume-question {pr_number} {'avbrutet' if avbruten else 'kraschade'}: {e if not avbruten else 'manuellt'}")
        if avbruten:
            raise
        sys.exit(1)


# =====================================================================
# STARTPUNKT
# =====================================================================
if __name__ == "__main__":
    lock_fd = acquire_lock()
    signal.signal(signal.SIGTERM, hantera_sigterm)
    try:
        # Före allt annat, och för varje läge: ett svällt objektlager drabbar
        # varenda bana här nedan (alla pushar, alla worktrees). Kontrollen hör
        # därför hemma på den enda plats de delar - inte kopierad in i varje
        # gren, där en framtida fix skulle träffa en av dem och missa resten.
        # Kostar en katalogläsning när det inte behövs.
        underhall_objektlagret()
        # Samma skäl: ett basträd som blev kvar efter en dödad körning äter
        # disken för varje bana, och fyllde /tmp i issue 229 (#727).
        stada_bastrad()

        if len(sys.argv) >= 3 and sys.argv[1] == "--resume-pr":
            avbryt_vid_peak()
            resume_pr(sys.argv[2])
        elif len(sys.argv) >= 3 and sys.argv[1] == "--granska":
            avbryt_vid_peak()
            granska_pr(sys.argv[2])
        elif len(sys.argv) >= 3 and sys.argv[1] == "--resume-question":
            avbryt_vid_peak()
            resume_question(sys.argv[2])
        elif len(sys.argv) >= 3 and sys.argv[1] == "--issue":
            # Peak-vakten sitter i process_next_issue(): den beror på issuens byggare.
            process_next_issue(issue_number=sys.argv[2])
        elif len(sys.argv) >= 3 and sys.argv[1] == "--arkitekt":
            besvara_arkitektfragor(sys.argv[2])
        elif len(sys.argv) >= 3 and sys.argv[1] == "--atgarda-arkitektsvar":
            avbryt_vid_peak()
            atgarda_arkitektsvar_alla(sys.argv[2])
        else:
            # Arkitektfrågor först, och utan peak-vakt: de kör Opus, inte
            # DeepSeek, och ska besvaras inom tio minuter oavsett klockslag.
            besvara_arkitektfragor()
            # Arkitektsvaren åtgärdas med DeepSeek och väntar ut peak hours.
            # Issue-kön prövar själv: en Sonnet- eller Opus-issue kör ändå.
            if is_peak_hour():
                peak_besked_atgarda()
            else:
                atgarda_arkitektsvar_alla()
            process_next_issue()
    finally:
        fcntl.flock(lock_fd, fcntl.LOCK_UN)
        lock_fd.close()
