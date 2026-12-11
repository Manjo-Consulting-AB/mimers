<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Issue 612 (M123): de handlingar som ändrar uppgiften — *Pause* / *Resume*,
 * *Move…*, *Back to Inbox* och *Delete* — ligger i en ⋯-meny sist i raden.
 * Sedan issue 616 § 5 är navigeringen knappar: *Back*, *Edit* och *Back to the
 * task* ritas som `UiButton` med `variant="secondary"`. Menyn beter sig som
 * ItemActionMenu.vue, och ett pausat schema säger det även på
 * redigeringssidan.
 *
 * Filen prövar markupen och källkoden: SPA:n ritas inte i Pest, och de
 * befintliga proven för rutterna (`SchemasidansHandlingarTest`,
 * `FlyttIWebbenTest`, `InboxIGtdTest`) äger beteendet.
 */

function atgardsmenyKod(string $sokvag): string
{
    return File::get(resource_path($sokvag));
}

it('behåller bara navigeringen i raden och sätter menyn sist', function () {
    $vy = atgardsmenyKod('js/components/ScheduleActions.vue');

    // De tre navigeringsknapparna finns kvar med dagens villkor.
    preg_match('#<UiButton\s[^>]*:href="editHref"[^>]*>#s', $vy, $edit);
    expect($edit)->not->toBeEmpty('Edit-knappen saknas i ScheduleActions.vue');
    expect($edit[0])->toContain('v-if="context === \'show\' && can.update"')
        ->toContain('variant="secondary"');

    preg_match('#<UiButton\s[^>]*:href="taskHref"[^>]*>#s', $vy, $uppgift);
    expect($uppgift)->not->toBeEmpty('Back to the task-knappen saknas i ScheduleActions.vue');
    expect($uppgift[0])->toContain('v-if="context === \'edit\'"')
        ->toContain('variant="secondary"');

    expect($vy)->toContain("t('item.schedule.back_to_list')");

    // Ingen av handlingarna är en knapp på raden längre. Kommentarerna nämner
    // `<button>` med flit (regeln om klickyta), så de tas bort först.
    $utanKommentarer = (string) preg_replace('#/\*.*?\*/#s', '', $vy);
    $utanKommentarer = (string) preg_replace('#<!--.*?-->#s', '', $utanKommentarer);

    expect($utanKommentarer)->not->toContain('<button');
    expect($utanKommentarer)->not->toContain("t('item.schedule.pause')");
    expect($utanKommentarer)->not->toContain("t('todo.back_to_inbox')");

    // ⋯-menyn står efter båda navigeringslänkarna.
    expect(strpos($vy, '<ScheduleActionMenu'))
        ->toBeGreaterThan(strpos($vy, ':href="back"'))
        ->toBeGreaterThan(strpos($vy, ':href="taskHref"'));

    // Radens villkor skickas vidare som de är — menyn har inga egna kopior.
    preg_match('#<ScheduleActionMenu\b[^>]*>#s', $vy, $meny);
    expect($meny)->not->toBeEmpty('ScheduleActionMenu saknas i ScheduleActions.vue');
    expect($meny[0])->toContain(':can-update="can.update"')
        ->toContain(':can-delete="can.delete"')
        ->toContain(':container-is-inbox="containerIsInbox"');
});

it('lägger handlingarna i menyn med dagens villkor', function () {
    $meny = atgardsmenyKod('js/components/ScheduleActionMenu.vue');

    // Pausen: can.update, och etiketten växlar Pause/Resume.
    preg_match('/<button\b[^>]*@click="pause"[^>]*>/s', $meny, $paus);
    expect($paus)->not->toBeEmpty('Pause/Resume-raden saknas i ScheduleActionMenu.vue');
    expect($paus[0])->toContain('v-if="canUpdate"');
    expect($meny)->toContain("t('item.schedule.pause')")
        ->toContain("t('item.schedule.resume')");

    // Flytten: can.delete — en flytt tar bort något från källan.
    preg_match('/<button\b[^>]*@click="move"[^>]*>/s', $meny, $flytt);
    expect($flytt)->not->toBeEmpty('Move…-raden saknas i ScheduleActionMenu.vue');
    expect($flytt[0])->toContain('v-if="canDelete"');
    expect($meny)->toContain("t('item.schedule.move')");

    // Back to Inbox: can.delete, men inte när uppgiften redan ligger i
    // inboxen (ADR-0054 § 6 — rutten svarar annars 422).
    preg_match('/<button\b[^>]*@click="inbox"[^>]*>/s', $meny, $inbox);
    expect($inbox)->not->toBeEmpty('Back to Inbox-raden saknas i ScheduleActionMenu.vue');
    expect($inbox[0])->toContain('v-if="canDelete && ! containerIsInbox"');
    expect($meny)->toContain("t('todo.back_to_inbox')");

    // Raderingen: can.delete.
    preg_match('/<button\b[^>]*@click="destroy"[^>]*>/s', $meny, $radering);
    expect($radering)->not->toBeEmpty('Delete-raden saknas i ScheduleActionMenu.vue');
    expect($radering[0])->toContain('v-if="canDelete"');
    expect($meny)->toContain("t('item.schedule.destroy')");
});

