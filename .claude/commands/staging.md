---
description: Leverera main till staging - ändringsloggens post, taggen och en grön staging-körning
---

Leverera koden på `main` till staging. Du gör steg 1–3 i [Pipeline](docs/Deploy/Pipeline.md) § Releaseritualen och stannar där. Steg 4–6, releasen och produktionen, är Tonys. Reglerna och skälen står i Pipeline. Här står handgreppen och var du ska stanna.

Läs avsnittet först, och bara det:

```bash
grep -n '^## ' docs/Deploy/Pipeline.md                 # radnumren för § Releaseritualen och nästa rubrik
sed -n 'START,SLUTp' docs/Deploy/Pipeline.md
```

**Vid varje STOPP: stanna och rapportera vad du såg.** Gå aldrig runt en grind, en hook eller ett rött steg. Ändra inget annat än posten under `resources/changelog/`.

## 1. Utgångsläget

```bash
git switch main && git pull --ff-only && git fetch --tags origin
git status --short
FORRA=$(git tag -l 'v*' --sort=-v:refname | head -1); echo "$FORRA"
git log --format=%s "$FORRA..origin/main"
```

**STOPP** om `git status` visar ändringar, eller om loggen är tom: då finns inget att leverera.

## 2. Milstolparna är stängda

En PR vars rubrik börjar med `Fix #NN: Issue NNN:` hör till en milstolpe, och milstolpen är en fil under `docs/Backlog/`. Varje GitHub-issue i filen ska vara stängd:

```bash
git log --format=%s "$FORRA..origin/main" | grep -oE '^Fix #[0-9]+: Issue [0-9]+' | grep -oE '[0-9]+$' \
  | while read -r n; do grep -lE "^### $n\. " docs/Backlog/*.md; done | sort -u \
  | while IFS= read -r f; do grep -oE 'GitHub #[0-9]+' "$f" | grep -oE '[0-9]+' \
      | while read -r g; do echo "$f #$g $(gh issue view "$g" --json state -q .state)"; done; done
```

Varje rad ska sluta på `CLOSED`. En öppen issue som inte står i någon av filerna hindrar inte leveransen.

**STOPP** om en rad slutar på `OPEN`. Då är milstolpen inte klar. Rapportera filen och numret.

## 3. Användartexterna

- **Issues i en milstolpe:** raden `**Användartext:**` under varje issue i filen (`grep -n '^### \|Användartext' "docs/Backlog/FIL.md"`).
- **PR:er utan `Issue NNN` i rubriken** finns bara på GitHub. Läs issuen med `gh issue view NN --json body,comments` och leta efter `Användartext`. Saknas raden och märks ändringen för användaren: skriv en rad i samma form och säg det i PR-kroppen. Annars är ändringen intern.
- `—` betyder internt arbete och är inget råmaterial till posten.

Hur texterna blir en post står i [ADR-0106](docs/ADR/ADR-0106%20%C3%84ndringsloggen.md) § Tillägg 2026-12-26, hur en post skrivs. Skriv ner varje användartext med sitt slag; versionen och posten utgår från listan.

## 4. Versionen

Minor om någon användartext i releasen har slaget `new` (`v0.73.1` → `v0.74.0`), annars patch (`v0.73.1` → `v0.73.2`). Det gäller även när texten utelämnas ur posten. Slaget går inte att läsa ur postens rubriker.

## 5. Posten

**STOPP** om sessionen körs med Sonnet eller Haiku. Skriv inte posten; be Tony byta till den starkaste tillgängliga modellen och fortsätt härifrån.

Läs tillägget, och bara det:

```bash
F="docs/ADR/ADR-0106 Ändringsloggen.md"
grep -n '^## ' "$F"                                    # radnumren för tillägget och nästa rubrik
sed -n 'START,SLUTp' "$F"
```

```bash
V=vX.Y.Z
git switch -c "changelog-$V" origin/main
date -u +%F                                             # datumet i posten
```

Skriv `resources/changelog/$V.md` efter tilläggets regler och format. Varje release har en fil, också en tyst.

```bash
php artisan test --filter=AndringsloggTest              # prövar det som går att räkna
git add "resources/changelog/$V.md"
git commit -m "Ändringslogg $V"
git push -u origin "changelog-$V"
gh pr create --base main --title "Ändringslogg $V" --body-file KROPP.md
gh pr checks --watch
```

Skriv i PR-kroppen vilka milstolpar och GitHub-issues som ingår, vilka användartexter som utelämnats ur posten (så att Tony ser urvalet när hen mergar) och varje användartext du själv skrivit. Lägg ingen `Closes`-rad.

**STOPP** när CI är grön. Säg till Tony att PR:en väntar på merge, och merga inte själv. Fortsätt först när `gh pr view --json state -q .state` ger `MERGED`.

## 6. Taggen

```bash
git switch main && git pull --ff-only
git cat-file -e "origin/main:resources/changelog/$V.md" && echo posten finns
SHA=$(git rev-parse origin/main)
git tag "$V" "$SHA"
git push origin "$V"
```

**STOPP** om posten inte finns på `origin/main`. Då fäller `staging.yml` taggen.

En tagg pushas en gång. Ta inte bort den och flytta den inte när den väl är pushad.

## 7. Staging är grön

```bash
gh run list --workflow staging.yml -L 5 --json databaseId,headSha,status,conclusion \
  -q "[.[] | select(.headSha==\"$SHA\")][0]"
gh run watch RUN_ID --exit-status
curl -sS -o /dev/null -w "%{http_code}\n" --max-time 15 https://staging.mimers.app
```

Steget är klart när körningen har `conclusion: success` och `curl` ger `200`. Får `curl` timeout från din maskin, skriv det i rapporten. Den gröna körningen räcker då.

**STOPP** om körningen blir röd. Hämta felet med `gh run view RUN_ID --log-failed | tail -50` och rapportera det. Tagga inte om, och kör inte om jobbet.

## 8. Rapportera och sluta

Rapportera versionen, SHA:n, id:t för staging-körningen och vad `curl` gav. Publicera ingen release. `gh release create` är utrullningen till produktionen och görs av Tony (Pipeline steg 5).
