<?php

namespace App\Models;

use Database\Factories\SecurityLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Säkerhetsloggens rad — systemets anteckning om missbruk, intrång och
 * olagligt innehåll, se [[ADR-0043 Tre loggar]] § Säkerhetsloggen och issue
 * 113. Den ENDA vägen in är App\Actions\Security\RecordSecurityEvent, så
 * allt är UTESLUTET ur `#[Fillable]` och sätts explicit av actionen — samma
 * resonemang som App\Models\AuditLog.
 *
 * **Ingen rå IP-adress, ingen rå webbläsarsträng och inget kakvärde finns i
 * den här modellen.** `ip_group` är pseudonymen App\Support\Security\IpGroup
 * räknar fram ur `config('app.key')`, `device_key` är pseudonymen för kakan
 * `mimers_device` (App\Support\Security\DeviceCookie) och `device_name` är
 * webbläsarsträngen tolkad till ett kort namn av
 * App\Support\Security\DeviceName. Tolkningen sker i actionen, innan raden
 * skrivs; strängen, adressen och kakans värde kastas.
 *
 * `device_key` är nullbar: API-inloggningar och misslyckade inloggningar har
 * ingen kaka, och rader som skrivs från kommandoraden har ingen webbläsare.
 *
 * Ingen `updated_at` och ingen `deleted_at`: en logg som kan ändras är inget
 * bevis, och en rad tas bort hel eller inte alls — av gallringen i issue 115,
 * tolv månader efter `created_at`.
 *
 * `action` är ett ÖPPET namnrum, som `audit_log.action`: konstanterna nedan
 * finns så att anroparna aldrig stavar en sträng, men `action`-kolumnen har
 * inget CHECK-villkor och fler händelser kan komma utan en migrering.
 *
 * `meta` bär data om händelsen — nivåer, antal, ULID:er — och **aldrig ett
 * lösenord, en kod eller ett token, inte ens hashad**, och aldrig en
 * e-postadress (issue 113).
 */
#[Fillable([])]
class SecurityLog extends Model
{
    /** @use HasFactory<SecurityLogFactory> */
    use HasFactory;

    /**
     * Tabellen heter `security_log`, inte Eloquents standardplural.
     */
    protected $table = 'security_log';

    /**
     * Säkerhetsloggen har ingen `updated_at` — se klassdocblocket.
     */
    public const UPDATED_AT = null;

    /**
     * En lyckad inloggning — lösenord eller magic link, webben eller API:t.
     */
    public const ACTION_LOGIN = 'auth.login';

    /**
     * En misslyckad inloggning: fel uppgifter, eller fel engångskod. Raden
     * bär användaren när adressen finns och ingen användare när den inte
     * gör — **aldrig adressen** någon försökte logga in med.
     */
    public const ACTION_LOGIN_FAILED = 'auth.login_failed';

    /**
     * Ett inlöst magic link. Raden skrivs när inloggningen fullbordas, inte
     * när länken öppnas: ett konto med bekräftad tvåfaktor loggar inte in
     * förrän koden är prövad (issue 80).
     */
    public const ACTION_MAGIC_LINK = 'auth.magic_link';

    /**
     * Tvåfaktor slogs på — den bekräftade aktiveringen, inte den påbörjade.
     */
    public const ACTION_TOTP_ENABLED = 'auth.totp_enabled';

    /**
     * Tvåfaktor slogs av.
     */
    public const ACTION_TOTP_DISABLED = 'auth.totp_disabled';

    /**
     * Nya återställningskoder utfärdade. Kodsatsen själv finns inte i raden.
     */
    public const ACTION_RECOVERY_CODES = 'auth.recovery_codes';

    /**
     * Supporten stängde av tvåfaktorn med `support:reset-two-factor`
     * ([[ADR-0140 Supportens kommandon]] § 3). Skrivs av App\Actions\Support\
     * ResetTwoFactor. `meta` bär handläggarens namn (`by`) och antalet
     * raderade passkeys (`passkeys_removed`) — aldrig en adress.
     */
    public const ACTION_TWO_FACTOR_RESET = 'auth.two_factor_reset';

    /**
     * Ett lösenordsbyte begärdes (issue 140).
     *
     * **Raden skrivs när begäran tas emot, inte när bytet sker.** Ett
     * obekräftat byte är den händelse som är värd att upptäcka: ett kapat
     * konto som försöker sätta ett nytt lösenord syns här, innan länken i
     * mejlet hunnit öppnas. `meta` bär bara `had_password`, alltså om ett
     * lösenord fanns FÖRE begäran — **varken lösenordet, hashen, koden eller
     * tokenet finns i raden** ([[ADR-0043 Tre loggar]] § Säkerhetsloggen).
     */
    public const ACTION_PASSWORD_CHANGE_REQUESTED = 'auth.password_change_requested';

