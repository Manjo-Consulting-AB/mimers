<?php

// rott-pa-basen: issue 77b — ordbyte i prosa (kommentar och testnamn), ingen kodändring; bas och head delar applikationskod.

use App\Jobs\BuildContainerExport;
use App\Models\Account;
use App\Models\Container;
use App\Models\Export;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

/*
 * Issue 67c · Webbens exportyta — knappen, väntan, nedladdningen och de sju
 * dagarna. Se App\Http\Controllers\ExportController,
 * App\Http\Resources\ExportResource, resources/js/pages/Containers/Export.vue,
 * resources/js/components/ExportRow.vue,
 * resources/js/components/exportPresentation.js och
 * resources/js/layouts/containerSections.js.
 *
 * **Två acceptanskriterier prövas inte här**, därför att de redan har en
 * ägare: "`/api`:s tre exportrutter svarar som förut" (tests/Feature/Export/
 * ExportTest.php — den här issuen rör varken Api\ExportController eller
 * BuildContainerExport, så den filen är grön utan en enda ändrad förväntan)
 * och nedladdningens egen grind (tests/Feature/Export/ExportNedladdningTest.php,
 * som redan prövar att en `read`-deltagare kan ladda ner och att en främling
 * får 403). "Ingen svensk sträng står kvar i en .vue-fil; varje nyckel finns i
 * katalogen" ägs av tests/Feature/Frontend/SprakTest.php § "har inga
 * användarvända strängar kvar i Vue-komponenterna". Den här filen prövar i
 * stället exportytans EGNA nycklar och att grinden är densamma på sidan och på
 * beställningen.
 *
 * **Pollningen prövas som kod och inte som beteende.** Sviten kör ingen
 * webbläsare, så det som går att pröva är att vyn ber om rätt sak: en
 * delladdning av `exports`, att den slutar när ingen rad är öppen, och att
 * timern rivs när sidan lämnas. Samma form som PapperskorgsvyTest:s
 * modulkontroller av trashPresentation.js.
 *
 * Hjälparna har prefixet `exportvy` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

beforeEach(function () {
    Storage::fake('files');
    config(['files.internal_redirect' => false]);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto med en ägare och en container.
 *
 * @return array{0: Account, 1: User, 2: Container}
 */
function exportvyKontext(): array
{
    [$konto, $ägare] = kontoMedMedlem();
    $container = Container::factory()->for($konto, 'account')->create();

    return [$konto, $ägare, $container];
}

/**
 * En exportrad i ett givet tillstånd. Standarden är den rad kontrollern
 * skapar: en väntande beställning utan artefakt, precis som
 * Database\Factories\ExportFactory.
 *
 * `$createdAt` sätts uttryckligen där ett test prövar ordningen — listan
 * sorteras `created_at` fallande, och kolumnen har sekundupplösning.
 *
 * @param  array<string, mixed>  $attribut
 */
function exportvyRad(Container $container, User $ägare, array $attribut = []): Export
{
    return Export::factory()->create(array_merge([
        'container_id' => $container->id,
        'requested_by_user_id' => $ägare->id,
    ], $attribut));
}

/**
 * En färdig export vars artefakt ligger på den fejkade disken, så att
 * nedladdningsrutten (41b) faktiskt levererar något.
 *
 * @param  array<string, mixed>  $attribut
 */
function exportvyFärdig(Container $container, User $ägare, ?Carbon $expiresAt = null, array $attribut = []): Export
{
    $export = exportvyRad($container, $ägare, array_merge([
        'status' => Export::STATUS_READY,
        'byte_size' => 4096,
        'expires_at' => $expiresAt ?? now()->addDays((int) config('files.export_retention_days')),
    ], $attribut));

    $export->storage_path = 'exports/'.$container->ulid.'/'.$export->ulid.'.zip';
    $export->save();

    Storage::disk('files')->put($export->storage_path, 'zip-byten');

    return $export;
}

function exportvyUrl(Container $container): string
{
    return "/containers/{$container->ulid}/export";
}

/*
 * Beslut 1: två rutter, båda bakom `auth`. En utloggad besökare skickas till
 * inloggningen och når aldrig en kontrollermetod.
 */
it('skickar en utloggad besökare till inloggningen från exportrutterna', function () {
    withoutVite();

    [, , $container] = exportvyKontext();

    get(exportvyUrl($container))->assertRedirect('/login');
    post(exportvyUrl($container))->assertRedirect('/login');
});

