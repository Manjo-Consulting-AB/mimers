<?php

use App\Models\Export;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 1702 · Kontoexportens avsnitt på profilen. Se resources/js/components/
 * AccountExportSection.vue och App\Http\Controllers\Settings\ProfileController.
 * Sviten kör ingen webbläsare: servern prövas som propar, vyn som källtext.
 */

it('skickar personens egna kontoexporter som prop, nyast först', function () {
    withoutVite();
    [$konto, $user] = kontoMedMedlem();
    [$annatKonto, $annan] = kontoMedMedlem();

    $gammal = Export::factory()->account($konto)->create(['requested_by_user_id' => $user->id, 'created_at' => now()->subHour(), 'status' => Export::STATUS_READY]);
    $ny = Export::factory()->account($konto)->create(['requested_by_user_id' => $user->id]);
    Export::factory()->account($annatKonto)->create(['requested_by_user_id' => $annan->id]);

    actingAs($user)->get('/settings/profile')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Settings/Profile')
        ->has('accountExports', 2)
        ->where('accountExports.0.ulid', $ny->ulid)
        ->where('accountExports.1.ulid', $gammal->ulid)
        ->where('accountExports.0.kind', 'account')
        ->where('accountExports.0.container', null)
        ->where('accountExports.0.status', 'pending'));
});

it('har ordlistan och avsnittet på profilen', function () {
    $lang = File::get(base_path('lang/en/ui.php'));
    $avsnitt = File::get(resource_path('js/components/AccountExportSection.vue'));
    $profil = File::get(resource_path('js/pages/Settings/Profile.vue'));

    expect($lang)->toContain('All containers you own, with their files, and the data we hold about you. Containers shared with you are listed but not included.')
        ->and($lang)->toContain("'create' => 'Export account'")
        ->and($lang)->toContain('The file is deleted 24 hours after it is ready.')
        ->and($lang)->toContain("'heading' => 'Export your account'")
        ->and($profil)->toContain('<AccountExportSection')
        ->and($avsnitt)->toContain("form.post('/settings/account-export'")
        ->and($avsnitt)->toContain('<ExportRow')
        ->and($avsnitt)->toContain(':delete-url="`/settings/account-exports/${row.ulid}`"')
        ->and($avsnitt)->toContain("only: ['accountExports']");
});

/*
 * Klart när: kontoexportens rader ritas av ExportRow — samma komponent som
 * containerns exportlista (issue 1932) — och en kontoexport får etiketten
 * `export.kind.account`.
 *
 * Avsnittet har ingen egen `<li>` för en rad, och den gamla nyckeln
 * `settings.profile.account_export.kind` finns inte kvar.
 */
it('ritar kontoraden med ExportRow och etiketten export.kind.account', function () {
    $rad = File::get(resource_path('js/components/ExportRow.vue'));
    $avsnitt = File::get(resource_path('js/components/AccountExportSection.vue'));
    $lang = require lang_path('en/ui.php');

    expect($rad)->toContain("props.row.kind === 'account'")
        ->and($rad)->toContain("'export.kind.account'")
        ->and($lang['export']['kind']['account'])->toBe('Account export')
        // Issue 564: kontoexporten får samma ord, beställningstid och
        // utgångstid, eftersom den ritas av samma komponent.
        ->and($rad)->toContain('eventDate(props.row.created_at).text')
        ->and($rad)->toContain("t('export.generating_hint')")
        ->and($rad)->toContain("t('export.available_until'")
        ->and($rad)->toContain('aria-live="polite"')
        ->and($lang['settings']['profile']['account_export'])->not->toHaveKey('kind')
        ->and($avsnitt)->toContain('<ExportRow')
        ->and($avsnitt)->toContain(':delete-url="`/settings/account-exports/${row.ulid}`"')
        ->and($avsnitt)->not->toContain('<li');
});

it('stänger knappen medan en rad packas och polllar bara propen', function () {
    $avsnitt = File::get(resource_path('js/components/AccountExportSection.vue'));

    // Issue 565: samma väntetext som containerns exportsida — *Ordering
    // export…* — medan anropet pågår.
    expect($avsnitt)->toContain('form.processing || hasOpenRow')
        ->and($avsnitt)->toContain("form.processing ? t('common.pending.export') : t('settings.profile.account_export.create')")
        ->and($avsnitt)->toContain('onUnmounted');
});

/*
 * Klart när (issue 565): domänfelet för en pågående export ritas fortfarande
 * som en ruta ovanför knappen. (Avsnittet ritar det ur `errors.export`, som
 * AccountExportController lägger på nyckeln `export`.)
 */
// vakt: AccountExportSection.vue rörs inte av issue 565 — avsnittet ritar redan felet ovanför knappen, och provet låser att det består.
it('visar domänfelet för en pågående export ovanför knappen', function () {
    $avsnitt = File::get(resource_path('js/components/AccountExportSection.vue'));

    $fel = strpos($avsnitt, 'v-if="errorText"');
    $knapp = strpos($avsnitt, 'type="submit"');

    expect($fel)->not->toBeFalse()
        ->and($knapp)->not->toBeFalse()
        ->and($fel)->toBeLessThan($knapp)
        ->and($avsnitt)->toContain('role="alert"');
});

it('ritar avsnittet utan vågrät rullning på 375 px', function () {
    $avsnitt = File::get(resource_path('js/components/AccountExportSection.vue'));

    expect($avsnitt)->toContain('max-w-lg')
        ->and($avsnitt)->toContain('flex-col')
        ->and($avsnitt)->not->toContain('overflow-x')
        ->and($avsnitt)->not->toContain('whitespace-nowrap')
        ->and($avsnitt)->not->toMatch('/\bw-\[\d+px\]/');
});

/*
 * Issue 2264: kontoexportens notis leder till exportlistan på profilen, men
 * listan står sist på en lång sida. Avsnittet får därför ett ankare vid listan
 * och en genväg till det bredvid beställningsknappen — bara när en rad går att
 * hämta.
 *
 * Källkodsprov som filens övriga: sviten kör ingen webbläsare. Att
 * `hasDownloadable` bygger på `canDownloadExport` håller en pågående,
 * misslyckad eller utgången rad borta från genvägen.
 */
it('länkar till kontoexportlistan när en rad går att hämta', function () {
    $avsnitt = File::get(resource_path('js/components/AccountExportSection.vue'));

    expect($avsnitt)->toContain('<div id="account-exports" class="scroll-mt-20">')
        ->and($avsnitt)->toContain('href="#account-exports"')
        ->and($avsnitt)->toContain("t('settings.profile.account_export.available_exports')")
        ->and($avsnitt)->toContain('v-if="hasDownloadable"')
        ->and($avsnitt)->toContain('computed(() => props.exports.some((row) => canDownloadExport(row)))')
        ->and($avsnitt)->toContain("import { canDownloadExport, isOpenExport } from './exportPresentation.js'")
        // En vanlig `<a>`, inte en `<Link>`: det är ett hopp inom sidan.
        ->and($avsnitt)->not->toContain('<Link href="#account-exports"');

    // Genvägen står efter beställningsknappen i formuläret.
    expect(strpos($avsnitt, "t('settings.profile.account_export.create')"))->not->toBeFalse()
        ->and(strpos($avsnitt, 'href="#account-exports"'))->not->toBeFalse()
        ->and(strpos($avsnitt, 'href="#account-exports"'))
        ->toBeGreaterThan(strpos($avsnitt, "t('settings.profile.account_export.create')"));

    expect((require lang_path('en/ui.php'))['settings']['profile']['account_export']['available_exports'])
        ->toBe('Available exports');
});
