# ADR-0116 Känd webbläsare och Kom ihåg mig

**Status:** Antagen 2026-12-06 · Ändrar [[ADR-0104 Säkerhetslöften]] § 2 och § 10 · Upphäver issue 17:s *Ingen "kom ihåg mig"* · [[ADR-index]]

Tonys beslut 2026-12-06 efter en felrapport samma dag. Det som står som *utformat av Claude* har Tony ännu inte godkänt uttryckligen.

## Kontext

- Mejlet *New sign-in to Mimers* skickas när kombinationen av enhetsnamn och IP-grupp är ny för kontot ([[ADR-0104 Säkerhetslöften]] § 10). Felrapport 2026-12-06: mejlet kommer vid i stort sett varje inloggning, också från samma webbläsare.
- Orsaken är IP-gruppen. Den är en pseudonym för hela IP-adressen (`App\Support\Security\IpGroup`), och adressen byts hela tiden: IPv6 med privacy extensions får en ny adress ungefär varje dygn, mobilnät och många hemabonnemang ger ny IPv4 vid omanslutning, och wifi, 4G och VPN på samma enhet ger olika grupper. Koden gör det regeln säger. Felet sitter i regeln.
- Att släppa IP-gruppen och jämföra bara enhetsnamnet duger inte. *Chrome · Windows* är så vanligt att en angripare nästan aldrig skulle utlösa mejlet. Ett grövre IP-prefix löser IPv6 men inte mobilnät, och `IpGroup` delas med missbruksrapporten och får inte ändras utan ett eget beslut.
- En webbsession lever i 2 timmar utan aktivitet (`SESSION_LIFETIME`), och det finns ingen *Kom ihåg mig*. Issue 17 valde bort den uttryckligen och lämnade frågan till en ADR (`App\Models\User::$rememberTokenName`).

## Beslut

### 1. En kaka känner igen webbläsaren (Tony 2026-12-06)

Vid varje lyckad webbinloggning (lösenord, magisk länk och passkey) får webbläsaren kakan `mimers_device`: ett slumpvärde på 40 tecken, krypterat som Laravels andra kakor, `HttpOnly`, `Secure` och `SameSite=Lax`. Saknas kakan skapas ett nytt värde. Finns den behålls värdet, och livslängden förnyas till 12 månader, säkerhetsloggens lagringstid.

Kakan är inte bunden till en användare och bevisar ingenting. Den loggar inte in och ger ingen behörighet. Den är bara en igenkänning, och därför är den en *strictly necessary cookie* för säkerheten enligt integritetspolicyn § 6. Utloggning tar inte bort den.

### 2. Säkerhetsloggen sparar en pseudonym för kakan (utformat av Claude)

Inloggningsraden i `security_log` får kolumnen `device_key`: de sexton första hexatecknen av `hash_hmac('sha256', $värde, config('app.key'))`, samma form som `ip_group`. Kakans värde sparas aldrig. Inloggningar via API-token och andra rader utan kaka får `NULL`.

### 3. Känd webbläsare (Tony 2026-12-06)

En inloggning är känd när användaren har en tidigare lyckad inloggning (`auth.login` eller `auth.magic_link`) de senaste 12 månaderna med samma `device_key`. Då skickas inget mejl.

Saknar inloggningen `device_key`, eller finns ingen tidigare rad med samma nyckel, gäller den gamla regeln: samma enhetsnamn **och** samma IP-grupp räknas som känd. Det täcker API-token och webbläsare som rensat sina kakor. Den första inloggningen efter registreringen ger fortfarande inget mejl.

Den första inloggningen efter utrullningen saknar kakan och prövas med den gamla regeln, så den kan ge ett sista mejl. Den sätter kakan, och nästa inloggning är känd.

### 4. Kom ihåg mig (Tony 2026-12-06)

Inloggningen får rutan *Remember me*, som är urkryssad från början. Den finns där en webbsession skapas: på `/login` för lösenord och passkey, och på sidorna där den magiska länken eller koden bekräftas, alltså i den webbläsare som loggas in.

