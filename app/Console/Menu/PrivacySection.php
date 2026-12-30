<?php

namespace App\Console\Menu;

use App\Models\PrivacyRequest;
use App\Models\PrivacyRequestAttachment;

/**
 * Begäranden från registrerade, se [[ADR-0095 Integritetsbegäranden]]. De
 * fasta värdena läses ur config/privacy.php, som kommandona prövar mot.
 */
class PrivacySection extends CaseSection
{
    public const ACTIONS = [
        'privacy:show' => 'Visa ärendet igen',
        'privacy:verify' => 'Anteckna en verifiering',
        'privacy:link' => 'Koppla till ett konto och en person',
        'privacy:assign' => 'Fördela och sätt prioritet',
        'privacy:assess' => 'Anteckna en bedömning',
        'privacy:action' => 'Anteckna en åtgärd',
        'privacy:collect' => 'Sammanställ personens uppgifter',
        'privacy:communicate' => 'Anteckna kommunikation',
        'privacy:note' => 'Skriv en anteckning',
        'privacy:status' => 'Byt status',
        'privacy:extend' => 'Förläng fristen',
        'privacy:deadline' => 'Räkna om fristen från en ny dag',
        'privacy:restrict' => 'Sätt en begränsning',
        'privacy:unrestrict' => 'Häv en begränsning',
        'privacy:attach' => 'Lägg till en bilaga',
        'privacy:detach' => 'Ta bort en bilaga',
    ];

    /** Raden i huvudmenyn: öppna ärenden och den närmaste fristen. */
    public static function summary(): string
    {
        $open = PrivacyRequest::query()->whereIn('status', self::values('open_statuses'));
        $count = $open->count();

        if ($count === 0) {
            return 'Integritet · inga öppna';
        }

        $next = $open->orderBy('deadline_at')->firstOrFail();

        return "Integritet · {$count} ".($count === 1 ? 'öppet' : 'öppna').', '.self::deadline($next);
    }

    protected function title(): string
    {
        return 'Integritet';
    }

    protected function showCommand(): string
    {
        return 'privacy:show';
    }

