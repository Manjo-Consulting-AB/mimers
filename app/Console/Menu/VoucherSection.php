<?php

namespace App\Console\Menu;

use App\Models\Plan;
use App\Models\Voucher;

use function Laravel\Prompts\select;

/**
 * Inbjudningskoderna, se [[ADR-0055 Inbjudningskoder och stängd
 * registrering]] § 7. Koden visas bara av `voucher:create`, en gång.
 */
class VoucherSection extends Section
{
    /** @psalm-cli-only */
    public function open(): void
    {
        while (true) {
            $choice = $this->choose('Inbjudningskoder', [
                'lista' => 'Visa koderna',
                'skapa' => 'Skapa en kod',
                'aterkalla' => 'Återkalla en kod',
            ]);

            switch ($choice) {
                case 'lista':
                    $this->run('voucher:list');
                    break;
                case 'skapa':
                    $this->create();
                    break;
                case 'aterkalla':
                    $this->revoke();
                    break;
                default:
                    return;
            }
        }
    }

    /** @psalm-cli-only */
    private function create(): void
    {
        $plans = Plan::query()->orderBy('id')->pluck('name', 'code')->all();

        if ($plans === []) {
            $this->menu->warn('Det finns inga planer.');

            return;
        }

        $this->run('voucher:create', [
            '--label' => $this->optional('Vem eller vad är koden till?'),
            '--plan' => (string) select(
                label: 'Plan',
                options: $plans,
                default: isset($plans['pro']) ? 'pro' : null,
            ),
            '--days' => $this->required('Antal dagar planen gäller', 'Till exempel 365.'),
            '--uses' => $this->required('Hur många konton får lösa in koden?', 'Oftast 1.'),
            '--expires' => $this->optional('Sista dag att lösa in koden (ÅÅÅÅ-MM-DD)'),
            '--no-registration' => ! $this->agree('Ska koden släppa in nya när registreringen är stängd?', true),
        ]);
    }

    /** @psalm-cli-only */
    private function revoke(): void
    {
        $vouchers = Voucher::query()
            ->whereNull('revoked_at')
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(fn (Voucher $voucher): array => [
                $voucher->ulid => ($voucher->label ?? 'Utan etikett')." · {$voucher->ulid}",
            ])
            ->all();

        if ($vouchers === []) {
            $this->menu->line('Det finns ingen kod att återkalla.');

            return;
        }

        $ulid = $this->choose('Vilken kod ska återkallas?', $vouchers);

        if ($ulid === self::BACK || ! $this->agree('Återkalla koden?')) {
            return;
        }

        $this->run('voucher:revoke', ['voucher' => $ulid]);
    }
}
