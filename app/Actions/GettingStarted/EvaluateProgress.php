<?php

namespace App\Actions\GettingStarted;

use App\Actions\Usage\CountFeatureUse;
use App\Models\Account;
use App\Models\Agent;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\Schedule;
use App\Models\User;
use App\Support\Agent\AgentLevels;
use App\Support\GettingStarted\Steps;
use App\Support\Usage\Features;
use Illuminate\Database\Eloquent\Builder;
use LogicException;
use Throwable;

/**
 * Prövar kom igång-centrets `do`-steg mot databasen — se
 * [[ADR-0118 Kom igång-centret]] § 1, § 3, § 4 och § 6.
 *
 * **Inget sparas.** Varje steg är en `exists()`-fråga när sidan eller
 * dashboarden visas (§ 1): raderas det sista som uppfyllde ett steg är steget
 * inte klart längre, och återställs det ur papperskorgen är det klart igen.
 * Ingen tabell, ingen händelse, ingen cache.
 *
 * **Fyra lägen, ett per `do`-steg.** `complete`, `incomplete`,
 * `not_applicable` och `unverified` (§ 4). `learn`-stegen prövas inte alls.
 * `not_applicable` betyder att planen inte ger funktionen — i dag bara
 * `connect_agent` på Free — och räknas inte i `total`.
 *
 * **Ett steg i taget.** Varje steg prövas i ett eget `try`, så ett fel i en
 * fråga gör bara det steget `unverified`; de andra prövas ändå. Undantaget
 * rapporteras med `report()` till Sentry och räknas anonymt som
 * `getting_started.verify_failed` (§ 10). `unverified` tolkas aldrig som
 * klart.
 *
 * **Rekommendationen räknas i samma anrop** (§ 6): det första `do`-steget i
 * listans ordning som är `incomplete`, och ingen alls för ett konto i
 * `read_only` eller när allt är klart.
 *
 * **Åtkomsten formuleras aldrig här.** Containrarna avgränsas med
 * `Container::scopeAccessibleBy()` och `scopeListable()`, aldrig med en egen
 * avskrift av behörighetsreglerna — se [[Konton och åtkomst]] §
 * Behörighetsregler.
 *
 * **Frågeantalet är fast.** Varje steg ställer en fråga oavsett hur många
 * containrar, items eller bilagor personen har; inget steg laddar en samling
 * och räknar i PHP.
 */
final class EvaluateProgress
{
    public function __construct(private readonly Steps $steps = new Steps) {}

    /**
     * Lägena för varje `do`-steg, rekommendationen och räknarna.
     *
     * @return array{steps: array<string, string>, recommended: string|null, completed: int, total: int}
     */
    public function handle(User $user): array
    {
        // En användare per konto (ADR-0118 § 3), så kontot är det enda i
        // relationen och behöver ingen väljare.
        $account = $user->accounts()->firstOrFail();
        $accountIds = [$account->id];

        $states = [];

        foreach ($this->steps->do() as $step) {
            try {
                $states[$step['key']] = $this->evaluate($step['key'], $user, $account, $accountIds);
            } catch (Throwable $exception) {
                report($exception);

                // Ett steg som kastar räknas anonymt, en gång per steg
                // ([[ADR-0118 Kom igång-centret]] § 10).
                app(CountFeatureUse::class)->handle(Features::GETTING_STARTED_VERIFY_FAILED, $user);

                $states[$step['key']] = 'unverified';
            }
        }

        return [
            'steps' => $states,
            'recommended' => $this->recommended($states, $account),
            'completed' => count(array_filter($states, fn (string $state): bool => $state === 'complete')),
            'total' => count(array_filter($states, fn (string $state): bool => $state !== 'not_applicable')),
        ];
    }

