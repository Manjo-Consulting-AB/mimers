#!/usr/bin/env bash
#
# Körs på servern, matad över SSH från GitHub Actions:
#   ssh HOST "bash -s -- /home/tony/mimers 2026-08-11-77bd02" < deploy/deploy.sh
#
# Motivering och kataloglayout: docs/Deploy/Pipeline.md
set -euo pipefail

APP="$1"          # t.ex. /home/tony/mimers
RELEASE="$2"      # katalognamn för den nya releasen
KEEP=5
NERE=0        # 1 medan sajten ligger i underhållsläge av den här utrullningen

DIR="$APP/releases/$RELEASE"

# Faller något efter att `down` har körts lyfter vi underhållsläget från den
# gamla releasen (storage är delat, så `up` därifrån räcker). Migrationerna är
# additiva, så den gamla koden klarar en halvvägs körd migrering. Funktionen
# avslutar inte själv: `set -e` ger skriptet dess felkod.
lyft_underhall() {
  if [ "$NERE" = "1" ] && [ -L "$APP/current" ]; then
    php "$APP/current/artisan" up || true
    echo "Utrullningen avbröts - underhållsläget lyft, föregående release ligger kvar." >&2
  fi
}
trap lyft_underhall ERR

# PHP-tillägget intl (App\Support\Sort\NameOrder använder Collator). Kontrollen
# ligger först: saknas tillägget har inget ändrats, den gamla releasen ligger
# orörd och underhållsläget har aldrig slagits på. Den prövar kommandoradens PHP.
if ! php -r 'exit(extension_loaded("intl") ? 0 : 1);'; then
  echo "FEL: PHP-tillägget intl saknas. Slå på det i panelens PHP Selector för rätt PHP-version och kör utrullningen igen." >&2
  exit 1
fi

mkdir -p "$DIR"
tar -xzf "$APP/incoming/$RELEASE.tar.gz" -C "$DIR"
rm "$APP/incoming/$RELEASE.tar.gz"

# delade resurser in i releasen
ln -sfn "$APP/shared/.env" "$DIR/.env"
rm -rf "$DIR/storage"
ln -sfn "$APP/shared/storage" "$DIR/storage"

# filleverans (issue 19b): bytena ligger i shared/storage/files, webbroten får
# en _protected-symlänk in i dem. Länken läggs per release — en ny
# releasekatalog har ingen — och före flippen av current nedan, så webbroten
# pekar aldrig på en release utan skydd. .htaccess-regeln kopieras från repot
# vid varje utrullning: en handpåläggning på servern skrivs över, och regeln
# kan inte glida isär mellan miljöerna.
mkdir -p "$APP/shared/storage/files"
ln -sfn "$APP/shared/storage/files" "$DIR/public/_protected"
# Skriv via en punktfil i samma katalog och byt med mv: cp trunkerar målet
# först, och ett avbrutet anrop lämnar datakatalogen utan regler medan förra
# releasen servar. mv är en rename inom samma filsystem och därmed atomiskt.
cp "$DIR/deploy/protected.htaccess" "$APP/shared/storage/files/.htaccess.ny"
mv -f "$APP/shared/storage/files/.htaccess.ny" "$APP/shared/storage/files/.htaccess"

cd "$DIR"

# Passport-nycklarna (issue 410, [[ADR-0087 MCP-server för agenter]] Riktning
# 17): OAuth-servern signerar med ett nyckelpar under storage/, och storage är
# symlänken till shared/storage ovan — nycklarna hamnar därför i den delade
# katalogen och överlever releasen. De skapas bara när BÅDA saknas. Finns en av
# dem rör vi ingenting: `passport:keys` skriver om båda, och en befintlig nyckel
# får aldrig bytas ut av en utrullning.
if [ ! -f "$APP/shared/storage/oauth-private.key" ] && [ ! -f "$APP/shared/storage/oauth-public.key" ]; then
  php artisan passport:keys
elif [ ! -f "$APP/shared/storage/oauth-private.key" ] || [ ! -f "$APP/shared/storage/oauth-public.key" ]; then
  echo "VARNING: bara en av Passport-nycklarna finns i $APP/shared/storage - rör den inte." >&2
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache

# underhållsläge på den nuvarande releasen
if [ -L "$APP/current" ]; then
  php "$APP/current/artisan" down --retry=30 || true
  NERE=1
fi

php artisan migrate --force

ln -sfn "$DIR" "$APP/current"
php "$APP/current/artisan" up
NERE=0

# notis i klockan om den nya versionen; ett fel här fäller aldrig en live-utrullning
php "$APP/current/artisan" changelog:announce || true

# städa
cd "$APP/releases"
ls -1dt */ | tail -n +$((KEEP + 1)) | xargs -r rm -rf

echo "Utrullad: $RELEASE"