    /**
     * Lösenordet byttes — eller sattes för första gången av ett konto som
     * bara använt magic link (issue 129).
     *
     * **`meta` säger bara `had_password`**, alltså om ett lösenord fanns
     * FÖRE bytet. Sedan issue 140 räknas fältet vid BEKRÄFTELSEN: bytet sker
     * först när länken i mejlet öppnas (App\Actions\Account\
     * ConfirmPasswordChange), och raden beskriver den skrivningen. Varken det
     * gamla eller det nya lösenordet, hashen, koden eller tokenet finns i
     * raden — samma regel som för tvåfaktorraderna ovan.
     */
    public const ACTION_PASSWORD_CHANGED = 'auth.password_changed';

    /**
     * En passkey lades till (issue 549 · [[ADR-0105 Passkeys]] § 4). `meta`
     * bär bara passkeyns namn; raden har enhetsnamnet som alla andra rader.
     * Aldrig credential-id, publik nyckel eller något annat nyckelmaterial.
     */
    public const ACTION_PASSKEY_ADDED = 'auth.passkey_added';

    /**
     * En passkey togs bort (issue 549). Samma innehåll som ovan.
     */
    public const ACTION_PASSKEY_REMOVED = 'auth.passkey_removed';

    /**
     * Ett adressbyte begärdes (issue 130).
     *
     * **Raden skrivs när begäran tas emot, inte när bytet sker.** Ett
     * obekräftat byte är den händelse som är värd att upptäcka: ett kapat
     * konto som försöker flytta adressen syns här, innan den nya adressen
     * hunnit bekräftas. Ingen adress finns i `meta`, varken den gamla eller
     * den nya — raden ska inte bli en kopia av det den beskriver.
     */
    public const ACTION_EMAIL_CHANGE_REQUESTED = 'auth.email_change_requested';

    /**
     * Ett adressbyte genomfördes (issue 130). `meta` är tom — ingen adress
     * finns i raden, se konstanten ovan.
     */
    public const ACTION_EMAIL_CHANGED = 'auth.email_changed';

    /**
     * En inbjudan skickades.
     */
    public const ACTION_INVITATION_CREATED = 'invitation.created';

    /**
     * En export beställdes.
     */
    public const ACTION_EXPORT_REQUESTED = 'export.requested';

    /**
     * En färdig export hämtades.
     */
    public const ACTION_EXPORT_DOWNLOADED = 'export.downloaded';

    /**
     * En kontoexport beställdes (issue 1702 · ADR-0098 § 7). Exporten lämnar
     * ut hela kontot på en gång, så en kapad session ska synas här. `meta`
     * bär bara exportens ULID.
     */
    public const ACTION_ACCOUNT_EXPORT_REQUESTED = 'account.export_requested';

    /**
     * En webhook skapades.
     */
    public const ACTION_WEBHOOK_CREATED = 'webhook.created';

    /**
     * En webhook togs bort.
     */
    public const ACTION_WEBHOOK_DELETED = 'webhook.deleted';

    /**
     * Lagringen tömdes — bilagorna flyttades till papperskorgen.
     */
    public const ACTION_STORAGE_EMPTIED = 'storage.emptied';

    /**
     * En fil hämtades ur en container användaren inte äger. **Den enda
     * läsning som loggas** ([[ADR-0043 Tre loggar]] § Säkerhetsloggen): det
     * är genom nedladdningen innehåll lämnar sin ägare.
     */
    public const ACTION_ATTACHMENT_DOWNLOADED = 'attachment.downloaded';

    /**
     * En rättslig spärr sattes (issue 112).
     */
    public const ACTION_LEGAL_HOLD_PLACED = 'legal_hold.placed';

    /**
     * En rättslig spärr hävdes (issue 112).
     */
    public const ACTION_LEGAL_HOLD_LIFTED = 'legal_hold.lifted';

    /**
     * En rättslig spärr markerades som tystnadsbelagd (issue 1693). `meta`
     * bär `case_number`.
     */
    public const ACTION_LEGAL_HOLD_CONFIDENTIAL = 'legal_hold.confidential';

    /**
     * En person raderade sig själv (issue 144 · [[ADR-0045 Radering av konto
     * och person]] § Beslut 3). Skrivs av App\Actions\User\DeleteUser, före
     * commit i samma transaktion som raderingen.
     *
     * **Den sista raden om personen, och den bär ingen e-postadress.**
     * `user_id` står i kolumnen och i `meta` tillsammans med antalet konton
     * som raderades och antalet som lämnades — kolumnen är en identifierare
     * utan främmande nyckel, så raden överlever sin person och gallras som
     * vanligt efter tolv månader ([[ADR-0043 Tre loggar]] § Säkerhetsloggen).
     */
    public const ACTION_USER_DELETED = 'user.deleted';

