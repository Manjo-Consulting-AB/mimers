<?php

namespace App\Actions\Plan;

use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Container;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Support\Plan\DormantContainers;
use App\Support\Plan\Entitlements;
use App\Support\Plan\FamilyPool;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use RuntimeException;

/**
 * Planen, förbrukningen och nedgraderingens pris för ETT konto — issue 66a, se
 * [[Planer och kvoter]] och [[ADR-0009 Kvoter och livscykel]].
 *
 * **Actionen är ren läsning** (Beslut 3): ingen Gate, ingen skrivning, ingen
 * rad rörd — inte ens förhandsvisningen, som beskriver ett urval utan att göra
 * det. Behörigheten prövas av anroparen, samma linje som
 * App\Actions\Item\ListItems och [[ADR-0024 Tunna controllers och actions]].
 *
 * **Siffrorna kommer ur samma formulering som gränserna prövas med.** De sju
 * numeriska gränserna läses genom `Account::planLimit()` — exakt den väg
 * App\Support\Plan\Entitlements går — och förbrukningen ur `usage_counter`,
 * aldrig som en egen SUM (Beslut 8). En `SUM(byte_size)` här vore en andra
 * sanning vid sidan av räknaren, och de två glider isär så fort en beräkning
 * avbryts ([[Planer och kvoter]] § usage_counter). En egen formel i vyn hade
 * visat ledigt utrymme där servern säger nej.
 *
 * **Funktionsgränserna ställs som FRÅGOR, inte som uppslag** (Beslut 3): de
 * sex går genom `Entitlements::assertFeature()`, och ett kastat undantag
 * betyder nej. Att läsa `planLimit($feature) !== false` i stället hade varit en
 * andra formulering av samma regel — samma val och samma skäl som
 * App\Http\Controllers\WebhookEndpointController::featureNotice() gör.
 *
 * **`null` är obegränsat, aldrig noll** (Beslut 4): varje gräns som kan vara
 * `null` följer med som `null` hela vägen ut, och vyn ritar "obegränsat" i
 * stället för en full stapel eller ett `0`. Ett `(int) null` någonstans på
 * vägen är den enda buggen som spelar roll på den här sidan.
 *
 * **Bytena formateras här**, med `Number::fileSize()` — samma formatering som
 * App\Support\Frontend\ApiErrorTranslator gör för `*_bytes` i 60a (Beslut 4).
 * Klienten har ingen egen formatering att låna: `formatByteSize` i
 * resources/js/components/attachmentPresentation.js speglar just
 * `Number::fileSize()`, och att räkna om samma tal på två ställen är två
 * svar på samma fråga i samma vy.
 *
 * **Frågekostnaden är konstant** (Beslut 8): planen, räknarens två tal och ett
 * svep över kontots bilagor — aldrig en fråga per rad. Funktionsgränserna
 * kostar ett planuppslag var när kontot SAKNAR prenumeration, för
 * `Account::currentPlan()` faller då tillbaka på `free` med en egen fråga; sex
 * i stället för en, alltså ett konstant tal och inte ett som växer. Samma
 * uppslag memoiseras av `PlanResource::forAccount()` för de delade propsen —
 * att göra det även här hade varit en tredje plats att hålla i takt.
 */
class ReadPlanUsage
{
    /**
     * De sex funktionsgränserna — de som visas som ingår/ingår inte (Beslut 4).
     * Ordningen är nycklarnas ordning i planens `limits` och i [[Planer och
     * kvoter]] § Gränserna i MVP, och den styr radordningen i vyn: listan
     * skickas som en lista och inte som ett objekt, så att ordningen inte
     * beror på hur JSON-serialiseringen råkar sortera nycklar.
     *
     * `priority_support` är sist ([[ADR-0119 Startsidan och prissidan]]
     * § Tillägg 2026-12-17 (3)).
     *
     * De numeriska nycklarna i `limits` visas som gränser eller förbrukning;
     * de läses i handle() och står inte här.
     *
     * @var list<string>
     */
    public const FEATURES = [
        'webhooks',
        'pdf_binder',
        'ownership_transfer',
        'loan_reminders',
        'cost_reports',
        'priority_support',
    ];

    public function __construct(private readonly Entitlements $entitlements) {}

