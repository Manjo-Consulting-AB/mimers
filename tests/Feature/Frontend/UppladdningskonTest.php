<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Issue 726 · [[M159 Uppladdningskön visar bara det som pågår]] ·
 * [[ADR-0074 Registrering i vyn]] § Tillägg 2026-12-13: uppladdningskön.
 *
 * Källkodsprov, som resten av köns prov: kön körs i en webbläsare och sviten
 * har ingen. Provet läser komponenten och prövar formen.
 *
 * Hjälparna har prefixet `uppladdningskon` — Pest lägger alla testfiler i
 * samma namnrum när hela sviten körs.
 */

function uppladdningskonKod(): string
{
    return File::get(resource_path('js/components/AttachmentUploadQueue.vue'));
}

function uppladdningskonMall(): string
{
    $kod = uppladdningskonKod();

    return substr($kod, strpos($kod, '<template>'));
}

it('ritar väntande, pågående och misslyckade filer men inte uppladdade', function () {
    expect(uppladdningskonKod())
        ->toContain("const visible = computed(() => queue.value.filter((entry) => entry.status !== 'done'));");

    expect(uppladdningskonMall())
        ->toContain('<ul v-if="visible.length > 0"')
        ->toContain('v-for="entry in visible"');

    // De lyckade står kvar i `queue`, så att räknaren kan räkna dem.
    expect(uppladdningskonKod())
        ->toContain("const uploaded = computed(() => queue.value.filter((entry) => entry.status === 'done').length);");
});

it('tar bort de uppladdade posterna när nya filer läggs i en klar kö', function () {
    // Efter vakten mot en avstängd yta, före det att nya poster läggs till och
    // före det att `blocked` nollställs — en stoppad kö är inte klar.
    expect(uppladdningskonKod())->toMatch(
        '/function enqueue\(files\) \{\s+if \(disabled\.value\) \{\s+return;\s+\}.*?'
        .'if \(added\.length > 0 && finished\.value\) \{\s+'
        ."queue\.value = queue\.value\.filter\(\(entry\) => entry\.status !== 'done'\);\s+\}\s+"
        .'blocked\.value = null;\s+for \(const file of added\)/s'
    );
});

it('säger platsen medan kön arbetar och summan när den är klar', function () {
    expect(uppladdningskonKod())
        ->toContain('if (running.value && blocked.value === null) {')
        ->toContain("t('item.attachment.progress', { current: current.value, total: queue.value.length })")
        ->toContain("t('item.attachment.summary', { uploaded: uploaded.value, total: queue.value.length })")
        // Platsen räknar de lyckade, de misslyckade och den pågående.
        ->toContain("const current = computed(() => queue.value.filter((entry) => entry.status !== 'waiting').length);");

    // Raden står direkt efter kön och annonseras som status.
    expect(uppladdningskonMall())
        ->toMatch('/<\/ul>\s+(<!--(?:(?!-->).)*-->\s+)?<p v-if="statusLine" role="status"[^>]*>\{\{ statusLine \}\}<\/p>/s');

    expect(Lang::get('ui.item.attachment.progress', ['current' => 2, 'total' => 3], 'en'))
        ->toBe('Uploading 2 of 3…');
});

it('håller köns rad på en höjd och har hela namnet i title', function () {
    $mall = uppladdningskonMall();

    expect($mall)
        ->toContain('flex flex-nowrap items-center gap-3')
        ->toContain('<span class="min-w-0 truncate font-medium text-ink" :title="entry.name">{{ entry.name }}</span>')
        ->toContain('inline-flex min-h-11 shrink-0 items-center');

    expect($mall)->not->toContain('flex-wrap');

    // Storlek, status och procent krymper inte.
    expect(substr_count($mall, 'class="shrink-0 text-sm text-ink-muted"'))->toBe(3);
});

it('har ingen timer i kön', function () {
    expect(uppladdningskonKod())->not->toContain('setTimeout');
    expect(uppladdningskonKod())->not->toContain('setInterval');
});

it('har ingen mening kvar för en uppladdad rad', function () {
    expect(Lang::has('ui.item.attachment.status.done', 'en'))->toBeFalse();
});