/*
 * Klart när: `/containers/{c}/export` visar containerns exporter, nyast först.
 *
 * Raderna är ExportResource, samma sex nycklar som `/api` svarar med — vyn
 * hittar inte på någon egen form. `storage_path` och `failure_reason` följer
 * aldrig med.
 */
it('visar containerns exporter med nyaste först', function () {
    withoutVite();

    Carbon::setTestNow('2026-09-16 12:00:00');

    [, $ägare, $container] = exportvyKontext();

    $äldst = exportvyRad($container, $ägare, [
        'status' => Export::STATUS_READY,
        'byte_size' => 2048,
        'expires_at' => now()->addDays(3),
        'storage_path' => 'exports/hemlig.zip',
        'created_at' => now()->subDay(),
    ]);

    $nyast = exportvyRad($container, $ägare, [
        'status' => Export::STATUS_PENDING,
        'created_at' => now(),
    ]);

    actingAs($ägare)
        ->get(exportvyUrl($container))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Export')
            ->where('container.ulid', $container->ulid)
            ->has('exports', 2)
            ->where('exports.0.ulid', $nyast->ulid)
            ->where('exports.0.status', Export::STATUS_PENDING)
            ->where('exports.0.byte_size', null)
            ->where('exports.1.ulid', $äldst->ulid)
            ->where('exports.1.byte_size', 2048)
            ->where('exports.1.expires_at', now()->addDays(3)->toIso8601String())
            ->missing('exports.1.storage_path')
        );
});

/*
 * Klart när: två rader med samma `created_at` sorteras på `id`, nyast först.
 *
 * Kolumnen har sekundupplösning, så två beställningar i samma sekund hade
 * annars fått godtycklig ordning. Samma beställning som kontoexportens lista
 * (issue 1932).
 */
it('sorterar två exporter med samma created_at på id, nyast först', function () {
    withoutVite();

    Carbon::setTestNow('2026-09-16 12:00:00');

    [, $ägare, $container] = exportvyKontext();

    $först = exportvyRad($container, $ägare, ['created_at' => now()]);
    $sedan = exportvyRad($container, $ägare, ['created_at' => now()]);

    expect($sedan->id)->toBeGreaterThan($först->id);

    actingAs($ägare)
        ->get(exportvyUrl($container))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('exports', 2)
            ->where('exports.0.ulid', $sedan->ulid)
            ->where('exports.1.ulid', $först->ulid)
        );
});

/*
 * Klart när: en export kan beställas, svaret är omedelbart och raden visas
 * som pågående.
 *
 * Beställningen svarar en omdirigering utan flash (issue 565) och raden finns
 * direkt — jobbet köas och packar i bakgrunden. `Queue::fake()` hindrar
 * sviten från att bygga en riktig ZIP.
 */
it('beställer en export, svarar omedelbart och lämnar raden som pågående', function () {
    withoutVite();

    Queue::fake();

    [, $ägare, $container] = exportvyKontext();

    actingAs($ägare)
        ->post(exportvyUrl($container))
        ->assertRedirect(exportvyUrl($container))
        ->assertSessionMissing('status');

    $export = Export::query()->firstOrFail();

    expect($export->container_id)->toBe($container->id)
        ->and($export->requested_by_user_id)->toBe($ägare->id)
        ->and($export->status)->toBe(Export::STATUS_PENDING)
        ->and($export->byte_size)->toBeNull()
        ->and($export->expires_at)->toBeNull();

    Queue::assertPushed(BuildContainerExport::class, fn (BuildContainerExport $jobb): bool => $jobb->export->is($export));
});

/*
 * Klart när (issue 565): en POST följd av redirecten ger en Inertia-sida där
 * den nya raden ligger först, med status `pending`, och den äldre `ready`-raden
 * står efter. Listan är den enda bekräftelsen på beställningen.
 *
 * Propet läses på den sida redirecten landar på — det är samma väg en
 * webbläsare tar — och sessionen bär ingen flash som upprepar det raden säger.
 */
