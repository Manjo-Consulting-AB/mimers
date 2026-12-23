<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Family\EndFamilyMembership;
use App\Actions\Family\InviteFamilyMember;
use App\Actions\Family\ResolveFamilyAccount;
use App\Actions\Family\RevokeFamilyInvitation;
use App\Actions\Family\UpdateFamilyMemberCap;
use App\Exceptions\Api\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\InviteFamilyMemberRequest;
use App\Http\Requests\Settings\UpdateFamilyMemberCapRequest;
use App\Models\Account;
use App\Models\FamilyInvitation;
use App\Models\FamilyMember;
use App\Models\User;
use App\Support\Frontend\ApiErrorTranslator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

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
     * GET /settings/family — familjen bor på plansidan sedan issue 862
     * ([[ADR-0135 Inställningarnas indelning]] § 2). Adressen leder dit.
     */
    public function index(Request $request, ResolveFamilyAccount $resolveAccount): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return $this->toPlan($resolveAccount->handle($user), true);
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

        return $this->toPlan($account)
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

        return $this->toPlan($account)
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

        return $this->toPlan($account)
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

        return $this->toPlan($account)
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

        return $this->toPlan($account)
            ->with('status', 'family-membership-left');
    }

    /**
     * Direkt till plansidan med kontot valt. Ingen omdirigering via
     * `settings.family`: den förbrukar den flashade statusen.
     */
    private function toPlan(Account $account, bool $fragment = false): RedirectResponse
    {
        $url = route('settings.plan', ['account' => $account->ulid]);

        return redirect()->to($fragment ? $url.'#family' : $url);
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
