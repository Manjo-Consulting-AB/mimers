<?php

namespace App\Support\Auth;

use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\User;
use App\Support\Sort\NameOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Frågorna kring tvåfaktorkravet för delade containrar, se [[ADR-0092
 * Tvåfaktor som krav för delade containrar]] och issue 449–450.
 *
 * Själva flaggan och låsningen bor i Container::requiresTwoFactor(),
 * Container::scopeAccessibleBy() och ResolveItemScope. Den här klassen svarar
 * på de tre frågor ägaren ställer *innan* hon rör flaggan eller sin egen
 * tvåfaktor:
 *
 *  1. Vilka mottagare förlorar åtkomsten om kravet slås på? ({@see lacking()})
 *  2. Har ägaren själv tvåfaktor? ({@see assertOwnerEnrolled()})
 *  3. Får ägaren stänga av sin tvåfaktor? ({@see assertMayDisable()})
 *
 * Ägarkontots medlemmar räknas aldrig som mottagare: de når containern genom
 * medlemskapet (regel 1) och berörs inte av kravet.
 */
final class TwoFactorRequirement
{
    /**
     * Uppfyller `$user` tvåfaktorkravet i den här förfrågan? ADR-0105 § 3.
     *
     *  - Bekräftad TOTP: alltid ja.
     *  - Annars minst en passkey OCH en webbsession som `$user` loggade in i
     *    med passkey (`auth.method = passkey`): ja.
     *  - Allt annat är nej: lösenords- och mail-länkssessioner, andra
     *    användare än den inloggade, kön och konsolen (ingen session), samt
     *    agenter och API-token. En token bär inte med sig hur den skapades,
     *    så ett bärartoken eller en /api-förfrågan räknas aldrig som
     *    passkey-session.
     */
    public static function satisfiedBy(User $user): bool
    {
        if ($user->hasConfirmedTwoFactor()) {
            return true;
        }

        return self::inPasskeySession($user) && $user->passkeys()->exists();
    }

    /**
     * Sessionsoberoende variant av {@see satisfiedBy()}: räknar bara
     * bekräftad TOTP. Används där ingen inloggad användare finns eller där
     * svaret inte får bero på vem som råkar trigga koden (ägarbyte, mottagarmängder).
     * En passkey räknas aldrig här — det är det konservativa svaret.
     */
    public static function satisfiedByTotp(User $user): bool
    {
        return $user->hasConfirmedTwoFactor();
    }

    /**
     * Gäller aktuell förfrågan en webbsession som `$user` loggade in i med
     * passkey?
     */
    private static function inPasskeySession(User $user): bool
    {
        if (! app()->bound('request')) {
            return false;
        }

        $request = app('request');

        if (! $request->hasSession()
            || $request->bearerToken() !== null
            || $request->is('api/*', 'mcp', 'mcp/*')) {
            return false;
        }

        return $request->session()->get('auth.method') === 'passkey'
            && Auth::guard('web')->id() === $user->getKey();
    }

    /**
     * Mottagarna med en giltig åtkomst — direkt, via ett konto eller bara
     * till ett item — i `$containers` som saknar bekräftad tvåfaktor.
     * Ägarkontots egna medlemmar utelämnas.
     *
     * @param  Collection<int, Container>  $containers
     * @return Collection<int, User>
     */
    public static function lacking(Collection $containers, ?User $viewer = null): Collection
    {
        if ($containers->isEmpty()) {
            return collect();
        }

        $ownerAccountOf = $containers->pluck('account_id', 'id');

        $accesses = ContainerAccess::query()
            ->valid()
            ->whereIn('container_id', $containers->pluck('id')->all())
            ->get(['container_id', 'grantee_type', 'grantee_id']);

        $accountIds = $accesses->where('grantee_type', 'account')->pluck('grantee_id')->unique()->all();

        $membersOf = $accountIds === []
            ? collect()
            : User::query()
                ->join('account_user', 'account_user.user_id', '=', 'user.id')
                ->whereIn('account_user.account_id', $accountIds)
                ->get(['user.id', 'account_user.account_id as via_account_id'])
                ->groupBy('via_account_id');

        $ownerMembers = User::query()
            ->join('account_user', 'account_user.user_id', '=', 'user.id')
            ->whereIn('account_user.account_id', $ownerAccountOf->unique()->all())
            ->get(['user.id', 'account_user.account_id as via_account_id'])
            ->groupBy('via_account_id');

        $userIds = [];

        foreach ($accesses as $access) {
            $candidates = $access->grantee_type === 'user'
                ? [$access->grantee_id]
                : $membersOf->get($access->grantee_id, collect())->pluck('id')->all();

            $owners = $ownerMembers->get($ownerAccountOf[$access->container_id], collect())->pluck('id')->all();

            foreach (array_diff($candidates, $owners) as $id) {
                $userIds[$id] = $id;
            }
        }

        if ($userIds === []) {
            return collect();
        }

        return NameOrder::orderBy(
            User::query()
                ->whereIn('id', array_values($userIds))
                ->whereNull('totp_confirmed_at'),
            $viewer,
            'name',
        )->get();
    }