it('lägger den nya raden först i exports efter redirecten, före en äldre färdig', function () {
    withoutVite();

    Queue::fake();

    Carbon::setTestNow('2026-09-16 12:00:00');

    [, $ägare, $container] = exportvyKontext();

    $äldre = exportvyFärdig($container, $ägare, now()->addDays(3), ['created_at' => now()->subDay()]);

    $svar = actingAs($ägare)
        ->followingRedirects()
        ->post(exportvyUrl($container));

    $ny = Export::query()->where('id', '!=', $äldre->id)->sole();

    $svar->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Export')
            ->has('exports', 2)
            ->where('exports.0.ulid', $ny->ulid)
            ->where('exports.0.status', Export::STATUS_PENDING)
            ->where('exports.1.ulid', $äldre->ulid)
            ->where('exports.1.status', Export::STATUS_READY)
        );
});

/*
 * Klart när: en andra beställning medan en export packas ger en begriplig
 * mening som pekar på den pågående — ingen andra rad, ingen JSON-kropp.
 *
 * Raden ligger i listan strax under knappen, och meningen säger det. Det är
 * samma tillstånd som stänger knappen, så den som postar förbi vyn får veta
 * varför — inte en rå felkod.
 */
it('avvisar en andra beställning medan en export packas, utan en andra rad', function () {
    withoutVite();

    Queue::fake();

    [, $ägare, $container] = exportvyKontext();

    exportvyRad($container, $ägare, ['status' => Export::STATUS_RUNNING]);

    actingAs($ägare)
        ->post(exportvyUrl($container))
        ->assertSessionHasErrors(['export' => trans('ui.error.export.already_running')]);

    expect(Export::query()->count())->toBe(1);

    Queue::assertNothingPushed();
});

/*
 * Klart när: en ny beställning när den förra är klar går igenom.
 *
 * Innehållet ändras, och användaren ska kunna ta en ny påse — också när den
 * förra är färdig och ännu inte gallrad.
 */
it('släpper igenom en ny beställning när den förra är klar', function () {
    withoutVite();

    Queue::fake();

    [, $ägare, $container] = exportvyKontext();

    exportvyFärdig($container, $ägare);

    actingAs($ägare)
        ->post(exportvyUrl($container))
        ->assertRedirect(exportvyUrl($container));

    expect(Export::query()->count())->toBe(2);
    expect(Export::query()->orderByDesc('id')->firstOrFail()->status)->toBe(Export::STATUS_PENDING);
});

/*
 * Klart när: en misslyckad export visas som misslyckad och går att beställa
 * om.
 *
 * Statusen är radens eget värde ur ExportResource, och vyn ritar den som
 * misslyckad — `failed` är varken `ready` eller en öppen rad, så knappen är
 * öppen igen direkt.
 */
it('visar en misslyckad export som misslyckad och låter den beställas om', function () {
    withoutVite();

    Queue::fake();

    [, $ägare, $container] = exportvyKontext();

    exportvyRad($container, $ägare, ['status' => Export::STATUS_FAILED, 'failure_reason' => 'zip: disken full']);

    actingAs($ägare)
        ->get(exportvyUrl($container))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('exports.0.status', Export::STATUS_FAILED)
            // Undantagsmeddelandet exponeras aldrig — det är en intern
            // detalj, se ExportResource.
            ->missing('exports.0.failure_reason')
        );

    actingAs($ägare)->post(exportvyUrl($container))->assertRedirect(exportvyUrl($container));

    expect(Export::query()->count())->toBe(2);

    // En misslyckad rad har ingen nedladdningslänk och säger ingenting om en
    // äldre exports utgångstid: `canDownloadExport()` kräver `ready`, och
    // mallen grindar både länken och *Available until* på det.
    $modul = File::get(resource_path('js/components/exportPresentation.js'));
    $rad = File::get(resource_path('js/components/ExportRow.vue'));

    expect($modul)->toContain("return row.status === 'ready' && ! isExpiredExport(row, now);")
        ->and($rad)->toContain('const downloadable = computed(() => canDownloadExport(props.row));')
        ->and($rad)->toContain('v-if="downloadable"')
        ->and($rad)->toContain("props.row.status === 'ready' && ! isExpiredExport(props.row)");
});

/*
 * Klart när: en användare utan åtkomst till containern får 403 på sidan och på
 * beställningen.
 *
 * Grinden är `view` på containern, och den prövas på containern i rutten — inte mot
 * en flagga i vyn (Beslut 2).
 */
