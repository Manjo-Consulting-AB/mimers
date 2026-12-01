<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Issue 572 · M114 Bilagor på transaktioner — avsnittet *Documents* i
 * transaktionsformuläret. Se [[ADR-0109 Bilagor på transaktioner]]
 * § Riktning 4 och 12.
 *
 * Källkodsprov, som grannarna i den här katalogen: dialogen, sökningen och
 * kryssrutorna ritas i webbläsaren, och det som går att avgöra ur källan
 * prövas här. Serverns del — flashen, kopplingen och frågeantalet — ligger i
 * tests/Feature/Kostnad/TransaktionsdokumentTest.php.
 *
 * **Formuläret på containerns kostnadsflik ritar inget avsnitt.** Det skickar
 * ingen `attachments`-propp, och då tar TransactionForm bort
 * `attachment_ids` ur kroppen — kopplingarna står kvar (ADR-0109
 * § Riktning 10). Det prövas i det första provet.
 *
 * Hjälparna har prefixet `tdokfront` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

function tdokfrontKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

it('ritar Documents bara när formuläret får itemets bilagor', function () {
    $form = tdokfrontKod('components/TransactionForm.vue');
    $sektion = tdokfrontKod('components/ItemCostSection.vue');
    $container = tdokfrontKod('pages/Containers/Costs.vue');

    // Proppen är nullbar, avsnittet ritas bara när den finns, och listan
    // lämnar aldrig formuläret annars.
    expect($form)->toContain('attachments: { type: Array, default: null }')
        ->and($form)->toContain('const hasDocuments = computed(() => props.attachments !== null)')
        ->and($form)->toContain('<TransactionDocuments')
        ->and($form)->toContain('v-if="hasDocuments"')
        ->and($form)->toContain('if (! hasDocuments.value) {')
        ->and($form)->toContain('delete body.attachment_ids;');

    // Ett avvisat sparande tömmer inte valen: onError flyttar fokus och
    // hämtar leverantörerna, men rör aldrig attachment_ids.
    $felgren = substr($form, (int) strpos($form, 'onError: () => {'));

    expect(substr($felgren, 0, 250))->not->toContain('attachment_ids');

    // Itemets flik skickar sina egna bilagor — aldrig ättlingarnas.
    expect($sektion)->toContain(':attachments="itemAttachments"')
        ->and($sektion)->toContain('page.props.attachments ?? []')
        ->and($sektion)->not->toContain('descendantAttachments');

    // Containerns kostnadsflik skickar ingen lista och rör inga kopplingar.
    expect($container)->not->toContain('attachment_ids')
        ->and($container)->not->toContain(':attachments=');
});

it('börjar ändringsläget med transaktionens bilagor och skickar alltid listan', function () {
    $sektion = tdokfrontKod('components/ItemCostSection.vue');

    expect($sektion)->toContain('editForm.attachment_ids = (cost.attachments ?? []).map((attachment) => attachment.ulid)')
        ->and($sektion)->toContain('body.attachment_ids = [...editForm.attachment_ids];')
        ->and($sektion)->toContain('if (! cost.item) {')
        // Dokumenten ritas i ändringsformuläret, inte i listraden.
        ->and($sektion)->toContain('<TransactionDocuments')
        ->and($sektion)->toContain('v-if="!cost.item"');
});

it('väljaren listar itemets bilagor, filtrerar på filnamn och lämnar flera val', function () {
    $valjare = tdokfrontKod('components/TransactionAttachmentPicker.vue');
    $sektion = tdokfrontKod('components/TransactionDocuments.vue');

    // Bara förälderns lista — ingen egen hämtning, ingen ättling.
    expect($valjare)->toContain('attachments: { type: Array, required: true }')
        ->and($valjare)->not->toContain('descendant')
        ->and($valjare)->not->toContain('router.')
        ->and($valjare)->not->toContain('fetch(');

    // Sökningen filtrerar filnamnet i klienten.
    expect($valjare)->toContain('String(attachment.filename).toLowerCase().includes(needle)');

    // Kryssruta per rad, en räknare och *Done* som lämnar hela mängden.
    expect($valjare)->toContain('type="checkbox"')
        ->and($valjare)->toContain("t('item.cost.documents_selected', { count: chosen.length })")
        ->and($valjare)->toContain("emit('done', [...chosen.value])")
        ->and($valjare)->toContain("t('item.cost.documents_done')");

    // Ett item utan bilagor erbjuder uppladdningen i stället.
    expect($valjare)->toContain('v-else')
        ->and($valjare)->toContain("t('item.cost.documents_picker_empty')")
        ->and($valjare)->toContain("emit('upload')");

    // Avsnittet: valda rader, *Remove*, *Upload* och *Select existing*.
    expect($sektion)->toContain('v-for="row in rows"')
        ->and($sektion)->toContain('@click="remove(row.ulid)"')
        ->and($sektion)->toContain("t('item.cost.documents_upload')")
        ->and($sektion)->toContain("t('item.cost.documents_select')")
        // Uppladdningen går genom den vanliga kön och lägger ULID:n bland valen.
        ->and($sektion)->toContain('<AttachmentUploadQueue')
        ->and($sektion)->toContain("emit('update:modelValue', [...props.modelValue, ulid])");
});

it('skickar uppladdningens ULID vidare i uploaded utan att befintliga lyssnare påverkas', function () {
    $ko = tdokfrontKod('components/AttachmentUploadQueue.vue');

    expect($ko)->toContain("emit('uploaded', entry.name, page.props.flash?.attachment ?? null)")
        ->and($ko)->toContain('page.props.flash?.attachment');
});

it('har ord åt avsnittet i ui.php och hjälpartikeln', function () {
    $filer = [
        'components/TransactionDocuments.vue',
        'components/TransactionAttachmentPicker.vue',
    ];

    $nycklar = [];

    foreach ($filer as $fil) {
        preg_match_all("/t\('(item\.cost\.documents_[a-z_]+)'/", tdokfrontKod($fil), $träffar);

        expect($träffar[1])->not->toBeEmpty("{$fil} slår inte upp någon dokumentnyckel");

        $nycklar = [...$nycklar, ...$träffar[1]];
    }

    foreach (array_unique($nycklar) as $nyckel) {
        expect(Lang::get("ui.{$nyckel}", [], 'en'))->not->toBe("ui.{$nyckel}", "ui.{$nyckel} saknas");
    }

    expect(Lang::get('ui.item.cost.documents_selected', ['count' => 3], 'en'))->toBe('3 selected');

    $hjalp = File::get(lang_path('en/help/articles/can-i-record-what-things-cost.md'));

    expect($hjalp)->toContain('Documents')
        ->and($hjalp)->toContain('one document can belong to several entries')
        ->and($hjalp)->toContain('*Remove* in the form only removes the link');
});