    /**
     * Läget för ett enskilt `do`-steg. En okänd nyckel kastar — listan och
     * prövningen ska inte kunna glida isär tyst.
     */
    private function evaluate(string $key, User $user, Account $account, array $accountIds): string
    {
        return match ($key) {
            'create_container' => $this->exists($this->ownContainers($account)),
            'add_item' => $this->exists(
                Item::query()->where(function (Builder $query) use ($user, $account, $accountIds): void {
                    $this->whereCountedItem($query, $user, $account, $accountIds);
                }),
            ),
            'upload_document' => $this->exists(
                Attachment::query()
                    ->whereNotNull('item_id')
                    ->whereHas('item', function (Builder $query) use ($user, $account, $accountIds): void {
                        $this->whereCountedItemOrInbox($query, $user, $account, $accountIds);
                    }),
            ),
            'create_task' => $this->exists(
                Schedule::query()->whereHas('item', function (Builder $query) use ($user, $account, $accountIds): void {
                    $this->whereCountedItemOrInbox($query, $user, $account, $accountIds);
                }),
            ),
            'add_field' => $this->exists(
                ItemField::query()->whereHas('container', function (Builder $query) use ($account): void {
                    $this->whereOwnContainer($query, $account);
                }),
            ),
            'secure_account' => $this->evaluateSecureAccount($user),
            'share_container' => $this->exists(
                $this->ownContainers($account)->where(function (Builder $query): void {
                    $query->whereHas('accesses', fn (Builder $access) => $access->valid())
                        ->orWhereHas('invitations', fn (Builder $invitation) => $invitation
                            ->where('status', 'pending')
                            ->where('expires_at', '>', now()));
                }),
            ),
            'connect_agent' => $this->evaluateAgent($user, $account),
            default => throw new LogicException("Okänt kom igång-steg: {$key}"),
        };
    }

    /**
     * `complete` eller `incomplete` ur en `exists()`-fråga.
     *
     * @param  Builder<*>  $query
     */
    private function exists(Builder $query): string
    {
        return $query->exists() ? 'complete' : 'incomplete';
    }

    /**
     * Egen container enligt [[ADR-0118 Kom igång-centret]] § 3: ägarkontot är
     * personens, den är inte en inbox och den är inte raderad. SoftDeletes
     * lägger raderingsvillkoret själv.
     *
     * @return Builder<Container>
     */
    private function ownContainers(Account $account): Builder
    {
        return Container::query()
            ->where('account_id', $account->id)
            ->listable();
    }

    /**
     * @param  Builder<Container>  $query
     */
    private function whereOwnContainer(Builder $query, Account $account): void
    {
        $query->where('account_id', $account->id)->listable();
    }

    /**
     * Ett räknat item enligt [[ADR-0118 Kom igång-centret]] § 3: inte
     * raderat, och antingen i en egen container eller skapat av personen i en
     * container hon fortfarande når. Item i inboxen räknas aldrig — den egna
     * containern är per definition inte en inbox, och den nåbara containern
     * filtreras med `listable()`.
     *
     * @param  Builder<Item>  $query
     * @param  list<int>  $accountIds
     */
    private function whereCountedItem(Builder $query, User $user, Account $account, array $accountIds): void
    {
        $query->where(function (Builder $query) use ($user, $account, $accountIds): void {
            $query->whereHas('container', function (Builder $container) use ($account): void {
                $this->whereOwnContainer($container, $account);
            })->orWhere(function (Builder $query) use ($user, $accountIds): void {
                $query->where('created_by_user_id', $user->id)
                    ->whereHas('container', fn (Builder $container) => $container
                        ->accessibleBy($user, $accountIds)
                        ->listable());
            });
        });
    }

    /**
     * Som {@see whereCountedItem()}, plus personens inbox-item — bilagor och
     * uppgifter på inbox-itemet räknas för `upload_document` och
     * `create_task` (§ 3).
     *
     * @param  Builder<Item>  $query
     * @param  list<int>  $accountIds
     */
    private function whereCountedItemOrInbox(Builder $query, User $user, Account $account, array $accountIds): void
    {
        $query->where(function (Builder $query) use ($user, $account, $accountIds): void {
            $this->whereCountedItem($query, $user, $account, $accountIds);
        })->orWhereHas('container', fn (Builder $container) => $container->where('inbox_user_id', $user->id));
    }

    private function evaluateSecureAccount(User $user): string
    {
        $secured = $user->totp_confirmed_at !== null || $user->passkeys()->exists();

        return $secured ? 'complete' : 'incomplete';
    }

    /**
     * Planen avgör om raden alls prövas: Free saknar MCP, så steget är
     * `not_applicable` och frågan om en agentrad ställs inte (§ 4 och § 5).
     */
    private function evaluateAgent(User $user, Account $account): string
    {
        if (! AgentLevels::planIncludesMcp($account)) {
            return 'not_applicable';
        }

        return $this->exists(Agent::query()->where('user_id', $user->id));
    }

    /**
     * Det första `do`-steget i listans ordning som är `incomplete`. `complete`,
     * `not_applicable` och `unverified` hoppas över, och ett konto i
     * `read_only` får ingen rekommendation alls — varje mål är en skrivning.
     *
     * @param  array<string, string>  $states
     */
    private function recommended(array $states, Account $account): ?string
    {
        if ($account->status === 'read_only') {
            return null;
        }

        foreach ($states as $key => $state) {
            if ($state === 'incomplete') {
                return $key;
            }
        }

        return null;
    }
}
