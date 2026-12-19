<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Family\EndFamilyMembership;
use App\Actions\Family\InviteFamilyMember;
use App\Actions\Family\ResolveFamilyAccount;
use App\Actions\Family\RevokeFamilyInvitation;
use App\Actions\Family\UpdateFamilyMemberCap;
use App\Actions\Plan\ReadPlanUsage;
use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\InviteFamilyMemberRequest;
use App\Http\Requests\Settings\UpdateFamilyMemberCapRequest;
use App\Models\Account;
use App\Models\FamilyInvitation;
use App\Models\FamilyMember;
use App\Models\UsageCounter;
use App\Models\User;
use App\Support\Frontend\ApiErrorTranslator;
use App\Support\Plan\FamilyPool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Betalarens och medlemmens familjehandlingar under `/settings/family` — se
 * [[ADR-0128 Pro+ Familj]] § Utformat av Claude och [[Planer och kvoter]]
 * § family_member (issue 794).
 *
 * **Sidan `/settings/family` ritades i issue 796.** Vyn har tre lägen,
 * `payer`, `member` och `none`, och servern väljer läget: betalaren är kontot
 * vars egen plan har `family_members` över 0, medlemmen är kontot som
 * `FamilyPool::billingAccount()` pekar mot en annan betalare för, och alla
 * andra ser förklaringen med länken till planvyn (Pro-funktioner som teaser).
 *
 * **Siffrorna räknas inte här** (issue 796 · Beslut 2 och 5). Pottens
 * förbrukning, gränserna och de färdigformaterade bytena kommer ur
 * App\Actions\Plan\ReadPlanUsage, familjens konton och taket ur
 * App\Support\Plan\FamilyPool, och per person ur
 * UsageCounter::usedBytes(). Gränsen `limits.family_members` och
 * `limits.storage_bytes` läses ur kontots gällande plan — samma plan som
 * kvotprövningen använder — så vyn aldrig bär ett eget fyra eller 50 GB.
 *
 * **Bara betalaren hanterar familjen.** En medlem som försöker bjuda in,
 * draga tillbaka en inbjudan, ändra ett tak eller ta bort en medlem får 403.
 * Rader och inbjudningar som hör till en annan betalare är osynliga och ger
 * 404 — samma avvägning som App\Http\Controllers\Settings\
 * TrustedContactController gör.
 *
 * **Webben översätter felkoderna.** Actions kastar `ApiException` med stabila
 * koder; här blir de ett formulärfel på `family` genom
 * App\Support\Frontend\ApiErrorTranslator.
 */
class FamilyController extends Controller
{
    /**
     * Byte i takvalen som vyn erbjuder — samma lista för en medlems tak och
     * för en ny inbjudans tak. Bytena formateras här så att vyn inte bär
     * några tal (issue 796 · Beslut 5).
     *
     * @var list<int>
     */
    private const CAP_OPTION_BYTES = [
        1024 ** 3,
        5 * 1024 ** 3,
        10 * 1024 ** 3,
        25 * 1024 ** 3,
    ];

    /**
     * GET /settings/family — betalarens, medlemmens eller förklaringens vy.
     */
    public function index(
        Request $request,
        ResolveFamilyAccount $resolveAccount,
        ReadPlanUsage $readPlanUsage,
        FamilyPool $pool,
    ): Response {
        /** @var User $user */
        $user = $request->user();

        $account = $resolveAccount->handle($user);

        $plan = $account->currentPlan();
        $familyMembersLimit = $plan->planLimit('family_members');
        $storageLimit = $plan->planLimit('storage_bytes');

        $limits = [
            'family_members' => is_int($familyMembersLimit) ? $familyMembersLimit : 0,
            'storage_bytes' => is_int($storageLimit) ? $storageLimit : null,
        ];

        $billingAccount = $pool->billingAccount($account);

        if (! $billingAccount->is($account)) {
            return $this->memberView($account, $billingAccount, $limits, $readPlanUsage, $pool);
        }

        $ownFamilyLimit = $account->ownPlan()->planLimit('family_members');

        if (! is_int($ownFamilyLimit) || $ownFamilyLimit <= 0) {
            return Inertia::render('Settings/Family', [
                'view' => 'none',
                'limits' => $limits,
            ]);
        }

        return $this->payerView($account, $limits, $readPlanUsage);
    }

