<?php

namespace App\Console\Menu;

use function Laravel\Prompts\select;

/**
 * Det som integritetsärenden och dödsboärenden har gemensamt: välj ett ärende
 * i en lista och gör sedan något med det. Se [[ADR-0142 Menyn i terminalen]].
 *
 * Alla val visas oavsett ärendets status. Kommandot avgör om steget är
 * tillåtet, så regeln finns på ett ställe.
 */
abstract class CaseSection extends Section
{
    /**
     * Kommandona som tar en referens, med texten i menyn. Ett nytt kommando i
     * gruppen läggs till här och i `arguments()`.
     *
     * @var array<string, string>
     */
    public const ACTIONS = [];

    /** Avdelningens namn, som också är frågan i dess meny. */
    abstract protected function title(): string;

    abstract protected function showCommand(): string;

    /**
     * Ärendena att välja bland, med referensen som nyckel. Texten bär aldrig
     * namn eller adress.
     *
     * @return array<string, string>
     */
    abstract protected function cases(bool $all): array;

    /**
     * Värdena till kommandot utöver referensen och handläggaren, eller null
     * när handläggaren ångrat sig.
     *
     * @return array<string, mixed>|null
     *
     * @psalm-cli-only
     */
    abstract protected function arguments(string $command, string $reference): ?array;

    /**
     * Avdelningens egna val, utöver att välja ett ärende.
     *
     * @return array<string, string>
     */
    abstract protected function extraChoices(): array;

    /** @psalm-cli-only */
    abstract protected function extra(string $choice): void;

    /** @psalm-cli-only */
    public function open(): void
    {
        while (true) {
            $choice = $this->choose($this->title(), [
                'oppna' => 'Välj ett öppet ärende',
                'alla' => 'Välj bland alla ärenden',
                ...$this->extraChoices(),
            ]);

            if ($choice === self::BACK) {
                return;
            }

            if ($choice === 'oppna' || $choice === 'alla') {
                $this->pick($choice === 'alla');
            } else {
                $this->extra($choice);
            }
        }
    }

    /** @psalm-cli-only */
    private function pick(bool $all): void
    {
        $cases = $this->cases($all);

        if ($cases === []) {
            $this->menu->line('Inga ärenden.');

            return;
        }

        $reference = $this->choose('Vilket ärende?', $cases);

        if ($reference !== self::BACK) {
            $this->handleCase($reference);
        }
    }

    /** @psalm-cli-only */
    private function handleCase(string $reference): void
    {
        $command = $this->showCommand();

        while ($command !== self::BACK) {
            $arguments = $this->arguments($command, $reference);

            if ($arguments !== null) {
                $this->run($command, ['reference' => $reference, ...$arguments, '--by' => $this->by]);
            }

            $command = $this->choose("Ärende {$reference}", static::ACTIONS);
        }
    }

    /**
     * Ett fast värde ur en lista.
     *
     * @param  array<int, string>  $values
     */
    protected function value(string $label, array $values): string
    {
        return (string) select(label: $label, options: array_combine($values, $values), scroll: 12);
    }

    /**
     * Ett frivilligt fast värde. Tom sträng betyder att fältet hoppas över.
     *
     * @param  array<int, string>  $values
     */
    protected function optionalValue(string $label, array $values): string
    {
        $value = (string) select(
            label: $label,
            options: ['hoppa' => 'Hoppa över', ...array_combine($values, $values)],
            scroll: 12,
        );

        return $value === 'hoppa' ? '' : $value;
    }
}