it('ger 403 för en användare utan åtkomst, på sidan och på beställningen', function () {
    withoutVite();

    [, , $container] = exportvyKontext();
    $utomstående = User::factory()->create();

    actingAs($utomstående)->get(exportvyUrl($container))->assertForbidden();
    actingAs($utomstående)->post(exportvyUrl($container))->assertForbidden();

    expect(Export::query()->count())->toBe(0);
});

/*
 * Klart när: en `read`-deltagare kan beställa och ladda ner.
 *
 * Exporten är fri på alla nivåer med flit (Beslut 2): den som får läsa
 * containern får ta ut den. Nedladdningen går till den befintliga
 * `/exports/{export}/download` (41b) — den här issuen lägger ingen egen
 * leveransrutt, och rutten egna tester ligger i ExportNedladdningTest.
 */
it('låter en read-deltagare beställa och ladda ner', function () {
    withoutVite();

    Queue::fake();

    [, , $container] = exportvyKontext();
    $gäst = User::factory()->create();
    beviljaAccess($container, $gäst, 'read', 'guest');

    $färdig = exportvyFärdig($container, $gäst);

    actingAs($gäst)
        ->get(exportvyUrl($container))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('exports', 1));

    actingAs($gäst)->post(exportvyUrl($container))->assertRedirect(exportvyUrl($container));

    expect(Export::query()->count())->toBe(2);

    $svar = actingAs($gäst)->get("/exports/{$färdig->ulid}/download");

    $svar->assertOk();
    expect($svar->streamedContent())->toBe('zip-byten');

    // Anropet ovan bevisar att rutten svarar; mallen bevisar att sidan pekar
    // dit. Länken är en vanlig `<a>` mot `/exports/{ulid}/download`, grindad
    // på `downloadable` — rätt rad får den, en utgången eller misslyckad får
    // den inte (Beslut 5).
    $rad = File::get(resource_path('js/components/ExportRow.vue'));

    expect($rad)->toContain('v-if="downloadable"');
    expect($rad)->toContain('`/exports/${row.ulid}/download`');
});

/*
 * Klart när: varje färdig export visar storlek och återstående dagar, räknat
 * på serverns datum — och `byte_size` som null visas inte som noll.
 *
 * Servern skickar talen; formateringen och valet av pluralnyckel bor i
 * resources/js/components/exportPresentation.js (och `formatByteSize`, som
 * speglar serverns Number::fileSize(), i attachmentPresentation.js).
 */
it('skickar storlek och utgångstid, och utelämnar en storlek som saknas', function () {
    withoutVite();

    Carbon::setTestNow('2026-09-16 12:00:00');

    [, $ägare, $container] = exportvyKontext();

    exportvyFärdig($container, $ägare, now()->addDays(7), ['byte_size' => 1048576, 'created_at' => now()->subMinute()]);
    exportvyRad($container, $ägare, ['byte_size' => null, 'created_at' => now()]);

    actingAs($ägare)
        ->get(exportvyUrl($container))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('exports.0.byte_size', null)
            ->where('exports.1.byte_size', 1048576)
            ->where('exports.1.expires_at', now()->addDays(7)->toIso8601String())
        );

    // Vyn ritar ingen storleksrad alls när talet saknas: `formatByteSize`
    // svarar null för ett värde som inte är ett tal, och raden grindas på det
    // — aldrig "0 B" (Beslut 6).
    $rad = File::get(resource_path('js/components/ExportRow.vue'));

    expect($rad)->toContain('formatByteSize(props.row.byte_size)');
    expect($rad)->toContain('v-if="size !== null"');
    expect($rad)->not->toContain('0 B');
});

/*
 * Klart när: en utgången export visas utan nedladdningslänk.
 *
 * Två vägar leder dit, och båda prövas: kolumnen `expired`, som gallringen
 * (41b) sätter, och en `ready` rad vars `expires_at` passerat innan
 * gallringen hunnit fram. Servern svarar 404 på nedladdningen i båda fallen —
 * vyn ritar därför ingen länk som hade varit en återvändsgränd.
 */