Med rutan ikryssad får webbläsaren Laravels remember-kaka. När sessionen gått ut loggas användaren in igen utan att skriva något. Utan rutan är allt som i dag.

### 5. Livslängden är 30 dagar (utformat av Claude)

Tony föreslog 7 dygn om praxis inte säger annat. Praxis är 30 dagar. NIST SP 800-63B anger 30 dagar som längsta tid mellan inloggningar på den lägsta nivån (AAL1), och de vanliga tjänsterna erbjuder *Remember me for 30 days*. 7 dygn är kortare än praxis, och då skulle rutan bli ett halvt löfte för den som loggar in en gång i veckan. Livslängden ställs i `config/auth.php` (`guards.web.remember`, i minuter) och kan kortas utan migrering.

### 6. En återställd session är ingen ny inloggning (utformat av Claude)

En session som remember-kakan återställt skriver ingen inloggningsrad i `security_log` och ger inget mejl. Den räknas inte som en färsk inloggning för betrodda kontakter, vilket `App\Listeners\RecordSessionLogin` redan säger. Den bär inte heller markeringen att den loggats in med passkey (`auth.method`). En container som kräver tvåfaktor ber därför om en ny inloggning med passkey, precis som när sessionen gått ut.

### 7. Att ta bort en session glömmer alla ihågkomna webbläsare (utformat av Claude)

Laravel har en remember-token per användare (`user.remember_token`), inte en per webbläsare. Därför byts den, så att alla remember-kakor slutar gälla, när:

- användaren tar bort en session på `/settings/security` ([[ADR-0104 Säkerhetslöften]] § 2),
- användaren byter lösenord,
- ett dödsfall bekräftas ([[ADR-0112 Konto efter dödsfall]]),
- `security:revoke-all` körs (för alla användare),
- användaren loggar ut. Det sköter Laravel själv.

Annars skulle en borttagen session komma tillbaka med nästa begäran från samma webbläsare. Den aktuella webbläsaren kan få logga in igen när sessionen gått ut. Det är priset för en token per användare.

En ihågkommen webbläsare vars session gått ut syns inte i listan över sessioner. Därför får `/settings/security` knappen *Sign out everywhere else*. Den tar bort alla andra sessioner och byter remember-token, och den skrivs i säkerhetsloggen som `auth.session_revoked` med `meta.scope = others`.

## Motivering

Kakan svarar på frågan mejlet ställer, *är det här en webbläsare du använt förut?*, utan att lita på något som byts av sig självt. Den gamla regeln finns kvar där kakan inte finns, så skyddet blir aldrig sämre än i dag. Kom ihåg mig är vad användare förväntar sig av en tjänst de besöker ofta, och priset för en token per användare är litet så länge varje väg som tar bort en session också byter den.

## Alternativ

- **Bara enhetsnamnet.** Valdes bort: för grovt, se Kontext.
- **IP-prefix (/24, /64).** Valdes bort: löser inte mobilnät, och `IpGroup` delas med missbruksrapporten.
- **En remember-token per webbläsare i en egen tabell.** Det skulle låta en enskild ihågkommen webbläsare tas bort. Valdes bort tills vidare: Laravels inbyggda token räcker när borttagning glömmer alla. Kan tas upp om användare saknar det.
- **7 dygn.** Se § 5.

## Konsekvenser

- `security_log` får kolumnen `device_key`, och `user` får `remember_token`. `App\Models\User::$rememberTokenName` tas bort.
- `/security` (`lang/en/pages/security.md`) säger att webbsessioner går ut efter 2 timmar utan aktivitet om man inte valt *Remember me*, som håller användaren inloggad i 30 dagar. Mejlet vid ny inloggning beskrivs som *a browser you have not used before*.
- Issue 17:s *Ingen "kom ihåg mig"* gäller inte längre.