    /**
     * En person bad om att bli raderad (issue 145 · [[ADR-0045 Radering av
     * konto och person]] § Beslut 3). Skrivs av App\Actions\User\
     * RequestUserDeletion, före commit i samma transaktion som raden i
     * `user_deletion`.
     *
     * **Begäran och raderingen är två rader, inte en.** Den här skrivs när
     * mejlet går ut och personen fortfarande finns; `user.deleted` ovan
     * skrivs först när länken öppnas. En begäran som aldrig bekräftas lämnar
     * alltså ett spår — och det är skillnaden mellan ett försök och en
     * genomförd radering.
     *
     * `meta` är tom: raden bär `user_id` i kolumnen, och det finns ingenting
     * mer att säga om en begäran som ännu inte gjort något.
     */
    public const ACTION_USER_DELETION_REQUESTED = 'user.deletion_requested';

    /**
     * En betrodd kontakt lades till eller ändrades (issue 588 · [[ADR-0112
     * Konto efter dödsfall]] § 2). Skrivs av App\Actions\TrustedContact\
     * AddTrustedContact och App\Actions\TrustedContact\UpdateTrustedContact,
     * i samma transaktion som raden.
     *
     * `meta` bär kontaktens ULID, omfång, behörighet och väntetid — **aldrig
     * adressen inbjudan gick till och aldrig tokenet**.
     */
    public const ACTION_TRUSTED_CONTACT_ADDED = 'trusted_contact.added';

    /**
     * En betrodd kontakt togs bort, eller kontakten avböjde (issue 588).
     * Skrivs av App\Actions\TrustedContact\RevokeTrustedContact.
     *
     * `meta.reason` säger vilken väg det var; adressen och tokenet finns
     * aldrig i raden, av samma skäl som ovan.
     */
    public const ACTION_TRUSTED_CONTACT_REMOVED = 'trusted_contact.removed';

    /**
     * En betrodd kontakt har begärt åtkomst (issue 589 · [[ADR-0112 Konto
     * efter dödsfall]] § 3). Skrivs av App\Actions\TrustedContact\
     * RequestTrustedContactAccess i samma transaktion som raden.
     *
     * Raden bär kontot begäran gäller och personen som begärde — "hos båda"
     * i ADR:ens mening. `meta` bär kontaktens och begärans ULID, omfång,
     * behörighet och väntetid, **aldrig adressen**.
     */
    public const ACTION_TRUSTED_CONTACT_REQUESTED = 'trusted_contact.requested';

    /**
     * Användaren nekade begäran (issue 589 · ADR-0112 § 3). Skrivs av
     * App\Actions\TrustedContact\RejectTrustedContactRequest.
     *
     * `meta` bär begärans och kontaktens ULID, inte ett skäl: en nekad
     * begäran är ett svar, inte en anmälan.
     */
    public const ACTION_TRUSTED_CONTACT_REJECTED = 'trusted_contact.rejected';

    /**
     * Begäran verkställdes (issue 589 · ADR-0112 § 5). Skrivs av
     * App\Actions\TrustedContact\ExecuteTrustedContactRequest.
     *
     * `meta` bär begärans och kontaktens ULID, behörigheten och containrarna
     * som överläts respektive öppnades för läsning.
     */
    public const ACTION_TRUSTED_CONTACT_EXECUTED = 'trusted_contact.executed';

    /**
     * En person gick med i en familj i Pro+ (issue 794 · [[ADR-0128 Pro+
     * Familj]] § Utformat av Claude). Skrivs av App\Actions\Family\
     * AcceptFamilyInvitation i samma transaktion som medlemsraden.
     *
     * `meta` bär medlemsradens, betalarkontots och inbjudans ULID — **aldrig
     * adressen och aldrig tokenet**.
     */
    public const ACTION_FAMILY_MEMBER_JOINED = 'family.member_joined';

    /**
     * En medlem lämnade eller togs bort ur en familj (issue 794). Skrivs av
     * App\Actions\Family\EndFamilyMembership, det enda stället där en
     * `family_member`-rad tas bort.
     *
     * `meta.reason` säger vilken väg det var (`left`, `removed`, `plan_ended`
     * eller `account_deleted`), och `meta` bär medlemsradens och betalarens
     * ULID. Aldrig adressen.
     */
    public const ACTION_FAMILY_MEMBER_LEFT = 'family.member_left';