    /**
     * Planen, förbrukningen mot dess gränser och — för ett konto över
     * gratisnivån — vad en nedgradering skulle kosta (Beslut 7).
     *
     * @return array<string, mixed>
     */
    public function handle(Account $account): array
    {
        $plan = $account->currentPlan();

        // Lagringen följer potten (ADR-0128 Pro+ Familj): summan över hela
        // familjens räknarrader mot pottens gräns, och medlemmens egen
        // förbrukning mot hennes tak. Räknaren är fortfarande den enda källan
        // — raderna läses en gång, så att filer, text, summa och containrar
        // hör ihop även vid en samtidig skrivning. Ett konto utan familj får
        // sin egen rad, exakt som förut.
        $pool = app(FamilyPool::class);
        $accountIds = $pool->accountIds($account);

        $rows = UsageCounter::query()
            ->whereIn('account_id', $accountIds)
            ->get(['account_id', 'storage_bytes', 'metadata_bytes', 'container_count']);

        $fileBytes = (int) $rows->sum(fn (UsageCounter $counter): int => (int) $counter->storage_bytes);
        $textBytes = (int) $rows->sum(fn (UsageCounter $counter): int => (int) $counter->metadata_bytes);
        $usedBytes = $fileBytes + $textBytes;

        $ownRow = $rows->firstWhere('account_id', $account->id);
        $ownFileBytes = $ownRow === null ? 0 : (int) $ownRow->storage_bytes;
        $ownTextBytes = $ownRow === null ? 0 : (int) $ownRow->metadata_bytes;
        $ownUsedBytes = $ownFileBytes + $ownTextBytes;
        $usedContainers = $ownRow === null ? 0 : (int) $ownRow->container_count;

        $memberCapBytes = $pool->memberCapBytes($account);

        $containerLimit = $this->intLimit('containers', $plan->planLimit('containers'));
        $storageLimit = $this->intLimit('storage_bytes', $plan->planLimit('storage_bytes'));
        $maxFileLimit = $this->intLimit('max_file_bytes', $plan->planLimit('max_file_bytes'));
        $sharedLimit = $this->intLimit('shared_users_per_container', $plan->planLimit('shared_users_per_container'));
        $versioningLimit = $this->intLimit('versioning_max_versions', $plan->planLimit('versioning_max_versions'));
        $mcpRateLimit = $this->intLimit('mcp_rate_factor', $plan->planLimit('mcp_rate_factor'));
        $familyMembersLimit = $this->intLimit('family_members', $plan->planLimit('family_members'));

        $subscription = $account->subscription;

        return [
            'plan' => [
                'code' => $plan->code,
                'price' => $this->priceLabel($account, $plan, $subscription),
                'period' => $plan->billing_period,
            ],

            // Kontots status står överst i vyn och inte nedgrävd (Beslut 5).
            // `reason` är koden ur `account.read_only_reason` — vyn slår upp
            // meningen på den — och `graceDaysLeft` är `grace_until` minus
            // serverns nu, aldrig en omräkning av de tre månaderna: fristen
            // räknas ut av App\Actions\Plan\StartDowngrade och bara där.
            'status' => [
                'code' => $account->status,
                'reason' => $account->read_only_reason,
                'graceDaysLeft' => $this->graceDaysLeft($subscription),
            ],

            'usage' => [
                'containers' => [
                    'used' => $usedContainers,
                    'limit' => $containerLimit,
                ],
                'storage' => [
                    'usedBytes' => $usedBytes,
                    'fileBytes' => $fileBytes,
                    'textBytes' => $textBytes,
                    'limitBytes' => $storageLimit,
                    'usedLabel' => Number::fileSize($usedBytes),
                    'limitLabel' => $storageLimit === null ? null : Number::fileSize($storageLimit),
                    'percent' => $this->percent($usedBytes, $storageLimit),
                    ...($memberCapBytes === null ? [] : [
                        'memberUsedBytes' => $ownUsedBytes,
                        'memberCapBytes' => $memberCapBytes,
                    ]),
                ],
                'maxFile' => [
                    'limitBytes' => $maxFileLimit,
                    'limitLabel' => $maxFileLimit === null ? null : Number::fileSize($maxFileLimit),
                ],
                'sharedUsersPerContainer' => [
                    'limit' => $sharedLimit,
                ],
                'versioningMaxVersions' => [
                    'limit' => $versioningLimit,
                ],
                'mcpRateFactor' => [
                    'limit' => $mcpRateLimit,
                ],
                'familyMembers' => [
                    'limit' => $familyMembersLimit,
                ],
            ],

            'features' => $this->features($account),

            // Nedgraderingsförhandsvisningen gäller kontots EGNA bilagor —
            // familjens pott räknas inte, för ingen annans filer raderas.
            'downgrade' => $this->downgrade($account, $ownUsedBytes),
        ];
    }

    /**
     * Funktionstabellen: en rad per nyckel i FEATURES, i den ordningen.
     *
     * @return list<array{key: string, included: bool}>
     */
    private function features(Account $account): array
    {
        $features = [];

        foreach (self::FEATURES as $feature) {
            try {
                $this->entitlements->assertFeature($account, $feature);
                $included = true;
            } catch (ApiException) {
                $included = false;
            }

            $features[] = ['key' => $feature, 'included' => $included];
        }

        return $features;
    }

