<?php

namespace App\Actions\Invitation;

use App\Actions\Audit\RecordAuditEvent;
use App\Exceptions\Api\ApiException;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Invitation;
use App\Models\Item;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

/**
 * Accepterar en inbjudan: inbjudan blir `accepted` och mottagaren får en
 * `container_access`-rad, allt i EN transaktion — se issue 10b § Beslut 8.
 *
 * Skrivningen bär fem regler värda egna tester (verifieringskravet,
 * engångsspärren, dubblettspärren, radens värden och det frusna
 * ägarkontot), vilket är precis tröskeln i
 * [[ADR-0024 Tunna controllers och actions]] för när en Action skrivs i
 * stället för kod i kontrollern. ADR:ns gissning att issue 10 inte skulle
 * behöva någon gäller 10a, som mycket riktigt klarade sig utan.
 *
 * Formen är instansklass med `handle()`, injicerad av containern, som
 * förlagan App\Actions\Auth\CreatesUserWithPersonalAccount.
 *
 * Sedan issue 111 skrivs `invitation.accepted` i samma transaktion
 * ([[ADR-0043 Tre loggar]] § Händelseloggen).
 *
 * Anropas efter App\Http\Requests\Invitation\InvitationTokenRequest::invitation(),
 * som redan bevisat att tokenet hör till den inloggade adressen, att
 * containern finns och att inbjudan är `pending` och inte utgången.
 */
class AcceptInvitation
{
    public function __construct(private readonly RecordAuditEvent $recordAuditEvent) {}