it('visar en utgången export utan nedladdningslänk', function () {
    withoutVite();

    Carbon::setTestNow('2026-09-16 12:00:00');

    [, $ägare, $container] = exportvyKontext();

    $gallrad = exportvyFärdig($container, $ägare, now()->subDay(), [
        'status' => Export::STATUS_EXPIRED,
        'created_at' => now()->subDays(8),
    ]);

    $passerad = exportvyFärdig($container, $ägare, now()->subHour(), [
        'created_at' => now()->subDays(9),
    ]);

    actingAs($ägare)
        ->get(exportvyUrl($container))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('exports.0.status', Export::STATUS_EXPIRED)
            // Kolumnen står kvar på `ready` för den passerade raden — det är
            // vyn som läser tiden och ritar den som utgången.
            ->where('exports.1.status', Export::STATUS_READY)
            ->where('exports.1.expires_at', now()->subHour()->toIso8601String())
        );

    actingAs($ägare)->get("/exports/{$gallrad->ulid}/download")->assertNotFound();

    $modul = File::get(resource_path('js/components/exportPresentation.js'));

    expect($modul)->toContain('! isExpiredExport(row, now)');
    expect($modul)->toContain("if (row.status === 'expired')");
    expect($modul)->toContain('new Date(row.expires_at).getTime() <= now.getTime()');
});

/*
 * Klart när: sidan uppdaterar statusen tills raden är klar eller misslyckad,
 * och slutar då — och: den laddar bara om statusen.
 *
 * Ingen `setInterval` som lever vidare efter att sidan lämnats, ingen
 * websocket och inget paket (Beslut 3): en timer som armar sig efter varje
 * svar, en delladdning av `exports`, och en rivning i `onUnmounted`.
 */
it('laddar bara om exporter, slutar när ingen rad är öppen och river timern', function () {
    $sida = File::get(resource_path('js/pages/Containers/Export.vue'));

    expect($sida)->toContain("router.reload({ only: ['exports']");
    expect($sida)->toContain('onFinish: schedulePoll');
    expect($sida)->toContain('hasOpenRow');
    expect($sida)->toContain('onUnmounted');
    expect($sida)->toContain('clearTimeout');
    expect($sida)->not->toContain('setInterval');

    // "Öppen" är `pending` och `running` — samma villkor håller knappen
    // stängd och pollningen igång.
    $modul = File::get(resource_path('js/components/exportPresentation.js'));

    expect($modul)->toContain("row.status === 'pending' || row.status === 'running'");

    // Knappen är avstängd medan en rad packas (Beslut 4), och den säger
    // *Ordering export…* medan anropet pågår (issue 565). Förklaringen bredvid
    // knappen är borta — raden i listan är bekräftelsen.
    expect($sida)->toContain(':disabled="form.processing || hasOpenRow"')
        ->and($sida)->toContain("form.processing ? t('common.pending.export') : t('export.create')");

    expect($sida)->not->toContain('running_notice');
});

/*
 * Klart när (issue 565): `running_notice` och `flash.account-export-requested`
 * finns inte kvar, varken i `lang/en/ui.php` eller i `resources/js`.
 *
 * `flash.export-requested` står däremot kvar: pärmen som beställs från itemets
 * sida har ingen lista att bekräfta sig i (BinderController::storeForItem).
 */
it('har tagit bort running_notice och kontoexportens beställningsflash', function () {
    $lang = require lang_path('en/ui.php');
    $sidor = [
        resource_path('js/pages/Containers/Export.vue'),
        resource_path('js/components/AccountExportSection.vue'),
    ];

    expect($lang['export'])->not->toHaveKey('running_notice');
    expect($lang['flash'])->not->toHaveKey('account-export-requested');
    expect($lang['flash'])->toHaveKey('export-requested');

    // Väntetexten säger att beställningen läggs, inte att filen packas: det
    // senare säger raden.
    expect($lang['common']['pending']['export'])->toBe('Ordering export…');

    foreach ($sidor as $fil) {
        $källa = File::get($fil);

        expect($källa)->not->toContain('running_notice');
        expect($källa)->not->toContain('account-export-requested');
    }
});

/*
 * Klart när (issue 565): domänfelet för en pågående export ritas fortfarande
 * som en ruta ovanför knappen — en avstängd knapp utan förklaring är en
 * återvändsgränd.
 */