    /**
     * Vad en nedgradering skulle kosta, eller `null` när allt redan ryms
     * (Beslut 7). Vyn säger "allt ryms i Free" på `null` och ritar inga siffror
     * om radering.
     *
     * **Målet är gratisplanens gräns**, läst genom planuppslaget — aldrig
     * kontots nuvarande plans gräns och aldrig en konstant. Samma läsning som
     * App\Console\EnforcesDowngrades::freeStorageLimit() gör när den
     * verkställer steg 4.
     *
     * **Räkningen följer exakt vad steg 4 gör** ([[ADR-0009 Kvoter och
     * livscykel]] § Uppföljning 2026-11-11): först töms det som redan är
     * slängt, och bara det som då återstår slängs ur de levande, nyast först
     * (`created_at` fallande med `id` fallande som andrasortering — ordningen
     * står i App\Console\EnforcesDowngrades).
     *
     * **Talet är antalet LEVANDE bilagor som steg 4 kommer att slänga.** Räcker
     * kontots slängda bytes för att komma under gränsen är svaret noll. Räcker
     * inte bilagorna ända fram slängs alla, som steg 4 gör, och siffran är då
     * antalet som finns.
     *
     * Räknaren är förbrukningens sanning — därför jämförs utfallet mot
     * `usage_counter` och inte mot summan av raderna nedan (Beslut 8). Raderna
     * beskriver urvalet; räknaren beskriver förbrukningen.
     *
     * @return array{freeStorageLabel: string, overBytes: int, overLabel: string, attachmentsToRemove: int}|null
     */
    private function downgrade(Account $account, int $usedBytes): ?array
    {
        $freeLimit = $this->intLimit(
            'storage_bytes',
            Plan::query()->where('code', 'free')->firstOrFail()->planLimit('storage_bytes'),
        );

        if ($freeLimit === null || $usedBytes <= $freeLimit) {
            return null;
        }

        $overBytes = $usedBytes - $freeLimit;
        $attachments = 0;

        // Slängda bilagor tömmer steg 4 först; de räknas redan i förbrukningen.
        $trashedBytes = (int) DB::table('attachment')
            ->join('stored_file', 'stored_file.id', '=', 'attachment.stored_file_id')
            ->where('attachment.billed_account_id', $account->id)
            ->whereNotNull('attachment.deleted_at')
            ->sum('stored_file.byte_size');

        $toFree = $overBytes - $trashedBytes;
        $freed = 0;

        // Ett strömmande svep, inte en fråga per bilaga och inte hela listan i
        // minnet. Frågan är App\Models\UsageCounter::calculateStorageBytes()
        // formulerad för urvalet — samma join mot `stored_file`, de levande
        // bilagorna — och `orderBy` är App\Console\EnforcesDowngrades
        // ordning, så förhandsvisningen räknar i exakt den ordning steg 4
        // raderar i.
        $rows = $toFree <= 0 ? [] : DB::table('attachment')
            ->join('stored_file', 'stored_file.id', '=', 'attachment.stored_file_id')
            ->where('attachment.billed_account_id', $account->id)
            ->whereNull('attachment.deleted_at')
            ->orderByDesc('attachment.created_at')
            ->orderByDesc('attachment.id')
            ->select('stored_file.byte_size')
            ->cursor();

        foreach ($rows as $row) {
            if ($freed >= $toFree) {
                break;
            }

            $freed += (int) $row->byte_size;
            $attachments++;
        }

        return [
            'freeStorageLabel' => Number::fileSize($freeLimit),
            'overBytes' => $overBytes,
            'overLabel' => Number::fileSize($overBytes),
            'attachmentsToRemove' => $attachments,
        ];
    }

    /**
     * Hur många dagar av fristen som återstår, räknat på serverns datum
     * (Beslut 5). Negativt blir noll: en passerad frist visas som "0 dagar
     * kvar", aldrig som ett negativt tal.
     *
     * Dygnet räknas ur två tidsstämplar och inte med `diffInDays()`, vars
     * teckenkonvention skiljer sig mellan Carbon-versioner — samma beräkning
     * som resources/js/components/trashPresentation.js gör på klientsidan för
     * papperskorgen.
     *
     * Ett konto utan prenumeration har ingen `grace_until` och därmed ingen
     * frist: `null`, och vyn utelämnar raden (Beslut 5, och samma fall som
     * App\Console\EnforcesDowngrades lämnar orört).
     */
    private function graceDaysLeft(?Subscription $subscription): ?int
    {
        $graceUntil = $subscription?->grace_until;

        if ($graceUntil === null) {
            return null;
        }

        $seconds = $graceUntil->getTimestamp() - now()->getTimestamp();

        return max(0, (int) floor($seconds / 86400));
    }

