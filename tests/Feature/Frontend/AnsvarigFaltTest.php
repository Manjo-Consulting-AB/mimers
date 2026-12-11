<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * M149 · issue 693 · Fältet *Assigned to* och namnet på raden — se
 * [[ADR-0123 Ansvarig för en uppgift]] § 5, § 10–12,
 * resources/js/components/ScheduleForm.vue,
 * resources/js/components/TodoRow.vue och
 * resources/js/components/ScheduleListSection.vue.
 *
 * **Det här är ett källkodsprov, som de andra komponentproven i sviten.**
 * Fältets form — etiketten, de två första valen, villkoret och nyckeln —
 * går att avgöra ur markupen utan en webbläsare. Att servern bär listan och
 * sparar valet prövas i AnsvarigPropTest.php, och filtret i
 * AnsvarigFilterTest.php.
 *
 * Kommentarerna stryks före varje kontroll, så en mening i ett docblock inte
 * kan nöja ett prov som letar efter kod.
 *
 * Hjälparna har prefixet `ansvarigfalt` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/** En fil ur resources/js, med kommentarerna borta. */
function ansvarigfaltKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/*
 * Klart när: uppgiftens formulär har *Assigned to* med *No one* och de
 * möjliga ansvariga, och den inloggade står som *(you)*.
 *
 * Fältet är en `UiSelect` med etiketten ur `item.schedule.form.assignee`,
 * första valet *No one* bundet till `null`, och de möjliga i serverns ordning.
 * En person som är den inloggade får `assignee_you` i stället för bara namnet.
 */
it('har fältet Assigned to med No one och (you)', function () {
    $formular = ansvarigfaltKod('components/ScheduleForm.vue');

    expect($formular)
        ->toContain("t('item.schedule.form.assignee')")
        ->toContain("t('item.schedule.form.assignee_none')")
        ->toContain("t('item.schedule.form.assignee_you'")
        ->toContain('id="assignee"')
        ->toContain('v-model="form.assignee"')
        ->toContain('name="assignee"')
        ->toContain(':error="form.errors.assignee"')
        // Första valet är *No one* — `null`, inte en tom sträng.
        ->toContain('<option :value="null">')
        // Fältet börjar på schemats ansvarige.
        ->toContain('assignee: props.schedule?.assignee?.ulid ?? null')
        // Den inloggade jämförs med den delade användarproppen.
        ->toContain('usePage().props.auth?.user?.ulid');

    // Fältet skickas i både POST och PATCH: det står i `fields` och
    // `transform` tar bara bort nyckeln när fältet inte ritas.
    expect($formular)->toContain('delete body.assignee');
});

/*
 * Klart när: fältet visas inte när ingen annan går att välja och uppgiften
 * saknar ansvarig.
 *
 * Villkoret är listans längd eller en befintlig ansvarig (§ 1): en ensam
 * användare ser aldrig fältet, men en uppgift som redan har en ansvarig ritar
 * det ändå, så att hon kan tas bort.
 */
it('visar fältet bara när det finns någon annan eller en befintlig ansvarig', function () {
    $formular = ansvarigfaltKod('components/ScheduleForm.vue');

    expect($formular)
        ->toContain('props.assignableUsers.length > 1')
        ->toContain('Boolean(props.schedule?.assignee)')
        ->toContain('v-if="showAssignee"');
});

/*
 * Klart när: Todo-raden och itemets uppgiftslista visar den ansvariges namn,
 * eller *You*.
 *
 * ScheduleListSection ritar samma `TodoRow` som `/tasks`, så namnet ritas på
 * ett ställe och följer med till itemets flik. Utan ansvarig ritas ingenting:
 * villkoret är `entry.assignee`, inte en tom plats.
 */
it('ritar den ansvariges namn, eller You, på todo-raden', function () {
    $rad = ansvarigfaltKod('components/TodoRow.vue');

    expect($rad)
        ->toContain('entry.assignee')
        ->toContain('assignee.name')
        ->toContain("t('todo.assignee_you')")
        // Personikonen ur den slutna listan (ADR-0057 § 1). `share` är
        // uppsättningens personikon (`users`).
        ->toContain('name="share"');

    $sektion = ansvarigfaltKod('components/ScheduleListSection.vue');

    // Itemets uppgiftslista delegerar raden — ingen andra formulering av
    // samma rad, och därmed ingen andra sanning om vad den visar.
    expect($sektion)->toContain('<TodoRow');
});

/*
 * Klart när: alla texter står i lang/en/ui.php.
 *
 * Nycklarna läses ur katalogen, inte ur komponenterna, så att en mening som
 * flyttar får ett eget prov när den används på en ny yta.
 */
it('har texterna i den enda språkkatalogen', function () {
    expect(Lang::get('ui.item.schedule.form.assignee', [], 'en'))->toBe('Assigned to')
        ->and(Lang::get('ui.item.schedule.form.assignee_none', [], 'en'))->toBe('No one')
        ->and(Lang::get('ui.item.schedule.form.assignee_you', ['name' => 'Anna'], 'en'))->toBe('Anna (you)')
        ->and(Lang::get('ui.todo.assignee_you', [], 'en'))->toBe('You')
        ->and(Lang::get('ui.todo.filters.assignee', [], 'en'))->toBe('Assignee')
        ->and(Lang::get('ui.todo.filters.assignee_anyone', [], 'en'))->toBe('Anyone')
        ->and(Lang::get('ui.todo.filters.assignee_me', [], 'en'))->toBe('Mine')
        ->and(Lang::get('ui.todo.filters.assignee_none', [], 'en'))->toBe('Unassigned')
        ->and(Lang::get('ui.error.schedule.assignee_not_eligible', [], 'en'))
        ->toBe("That person can't be assigned. They need edit access to the item.");
});