it('visar domänfelet för en pågående export ovanför knappen', function () {
    $sida = File::get(resource_path('js/pages/Containers/Export.vue'));

    $fel = strpos($sida, 'page.props.errors.export');
    $knapp = strpos($sida, 'type="submit"');

    expect($fel)->not->toBeFalse()
        ->and($knapp)->not->toBeFalse()
        ->and($fel)->toBeLessThan($knapp)
        ->and($sida)->toContain('role="alert"');
});

/*
 * Issue 564 · [[M109 Återkopplingen i exportflödet]]: raden säger ett ord om
 * vad som händer — *Generating*, *Ready*, *Failed* eller *Expired* — och en
 * rad som genereras bär en mening under statusen.
 *
 * `pending` och `running` delar ordet med flit: för den som väntar är de
 * samma sak, och jobbet passerar båda på väg mot `ready`. Snurran är
 * dekorativ (`aria-hidden`) och står still när rörelse reduceras.
 */
it('säger Generating, Ready, Failed och Expired, och en hint under en rad som genereras', function () {
    $rad = File::get(resource_path('js/components/ExportRow.vue'));

    expect($rad)->toContain('t(`export.status.${status}`)')
        ->and($rad)->toContain('v-if="generating"')
        ->and($rad)->toContain("t('export.generating_hint')")
        ->and($rad)->toContain('aria-hidden="true"')
        ->and($rad)->toContain('animate-spin')
        ->and($rad)->toContain('motion-reduce:animate-none');

    $lang = require lang_path('en/ui.php');

    expect($lang['export']['status'])->toMatchArray([
        'pending' => 'Generating',
        'running' => 'Generating',
        'ready' => 'Ready',
        'failed' => 'Failed',
        'expired' => 'Expired',
    ])->and($lang['export']['generating_hint'])->toBe('Your export is being generated.');

    // Vad exporten omfattar står på sidan, inte bara i API:ets dokumentation
    // (Beslut 7).
    $sida = File::get(resource_path('js/pages/Containers/Export.vue'));

    expect($sida)->toContain("t('export.intro')");
});

/*
 * Klart när (issue 564): beställningstiden skrivs med `eventDate()` och bär
 * därför klockslag. `ExportRow` formaterar inget datum själv — det äger
 * datumregeln, och `DatumregelTest` fäller en egen `Intl`-kallelse.
 */
it('skriver beställningstiden med eventDate och formaterar inget datum själv', function () {
    $rad = File::get(resource_path('js/components/ExportRow.vue'));

    expect($rad)->toContain("import { useRelativeDate } from '../composables/useRelativeDate.js'")
        ->and($rad)->toContain('const { eventDate, absoluteDateTime } = useRelativeDate();')
        ->and($rad)->toContain('eventDate(props.row.created_at).text')
        ->and($rad)->toContain("t('export.created_at', { date: orderedAt })")
        ->and($rad)->not->toContain('formatDate')
        ->and($rad)->not->toContain('toLocaleDateString')
        ->and($rad)->not->toContain('toLocaleTimeString');

    expect((require lang_path('en/ui.php'))['export']['created_at'])->toBe('Ordered :date');
});

/*
 * Klart när (issue 564): en färdig rad säger *Available until* med datum och
 * klockslag i användarens tidszon, och den gamla dagräkningen är borta med
 * sina nycklar. En rad som inte är färdig bär ingen utgångstid.
 */
it('visar Available until med datum och klockslag på en färdig rad', function () {
    $rad = File::get(resource_path('js/components/ExportRow.vue'));
    $modul = File::get(resource_path('js/components/exportPresentation.js'));
    $lang = require lang_path('en/ui.php');

    expect($rad)->toContain('const availableUntil = computed(() => absoluteDateTime(props.row.expires_at));')
        ->and($rad)->toContain("t('export.available_until', { date: availableUntil })")
        ->and($rad)->toContain("props.row.status === 'ready' && ! isExpiredExport(props.row)")
        ->and($rad)->toContain('v-if="showAvailableUntil"')
        // Den gamla dagräkningen och dess nycklar togs bort med issuen; en
        // docblock får nämna dem, men koden får inte bära dem.
        ->and($rad)->not->toContain('remainingLabel')
        ->and($modul)->not->toContain('export function remainingLabel')
        ->and($modul)->not->toContain('export.expires.');

    expect($lang['export']['available_until'])->toBe('Available until :date')
        ->and($lang['export'])->not->toHaveKey('expires');
});