it('ritar ingen ⋯-knapp när användaren varken får pausa eller radera', function () {
    $meny = atgardsmenyKod('js/components/ScheduleActionMenu.vue');

    expect($meny)->toMatch('/<div\s+v-if="canUpdate \|\| canDelete"[^>]*>/');
    expect($meny)->toContain('aria-haspopup="menu"')
        ->toContain("t('item.schedule.actions_menu')");
});

/*
 * Issue 2324: menyknappen är en textknapp med *More* och en nedåtpil, och
 * står sist i samma rad som navigeringen — inte en ikonknapp för sig till
 * höger.
 */
it('ritar More-knappen som en textknapp med pil', function () {
    $meny = atgardsmenyKod('js/components/ScheduleActionMenu.vue');

    // Utlösaren visar texten *More* och en nedåtpil i stället för ⋯-ikonen.
    preg_match('/<button\b[^>]*ref="toggle"[^>]*>(.*?)<\/button>/s', $meny, $utlosare);
    expect($utlosare)->not->toBeEmpty('More-knappen saknas i ScheduleActionMenu.vue');
    expect($utlosare[0])->toContain("t('item.schedule.more')");
    expect($utlosare[0])->toContain('name="chevron-down"');
    expect($utlosare[0])->not->toContain('name="more"');

    // Knappens synliga text är dess namn; menytan behåller `aria-label`.
    preg_match('/<button\b[^>]*ref="toggle"[^>]*>/s', $meny, $knapp);
    expect($knapp)->not->toBeEmpty();
    expect($knapp[0])->not->toContain('aria-label');
    expect($knapp[0])->toContain('border border-border bg-surface text-ink');

    // Roten flyttar inte längre knappen till radens högerkant.
    preg_match('/<div\b[^>]*ref="root"[^>]*>/s', $meny, $rot);
    expect($rot)->not->toBeEmpty('Menyknappens rot saknas i ScheduleActionMenu.vue');
    expect($rot[0])->not->toContain('ml-auto');

    // Menyn hänger under knappen och sträcker sig åt vänster.
    preg_match('/<div\b[^>]*ref="menu"[^>]*>/s', $meny, $yta);
    expect($yta)->not->toBeEmpty('Menyns yta saknas i ScheduleActionMenu.vue');
    expect($yta[0])->toContain('absolute right-0');
});

it('beter sig som ItemActionMenu: roller, Escape, pilar och klick utanför', function () {
    $meny = atgardsmenyKod('js/components/ScheduleActionMenu.vue');

    // Kommentarerna överst nämner rollerna ordagrant, så de tas bort först —
    // kontrollen ska gälla markupen, inte beskrivningen av den.
    $mall = (string) preg_replace('#/\*.*?\*/#s', '', $meny);
    $mall = (string) preg_replace('#<!--.*?-->#s', '', $mall);

    // Menyns yta bär role="menu" ...
    preg_match('/<div\b[^>]*ref="menu"[^>]*>/s', $mall, $yta);
    expect($yta)->not->toBeEmpty('Menyns yta saknas i ScheduleActionMenu.vue');
    expect($yta[0])->toContain('role="menu"');

    // ... och var och en av de fyra radknapparna bär role="menuitem".
    foreach (['pause', 'move', 'inbox', 'destroy'] as $handling) {
        preg_match("/<button\\b[^>]*@click=\"{$handling}\"[^>]*>/s", $mall, $knapp);
        expect($knapp)->not->toBeEmpty("{$handling}-knappen saknas i ScheduleActionMenu.vue");
        expect($knapp[0])->toContain('role="menuitem"');
    }

    expect($meny)->toContain("event.key === 'Escape'")
        ->toContain("'ArrowDown'")
        ->toContain("'ArrowUp'")
        ->toContain('document.addEventListener')
        ->toContain('document.removeEventListener');

    // Escape stänger och lämnar fokus på ⋯-knappen.
    expect($meny)->toContain('function close(returnFocus = true)')
        ->toContain('toggle.value?.focus()');

    // Ett val stänger menyn och lämnar ⋯-knappen vidare som trigger.
    foreach (['pause', 'move', 'inbox', 'destroy'] as $handling) {
        preg_match("/function {$handling}\\(\\) \\{/", $meny, $funktion);
        expect($funktion)->not->toBeEmpty("{$handling}-raden saknas");
    }

    foreach (['toggle', 'move', 'inbox', 'destroy'] as $handelse) {
        expect($meny)->toContain("emit('{$handelse}'");
    }

    // Varje rad stänger menyn först: fyra rader plus klicket utanför.
    expect(substr_count($meny, 'close(false);'))->toBe(5);

    // *Move…* lämnar över till väljaren, som tar fokus. Pause, Back to Inbox
    // och Delete har ingen mottagare som gör det — en avbruten
    // `window.confirm` lämnar annars fokus på <body> — så de lämnar det på
    // ⋯-knappen.
    expect(substr_count($meny, 'trigger?.focus();'))->toBe(3);
});