    /**
     * Andelen av taket som är förbrukad, i hela procent, för stapeln i vyn.
     * `null` när taket är obegränsat — en stapel mot en gräns som inte finns
     * vore påhittad (Beslut 4).
     *
     * Klampad vid 100: ett konto över sin gräns har en full stapel, och hur
     * långt över det ligger står i talen bredvid i stället.
     */
    private function percent(int $usedBytes, ?int $limitBytes): ?int
    {
        if ($limitBytes === null || $limitBytes <= 0) {
            return null;
        }

        return min(100, (int) round($usedBytes / $limitBytes * 100));
    }

    /**
     * Planens pris som en färdig sträng. Gratisplanen säger "kostnadsfritt" i
     * stället för "0 EUR" — talet är rätt och meningen fel.
     *
     * Priset ligger i minsta valutaenhet och delas med 100: valutorna (EUR,
     * SEK, USD) har två decimaler. En valuta utan decimaler (JPY) skulle behöva
     * en egen division, och då är det här raden som ska ändras.
     *
     * Ett betalt abonnemang visas i sin egen valuta ([[ADR-0141 Priser i
     * kronor och dollar]]); saknas beloppet, visas euro. En familjemedlem som
     * får planen av betalaren har ingen egen valuta för den.
     */
    private function priceLabel(Account $account, Plan $plan, ?Subscription $subscription): string
    {
        if ((int) $plan->price_amount === 0) {
            return (string) trans('ui.plan.price_free');
        }

        $amount = (int) $plan->price_amount;
        $currency = (string) $plan->price_currency;

        $fromFamily = $account->familyMembership !== null
            && (int) $plan->planLimit('family_members') > 0;

        if (! $fromFamily && $subscription?->source === 'paid' && $subscription->price_currency !== null) {
            $own = $plan->priceIn($subscription->price_currency);

            if ($own !== null) {
                $amount = $own;
                $currency = $subscription->price_currency;
            }
        }

        return (string) Number::currency($amount / 100, $currency, app()->getLocale());
    }

    /**
     * En numerisk gräns som `int` eller `null` (obegränsat).
     *
     * `Plan::planLimit()` svarar `int|bool|null` därför att funktionsgränserna
     * är booleska — för de numeriska nycklarna är
     * `true`/`false` en trasig planrad. Den kastar hellre än visar något:
     * att göra en boolean till `null` vore att rita "obegränsat" för ett konto
     * som i själva verket nekas på en gräns, och det är precis den riktning
     * felet inte får gå (Beslut 4). Samma hållning som
     * `Plan::planLimit()`s eget undantag för en okänd nyckel och
     * `Account::currentPlan()`s för en saknad gratisplan: ett trasigt system
     * ska märkas, inte tigas ihjäl.
     *
     * `null` är obegränsat och passerar oförändrat.
     */
    private function intLimit(string $key, int|bool|null $limit): ?int
    {
        if (is_int($limit)) {
            return $limit;
        }

        if ($limit === null) {
            return null;
        }

        throw new RuntimeException("Plangränsen [{$key}] är inte ett tal.");
    }

    /**
     * Valet av aktiv container ([[ADR-0138 Vilande containrar]] § 2): `null`
     * när kontot inte ligger över taket. Annars `chosen` — den aktiva
     * containern när ett giltigt val är gjort — och `containers`, kontots egna
     * levande containrar med `active` för dem som inte vilar nu. Räknas på
     * containerraderna och inte på räknaren. Anropas bara av plansidan, inte av
     * de delade propsen, som läser handle() på varje sida.
     *
     * @return array{chosen: array{ulid: string, name: string}|null, containers: list<array{ulid: string, name: string, active: bool}>}|null
     */
    public function activeContainer(Account $account): ?array
    {
        $limit = $this->intLimit('containers', $account->planLimit('containers'));

        if ($limit === null) {
            return null;
        }

        $containers = Container::query()
            ->where('account_id', $account->id)
            ->whereNull('inbox_user_id')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'ulid', 'name']);

        if ($containers->count() <= $limit) {
            return null;
        }

        $dormant = app(DormantContainers::class)->idsForAccount($account);
        $chosenId = $account->active_container_id === null ? null : (int) $account->active_container_id;
        $chosen = $chosenId === null ? null : $containers->firstWhere('id', $chosenId);

        return [
            'chosen' => $chosen === null ? null : ['ulid' => $chosen->ulid, 'name' => $chosen->name],
            'containers' => $containers->map(fn (Container $container): array => [
                'ulid' => $container->ulid,
                'name' => $container->name,
                'active' => ! in_array($container->id, $dormant, true),
            ])->values()->all(),
        ];
    }
}