/*
 * Klart när (issue 564): statusordet står i en yta med `aria-live="polite"`
 * och `aria-atomic="true"`, så att en statusändring läses upp en gång. Vue
 * skriver bara om textnoden när strängen ändras, och pollningen upprepar
 * därför ingenting. Ingen `role="alert"` på raden.
 */
it('läser upp statusordet en gång med aria-live och aria-atomic', function () {
    $rad = File::get(resource_path('js/components/ExportRow.vue'));

    expect($rad)->toContain('aria-live="polite" aria-atomic="true">{{ t(`export.status.${status}`) }}')
        ->and($rad)->not->toContain('role="alert"');
});

/*
 * Klart när: sidan syns i containerns navigering.
 *
 * Navigationen renderas ur containerSections.js, så en ny sida är en ny rad
 * där — och texten formuleras på servern ur `container.nav.<key>` på båda
 * språken. Exporten ligger i navigeringen och inte bakom en inställning: den
 * är fri på alla planer, och en utgång ingen hittar är samma sak som en
 * inlåsning.
 */
it('har en rad i containerns navigering', function () {
    $sektioner = File::get(resource_path('js/layouts/containerSections.js'));

    expect($sektioner)->toContain("{ key: 'export', href: (ulid) => `/containers/\${ulid}/export` }");

    $sv = require lang_path('en/ui.php');
    $en = require lang_path('en/ui.php');

    expect($sv['container']['nav']['export'])->not->toBe('');
    expect($en['container']['nav']['export'])->not->toBe('');
});

it('bär bara anroparens egna exporter i propen exports', function () {
    withoutVite();

    [, $ägare, $container] = exportvyKontext();
    $gäst = User::factory()->create();
    beviljaAccess($container, $gäst, 'read', 'guest');

    $ägarens = exportvyRad($container, $ägare);
    $gästens = exportvyRad($container, $gäst);

    actingAs($gäst)
        ->get(exportvyUrl($container))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('exports', 1)
            ->where('exports.0.ulid', $gästens->ulid)
        );

    actingAs($ägare)
        ->get(exportvyUrl($container))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('exports', 1)
            ->where('exports.0.ulid', $ägarens->ulid)
        );
});

/*
 * Issue 2264: notisen om en klar export landar högst upp, men listan står
 * längst ner. Sidan får därför ett ankare vid listan och en genväg till det
 * bredvid beställningsknappen — bara när en rad går att hämta.
 *
 * Källkodsprov som filens övriga: sviten kör ingen webbläsare, så det som går
 * att pröva är att vyn ritar rätt sak under rätt villkor. Att `hasDownloadable`
 * bygger på `canDownloadExport` är det som håller en pågående, misslyckad eller
 * utgången rad borta från genvägen.
 */
it('länkar till exportlistan när en rad går att hämta', function () {
    withoutVite();

    Carbon::setTestNow('2026-09-16 12:00:00');

    [, $ägare, $container] = exportvyKontext();

    exportvyFärdig($container, $ägare, now()->addDays(3));

    actingAs($ägare)
        ->get(exportvyUrl($container))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->has('exports', 1));

    $sida = File::get(resource_path('js/pages/Containers/Export.vue'));

    // Ankaret sitter på listans sektion, med samma form som Welcome.vue.
    expect($sida)->toContain('<section id="exports" class="mt-10 scroll-mt-20">')
        ->and($sida)->toContain('href="#exports"')
        ->and($sida)->toContain("t('export.available_exports')")
        ->and($sida)->toContain('v-if="hasDownloadable"')
        ->and($sida)->toContain('computed(() => props.exports.some((row) => canDownloadExport(row)))')
        ->and($sida)->toContain("import { canDownloadExport, isOpenExport } from '../../components/exportPresentation.js'")
        // En vanlig `<a>`, inte en `<Link>`: det är ett hopp inom sidan.
        ->and($sida)->not->toContain('<Link href="#exports"');

    // Genvägen står efter beställningsknappen i formuläret.
    expect(strpos($sida, "t('export.create')"))->not->toBeFalse()
        ->and(strpos($sida, 'href="#exports"'))->not->toBeFalse()
        ->and(strpos($sida, 'href="#exports"'))->toBeGreaterThan(strpos($sida, "t('export.create')"));

    expect((require lang_path('en/ui.php'))['export']['available_exports'])->toBe('Available exports');
});
