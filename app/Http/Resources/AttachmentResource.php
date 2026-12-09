<?php

namespace App\Http\Resources;

use App\Actions\Item\ResolveItemLinks;
use App\Models\Attachment;
use App\Models\ItemTransaction;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resursformatet för attachment, se issue 16a § Beslut 12. Inga löpnummer,
 * varken egna eller främmande: ingen `id`, `item_id`, `stored_file_id`,
 * `uploaded_by_user_id` eller `billed_account_id`. Och varken
 * `content_hash`, `storage_path` eller `reference_count` lämnar API:et —
 * sökvägen är inte en hemlighet men behöver inte publiceras, och
 * referensräknaren berättar för en användare hur många ANDRA som har samma
 * fil. Det är ingens sak.
 *
 * `mime_type` och `byte_size` bor på stored_file-raden och läses genom
 * relationen — actionen sätter den, så inget oplanerat lazy-load sker.
 * `billed_account` är kontots ULID.
 *
 * `transactions` är bilagans kopplade transaktioner (issue 571 ·
 * [[ADR-0109 Bilagor på transaktioner]] § Riktning 10): de levande
 * transaktionerna med `ulid`, `kind`, `incurred_on`, `amount`, `currency`
 * och `description`, sorterade på datum och sedan rad. Nyckeln är
 * `whenLoaded`, så vägar som inte laddar relationen — inboxen och
 * profilbilden — får ingen sådan nyckel. Api\AttachmentController laddar
 * den för itembilagor.
 *
 * **Transaktionernas beskrivning bär itemlänkar** (M134 · issue 651 ·
 * [[ADR-0120 Länkar mellan items i fler fält]] § 4): texten är orörd och
 * `item_links` följer per rad, så bilagevyn och dokumentfliken kan rita
 * länken utan `v-html`.
 *
 * @mixin Attachment
 */
class AttachmentResource extends JsonResource
{
    /**
     * Förladdar länkkartan för bilagornas transaktioner (M134 · issue 651 ·
     * [[ADR-0120 Länkar mellan items i fler fält]] § 4). Bara relationer som
     * redan är laddade läses — annars hade förladdningen själv blivit en
     * fråga per bilaga.
     *
     * @param  mixed  $resource
     * @return AnonymousResourceCollection
     */
    public static function collection($resource)
    {
        if ($resource instanceof EloquentCollection) {
            self::preloadItemLinks($resource);
        }

        return parent::collection($resource);
    }

    /**
     * @param  iterable<int, mixed>  $attachments
     */
    public static function preloadItemLinks(iterable $attachments): void
    {
        $texts = [];

        foreach ($attachments as $attachment) {
            if (! $attachment instanceof Attachment || ! $attachment->relationLoaded('transactions')) {
                continue;
            }

            foreach ($attachment->transactions as $transaction) {
                if (is_string($transaction->description)) {
                    $texts[] = $transaction->description;
                }
            }
        }

        app(ResolveItemLinks::class)->preload(self::reader(), $texts);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'filename' => $this->filename,
            'kind' => $this->kind,
            'mime_type' => $this->storedFile->mime_type,
            'byte_size' => $this->storedFile->byte_size,
            'billed_account' => $this->billedAccount->ulid,
            'transactions' => $this->whenLoaded('transactions', fn (): array => $this->transactions
                ->sortBy([['incurred_on', 'asc'], ['id', 'asc']])
                ->map(fn (ItemTransaction $transaction): array => [
                    'ulid' => $transaction->ulid,
                    'kind' => $transaction->kind,
                    'incurred_on' => $transaction->incurred_on->toDateString(),
                    'amount' => $transaction->amount,
                    'currency' => $transaction->currency,
                    'description' => $transaction->description,
                    // Kartan hör till beskrivningen (ADR-0120 § 4).
                    'item_links' => app(ResolveItemLinks::class)->resolve(
                        self::reader(),
                        (string) $transaction->description,
                    ),
                ])
                ->values()
                ->all()),
            'created_at' => $this->created_at->toIso8601String(),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }

    /**
     * Läsaren som förladdningen i `collection()` gäller.
     */
    private static function reader(): ?User
    {
        $user = request()->user();

        return $user instanceof User ? $user : null;
    }
}