    protected function cases(bool $all): array
    {
        return PrivacyRequest::query()
            ->when(! $all, fn ($query) => $query->whereIn('status', self::values('open_statuses')))
            ->orderBy('deadline_at')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (PrivacyRequest $request): array => [
                $request->reference => "{$request->reference} · {$request->type} · {$request->status} · "
                    .($request->closed_at === null ? self::deadline($request) : 'avslutat'),
            ])
            ->all();
    }

    protected function extraChoices(): array
    {
        return [
            'ny' => 'Öppna ett nytt ärende',
            'lista' => 'Visa de öppna ärendena som tabell',
            'begransade' => 'Visa ärenden med gällande begränsning',
        ];
    }

    /** @psalm-cli-only */
    protected function extra(string $choice): void
    {
        match ($choice) {
            'ny' => $this->create(),
            'begransade' => $this->run('privacy:list', ['--restricted' => true]),
            default => $this->run('privacy:list'),
        };
    }

    /** @psalm-cli-only */
    protected function arguments(string $command, string $reference): ?array
    {
        return match ($command) {
            'privacy:verify' => [
                'subject' => $this->value('Vad prövades?', self::values('verification_subjects')),
                '--method' => $this->value('Metod', self::values('verification_methods')),
                '--result' => $this->value('Resultat', self::values('verification_results')),
                '--note' => $this->optional('Anteckning'),
            ],
            'privacy:link' => [
                '--account' => $this->optional('Kontots ULID'),
                '--user' => $this->optional('Personens ULID'),
            ],
            'privacy:assign' => [
                'assignee' => $this->optional('Vem ska sköta ärendet?'),
                '--priority' => $this->optionalValue('Prioritet', self::values('priorities')),
            ],
            'privacy:assess' => [
                '--role' => $this->value('Mimers roll', self::values('roles')),
                '--activity' => $this->required('Vilken behandling gäller bedömningen?'),
                '--basis' => $this->value('Rättslig grund', self::values('legal_bases')),
                '--decision' => $this->value('Beslut', self::values('decisions')),
                '--rationale' => $this->required('Motivering'),
                '--data-set' => $this->optional('Datamängd'),
            ],
            'privacy:action' => $this->action(),
            'privacy:communicate' => [
                'kind' => $this->value('Vad gällde det?', self::values('communication_kinds')),
                '--direction' => $this->value('Riktning', ['in', 'out']),
                '--channel' => $this->value('Kanal', self::values('channels')),
                '--note' => $this->optional('Anteckning'),
            ],
            'privacy:note' => ['text' => $this->required('Anteckning')],
            'privacy:status' => [
                'status' => $this->value('Ny status', self::values('statuses')),
                '--reason' => $this->optional('Skäl'),
            ],
            'privacy:extend' => [
                'months' => $this->value('Antal månader', array_map(strval(...), self::values('extension_months'))),
                '--reason' => $this->required('Skäl'),
            ],
            'privacy:deadline' => [
                '--from' => $this->required('Räkna fristen från (ÅÅÅÅ-MM-DD)'),
                '--reason' => $this->required('Skäl'),
            ],
            'privacy:restrict' => ['--scope' => $this->required('Vilka uppgifter och ändamål gäller begränsningen?')],
            'privacy:unrestrict' => ['--reason' => $this->required('Skäl')],
            'privacy:attach' => ['path' => $this->required('Sökväg till filen på servern')],
            'privacy:detach' => $this->detach($reference),
            default => [],
        };
    }

    /** @psalm-cli-only */
    private function create(): void
    {
        $this->run('privacy:open', [
            'type' => $this->value('Vad gäller begäran?', self::values('types')),
            '--name' => $this->required('Personens namn'),
            '--email' => $this->required('Personens e-postadress'),
            '--description' => $this->required('Vad begär personen?'),
            '--received' => $this->optional('Mottagen (ÅÅÅÅ-MM-DD), tomt för i dag'),
            '--on-behalf-of' => $this->optional('Huvudman, om ett ombud skriver'),
            '--by' => $this->by,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function action(): array
    {
        $system = $this->value('System', self::values('systems'));
        $operation = $this->value('Vad gjordes?', self::values('operations'));
        $categories = [];

        do {
            $categories[] = $this->value('Datakategori', self::values('data_categories'));
        } while ($this->agree('Lägga till en kategori till?'));

        return [
            '--system' => $system,
            '--operation' => $operation,
            '--category' => array_values(array_unique($categories)),
            '--retention-reason' => $operation === 'retained'
                ? $this->value('Skäl att behålla', self::values('retention_reasons'))
                : '',
            '--feature' => $operation === 'self_service'
                ? $this->value('Funktion', self::values('self_service_features'))
                : '',
            '--note' => $this->optional('Anteckning'),
        ];
    }

    /**
     * @return array<string, mixed>|null
     *
     * @psalm-cli-only
     */
    private function detach(string $reference): ?array
    {
        $attachments = PrivacyRequest::query()
            ->where('reference', $reference)
            ->firstOrFail()
            ->attachments()
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (PrivacyRequestAttachment $attachment): array => [
                $attachment->ulid => "{$attachment->original_name} · {$attachment->ulid}",
            ])
            ->all();

        if ($attachments === []) {
            $this->menu->line('Ärendet har inga bilagor.');

            return null;
        }

        $ulid = $this->choose('Vilken bilaga?', $attachments);

        if ($ulid === self::BACK) {
            return null;
        }

        $reason = $this->required('Skäl');

        return $this->agree('Ta bort bilagan?')
            ? ['attachment_ulid' => $ulid, '--reason' => $reason]
            : null;
    }

    private static function deadline(PrivacyRequest $request): string
    {
        $days = (int) today()->diffInDays($request->deadline_at->copy()->startOfDay(), false);

        return match (true) {
            $days < 0 => 'försenat '.abs($days).' d',
            $days === 0 => 'frist i dag',
            default => "{$days} d kvar",
        };
    }

    /**
     * @return array<int, mixed>
     */
    private static function values(string $key): array
    {
        return array_values((array) config("privacy.{$key}"));
    }
}
