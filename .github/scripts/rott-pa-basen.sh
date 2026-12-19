#!/usr/bin/env bash
# Kontrollera att varje nytt test i PR:en är RÖTT utan PR:ens implementation.
#
# AGENTS.md kräver ett test per "Klart när"-punkt, men ingenting har kontrollerat
# att testet faktiskt fångar något. Ett test som är grönt redan innan koden skrevs
# bevisar ingenting, och CI blir grön i båda fallen - det är den enda vägen förbi
# acceptanskriterierna som inte syns vid granskning.
#
# Metoden: exportera baskommitens träd till en egen katalog, lägg in PR:ens
# testfiler men ingen av dess källkod, och kör testerna där. Varje testfil ska
# misslyckas. En fil som går igenom är fyndet.
#
# Trädet exporteras med `git archive` och inte som en worktree, eftersom en
# worktree delar objektdatabas med repot - då ligger lösningen kvar inom räckhåll.
#
# Vad kontrollen INTE gör: den säger att testet reagerar på implementationen, inte
# att testet är bra. Ett test som faller på ett fatalt fel för att en klass saknas
# räknas som rött, vilket är rätt utfall men ett svagt bevis.
#
# Undantag: en testfixar utan kodändring (t.ex. issue 80 - tiden fryst runt en
# redan existerande mätning för att ta bort ett race) kan aldrig bli röd på basen,
# eftersom bas och head då delar samma applikationskod. En fil som har
# `// rott-pa-basen: <motivering>` som första icke-tomma rad efter `<?php` hoppar
# över körningen mot basen för just den filen - se issue 83. Markören tar bort en
# maskinell kontroll, inte granskarens läsning av diffen: den litar på att den som
# satte den har rätt, precis som issuens egna axlar litar på den som skriver dem.
# Granulariteten är per fil - en fil som blandar en genuint ny acceptanstest med
# en flakighetsfix ska inte ha markören.
#
# En ÄNDRAD testfil prövas bara om den lägger till ett testfall - ett `it('…')`
# eller `test('…')` vars namn inte finns i basens version av filen. Utan nytt
# namn är ändringen en följdändring: en ny konstruktorsignatur, en hjälpare som
# byter anrop. Sådana filer beter sig likadant på basen och kan aldrig bli röda
# där, och det var så issue 109 (#450) fastnade i fyra försök - fem befintliga
# tester som bara bytte `new StoreAttachment` mot en injicerad variant. Ett
# "Klart när"-kriterium namnger alltid ett testfall, så ett nytt kriterium ger
# alltid ett nytt namn. Det kontrollen släpper igenom är en ändrad assertion i
# ett befintligt testfall med oförändrat namn; den läses av granskaren.
# Tillagda filer prövas som förut.
#
# En fil som är röd på basen är röd så fort ETT av dess testfall faller. De
# andra nya testfallen i samma fil är då obevisade: ett test som av misstag går
# igenom även utan koden åker med på grannens röda utfall. Därför körs varje nytt
# testfall i en röd fil också för sig (`--filter`), och det som går igenom på
# basen skrivs ut som en VARNING - inte ett fel. Vissa testfall ska vara gröna på
# basen med flit (en regressionsvakt som "oförändrat utfall dagtid"), och
# filmarkören ovan är per fil, inte per testfall. Varningen syns i CI-loggen och
# för granskaren; blir det mest riktiga fynd kan den skärpas till ett fel senare.
#
# Vaktmarkören är per testfall: en kommentar `// vakt: <motivering>` på raden
# DIREKT ovanför `it('…')` eller `test('…')` säger att testfallet med flit ska
# vara grönt på basen (en regressionsvakt, ett negativt prov). Motiveringen får
# inte vara tom - `// vakt:` utan text räknas inte som markör. Ett vaktmarkerat
# nytt testfall i en röd fil ger en informationsrad i stället för varning, och
# en fil som är grön på basen fälls inte om VARJE nytt testfall i den är
# vaktmarkerat. Har filen minst ett nytt testfall utan markör gäller reglerna
# ovan oförändrade. Till skillnad från filmarkören undantas inga övriga testfall.
#
# Läser BASE_SHA ur miljön. Avslutar 0 om alla nya tester är röda på basen (eller
# undantagna) eller om PR:en inte lägger till några tester, 1 om något
# icke-undantaget test går igenom utan koden.

