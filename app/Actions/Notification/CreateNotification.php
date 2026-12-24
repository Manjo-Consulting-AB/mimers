<?php

namespace App\Actions\Notification;

use App\Models\Account;
use App\Models\Container;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Notification\NotificationPreferences;
use App\Support\Notification\QuietHours;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Skapar en notis — den ENDA vägen in i `notification`, se issue 30
 * (M5 Notiser). En notis skapas som en rad och levereras sedan av kön,
 * aldrig synkront i ett request ([[ADR-0010 Notisarkitektur]] § Beslut); den
 * här actionen skriver bara utboksraden och leveransraderna. Ingenting
 * skickas av den — leveransen är 34a, kanalerna 32a och 37b.
 *
 * Idempotent mot minutcronen (Beslut 7): en generator som frågar "vilka
 * förekomster förfaller idag" svarar likadant sextio gånger i timmen
 * ([[Notiser]] § notification). En nyckel i `dedupe_key` betyder "samma
 * logiska händelse" — finns raden redan returneras den befintliga, utan ny
 * notis, utan nya leveransrader, utan undantag. `dedupe_key = null`
 * dedupliceras aldrig: flera rader är rätt för en engångshändelse, fel för
 * allt en cron skapar.
 *
 * Allt sker i EN transaktion (Beslut 7): notisraden och leveransraderna
 * skapas tillsammans eller inte alls. Två samtidiga cronkörningar kan båda se
 * att raden saknas, så uniknyckelbrottet på `dedupe_key` fångas, raden läses
 * om och returneras — en `firstOrCreate` som inte fångar kastet vore samma
 * sak som ingen dedupe alls den dag två körningar överlappar.
 *
 * I den här issuen skapas en leveransrad per notis och påslagen kanal, vald
 * utifrån mottagarens preferenser (31a § Beslut 6). E-posten blir `pending`
 * och plockas av kön; `in_app` blir `sent` direkt, med `sent_at` satt
 * (issue 383 § 4). Unik `(notification_id, channel)` är den ANDRA spärren mot
 * dubbletter och gäller även när `dedupe_key` är null: samma notis kan aldrig
 * få två leveransrader på samma kanal. Dedupe-spärrarna gäller alltså
 * oförändrat även för den nya kanalen.
 *
 * **Ett bekräftat dödsfall tystar leveransen till personen** (issue 586 ·
 * [[ADR-0112 Konto efter dödsfall]] § 9). Raden skrivs ändå: outboxen är
 * händelseloggen ([[ADR-0010 Notisarkitektur]] § Beslut), och en händelse som
 * inträffade ska gå att läsa. Men ingen leveransrad skapas, så personen får
 * varken mejl eller en rad i appen. Frågan ställs på MOTTAGAREN, aldrig på
 * kontot notisen adresseras till: en levande medlem i den avlidnes container
 * har ett eget konto och ska fortfarande få `task.due`, medan den avlidne som
 * gäst i någon annans container inte ska få något. Webhookarna ställs på det
 * adresserade kontot i stället — en endpoint är kontots egen och följer
 * kontot, inte mottagaren.
 *
 * **`$channels` är ett undantag för en typ vars kanalval inte kan bo i
 * preferensmodellen.** Nycklarna i `NotificationPreferences` ritas som
 * växlar på inställningssidan, och `container.locked` (issue 586) ska bara
 * synas i appen utan att bli en inställning. Anroparen som vet det skickar
 * kanalerna explicit; alla andra lämnar parametern null och får
 * preferensvalet precis som förut.
 */
class CreateNotification
{
    public function __construct(
        private readonly NotificationPreferences $preferences,
        private readonly QuietHours $quietHours,
    ) {}

