<?php

namespace App\Console\Menu;

use Illuminate\Console\Command;
use Laravel\Prompts\Prompt;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * En avdelning i menyn, se [[ADR-0142 Menyn i terminalen]].
 *
 * Avdelningen samlar in värden och kör kommandon. Den prövar inga regler och
 * skriver aldrig själv i databasen: det gör kommandona.
 */
abstract class Section
{
    protected const BACK = 'tillbaka';

    public function __construct(
        protected readonly Command $menu,
        protected readonly CommandRunner $runner,
        protected readonly string $by,
    ) {}

    /**
     * Visa avdelningen tills handläggaren går tillbaka.
     *
     * @psalm-cli-only
     */
    abstract public function open(): void;

    /**
     * Kör kommandot och kom alltid tillbaka hit, också när det misslyckas.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @psalm-cli-only
     */
    protected function run(string $command, array $arguments = []): void
    {
        $this->menu->newLine();

        try {
            $exitCode = $this->runner->run($this->menu, $command, $this->filled($arguments));

            if ($exitCode !== Command::SUCCESS) {
                $this->menu->warn("{$command} gick inte igenom.");
            }
        } catch (Throwable $e) {
            report($e);
            $this->menu->error("{$command} avbröts av ett fel: ".$e->getMessage());
        } finally {
            // Kommandot pekar om Prompts till sin egen utdata.
            Prompt::setOutput($this->menu->getOutput());
        }

        $this->menu->newLine();
    }

    /**
     * @param  array<string, string>  $options
     */
    protected function choose(string $label, array $options): string
    {
        return (string) select(
            label: $label,
            options: [...$options, self::BACK => 'Tillbaka'],
            scroll: 12,
        );
    }

    protected function required(string $label, string $hint = ''): string
    {
        return trim(text(label: $label, required: 'Fältet måste fyllas i.', hint: $hint));
    }

    protected function optional(string $label, string $default = ''): string
    {
        return trim(text(label: $label, default: $default, hint: 'Får lämnas tomt.'));
    }

    protected function agree(string $label, bool $default = false): bool
    {
        return confirm(label: $label, default: $default, yes: 'Ja', no: 'Nej');
    }

    /**
     * Ett tomt frivilligt fält skickas inte alls. Argument skickas alltid:
     * de är obligatoriska, och `privacy:assign` tar en tom sträng.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function filled(array $arguments): array
    {
        return array_filter(
            $arguments,
            fn (mixed $value, string $key): bool => ! str_starts_with($key, '--') || ! in_array($value, [null, '', false, []], true),
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