    /**
     * En agent anslöts — ett nytt godkännande, eller samma klient som
     * ansluter på nytt, se [[ADR-0087 MCP-server för agenter]] Riktning 12 och
     * issue 400. Skrivs av App\Actions\Agent\ConnectAgent.
     *
     * `meta` bär agentens ULID och namn och aldrig ett token.
     */
    public const ACTION_AGENT_CONNECTED = 'agent.connected';

    /**
     * En ny klient ersatte en befintlig agent: raden behöll namn, rättigheter
     * och paus, och den gamla klientens tokens återkallades. Skrivs av
     * App\Actions\Agent\ConnectAgent.
     */
    public const ACTION_AGENT_REPLACED = 'agent.replaced';

    /**
     * En agent kopplades bort och raden raderades med sina tokens. Skrivs av
     * App\Actions\Agent\DisconnectAgent — från `/settings/agents` (issue 407)
     * eller från mejlets signerade länk (issue 400).
     */
    public const ACTION_AGENT_DISCONNECTED = 'agent.disconnected';

    /**
     * En agent pausades från `/settings/agents` (issue 407, Riktning 12).
     * Skrivs av App\Actions\Agent\SetAgentPaused, bara när tillståndet
     * faktiskt ändrades. `meta` bär agentens ULID och namn.
     */
    public const ACTION_AGENT_PAUSED = 'agent.paused';

    /**
     * En pausad agent återupptogs. Skrivs av App\Actions\Agent\SetAgentPaused.
     */
    public const ACTION_AGENT_RESUMED = 'agent.resumed';

    /**
     * Agentens rättigheter på kontot ändrades (issue 416 · [[ADR-0087
     * MCP-server för agenter]] Riktning 12, uppföljning 2026-11-18). Skrivs av
     * App\Actions\Agent\UpdateAgentAccountGrants.
     *
     * **En rad per anrop, och bara när något ändrades.** Ändringar i en
     * container står i händelseloggen; den här raden gäller kontot, dit
     * ingen container hör. `meta` bär agentens ULID, gamla och nya nivån per
     * ändrad grupp (`null` = ingen rad), `create_containers` när den
     * ändrades och antalet containerrader som sänktes — ingen fritext, inga
     * containernamn och inga e-postadresser.
     */
    public const ACTION_AGENT_GRANTS_CHANGED = 'agent.grants_changed';

    /**
     * Användaren loggade ut en av sina andra webbsessioner från
     * `/settings/security` ([[ADR-0104 Säkerhetslöften]] § 2). Raden bär
     * enhetsnamn och IP-grupp för den raderade sessionen, som den visades —
     * `meta` är tom, och varken sessions-id eller hash finns i raden.
     */
    public const ACTION_SESSION_REVOKED = 'auth.session_revoked';

    /**
     * Ett meddelande skickades till alla kontoägare med `owners:notify`
     * (issue 546 · [[ADR-0104 Säkerhetslöften]] § 6). Skrivs av
     * App\Console\Commands\OwnersNotify, en gång per körning som skickar.
     *
     * `meta` bär `kind`, antalet mottagare och filens SHA-256 — aldrig
     * innehållet och aldrig en adress. Ingen `user_id` och inget `account_id`:
     * händelsen rör alla konton och sätts från kommandoraden.
     */
    public const ACTION_OWNERS_NOTIFIED = 'system.owners_notified';

    /**
     * Varje inloggning gjordes ogiltig med `security:revoke-all` (issue 548 ·
     * [[Incidentplan]] steg 2). Skrivs av App\Console\Commands\SecurityRevokeAll.
     *
     * `meta` bär antalet raderade rader per tabell — `sessions`,
     * `personal_access_tokens`, `oauth_access_tokens`, `oauth_refresh_tokens` —
     * plus `remember_tokens` (antalet användare vars remember-token
     * nollställdes, M126 · 623) — och aldrig ett id eller ett token. Ingen
     * `user_id` och inget `account_id`: händelsen rör alla konton.
     */
    public const ACTION_REVOKE_ALL = 'system.revoke_all';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Kontot händelsen rör — ägarkontot för containern en nedladdning kom
     * ur, kontot en spärr sattes på, eller kontot användaren handlade i.
     * Null för en misslyckad inloggning mot en adress som inte finns.
     *
     * Kolumnen är en identifierare utan främmande nyckel (se migrationen),
     * som `audit_log.account_id`, men relationen finns för den som läser en
     * rad för hand.
     *
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Användaren som handlade. Null när ingen är känd: en misslyckad
     * inloggning mot en adress som inte finns, och den rättsliga spärren,
     * som sätts från kommandoraden utan en inloggad användare.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