    /**
     * @param  Invitation  $invitation  Redan uppslagen och kontrollerad, med
     *                                  `container`-relationen laddad.
     * @param  User  $user  Den inloggade mottagaren.
     * @return Container Containern mottagaren nyss fick åtkomst till — se
     *                   § Beslut 10: klienten kände inte till den innan.
     *
     * @throws ApiException 403 `invitation.email_not_verified`, 422
     *                      `invitation.not_pending`.
     */
    public function handle(Invitation $invitation, User $user): Container
    {
        // § Beslut 6: verifieringskravet ([[ADR-0003 Åtkomstmodell]] —
        // "mottagaren måste skapa konto och verifiera sin e-post") kollas
        // i kod, inte med `verified`-middlewaret. Middlewaret svarar
        // `auth.forbidden` utan att säga varför, och då kan klienten inte
        // skicka användaren vidare till "verifiera din e-post".
        if (! $user->hasVerifiedEmail()) {
            throw ApiException::make('invitation.email_not_verified', [], 403);
        }

        return DB::transaction(function () use ($invitation, $user): Container {
            // Villkorad UPDATE, aldrig en läsning följd av en skrivning:
            // databasen serialiserar UPDATE-satser mot samma rad, så två
            // samtidiga accept-anrop kan aldrig båda lyckas. Samma spärr
            // som App\Support\Auth\MagicLinkBroker § Beslut 3.
            $accepted = Invitation::query()
                ->whereKey($invitation->getKey())
                ->where('status', 'pending')
                ->update(['status' => 'accepted']);

            if ($accepted !== 1) {
                throw ApiException::make('invitation.not_pending', [], 422);
            }

            // Kapplöpning mot App\Actions\Invitation\UpdateInvitation (issue
            // 430): modellen lästes in före den här transaktionen, och en
            // samtidig nivåändring kan ha hunnit committa mellan bindningen
            // och UPDATE:n ovan. Modellen i minnet bär då fortfarande den
            // nivå som gällde vid inläsningen, och åtkomsten nedan skulle
            // skapas med den: sänkte ägaren från `write` till `read` fick
            // mottagaren ändå `write`.
            //
            // Därför läses raden om med `lockForUpdate()` (SELECT ... FOR
            // UPDATE). Det är en låsande läsning, som alltid ser den senast
            // committade versionen av raden och väntar in en skrivare som
            // håller den — oberoende av transaktionens isoleringsnivå. En
            // vanlig läsning eller `refresh()` skulle under REPEATABLE READ
            // kunna ge en äldre ögonblicksbild. Den lästa modellen ersätter
            // `$invitation` i resten av actionen.
            $invitation = Invitation::query()
                ->whereKey($invitation->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $container = $invitation->container;

            // access_expires_at är när ÅTKOMSTEN dras in, inte när inbjudan
            // går ut ([[ADR-0003 Åtkomstmodell]] § Tillägg 2026-12-11 punkt
            // 2). Har datumet passerat nekas inbjudan som en utgången rad:
            // samma kod — `invitation.not_pending` — och samma plats i
            // transaktionen som statuskontrollen ovan, och ingen
            // `container_access` skapas. Undantaget rullar tillbaka
            // `accepted`-uppdateringen, så raden ligger kvar `pending`.
            if ($invitation->access_expires_at !== null && $invitation->access_expires_at->isPast()) {
                throw ApiException::make('invitation.not_pending', [], 422);
            }

            // § Beslut 8 punkt 2: finns redan en GILTIG åtkomst — samma
            // villkor som App\Policies\ContainerPolicy prövar, via
            // ContainerAccess::scopeValidFor() så de två aldrig glider
            // isär — skapas ingen andra rad. Inbjudan är ändå accepterad
            // och svaret är detsamma.
            //
            // `item_id`-villkoret (issue 72 § Beslut 7) är samma tillägg som
            // dubblettspärren i App\Http\Controllers\Api\ContainerAccessController::store()
            // fick, av samma skäl: utan det kan en itemsinbjudan inte
            // accepteras av någon som redan har en container-bred rad — och
            // det är just kombinationen ADR-0028 § Beslut regel 4 finns till
            // för ("read på containern, write på motorn").
            $harRedanAtkomst = ContainerAccess::query()
                ->where('container_id', $container->id)
                ->where('item_id', $invitation->item_id)
                ->validFor($user, $user->accounts->pluck('id')->values()->all())
                ->exists();

            if (! $harRedanAtkomst) {
                $access = $this->createAccess($invitation, $user);
            } else {
                $access = null;
            }

            // `invitation.accepted` i samma transaktion (issue 111,
            // [[ADR-0043 Tre loggar]] § Händelseloggen). Raden skrivs på BÅDA
            // grenarna: inbjudan är accepterad även när mottagaren redan hade
            // en giltig åtkomst — det är handlingen, inte accessraden, som
            // loggas. `meta` bär nivån, itemets ULID och, när den nya raden
            // har ett slutdatum, `expires_at` i samma ISO 8601-form som
            // App\Actions\Access\UpdateContainerAccess använder — aldrig
            // adressen (issue 40 § Beslut 10).
            //
            // `withTrashed()`: en itemsinbjudan kan ha mjukraderats mellan
            // utskicket och accepten, och raden ska då bära sitt item och inte
            // `null` — samma skäl som RevokeContainerAccess använder det.
            $item = $invitation->item_id === null
                ? null
                : Item::withTrashed()->whereKey($invitation->item_id)->first();

            $this->recordAuditEvent->handle(
                action: AuditLog::ACTION_INVITATION_ACCEPTED,
                account: $container->account,
                user: $user,
                container: $container,
                item: $item,
                subjectType: 'invitation',
                subjectUlid: $invitation->ulid,
                meta: array_merge([
                    'item' => $item?->ulid,
                    'level' => $invitation->level,
                ], $access?->expires_at === null ? [] : [
                    // Samma värdeform som App\Actions\Access\UpdateContainerAccess
                    // använder för `expires_at` i `meta.values`: ISO 8601.
                    'expires_at' => $access->expires_at->format(DateTimeInterface::ATOM),
                ]),
            );

            // § Beslut 11: ett `read_only` ägarkonto hindrar INTE accept.
            // Regel 4 spärrar skrivande i containern och det gör policyn
            // redan; att låsa accept vore en återvändsgränd — inbjudan
            // skulle gå ut utan att kunna besvaras.
            return $container;
        });
    }

    /**
     * Raden får exakt värdena i § Beslut 9: `kind = 'member'` (en inbjuden
     * person är fortfarande en medlem och individuell — `managed` är en
     * organisation och `guest` är tidsbegränsad, båda beviljas direkt via
     * 9b:s yta), och `granted_by_user_id` pekar på den som DELEGERADE, inte
     * på den som klickade.
     *
     * `expires_at` är inbjudans `access_expires_at`: ägaren kan ha satt ett
     * slutdatum redan när hon bjöd in, och mottagaren blir då medlem MED det
     * datumet ([[ADR-0003 Åtkomstmodell]] § Tillägg 2026-12-11 punkt 1–2).
     * `null` betyder tills vidare, precis som förut.
     *
     * `container_id`, `item_id` och `granted_by_user_id` sätts explicit på
     * instansen — de är medvetet uteslutna ur
     * App\Models\ContainerAccess#[Fillable]. `item_id` kopieras rakt av från
     * inbjudan (issue 72 § Beslut 7): en itemsinbjudan ger en itemrad, en
     * container-bred inbjudan ger en container-bred rad, och nivån följer med
     * oförändrad.
     */
    private function createAccess(Invitation $invitation, User $user): ContainerAccess
    {
        $access = new ContainerAccess([
            'grantee_type' => 'user',
            'grantee_id' => $user->id,
            'level' => $invitation->level,
            'kind' => 'member',
            'expires_at' => $invitation->access_expires_at,
        ]);
        // Ägarens tak för medlemmens agenter följer med inbjudan (issue 401,
        // [[ADR-0087 MCP-server för agenter]] Riktning 6). Utanför
        // `#[Fillable]` som resten av nycklarna ägaren sätter.
        $access->agent_level = $invitation->agent_level;
        $access->container_id = $invitation->container_id;
        $access->item_id = $invitation->item_id;
        $access->granted_by_user_id = $invitation->invited_by_user_id;
        $access->save();

        return $access;
    }
}