    /**
     * POST /settings/family/invitations — bjud in en person.
     */
    public function storeInvitation(
        InviteFamilyMemberRequest $request,
        ResolveFamilyAccount $resolveAccount,
        InviteFamilyMember $inviteFamilyMember,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $account = $resolveAccount->handle($user);

        abort_if($account->familyMembership()->exists(), 403);

        $data = $request->invitationData();

        try {
            $inviteFamilyMember->handle(
                $account,
                $user,
                $data['email'],
                $data['storage_cap_bytes'],
            );
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'family' => $translator->message($exception),
            ]);
        }

        return redirect()
            ->route('settings.family')
            ->with('status', 'family-invitation-sent');
    }

    /**
     * DELETE /settings/family/invitations/{invitation} — dra tillbaka en
     * obesvarad inbjudan.
     */
    public function destroyInvitation(
        Request $request,
        string $invitation,
        ResolveFamilyAccount $resolveAccount,
        RevokeFamilyInvitation $revokeFamilyInvitation,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $account = $resolveAccount->handle($user);

        abort_if($account->familyMembership()->exists(), 403);

        $row = FamilyInvitation::query()
            ->where('ulid', $invitation)
            ->where('payer_account_id', $account->getKey())
            ->first();

        abort_if($row === null || $row->accepted_at !== null || $row->revoked_at !== null, 404);

        try {
            $revokeFamilyInvitation->handle($row);
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'family' => $translator->message($exception),
            ]);
        }

        return redirect()
            ->route('settings.family')
            ->with('status', 'family-invitation-revoked');
    }

    /**
     * PATCH /settings/family/members/{member} — ändra eller ta bort taket.
     */
    public function updateMember(
        UpdateFamilyMemberCapRequest $request,
        string $member,
        ResolveFamilyAccount $resolveAccount,
        UpdateFamilyMemberCap $updateFamilyMemberCap,
        ApiErrorTranslator $translator,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $account = $resolveAccount->handle($user);

        abort_if($account->familyMembership()->exists(), 403);

        $row = $this->ownedMember($account->getKey(), $member);

        try {
            $updateFamilyMemberCap->handle($row, $request->storageCapBytes());
        } catch (ApiException $exception) {
            throw ValidationException::withMessages([
                'family' => $translator->message($exception),
            ]);
        }

        return redirect()
            ->route('settings.family')
            ->with('status', 'family-member-updated');
    }

    /**
     * DELETE /settings/family/members/{member} — betalaren tar bort en medlem.
     */
    public function destroyMember(
        Request $request,
        string $member,
        ResolveFamilyAccount $resolveAccount,
        EndFamilyMembership $endFamilyMembership,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $account = $resolveAccount->handle($user);

        abort_if($account->familyMembership()->exists(), 403);

        $row = $this->ownedMember($account->getKey(), $member);

        $endFamilyMembership->handle(
            $row,
            EndFamilyMembership::REASON_REMOVED,
            $user,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('settings.family')
            ->with('status', 'family-member-removed');
    }

    /**
     * DELETE /settings/family/membership — medlemmen lämnar själv.
     */
    public function leave(
        Request $request,
        ResolveFamilyAccount $resolveAccount,
        EndFamilyMembership $endFamilyMembership,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $account = $resolveAccount->handle($user);

        $membership = FamilyMember::query()
            ->where('account_id', $account->getKey())
            ->first();

        abort_if($membership === null, 404);

        $endFamilyMembership->handle(
            $membership,
            EndFamilyMembership::REASON_LEFT,
            $user,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('settings.family')
            ->with('status', 'family-membership-left');
    }

    /**
     * Betalarens vy: medlemmarna, obesvarade inbjudningar och pottens
     * förbrukning per person. Takvalen kommer ur CAP_OPTION_BYTES.
     *
     * @param  array{family_members: int, storage_bytes: int|null}  $limits
     */
    private function payerView(Account $account, array $limits, ReadPlanUsage $readPlanUsage): Response
    {
        $storage = $readPlanUsage->handle($account)['usage']['storage'];

        $memberRows = $account->familyMembers()
            ->with('account')
            ->orderBy('id')
            ->get();

        $payerUsed = UsageCounter::usedBytes((int) $account->id);

        $members = [];
        $people = [[
            'key' => 'payer',
            'name' => $account->name,
            'usedBytes' => $payerUsed,
            'usedLabel' => Number::fileSize($payerUsed),
        ]];

        foreach ($memberRows as $row) {
            $memberAccount = $row->account;
            $used = UsageCounter::usedBytes((int) $memberAccount->id);
            $cap = $row->storage_cap_bytes === null ? null : (int) $row->storage_cap_bytes;

            $members[] = [
                'ulid' => $row->ulid,
                'name' => $memberAccount->name,
                'email' => $this->ownerEmail($memberAccount),
                'usedBytes' => $used,
                'usedLabel' => Number::fileSize($used),
                'capBytes' => $cap,
                'capLabel' => $cap === null ? null : Number::fileSize($cap),
            ];

            $people[] = [
                'key' => $row->ulid,
                'name' => $memberAccount->name,
                'usedBytes' => $used,
                'usedLabel' => Number::fileSize($used),
            ];
        }

        // Andelen av DET ANVÄNDA utrymmet, så att staplarna alltid fyller
        // pottens fyllda del även när potten är över fylld.
        $poolUsed = (int) $storage['usedBytes'];

        $people = array_map(static function (array $person) use ($poolUsed): array {
            $person['sharePercent'] = $poolUsed > 0
                ? round($person['usedBytes'] / $poolUsed * 100, 2)
                : 0;

            return $person;
        }, $people);

        $invitations = FamilyInvitation::query()
            ->where('payer_account_id', $account->id)
            ->outstanding()
            ->orderBy('expires_at')
            ->orderBy('id')
            ->get()
            ->map(static fn (FamilyInvitation $invitation): array => [
                'ulid' => $invitation->ulid,
                'email' => $invitation->email,
                'expiresAt' => $invitation->expires_at->toIso8601String(),
                'capBytes' => $invitation->storage_cap_bytes,
                'capLabel' => $invitation->storage_cap_bytes === null
                    ? null
                    : Number::fileSize($invitation->storage_cap_bytes),
            ])
            ->all();

        return Inertia::render('Settings/Family', [
            'view' => 'payer',
            'limits' => $limits,
            'pool' => [
                'usedBytes' => $poolUsed,
                'limitBytes' => $storage['limitBytes'],
                'usedLabel' => $storage['usedLabel'],
                'limitLabel' => $storage['limitLabel'],
                'percent' => $storage['percent'],
                'people' => $people,
            ],
            'members' => $members,
            'invitations' => $invitations,
            'capOptions' => $this->capOptions(),
        ]);
    }

    /**
     * Medlemmens vy: betalarens namn, potten och medlemmens eget tak om det
     * finns. Någon annans förbrukning eller innehåll visas aldrig
     * (ADR-0128 · Betalaren ser förbrukningen, inte innehållet).
     *
     * @param  array{family_members: int, storage_bytes: int|null}  $limits
     */
    private function memberView(
        Account $account,
        Account $payer,
        array $limits,
        ReadPlanUsage $readPlanUsage,
        FamilyPool $pool,
    ): Response {
        $storage = $readPlanUsage->handle($account)['usage']['storage'];
        $cap = $pool->memberCapBytes($account);

        return Inertia::render('Settings/Family', [
            'view' => 'member',
            'limits' => $limits,
            'pool' => [
                'usedBytes' => $storage['usedBytes'],
                'limitBytes' => $storage['limitBytes'],
                'usedLabel' => $storage['usedLabel'],
                'limitLabel' => $storage['limitLabel'],
                'percent' => $storage['percent'],
            ],
            'payer' => [
                'name' => $payer->name,
            ],
            'cap' => $cap === null ? null : [
                'bytes' => $cap,
                'label' => Number::fileSize($cap),
                'usedLabel' => Number::fileSize((int) ($storage['memberUsedBytes'] ?? 0)),
            ],
        ]);
    }

    /**
     * Den e-postadress betalaren ser för en medlem: ägarens, och annars
     * kontots första användare. Ett personkonto har en ägare; fallbacken gör
     * att en rad utan egen användare ändå ritas och inte fäller sidan.
     */
    private function ownerEmail(Account $account): string
    {
        $owner = $account->users()
            ->wherePivot('role', 'owner')
            ->orderBy('user.id')
            ->first()
            ?? $account->users()->orderBy('user.id')->first();

        return $owner === null ? '' : $owner->email;
    }

    /**
     * Takvalen som vyn ritar: *No limit* och de fyra bytena i
     * CAP_OPTION_BYTES, redan formaterade på servern.
     *
     * @return list<array{value: int|null, label: string}>
     */
    private function capOptions(): array
    {
        $options = [[
            'value' => null,
            'label' => (string) trans('ui.family.cap.none'),
        ]];

        foreach (self::CAP_OPTION_BYTES as $bytes) {
            $options[] = [
                'value' => $bytes,
                'label' => Number::fileSize($bytes),
            ];
        }

        return $options;
    }

    /**
     * En medlemsrad som hör till betalarens konto, eller 404.
     */
    private function ownedMember(int $payerAccountId, string $ulid): FamilyMember
    {
        $row = FamilyMember::query()
            ->where('ulid', $ulid)
            ->where('payer_account_id', $payerAccountId)
            ->first();

        abort_if($row === null, 404);

        return $row;
    }
}
