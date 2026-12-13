<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Issue 2371 · M156 Transaktionerna vid ägarbyte. Se [[Items och organisation]]
 * § cost_entry.
 *
 * Rättar de rader som blivit fel: ett ägarbyte där säljaren behöll items
 * flyttade itemen men inte `item_transaction.container_id`, så transaktionerna
 * låg kvar i köparens container och — genom kvotens betalarflytt — på köparens
 * konto. Också mjukraderade rader rättas.
 *
 * Betalaren flyttas tillbaka bara när den är den gamla containerns nuvarande
 * ägare; en rad ett tredje konto betalar för rörs inte. Den körs FÖRE
 * `container_id` rättas, eftersom den gamla containern läses ur den kolumnen.
 * Två satser och inte en: MariaDB läser redan tilldelade kolumner med sitt nya
 * värde i samma SET.
 *
 * `usage_counter.metadata_bytes` rättas inte här. Den nattliga
 * ReconcilesUsageCounters räknar om från raderna och loggar driften en gång
 * per berört konto.
 *
 * Korrelerade underfrågor i stället för `UPDATE … JOIN`, så att samma satser
 * går i SQLite och MariaDB. Två frågor oavsett antalet rader.
 */
return new class extends Migration
{
    private const ITEM_CONTAINER = '(SELECT i.container_id FROM item i WHERE i.id = item_transaction.item_id)';

    private const NEW_OWNER = '(SELECT c.account_id FROM item i JOIN container c ON c.id = i.container_id WHERE i.id = item_transaction.item_id)';

    private const OLD_OWNER = '(SELECT c.account_id FROM container c WHERE c.id = item_transaction.container_id)';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();

        DB::update(
            'UPDATE item_transaction SET billed_account_id = '.self::NEW_OWNER.', updated_at = ?'
            .' WHERE container_id <> '.self::ITEM_CONTAINER
            .' AND billed_account_id = '.self::OLD_OWNER
            .' AND billed_account_id <> '.self::NEW_OWNER,
            [$now],
        );

        DB::update(
            'UPDATE item_transaction SET container_id = '.self::ITEM_CONTAINER.', updated_at = ?'
            .' WHERE container_id <> '.self::ITEM_CONTAINER,
            [$now],
        );
    }

    /**
     * Rättelsen går framåt (AGENTS.md § Databaskonventioner).
     */
    public function down(): void {}
};