it('skickar ⋯-knappen som trigger och frågar för varje rad när formuläret är osparat', function () {
    $vy = atgardsmenyKod('js/components/ScheduleActions.vue');

    // Alla fyra raderna kopplas till en handler i ScheduleActions.vue.
    expect($vy)->toContain('@toggle="onToggle"')
        ->toContain('@move="onMove"')
        ->toContain('@inbox="onInbox"')
        ->toContain('@destroy="onDestroy"');

    // Handlern tar emot ⋯-knappen som trigger och går genom ask(), som
    // frågar först när formuläret är osparat (issue 1159).
    expect($vy)->toContain("function onToggle(trigger) {\n    ask(toggle, trigger);");
    expect($vy)->toContain("function onMove(trigger) {\n    ask(() => openPicker(trigger), trigger);");
    expect($vy)->toContain("function onInbox(trigger) {\n    ask(toInbox, trigger);");
    expect($vy)->toContain("function onDestroy(trigger) {\n    ask(destroy, trigger);");

    expect($vy)->toContain('<UiConfirmDialog')
        ->toContain("t('inline_create.discard.heading')")
        ->toContain("t('inline_create.discard.cancel')")
        ->toContain("t('inline_create.discard.confirm')");
});

it('visar Paused och paused_note på redigeringssidan för ett pausat schema', function () {
    $redigera = atgardsmenyKod('js/pages/Containers/Items/Schedules/Edit.vue');
    $visa = atgardsmenyKod('js/pages/Containers/Items/Schedules/Show.vue');

    // Samma villkor och samma märke/mening som schemats sida.
    foreach ([$redigera, $visa] as $sida) {
        expect($sida)->toContain('v-if="! schedule.is_active"')
            ->toContain("t('item.schedule.paused')")
            ->toContain("t('item.schedule.paused_note')");
    }

    // Märkets utseende är detsamma på båda ytorna.
    expect($redigera)->toContain('rounded bg-slate-200 px-2 py-0.5 text-xs font-medium text-slate-700')
        ->toContain('mt-2 text-sm text-slate-600');
});

it('har nyckeln item.schedule.actions_menu', function () {
    expect(Lang::get('ui.item.schedule.actions_menu', [], 'en'))->toBe('More actions');
});

it('har nyckeln item.schedule.more', function () {
    expect(Lang::get('ui.item.schedule.more', [], 'en'))->toBe('More');
});

/*
 * M123 · issue 616 § 5: navigeringen använder `UiButton` med `href`, och
 * knappen ritar Inertias `Link` när adressen är satt och `<button>` annars —
 * med samma variant- och storleksklasser i båda grenarna.
 */
it('låter UiButton rita en Link med href och en button utan', function () {
    $knapp = atgardsmenyKod('js/components/UiButton.vue');

    expect($knapp)->toContain("import { Link } from '@inertiajs/vue3';")
        ->toContain('href: { type: String, default: null }')
        ->toContain('<Link')
        ->toContain(':href="href"');

    // Klasslistan står en gång och binds i BÅDA rot-elementen, så att länken
    // och knappen aldrig glider isär.
    expect(substr_count($knapp, ':class="[baseClasses, variantClasses]"'))->toBe(2);

    // Utan `href` ritas `<button>` som förut, med typ, vänteläge och disabled.
    // Kommentarerna nämner `<button>` med flit och tas bort först.
    $utanKommentarer = (string) preg_replace('#/\*.*?\*/#s', '', $knapp);
    $utanKommentarer = (string) preg_replace('#<!--.*?-->#s', '', $utanKommentarer);

    preg_match('/<button\b[^>]*>/s', $utanKommentarer, $knappTag);
    expect($knappTag[0] ?? '')->toContain(':type="type"')
        ->toContain(':disabled="pending || disabled"');
});