    /**
     * @param  bool  $silent  Skapa notisen utan leverans: ingen rad i
     *                        `notification_delivery` och ingen webhook. Raden
     *                        står kvar som händelselogg och bär sin
     *                        `dedupe_key`. Används för en vilande container
     *                        ([[ADR-0138 Vilande containrar]] § 4 och 8): den
     *                        är tyst, och när den vaknar finns nyckeln redan,
     *                        så uppgiften ger inget meddelande i efterhand.
     * @param  list<string>|null  $channels  Kanalerna att leverera på, när
     *                                       typens val inte ska komma ur
     *                                       preferensmodellen. Null = det
     *                                       vanliga valet.
     */
    public function handle(
        string $type,
        Account $account,
        ?User $user = null,
        ?Container $container = null,
        ?Model $subject = null,
        array $payload = [],
        ?string $dedupeKey = null,
        ?array $channels = null,
        bool $silent = false,
    ): Notification {
        return DB::transaction(function () use ($type, $account, $user, $container, $subject, $payload, $dedupeKey, $channels, $silent): Notification {
            if ($dedupeKey !== null) {
                $existing = $this->findByDedupeKey($dedupeKey);

                if ($existing !== null) {
                    return $existing;
                }
            }

            try {
                $notification = new Notification;
                $notification->type = $type;
                $notification->account_id = $account->getKey();
                $notification->user_id = $user?->getKey();
                $notification->container_id = $container?->getKey();
                $notification->subject_type = $subject?->getMorphClass();
                $notification->subject_id = $subject?->getKey();
                $notification->payload = $payload;
                $notification->dedupe_key = $dedupeKey;
                // Tidigaste leverans utifrån mottagarens tysta timmar, i
                // mottagarens tidszon; allt lagras i UTC (31a § Beslut 5).
                // Carbon::instance gör returvärdet konkret — Eloquent castar
                // `available_at` till Carbon och Larastan nekar gränssnittet.
                $notification->available_at = Carbon::instance($this->quietHours->availableAt($user, now()));
                $notification->save();

                // Ett bekräftat dödsfall tystar leveransen till personen
                // (issue 586), men raden ovan står kvar som händelselogg.
                // Frågan ställs på mottagaren, inte på kontot notisen
                // adresseras till — se klassdocblocket. Saknas en mottagare
                // finns ingen person att tysta, och då gäller kontot.
                if (! $silent && ! $this->isDeliverySilenced($account, $user)) {
                    // Kanalerna kommer från preferenserna (Beslut 6), eller
                    // från anroparen när typen inte får en växel på
                    // inställningssidan (issue 586 · `container.locked`). En
                    // notis vars enda kanal är avstängd får INGEN leveransrad
                    // — men notisraden ovan skapades ändå: outboxen är
                    // händelseloggen, och 35 (veckosammanfattningen) och 37b
                    // (webhookarna) läser `notification`, inte
                    // `notification_delivery`.
                    //
                    // `in_app` skrivs som `sent` redan här (issue 383 § 4):
                    // listan läser till deliveryraden och ingen kö behövs, så
                    // det finns ingenting att vänta på. Tysta timmar påverkar
                    // den inte ([[ADR-0077 Notislistan i appen]] § 6) — de
                    // skjuter `notification.available_at`, och listan läser
                    // `notification.created_at`. `attempts` står kvar på 0:
                    // det är inget leveransförsök, bara en direkt skrivning.
                    $leveransKanaler = $channels ?? $this->preferences->channelsFor($user, $type);

                    foreach ($leveransKanaler as $channel) {
                        $delivery = new NotificationDelivery;
                        $delivery->notification_id = $notification->getKey();
                        $delivery->channel = $channel;
                        // Valet mellan direktleverans och veckosammanfattning
                        // fryses in här, från samma preferensuppslag som
                        // avgjorde `enabled` (35 § Beslut 2): en användare som
                        // ändrar sin inställning på tisdagen ska inte
                        // retroaktivt ändra hur måndagens redan skapade notis
                        // levereras. För `in_app` är svaret alltid falskt.
                        $delivery->digest = $this->preferences->digest($user, $type, $channel);
                        $delivery->status = $channel === NotificationDelivery::CHANNEL_IN_APP
                            ? NotificationDelivery::STATUS_SENT
                            : NotificationDelivery::STATUS_PENDING;
                        $delivery->attempts = 0;
                        $delivery->sent_at = $channel === NotificationDelivery::CHANNEL_IN_APP ? now() : null;
                        $delivery->save();
                    }
                }

                // Utfläkningen till webhook-endpoints, issue 37b § Beslut 3:
                // den sker här, när notisen skapas, i samma transaktion —
                // inte i leveransloopen. Vid skapandet är mängden känd och
                // transaktionen redan öppen; i loopen i stället skulle
                // kräva en fråga "vilka notiser har ännu inte fläkts ut",
                // utan naturlig avgränsning. En endpoint som registreras
                // imorgon får inte gårdagens händelser: webhooken är en
                // prenumeration framåt, inte ett arkiv.
                //
                // Webhookarna prövas på det adresserade kontot, inte på
                // mottagaren: en endpoint är kontots egen (issue 586).
                //
                // `event_types` är en JSON-kolumn (i sqlite TEXT, castad
                // till array på modellen, 37a). Endpointsen läses och
                // filtreras i PHP — ett konto har enstaka endpoints, och en
                // JSON_CONTAINS skulle göra frågan omöjlig att köra i
                // sqlite-testsviten.
                if (! $silent && ! $account->isDeceasedConfirmed()) {
                    foreach ($this->webhookEndpointsFor($account, $type) as $endpoint) {
                        $delivery = new WebhookDelivery;
                        $delivery->webhook_endpoint_id = $endpoint->getKey();
                        $delivery->notification_id = $notification->getKey();
                        $delivery->status = WebhookDelivery::STATUS_PENDING;
                        $delivery->attempts = 0;
                        $delivery->next_attempt_at = now();
                        $delivery->save();
                    }
                }

                return $notification;
            } catch (UniqueConstraintViolationException $e) {
                if ($dedupeKey === null) {
                    throw $e;
                }

                // Två cronkörningar hann båda se att raden saknades och den
                // här tappade racet på uniknyckeln. Omläsningen MÅSTE vara
                // låsande: den första läsningen ovan etablerade transaktionens
                // snapshot, och under MySQL:s REPEATABLE READ ser en vanlig
                // SELECT fortsatt raden som saknad trots att konkurrenten
                // hann committa. En låsande läsning läser senaste committade
                // data, inte snapshotten (issue 30 § Beslut 7).
                $existing = $this->findByDedupeKey($dedupeKey, locking: true);

                if ($existing === null) {
                    throw $e;
                }

                return $existing;
            }
        });
    }

