<?php

namespace App\Console\Menu;

use App\Models\Container;
use App\Models\EstateCase;
use App\Support\Sort\NameOrder;

/**
 * Ärendena efter ett dödsfall, se [[ADR-0112 Konto efter dödsfall]].
 */
class EstateSection extends CaseSection
{
    public const ACTIONS = [
        'estate:show' => 'Visa ärendet igen',
        'estate:link' => 'Koppla till den avlidnes konto',
        'estate:confirm-death' => 'Bekräfta dödsfallet',
        'estate:verify-authority' => 'Bekräfta behörigheten',
        'estate:export' => 'Beställ export av kontot',
        'estate:transfer' => 'För över en container',
        'estate:object' => 'Anteckna en invändning',
        'estate:lift-objection' => 'Häv en invändning',
        'estate:note' => 'Skriv en anteckning',
        'estate:revert' => 'Häv det bekräftade dödsfallet',
        'estate:close' => 'Stäng ärendet',
        'estate:delete' => 'Radera kontot',
    ];

    /** Raden i huvudmenyn. */
    public static function summary(): string
    {
        $count = EstateCase::query()->whereNull('closed_at')->count();

        return 'Dödsbon · '.match ($count) {
            0 => 'inga öppna',
            1 => '1 öppet',
            default => "{$count} öppna",
        };
    }

    protected function title(): string
    {
        return 'Dödsbon';
    }

    protected function showCommand(): string
    {
        return 'estate:show';
    }

    protected function cases(bool $all): array
    {
        return EstateCase::query()
            ->when(! $all, fn ($query) => $query->whereNull('closed_at'))
            ->orderBy('received_at')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (EstateCase $case): array => [
                $case->reference => "{$case->reference} · {$case->status} · mottaget ".$case->received_at->format('Y-m-d'),
            ])
            ->all();
    }

    protected function extraChoices(): array
    {
        return [
            'ny' => 'Öppna ett nytt ärende',
            'lista' => 'Visa de öppna ärendena som tabell',
        ];
    }

    /** @psalm-cli-only */
    protected function extra(string $choice): void
    {
        if ($choice === 'lista') {
            $this->run('estate:list', ['--by' => $this->by]);

            return;
        }

        $this->run('estate:open', [
            'name' => $this->required('Namn på den som skriver till oss'),
            'email' => $this->required('E-postadress dit svaret går', 'Aldrig den avlidnes adress.'),
            '--jurisdiction' => $this->optional('Land, två bokstäver'),
            '--by' => $this->by,
        ]);
    }

    /** @psalm-cli-only */
    protected function arguments(string $command, string $reference): ?array
    {
        return match ($command) {
            'estate:link' => ['--account' => $this->required('Kontots ULID')],
            'estate:confirm-death' => $this->confirmed(
                ['--document' => $this->required('Handlingens typ, utfärdare och datum')],
                'Bekräfta dödsfallet? Kontot låses.',
            ),
            'estate:verify-authority' => [
                '--document' => $this->required('Handlingens typ, utfärdare och datum'),
                '--jurisdiction' => $this->optional('Land, två bokstäver'),
            ],
            'estate:transfer' => $this->transfer($reference),
            'estate:object' => ['--note' => $this->optional('Varför invänder företrädaren?')],
            'estate:note' => ['text' => $this->required('Anteckning')],
            'estate:revert' => $this->confirmed([], 'Häva det bekräftade dödsfallet?'),
            'estate:close' => $this->confirmed([], 'Stänga ärendet?'),
            // `estate:delete` ställer sin egen fråga.
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|null
     */
    private function confirmed(array $arguments, string $question): ?array
    {
        return $this->agree($question) ? $arguments : null;
    }

    /**
     * @return array<string, mixed>|null
     *
     * @psalm-cli-only
     */
    private function transfer(string $reference): ?array
    {
        $accountId = EstateCase::query()->where('reference', $reference)->value('account_id');

        // Inboxen går inte att föra över, så den visas inte.
        $containers = $accountId === null ? [] : NameOrder::orderBy(
            Container::query()->where('account_id', $accountId)->whereNull('inbox_user_id'),
            null,
            'name',
        )->get()
            ->mapWithKeys(fn (Container $container): array => [
                $container->ulid => "{$container->name} · {$container->ulid}",
            ])
            ->all();

        if ($containers === []) {
            $this->menu->line('Ärendet har inget konto med en container att föra över.');

            return null;
        }

        $ulid = $this->choose('Vilken container?', $containers);

        if ($ulid === self::BACK) {
            return null;
        }

        return $this->confirmed(
            ['--container' => $ulid, '--to' => $this->required('Mottagarens e-postadress')],
            'Föra över containern?',
        );
    }
}
