<?php

namespace App\Actions\Estate;

use App\Actions\Security\RecordSecurityEvent;
use App\Models\Account;
use App\Models\EstateCase;
use App\Models\EstateCaseEvent;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Häver ett bekräftat dödsfall — `estate:revert`, se [[ADR-0112 Konto efter
 * dödsfall]] § 9 och [[Konton och åtkomst]] § Konto efter dödsfall.
 *
 * **Kontot fungerar igen.** `deceased_status` och tidsstämplarna nollställs,
 * så inloggning och skrivning släpps igenom. **Ingenting har raderats**, men
 * det som återkallades vid bekräftelsen förblir återkallat: sessioner,
 * token, passkeys, agentbehörigheter och kalenderflöden kommer inte
 * tillbaka. Den som vill använda dem igen får logga in och knyta dem på
 * nytt.
 *
 * Ärendets `death_verified`-läge tas också bort, eftersom bekräftelsen var
 * felaktig; händelseloggen behåller både `death_verified` och `reverted` som
 * spår. Behörigheten nollställs med det: den prövades mot en handling om ett
 * dödsfall som inte gäller, och utan `authority_verified_at` nekas export och
 * ägarbyte. `account.deceased_revoked` skrivs i säkerhetsloggen.
 */
class RevertDeceasedConfirmation
{
    /**
     * Åtgärden i säkerhetsloggen. Konstanten bor här av samma skäl som i
     * App\Actions\Estate\ConfirmDeath.
     */
    public const SECURITY_ACTION = 'account.deceased_revoked';

    public function __construct(
        private readonly RecordSecurityEvent $recordSecurityEvent,
        private readonly RecordEstateCaseEvent $recordEstateCaseEvent,
    ) {}

    /**
     * @param  string  $actor  Handläggarens namn ur `--by`.
     *
     * @throws InvalidArgumentException när ärendet inte hör till ett konto,
     *                                  inte har bekräftats eller kontot inte
     *                                  är bekräftat; ingenting har då skrivits.
     * @throws ModelNotFoundException när ärendets konto inte finns; ingenting
     *                                har då skrivits.
     */
    public function handle(EstateCase $case, string $actor): Account
    {
        return DB::transaction(function () use ($case, $actor): Account {
            $lockedCase = EstateCase::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail();

            if ($lockedCase->account_id === null) {
                throw new InvalidArgumentException('Ärendet är inte kopplat till ett konto.');
            }

            // Bara det ärende som faktiskt bekräftades får häva låsningen.
            // Två ärenden kan vara kopplade till samma konto medan kontot är
            // `reported`; att häva via det obekräftade hade låst upp kontot
            // och lämnat det bekräftade ärendet i `death_verified`.
            if ($lockedCase->death_verified_at === null) {
                throw new InvalidArgumentException('Ärendet har inget bekräftat dödsfall att häva.');
            }

            $account = Account::query()->whereKey($lockedCase->account_id)->lockForUpdate()->firstOrFail();

            if (! $account->isDeceasedConfirmed()) {
                throw new InvalidArgumentException('Kontot har inget bekräftat dödsfall att häva.');
            }

            $user = $account->users()->orderBy('user.id')->first();

            $account->deceased_status = null;
            $account->deceased_confirmed_at = null;
            $account->deceased_reported_at = null;
            $account->save();

            // Bekräftelsen var felaktig, alltså är ärendet inte längre
            // dödsverifierat. Behörigheten byggde på dödsfallet och faller
            // med det — annars hade en export eller ett ägarbyte kunnat
            // verkställas på en behörighet som prövades mot en felaktig
            // handling. Händelseloggen behåller spåret.
            $lockedCase->status = EstateCase::STATUS_RECEIVED;
            $lockedCase->death_verified_at = null;
            $lockedCase->authority_verified_at = null;
            $lockedCase->authority_document = null;
            $lockedCase->save();

            $this->recordSecurityEvent->handle(
                action: self::SECURITY_ACTION,
                account: $account,
                user: $user,
                meta: ['by' => $actor],
            );

            $this->recordEstateCaseEvent->handle(
                case: $lockedCase,
                type: EstateCaseEvent::TYPE_REVERTED,
                actor: $actor,
            );

            return $account;
        });
    }
}