    /**
     * Ska leveransraderna till personen utelämnas? Frågan ställs på
     * mottagarens egna konton — se klassdocblocket — och faller tillbaka på
     * det adresserade kontot när notisen saknar mottagare.
     */
    private function isDeliverySilenced(Account $account, ?User $user): bool
    {
        return $user === null
            ? $account->isDeceasedConfirmed()
            : Account::hasConfirmedDeceased($user);
    }

    private function findByDedupeKey(string $dedupeKey, bool $locking = false): ?Notification
    {
        return Notification::query()
            ->where('dedupe_key', $dedupeKey)
            ->when($locking, fn ($query) => $query->lockForUpdate())
            ->first();
    }

    /**
     * Kontots AKTIVA endpoints som prenumererar på notistypen — mottagarna av
     * utfläkningen (issue 37b § Beslut 3). En inaktiv endpoint (is_active =
     * false, efter automatisk inaktivering eller manuell avstängning) får inga
     * nya rader. Filtreringen på `event_types` sker i PHP, inte i SQL — se
     * kommentaren i handle().
     *
     * @return Collection<int, WebhookEndpoint>
     */
    private function webhookEndpointsFor(Account $account, string $type): Collection
    {
        return WebhookEndpoint::query()
            ->where('account_id', $account->getKey())
            ->where('is_active', true)
            ->get()
            ->filter(fn (WebhookEndpoint $endpoint): bool => in_array($type, $endpoint->event_types, true))
            ->values();
    }
}
