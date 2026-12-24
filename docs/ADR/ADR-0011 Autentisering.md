# ADR-0011 Autentisering

**Status:** Antagen 2026-08-03 · Ändrad av [[ADR-0020 Plattformsidentitet och frontendgräns]] på punkten om vilka domäner cookie-läget gäller · Ändrad av [[ADR-0021 Frontendteknik]] på punkten om vad webbfrontenden använder · Uppföljning 2026-09-26 om lösenordsbytet · Ändrad av [[ADR-0105 Passkeys]] på punkten om vilka vägar in som finns (en tredje) · Ändrad av [[ADR-0137 Vägen in]] på punkterna om när webbens konton skapas och vem som får en inloggningslänk · [[ADR-index]]

## Kontext

En webbfrontend ligger på samma origin som API:et, plus B2B-kunder som vill nå API:et direkt och mobilappar i förlängningen. Klienterna är alltså av två slag: en webbläsare på produktens egen domän, och allt annat.

## Beslut

**Laravel Sanctum i två lägen:**

- **Cookie-läge** för webbklienter som anropar `/api` från webbläsaren. HttpOnly, CSRF-skydd, inga tokens i JavaScript. Frontenden ligger på samma origin som API:et, så cookien är förstaparts utan konstruktioner — se [[ADR-0020 Plattformsidentitet och frontendgräns]]. Med frontendvalet i [[ADR-0021 Frontendteknik]] gör webben inte det: den kör på Laravels sessionsguard med CSRF, och cookie-läget står oanvänt tills en klient behöver det.
- **Personal access tokens** för B2B-integrationer och framtida mobilappar.

**Lösenord som primär inloggning, magic link som alternativ.** TOTP-tvåfaktor tillgängligt.

OAuth2 införs först den dag en tredjepart bygger mot API:et.

## Motivering

Cookie-läget är säkrare för webbfrontenden — en token i `localStorage` är en token som kan stjälas via XSS. Bearer-tokens behövs ändå för det som inte är en webbläsare på egen domän, och det är dem mobilapparna kommer att använda.

Magic links passar användningsmönstret ovanligt bra, men gör e-postleveransen inloggningskritisk. Att ha båda vägarna in betyder att ett leveransproblem hos e-postleverantören inte låser ute alla kunder samtidigt.

TOTP är särskilt viktigt för B2B: ett varv sitter på hundra kunders dokumentation.

Social inloggning valdes bort tills vidare — den sänker registreringströskeln men lägger till beroenden och krånglar till organisationskontona.

## Konsekvenser

- `password_hash` får vara NULL för användare som bara använder magic link.
- E-postverifiering krävs innan en användare kan ta emot delning. Alla som läser något i systemet ska vara identifierade. Se [[ADR-0003 Åtkomstmodell]].
- Magic link-tokens lagras som hash, är engångs, kortlivade och bundna till e-postadressen.
- `last_active_at` uppdateras av **API-anrop från vilken klient som helst**, inte bara inloggning — annars raderar livscykeln i [[ADR-0009 Kvoter och livscykel]] aktiva användare.
- Inloggningsförsök och magic link-utskick måste rate-limitas per adress och per IP.
- B2B-personalkonton loggar in som vanliga användare kopplade till organisationskontot via `account_user`. SSO ligger långt fram och behövs inte för ett varv.

## Alternativ

**Enbart magic links.** Bäst UX för ett sällananvänt system. Valdes bort — gör e-postleveransen till enda vägen in.

**Enbart lösenord.** Enklast. Valdes bort — säsongsmönstret garanterar många glömda lösenord.

**Google- och Apple-inloggning.** Uppskjutet, inte avfärdat.

## Uppföljning 2026-09-26 — att byta lösenord

**Ett lösenordsbyte kräver inte det nuvarande lösenordet. Det kräver att användaren når sin adress.** Bytet begärs i inställningarna och träder i kraft först när en länk i ett mejl till `user.email` öppnas. Har kontot tvåfaktor påslagen krävs fortfarande en giltig kod när bytet begärs.

Issue 129 byggde bytet med det nuvarande lösenordet som återautentisering. Det stängde den enda vägen ut för den som glömt sitt lösenord: hon kan logga in med magic link, men sedan inte byta. Säsongsmönstret som motiverar magic link under § Alternativ garanterar att det händer ofta. Att bara ta bort kravet valdes bort. Då räcker en kapad session för att sätta ett lösenord, och därefter uppfyller angriparen e-postbytets lösenordskrav och kan flytta kontot. Mejlbekräftelsen stänger båda: den som sitter i sessionen kan begära, men bara den som når brevlådan kan genomföra.

**E-postbytet kräver fortfarande det nuvarande lösenordet**, se [[M20 Kontot]] § 130. Där är det inkorgen som byts, och den kan inte vara beviset. Se [[M20 Kontot]] § 140.

## Uppföljning 2026-09-26 — webben räknas som aktivitet

**`UpdateLastActiveAt` sitter nu i både `api`- och `web`-gruppen**, så att också den som bara använder webben räknas som aktiv. Motiveringen står i [[ADR-0009 Kvoter och livscykel]] § Uppföljning 2026-09-26 — webben räknas som aktivitet, som också bär den gällande formuleringen.
