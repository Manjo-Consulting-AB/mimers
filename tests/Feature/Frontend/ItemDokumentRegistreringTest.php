<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 1209 · Itemets Documents-flik registrerar i vyn, som containerns.
 * Se [[ADR-0074 Registrering i vyn]] § 1–3 och resources/js/components/
 * ItemAttachmentSection.vue. Proven läser källan, som resten av ytans prov:
 * komponenten renderas i webbläsaren.
 *
 * Sedan issue 1999 ([[M118 Släppytan som alltid syns]]) står kön direkt på
 * fliken i stället för inuti `InlineCreate`, med `auto-start`: ett släpp eller
 * ett val startar uppladdningen utan *Upload*-knapp. `startOpen`, plusknappen,
 * plusmenyn och `N` fokuserar filfältet i stället för att fälla ut ett
 * formulär.
 */

function itemDokumentKod(): string
{
    return File::get(resource_path('js/components/ItemAttachmentSection.vue'));
}

function itemDokumentMall(): string
{
    $kod = itemDokumentKod();

    return substr($kod, strpos($kod, '<template>'));
}

it('ritar kön direkt före listan utan InlineCreate och ingen Upload files-rubrik', function () {
    $mall = itemDokumentMall();

    $ko = strpos($mall, '<AttachmentUploadQueue');
    $lista = strpos($mall, '<ul v-else');

    expect($mall)->not->toContain('<InlineCreate');
    expect($ko)->not->toBeFalse();
    expect($lista)->not->toBeFalse();
    expect($ko)->toBeLessThan($lista);
    expect($mall)->not->toContain('item.attachment.upload_heading');
    expect($mall)->not->toContain('<h3');
    expect(File::get(base_path('lang/en/ui.php')))->not->toContain("'upload_heading' =>");
});

it('ger kön flikens props, auto-start och köns busy', function () {
    $mall = itemDokumentMall();

    expect($mall)->toContain('auto-start');
    expect($mall)->toContain('@busy="uploading = $event"');
    expect($mall)->toContain('@uploaded="onUploaded"');
    expect(substr($mall, strpos($mall, '<AttachmentUploadQueue'), 400))->toContain(':item-ulid="itemUlid"');
});

it('låter tomt lägets knapp sätta fokus i filfältet', function () {
    $kod = itemDokumentKod();

    expect($kod)->toMatch('/function focusForm\(\) \{\s*nextTick\(\(\) => queue\.value\?\.focus\(\)\);\s*\}/');
    expect($kod)->not->toContain('getElementById');
    expect($kod)->not->toContain('createOpen');
});

it('markerar nya rader med bg-accent-soft i 2000 ms', function () {
    $kod = itemDokumentKod();

    expect($kod)->toContain("'bg-accent-soft': highlight.includes(attachment.ulid)");
    expect($kod)->toContain('async function onUploaded()');
    expect($kod)->toContain('await nextTick();');
    expect($kod)->toContain('current.filter((ulid) => ! before.has(ulid))');
    expect($kod)->toMatch('/setTimeout\(\(\) => \{\s*highlight\.value = \[\];\s*\}, 2000\)/');
});

it('ritar kön bara bakom can.create', function () {
    $mall = itemDokumentMall();

    expect($mall)->toMatch('/<AttachmentUploadQueue\s+v-if="can\.create"/');
    expect(substr_count($mall, '<AttachmentUploadQueue'))->toBe(1);
});

it('ritar ingen InlineCreate och ingen dirty-flagga i mallen', function () {
    $mall = itemDokumentMall();

    expect($mall)->not->toContain('<InlineCreate');
    expect($mall)->not->toContain(':dirty=');
});