set -euo pipefail

BASE_SHA="${BASE_SHA:?BASE_SHA måste vara satt}"
ROT="$(git rev-parse --show-toplevel)"

# --diff-filter=AM: tillagda och ändrade. Raderade tester finns inte att köra.
# Utan -z citerar git sökvägar med å/ä/ö och skriptet hittar då inte filen
# (issue 794).
mapfile -d '' -t TESTER < <(git -c core.quotepath=false diff -z --name-only --diff-filter=AM "$BASE_SHA...HEAD" -- 'tests/*.php')

if [ ${#TESTER[@]} -eq 0 ]; then
    echo "::notice::PR:en rör inga testfiler - kontrollen hoppas över."
    exit 0
fi

echo "Nya eller ändrade testfiler: ${#TESTER[@]}"
printf '  %s\n' "${TESTER[@]}"

# Testfallens namn i en fil på stdin, ett per rad. Repots tester skriver alla
# namnet med enkelfnutt direkt efter parentesen; ett namn med escapad fnutt
# kapas på samma ställe i bas och HEAD, så jämförelsen håller ändå.
testnamn() {
    grep -oE "^[[:space:]]*(it|test)\([[:space:]]*'[^']*'" \
        | sed -E "s/^[[:space:]]*(it|test)\([[:space:]]*//" \
        | sort -u || true
}

# Sant om filen lägger till minst ett testfall jämfört med baskommiten. En fil
# som inte fanns på basen räknas som ny.
har_nya_testfall() {
    local fil="$1"
    git cat-file -e "$BASE_SHA:$fil" 2>/dev/null || return 0
    [ -n "$(comm -13 <(git show "$BASE_SHA:$fil" | testnamn) <(git show "HEAD:$fil" | testnamn))" ]
}

# De testfall filen lägger till jämfört med baskommiten, ett per rad - alla, om
# filen inte fanns på basen. Läser via ROT, så att den fungerar även efter `cd`
# in i basträdet, som inte är ett git-repo.
nya_testnamn() {
    local fil="$1"
    if git -C "$ROT" cat-file -e "$BASE_SHA:$fil" 2>/dev/null; then
        comm -13 <(git -C "$ROT" show "$BASE_SHA:$fil" | testnamn) <(git -C "$ROT" show "HEAD:$fil" | testnamn)
    else
        git -C "$ROT" show "HEAD:$fil" | testnamn
    fi
}

# Vaktmarkerade testfall i en fil på stdin: namnet (med fnutter, som testnamn()
# skriver det) och motiveringen, åtskilda av en tabb. Markören ska stå på raden
# direkt ovanför testfallet och ha en icke-tom motivering.
vaktmarkerade() {
    awk '
        {
            if (match($0, /^[[:space:]]*(it|test)\([[:space:]]*\047[^\047]*\047/)) {
                rad = substr($0, RSTART, RLENGTH)
                sub(/^[[:space:]]*(it|test)\([[:space:]]*/, "", rad)
                if (match(prev, /^[[:space:]]*\/\/ vakt: +[^[:space:]]/)) {
                    mot = prev
                    sub(/^[[:space:]]*\/\/ vakt: +/, "", mot)
                    sub(/[[:space:]]+$/, "", mot)
                    print rad "\t" mot
                }
            }
            prev = $0
        }'
}

# Vaktmarkerade testfall i PR:ens version av filen. Läser via ROT, se
# nya_testnamn().
vakter_i() {
    git -C "$ROT" show "HEAD:$1" | vaktmarkerade
}

# Sant om varje nytt testfall i filen är vaktmarkerat (och det finns minst ett).
bara_vakter() {
    local fil="$1" vakter nya namn
    vakter="$(vakter_i "$fil" | cut -f1)"
    nya="$(nya_testnamn "$fil")"
    [ -n "$nya" ] || return 1
    while IFS= read -r namn; do
        [ -n "$namn" ] || continue
        grep -qxF -- "$namn" <<<"$vakter" || return 1
    done <<<"$nya"
}

# Namnet som ett Pest-filter. --filter tolkas som ett reguljärt uttryck och
# matchar delsträngar, så varje specialtecken escapas; prövat mot Pest med
# bakåtcitat, parenteser, punkt, frågetecken, dollartecken och snedstreck.
som_filter() {
    printf '%s' "$1" | sed -e 's/[][\.*^$+?(){}|/]/\\&/g'
}

# Följdändringar sorteras bort innan något byggs - består PR:en bara av sådana
# behövs inget basträd alls.
PROVAS=()
for fil in "${TESTER[@]}"; do
    if har_nya_testfall "$fil"; then
        PROVAS+=("$fil")
    else
        echo "::notice file=$fil::ändrad utan nytt testfall - en följdändring, prövas inte mot basen."
    fi
done

if [ ${#PROVAS[@]} -eq 0 ]; then
    echo "Inga nya testfall att pröva - alla ${#TESTER[@]} ändrade testfiler är följdändringar."
    exit 0
fi
TESTER=("${PROVAS[@]}")

# Basträdet läggs bredvid repot, inte i /tmp. Pipelinens maskin har några
# hundra MB ledigt i /tmp och vendor ensam är större än så - issue 229 (#727)
# föll på "No space left on device" i kopieringen nedan, tre försök i rad.
# Bredvid repot ligger trädet på samma filsystem som vendor, så att vendor kan
# hårdlänkas i stället för att kopieras. Prefixet gör att pipelinen känner igen
# och städar ett träd som blev kvar när processen dödades före trap:en.
ARBETE="$(mktemp -d "${ROTT_PA_BASEN_KATALOG:-$(dirname "$ROT")}/mimers-rott-XXXXXXXX")"
trap 'rm -rf "$ARBETE"' EXIT

# Basträdet, utan historik och utan PR:ens källkod.
git archive "$BASE_SHA" | tar -x -C "$ARBETE"

# PR:ens tester läggs ovanpå. Bara dessa - resten av grenen ska inte med.
for fil in "${TESTER[@]}"; do
    mkdir -p "$ARBETE/$(dirname "$fil")"
    git show "HEAD:$fil" > "$ARBETE/$fil"
done

cd "$ARBETE"

# Beroenden: återanvänd rotens vendor när låsfilen är oförändrad mellan bas och
# HEAD. En andra composer install per PR kostar mer än hela kontrollen är värd.
# --no-scripts: post-autoload-dump kör artisan package:discover, som behöver en
# bootad app. Vi är bara ute efter klasskartan; paketmanifestet byggs vid behov
# när testet körs.
export COMPOSER_ALLOW_SUPERUSER=1
#
# Hårdlänkar, inte en kopia: de kostar inget utrymme. Det som skrivs i vendor
# måste däremot vara en egen fil, annars skriver det rakt igenom till rotens
# vendor - dump-autoload skriver om vendor/autoload.php och vendor/composer/,
# och dessa pekar ut app/ som klasserna laddas ur. Pest lägger sin
# resultatcache i pestphp/pest/.temp, eftersom phpunit.xml inte sätter någon
# cacheDirectory. Därför kopieras just de på riktigt. Går hårdlänkningen inte
# (ett annat filsystem) blir det en vanlig kopia.
if git -C "$ROT" diff --quiet "$BASE_SHA" HEAD -- composer.lock && [ -d "$ROT/vendor" ]; then
    if cp -al "$ROT/vendor" "$ARBETE/vendor" 2>/dev/null; then
        for egen in composer autoload.php pestphp/pest/.temp; do
            rm -rf "${ARBETE:?}/vendor/$egen"
            if [ -e "$ROT/vendor/$egen" ]; then
                cp -r "$ROT/vendor/$egen" "$ARBETE/vendor/$egen"
            fi
        done
    else
        rm -rf "$ARBETE/vendor"
        cp -r "$ROT/vendor" "$ARBETE/vendor"
    fi
    composer dump-autoload --quiet --no-interaction --no-scripts
else
    composer install --prefer-dist --no-interaction --no-progress --quiet --no-scripts
fi

cp .env.example .env
php artisan key:generate --quiet

# Frontend byggs inte här. Ett test som läser public/build/manifest.json faller
# därför på basen, vilket räknas som rött - och rött är det förväntade utfallet,
# så ett falskt rött kan aldrig fälla den här kontrollen. Motsatsen, ett grönt
# test som borde varit rött, är den enda signal vi letar efter.
GRONA=()
ROTA=()
for fil in "${TESTER[@]}"; do
    echo "--- $fil"

    # Undantagsmarkören, se filhuvudet. Sökt i PR:ens version av filen, som
    # redan ligger i $ARBETE/$fil (kopierad ovan) - inte i basens.
    UNDANTAG="$(head -n 5 "$fil" | grep -m1 '^// rott-pa-basen: ' || true)"
    if [ -n "$UNDANTAG" ]; then
        MOTIVERING="${UNDANTAG#"// rott-pa-basen: "}"
        echo "::notice file=$fil::undantagen från röd-på-bas-kontrollen: $MOTIVERING"
        continue
    fi

    if php artisan test "$fil" > "$ARBETE/utfall.log" 2>&1; then
        if bara_vakter "$fil"; then
            echo "::notice file=$fil::filen innehåller bara vakter - alla nya testfall är markerade med '// vakt:' och ska vara gröna på basen."
            continue
        fi
        GRONA+=("$fil")
        echo "::error file=$fil::testet går igenom utan PR:ens implementation - det bevisar inget om acceptanskriteriet."
        tail -n 20 "$ARBETE/utfall.log"
    else
        echo "rött på basen, som det ska"
        ROTA+=("$fil")
    fi
done

# Testfall för testfall i de röda filerna, se filhuvudet. Bara en varning:
# utfallet ändrar inte exitkoden. Ett filter som inte hittar sitt testfall
# ("No tests found", t.ex. ett namn som kapats vid en escapad fnutt) räknas
# inte som grönt.
GRONA_FALL=0
for fil in "${ROTA[@]}"; do
    VAKTER="$(vakter_i "$fil")"
    while IFS= read -r namn; do
        [ -n "$namn" ] || continue
        # Vaktmarkerat testfall: grönt på basen med avsikt, se filhuvudet.
        VAKT="$(grep -F -- "$namn"$'\t' <<<"$VAKTER" | head -n1 || true)"
        if [ -n "$VAKT" ]; then
            echo "::notice file=$fil::vakt: testfallet $namn ska vara grönt på basen - ${VAKT#*$'\t'}"
            continue
        fi
        # testnamn() behåller fnuttarna runt namnet; filtret ska ha texten.
        namn="${namn#\'}"
        namn="${namn%\'}"
        if php artisan test "$fil" --filter="$(som_filter "$namn")" > "$ARBETE/fall.log" 2>&1 \
            && ! grep -q "No tests found" "$ARBETE/fall.log"; then
            GRONA_FALL=$((GRONA_FALL + 1))
            echo "::warning file=$fil::testfallet '$namn' går igenom på basen, utan PR:ens implementation. Filen är röd på grund av ett annat testfall, så det här bevisar inget om sitt kriterium - skärp det, eller markera det med '// vakt: <motivering>' på raden direkt ovanför om det med flit ska vara grönt på basen."
        fi
    done < <(nya_testnamn "$fil")
done
if [ "$GRONA_FALL" -gt 0 ]; then
    echo "$GRONA_FALL nytt/nya testfall i röda filer går igenom på basen - se varningarna ovan."
fi

if [ ${#GRONA[@]} -gt 0 ]; then
    # Sammanfattningen skrivs sist med flit: den som bara läser svansen av
    # utdatan - en agent vars felutskrift kapats - ska ändå få veta vad som
    # fälldes och vad som går att göra åt det.
    echo "::error::${#GRONA[@]} testfil(er) är gröna redan på baskommiten. Varje \"Klart när\"-punkt ska motsvaras av ett test som faller utan koden."
    echo "Fällda filer:"
    printf '  %s\n' "${GRONA[@]}"
    cat <<'RAD'
Vad du kan göra, per fil:
  - Nytt testfall som ska bevisa ett kriterium: skärp assertionen så att den
    faller utan din implementation. Byt den mot det nya beteendet, stryk den inte.
  - Ett nytt testfall som av goda skäl är grönt på basen (en ren testfix, en
    flytt): sätt `// rott-pa-basen: <motivering>` som första rad efter `<?php`.
  - En befintlig fil du bara behövde ändra för en ny signatur fälls inte - lägg
    inte till testfall i den som inte hör till issuen.
RAD
    exit 1
fi

echo "Alla ${#TESTER[@]} prövade testfiler är röda på basen eller undantagna."
