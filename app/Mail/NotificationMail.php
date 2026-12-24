<?php

namespace App\Mail;

use App\Models\User;
use App\Support\Notification\LocaleResolver;
use App\Support\Notification\NotificationPreferences;
use App\Support\Notification\OtherLanguageLink;
use App\Support\Notification\UnsubscribeLink;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Number;

/**
 * Mejlet App\Support\Notification\EmailChannel skickar för en notis, se issue
 * 32a § Beslut 3–5 och 32b § Beslut 4–5. Mailet bär notistypen och dess
 * `payload` vidare till markdown-vyn `mail/notification`, som översätter
 * brödtexten ur `lang/en/notiser.php`; ämnesraden översätts här i
 * `envelope()`.
 *
 * Sedan 32b känner mailet även mottagaren och bär avregistreringslänken: dels
 * som sidfot i vyn, dels som `List-Unsubscribe`- och
 * `List-Unsubscribe-Post`-headers (Beslut 4). Headrarna får Gmails och Apple
 * Mails egna avanmälningsknapp att synas överst i mejlet — den POSTar den
 * signerade URL:en direkt (One-Click, RFC 8058) utan att någon tryckt på en
 * knapp på en webbsida.
 *
 * Nyckelregeln (Beslut 4) är identisk i båda lagren: punkten i `task.due`
 * byts mot understreck och nyckeln läses som `notiser.task_due.*`.
 *
 * `payload` skickas rakt in i `trans()` som ersättningsarray — kanalen lägger
 * inte till, formulerar om eller hittar på fält. En payloadnyckel med `:` i
 * vore en oändlig förvirring för Laravels `:nyckel`-byte; fältnamnen ägs av
 * generatorerna i 34b, som ska hålla sig till bokstäver och understreck.
 */
class NotificationMail extends Mailable
{
    private ?string $unsubscribeUrl = null;

    private ?string $actionUrl = null;

    private ?string $disconnectUrl = null;

    private ?string $otherLanguageUrl = null;