    /**
     * ULID:erna på containerns giltiga åtkomster vars mottagare saknar
     * tvåfaktor — det delningslistan märker. En kontoåtkomst räknas när någon
     * av kontots medlemmar saknar den. Ägarkontots medlemmar utelämnas.
     *
     * @return list<string>
     */
    public static function lackingAccessUlids(Container $container): array
    {
        $accesses = ContainerAccess::query()->valid()->where('container_id', $container->id)->get();

        if ($accesses->isEmpty()) {
            return [];
        }

        $accountIds = $accesses->where('grantee_type', 'account')->pluck('grantee_id')->unique()->all();

        $members = $accountIds === []
            ? collect()
            : DB::table('account_user')->whereIn('account_id', $accountIds)->get(['account_id', 'user_id'])->groupBy('account_id');

        $ownerIds = DB::table('account_user')->where('account_id', $container->account_id)->pluck('user_id')->all();

        $candidatesOf = fn (ContainerAccess $access): array => array_diff(
            $access->grantee_type === 'user'
                ? [$access->grantee_id]
                : $members->get($access->grantee_id, collect())->pluck('user_id')->all(),
            $ownerIds,
        );

        $allIds = $accesses->flatMap($candidatesOf)->unique()->values()->all();

        $lackingIds = $allIds === []
            ? []
            : User::query()->whereIn('id', $allIds)->whereNull('totp_confirmed_at')->pluck('id')->all();

        return $accesses
            ->filter(fn (ContainerAccess $access): bool => array_intersect($candidatesOf($access), $lackingIds) !== [])
            ->pluck('ulid')
            ->values()
            ->all();
    }

    /**
     * Mottagarna utan tvåfaktor i en enda container, som en lista som vyn kan
     * märka rader med.
     *
     * @return Collection<int, User>
     */
    public static function lackingIn(Container $container, ?User $viewer = null): Collection
    {
        return self::lacking(collect([$container]), $viewer);
    }

    /**
     * Mottagarna utan tvåfaktor i alla kontots containrar (kontonivån).
     *
     * @return Collection<int, User>
     */
    public static function lackingInAccount(Account $account, ?User $viewer = null): Collection
    {
        return self::lacking(Container::query()->where('account_id', $account->id)->get(), $viewer);
    }

    /**
     * Servern prövar att den som slår på kravet själv har tvåfaktor.
     */
    public static function assertOwnerEnrolled(User $owner): void
    {
        if (! self::satisfiedBy($owner)) {
            throw ApiException::make('two_factor.owner_not_enrolled');
        }
    }

    /**
     * Läser aktörens rad med lås och prövar att tvåfaktorn fortfarande är
     * bekräftad. Anropas inne i en transaktion: det serialiserar mot
     * {@see disableGuarded()}, som låser samma rad.
     */
    public static function assertOwnerEnrolledLocked(User $owner): void
    {
        $fresh = User::query()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();

        self::assertOwnerEnrolled($fresh);
    }

    /**
     * Stänger av tvåfaktorn under lås: användarraden låses, kravet prövas och
     * `$disable` körs i samma transaktion, så att ett samtidigt påslaget krav
     * inte hinner förbi.
     *
     * @param  callable(): void  $disable
     */
    public static function disableGuarded(User $user, callable $disable): void
    {
        DB::transaction(function () use ($user, $disable): void {
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            self::assertMayDisable($user);

            $disable();
        });
    }

    /**
     * Antalet containrar i `$user`s konton som kräver tvåfaktor, och om
     * kontokravet gäller. Kontokravet räknar alla kontots containrar. Bara
     * konton där användaren är ägare eller admin räknas — kravet gäller inte
     * en vanlig medlem.
     *
     * @return array{account: bool, containers: int}
     */
    public static function requirementsOf(User $user): array
    {
        $accountIds = $user->accounts()->wherePivotIn('role', ['owner', 'admin'])->pluck('account.id')->all();

        if ($accountIds === []) {
            return ['account' => false, 'containers' => 0];
        }

        $account = Account::query()->whereIn('id', $accountIds)->where('require_two_factor', true)->exists();

        $containers = Container::query()
            ->whereIn('account_id', $accountIds)
            ->when(! $account, fn ($query) => $query->where('require_two_factor', true))
            ->count();

        return ['account' => $account, 'containers' => $containers];
    }

    /**
     * Ägaren får inte stänga av sin tvåfaktor medan ett krav gäller — då
     * skulle hon själv gå förbi det hon krävt av andra.
     */
    public static function assertMayDisable(User $user): void
    {
        $requirements = self::requirementsOf($user);

        if (($requirements['account'] || $requirements['containers'] > 0) && ! $user->passkeys()->exists()) {
            throw ApiException::make('two_factor.required_by_sharing', ['containers' => $requirements['containers']]);
        }
    }

    /**
     * Ägaren får inte ta bort sin sista passkey medan ett krav gäller och
     * hon saknar TOTP: då har hon ingen stark metod kvar (ADR-0105 § 3).
     */
    public static function assertMayRemovePasskey(User $user): void
    {
        if ($user->hasConfirmedTwoFactor() || $user->passkeys()->count() > 1) {
            return;
        }

        $requirements = self::requirementsOf($user);

        if ($requirements['account'] || $requirements['containers'] > 0) {
            throw ApiException::make('two_factor.last_strong_method', ['containers' => $requirements['containers']]);
        }
    }

    /**
     * Tar bort en passkey under lås på användarraden, så att ett samtidigt
     * påslaget krav eller en samtidig avstängning av TOTP inte hinner förbi.
     *
     * @param  callable(): void  $remove
     */
    public static function removePasskeyGuarded(User $user, callable $remove): void
    {
        DB::transaction(function () use ($user, $remove): void {
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            self::assertMayRemovePasskey($user);

            $remove();
        });
    }
}
