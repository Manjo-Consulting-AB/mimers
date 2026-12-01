<?php

namespace App\Actions\Transaction;

use App\Models\Attachment;
use App\Models\ItemTransaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Avgör vilka bilagor en transaktion är kopplad till — ensam om regeln, så
 * webbens och `/api`:s skrivningar inte kan glida isär (issue 570 ·
 * [[ADR-0109 Bilagor på transaktioner]] § Riktning 1, 2, 5 och 9).
 *
 * **Mängden ersätter kopplingarna till levande bilagor.** En levande bilaga i
 * listan kopplas till om den inte redan är det; en levande bilaga utanför
 * listan kopplas bort med en hård radering (Riktning 6). En koppling till en
 * bilaga i papperskorgen rörs inte: den syns varken i listan eller i
 * valideringen, och den ska stå kvar tills bilagan återställs (Riktning 5).
 *
 * **Varje ULID måste vara en levande bilaga på samma item.** En
 * container- eller personbilaga har `item_id = NULL`, en bilaga på ett annat
 * item har fel `item_id`, och en bilaga i papperskorgen filtreras bort av
 * Attachments SoftDeletes-scope — alla tre är 422 på `attachment_ids`. Ingen
 * rad skrivs innan hela listan är prövad, så ett fel lämnar kopplingarna
 * orörda.
 *
 * **Taket är 20**, räknat efter dubbletter tagits bort. Requests prövar
 * samma tak med `max:20`; kontrollen här finns för att actionen är den enda
 * vägen in och inte får lita på att anroparen validerade.
 *
 * Anroparen äger databastransaktionen: App\Actions\Transaction\
 * CreateItemTransaction och UpdateItemTransaction anropar den här inuti sin
 * egen DB::transaction, så en ValidationException rullar tillbaka också raden.
 */
class SyncTransactionAttachments
{
    /** Taket per transaktion (ADR-0109 § Riktning 9). */
    private const MAX = 20;

    /**
     * @param  array<int|string, mixed>  $attachmentUlids  Bilagornas ULID:er.
     *
     * @throws ValidationException När någon ULID inte är en levande bilaga på
     *                             transaktionens item, eller listan är för lång.
     */
    public function handle(ItemTransaction $transaction, array $attachmentUlids): void
    {
        $ulids = [];

        foreach ($attachmentUlids as $ulid) {
            if (! is_string($ulid)) {
                $this->fail('invalid');
            }

            // Dubbletter räknas en gång.
            $ulids[$ulid] = true;
        }

        $ulids = array_keys($ulids);

        if (count($ulids) > self::MAX) {
            $this->fail('limit');
        }

        // Bara levande bilagor på samma item. Attachments SoftDeletes-scope
        // tar bort papperskorgen; `item_id` tar bort container-, person- och
        // andra items bilagor. Ett ULID som inte hittas faller på
        // antalsjämförelsen och ger samma 422 som en okänd rad.
        $attachments = Attachment::query()
            ->whereIn('ulid', $ulids)
            ->where('item_id', $transaction->item_id)
            ->get(['id']);

        if ($attachments->count() !== count($ulids)) {
            $this->fail('invalid');
        }

        $desired = $attachments->pluck('id')->map(static fn ($id): int => (int) $id)->all();

        // Bara kopplingar till LEVANDE bilagor räknas som befintliga. En
        // koppling till en bilaga i papperskorgen lämnas orörd (Riktning 5).
        $linkedLiving = DB::table('item_transaction_attachment as link')
            ->join('attachment as a', 'a.id', '=', 'link.attachment_id')
            ->where('link.item_transaction_id', $transaction->getKey())
            ->whereNull('a.deleted_at')
            ->pluck('link.attachment_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $remove = array_values(array_diff($linkedLiving, $desired));
        $add = array_values(array_diff($desired, $linkedLiving));

        if ($remove !== []) {
            DB::table('item_transaction_attachment')
                ->where('item_transaction_id', $transaction->getKey())
                ->whereIn('attachment_id', $remove)
                ->delete();
        }

        if ($add === []) {
            return;
        }

        $now = now();

        DB::table('item_transaction_attachment')->insert(array_map(
            static fn (int $attachmentId): array => [
                'item_transaction_id' => $transaction->getKey(),
                'attachment_id' => $attachmentId,
                'created_at' => $now,
            ],
            $add,
        ));
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $key): never
    {
        throw ValidationException::withMessages([
            'attachment_ids' => [__('validation.attachment_ids.'.$key)],
        ]);
    }
}