    /** Sant när mejlet ritas som webbsida på det andra språket. */
    private bool $webPage = false;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        private readonly User $user,
        public readonly string $type,
        public readonly array $payload,
        private readonly ?string $notificationUlid = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->type === 'agent.deleted'
                ? trans_choice('notiser.agent_deleted.subject', (int) ($this->payload['total'] ?? 0), $this->payload)
                : trans('notiser.'.str_replace('.', '_', $this->type).'.subject', $this->textPayload()),
        );
    }

    /**
     * Bär mejlet en länk som handlar utan inloggning? Då får det båda språken
     * i samma mejl för den som får svenska, och ingen webbsida
     * ([[ADR-0133 Svenska som andra språk]] § 7).
     */
    public static function hasOneTimeLink(string $type, array $payload): bool
    {
        return ($type === 'trusted_contact.requested' && isset($payload['request']))
            || ($type === 'agent.connected' && isset($payload['agent_ulid']));
    }

    /**
     * Mejlet som webbsida: utan avregistrering och utan språklänk, eftersom
     * båda hade skapat en ny signerad länk med ny livstid.
     */
    public function asWebPage(): self
    {
        $this->webPage = true;

        return $this;
    }

    public function content(): Content
    {
        $locale = app()->getLocale();
        $locales = app(LocaleResolver::class);
        $swedish = ! $this->webPage && $locales->allowsSwedish($this->user);
        $oneTime = self::hasOneTimeLink($this->type, $this->payload);

        return new Content(
            markdown: 'mail.notification',
            with: [
                'type' => $this->type,
                'payload' => $this->textPayload(),
                // `payload` är också en publik egenskap och skriver över raden
                // ovan i vyn; ersättningarna bär därför ett eget namn.
                'replacements' => $this->textPayload(),
                'tasks' => $this->payload['tasks'] ?? [],
                'unsubscribeUrl' => $this->unsubscribeUrl(),
                'actionUrl' => $this->actionUrl(),
                'disconnectUrl' => $this->disconnectUrl(),
                'secondLocale' => $swedish && $oneTime ? $locales->other($locale) : null,
                'otherLocale' => $locales->other($locale),
                'otherLanguageUrl' => $swedish && ! $oneTime ? $this->otherLanguageUrl($locales->other($locale)) : null,
            ],
        );
    }

    public function headers(): Headers
    {
        $url = $this->unsubscribeUrl();

        // Ett obligatoriskt mejl har ingen avregistrering: länken hade lett
        // till 404 (UnsubscribeController känner bara preferensytans typer),
        // och en One-Click-länk som inte går att använda är sämre än ingen
        // (RFC 8058). Se NotificationPreferences::isMandatoryEmail().
        if ($url === null) {
            return new Headers;
        }

        return new Headers(text: [
            'List-Unsubscribe' => "<{$url}>",
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    /**
     * Knappens adress. Går till papperskorgen när det som raderats kan
     * återställas där (issue 406 § 4); de andra typerna behåller appens
     * startsida.
     */
    private function actionUrl(): string
    {
        return $this->actionUrl ??= match ($this->type) {
            'agent.connected', 'agent.access_lost' => url('/settings/agents'),
            'agent.deleted' => url('/trash'),
            'account.downgrade_warning', 'account.containers_paused', 'account.containers_pausing',
            'subscription.renewing', 'subscription.payment_failed' => url('/settings/plan'),
            // Issue 882 · ADR-0138 § 7: en vilande container går att läsa, så
            // knappen leder dit. Saknas ULID:n faller den på appens startsida.
            'container.paused' => isset($this->payload['container_ulid'])
                ? url('/containers/'.$this->payload['container_ulid'])
                : (string) config('app.url'),
            // Issue 794 · ADR-0128 Pro+ Familj: familjeavsnittet på plansidan
            // (issue 862).
            'family.membership_ended' => url('/settings/plan').'#family',
            // Issue 589: mejlet bär den signerade beslutsidan, så användaren
            // kan godkänna eller neka utan att först logga in. Saknas
            // begärans ULID (en handskriven rad) faller knappen tillbaka på
            // säkerhetssidan.
            'trusted_contact.requested' => isset($this->payload['request'])
                ? URL::temporarySignedRoute(
                    'trusted-contact-requests.decide',
                    now()->addDays(30),
                    ['trustedContactRequest' => $this->payload['request']],
                )
                : url('/settings/security').'#trusted-contacts',
            default => (string) config('app.url'),
        };
    }

    /**
     * Payloaden som ersättningar i texten. Listorna (`containers`, `tasks`)
     * kan inte gå in i `trans()` och skrivs som en uppräkning respektive
     * lämnas ur; `ends_on` skrivs som ett datum på mottagarens språk
     * (issue 882 · ADR-0138 § 7).
     *
     * @return array<string, mixed>
     */
    private function textPayload(): array
    {
        $payload = $this->payload;

        if (isset($payload['containers']) && is_array($payload['containers'])) {
            $payload['containers'] = implode(', ', $payload['containers']);
        }

        unset($payload['tasks']);

        if (isset($payload['ends_on'])) {
            $payload['date'] = Carbon::parse((string) $payload['ends_on'])
                ->locale(app()->getLocale())
                ->isoFormat('LL');
        }

        // Issue 2815 · förnyelsen: datum och belopp på mottagarens språk.
        if (isset($payload['renews_on'])) {
            $payload['date'] = Carbon::parse((string) $payload['renews_on'])
                ->locale(app()->getLocale())
                ->isoFormat('LL');
        }

        if (isset($payload['total'], $payload['currency'])) {
            $payload['amount'] = (string) Number::currency(
                ((int) $payload['total']) / 100,
                (string) $payload['currency'],
                app()->getLocale(),
            );
        }

        return $payload;
    }

    /** Issue 400 · den signerade bortkopplingen av en ny agent. */
    private function disconnectUrl(): ?string
    {
        if ($this->type !== 'agent.connected' || ! isset($this->payload['agent_ulid'])) {
            return null;
        }

        return $this->disconnectUrl ??= URL::temporarySignedRoute(
            'mcp.agents.disconnect',
            now()->addDays(7),
            ['agent' => $this->payload['agent_ulid']],
        );
    }

    private function otherLanguageUrl(string $locale): ?string
    {
        if ($this->notificationUlid === null) {
            return null;
        }

        return $this->otherLanguageUrl ??= app(OtherLanguageLink::class)->for(
            $this->notificationUlid,
            $locale,
            [['type' => $this->type, 'payload' => $this->payload]],
        );
    }

    private function unsubscribeUrl(): ?string
    {
        if ($this->webPage) {
            return null;
        }

        if (app(NotificationPreferences::class)->isMandatoryEmail($this->type)) {
            return null;
        }

        // Samma URL i sidfoten och List-Unsubscribe-headern — beräknad en gång
        // så att `expires` aldrig hinner skilja sig mellan de två.
        return $this->unsubscribeUrl ??= app(UnsubscribeLink::class)->for($this->user, $this->type);
    }
}
