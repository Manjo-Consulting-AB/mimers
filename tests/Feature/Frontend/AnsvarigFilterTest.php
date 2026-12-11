<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * M149 · issue 693 · Filtret *Assignee* på `/tasks` — se [[ADR-0123 Ansvarig
 * för en uppgift]] § 11, resources/js/components/TaskFilterBar.vue och
 * App\Actions\Schedule\ListTodo.
 *
 * **Filtret är ett filter bredvid de andra** (container, lista, status,
 * sortering), inte en ny vy. Värdena är `me` (jag är ansvarig) och `none`
 * (ingen ansvarig); ett tomt val betyder alla. Servern äger urvalet, så
 * provet läser svaret i stället för att räkna om det.
 *
 * **Klockan pinnas** av samma skäl som i de andra todo-proven: grupperingen
 * räknas mot användarens dag, och ett datum utan pinne gör filen grön på
 * dagen och röd på natten.
 *
 * Hjälparna har prefixet `ansvarigfilter` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

beforeEach(function () {
    Carbon::setTestNow('2026-09-02 10:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett ägarkonto med ägaren (inloggad) och en medlem, en container och ett
 * item — alla i samma kontofamilj, så båda är möjliga ansvariga.
 *
 * @return array{0: Account, 1: User, 2: User, 3: Container, 4: Item}
 */
function ansvarigfilterMiljo(): array
{
    [$account, $owner] = kontoMedMedlem();

    $medlem = User::factory()->create();
    $account->users()->attach($medlem, ['role' => 'member']);

    $container = Container::factory()->for($account, 'account')->create();

    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_user_id' => $owner->id,
        'created_by_account_id' => $account->id,
    ]);

    return [$account, $owner, $medlem, $container, $item];
}

/**
 * Titlarna i ALLA datumgrupper ur ett `/tasks`-svar, sorterade — servern äger
 * grupperingen och ordningen, och provet frågar vilka rader som finns.
 *
 * @return list<string>
 */
function ansvarigfilterTitlar(TestResponse $svar): array
{
    $titlar = [];

    foreach ($svar->inertiaProps()['groups'] as $rader) {
        foreach ($rader as $rad) {
            $titlar[] = $rad['schedule']['title'];
        }
    }

    sort($titlar);

    return $titlar;
}

/**
 * Källkoden med kommentarerna borta, som de andra komponentproven.
 */
function ansvarigfilterKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/*
 * Klart när: `TaskFilterBar.vue` har filtret med de tre valen.
 *
 * *Anyone* är det tomma värdet (inget filter), *Mine* är `me` och
 * *Unassigned* är `none`. Värdet läses ur `filters.assignee`, skickas som
 * `assignee`, och räknas in i *Clear filters*.
 */
it('TaskFilterBar har filtret Assignee med Anyone, Mine och Unassigned', function () {
    $rad = ansvarigfilterKod('components/TaskFilterBar.vue');

    expect($rad)
        ->toContain("t('todo.filters.assignee')")
        ->toContain("t('todo.filters.assignee_anyone')")
        ->toContain("t('todo.filters.assignee_me')")
        ->toContain("t('todo.filters.assignee_none')")
        ->toContain('id="task-filter-assignee"')
        ->toContain('<option value="me">')
        ->toContain('<option value="none">')
        ->toContain('filters.assignee ??')
        ->toContain('params.assignee = assignee.value')
        ->toContain('props.filters.assignee !== null')
        ->toContain("t('todo.filters.clear')");
});

/*
 * Klart när: `/tasks?assignee=me` ger bara den inloggades uppgifter, och
 * `?assignee=none` bara de utan ansvarig.
 *
 * Tre öppna uppgifter på samma item: en där ägaren är ansvarig, en där
 * medlemmen är det, och en utan ansvarig. Utan filter syns alla.
 */
it('filtret assignee avgränsar listan till mig eller ingen', function () {
    withoutVite();

    [, $owner, $medlem, , $item] = ansvarigfilterMiljo();

    oppnaForekomst($item, [
        'title' => 'Min uppgift',
        'anchor_date' => '2026-10-01',
        'assignee_user_id' => $owner->id,
    ]);

    oppnaForekomst($item, [
        'title' => 'Annans uppgift',
        'anchor_date' => '2026-10-01',
        'assignee_user_id' => $medlem->id,
    ]);

    oppnaForekomst($item, [
        'title' => 'Ingens uppgift',
        'anchor_date' => '2026-10-01',
        'assignee_user_id' => null,
    ]);

    $alla = actingAs($owner)->get('/tasks')->assertOk();
    expect(ansvarigfilterTitlar($alla))->toBe([
        'Annans uppgift',
        'Ingens uppgift',
        'Min uppgift',
    ]);

    $mina = actingAs($owner)->get('/tasks?assignee=me')->assertOk();
    expect(ansvarigfilterTitlar($mina))->toBe(['Min uppgift']);

    $minasSvar = $mina->inertiaProps();
    expect($minasSvar['filters']['assignee'])->toBe('me');

    $utan = actingAs($owner)->get('/tasks?assignee=none')->assertOk();
    expect(ansvarigfilterTitlar($utan))->toBe(['Ingens uppgift']);

    $utansSvar = $utan->inertiaProps();
    expect($utansSvar['filters']['assignee'])->toBe('none');
});

/*
 * Ett okänt värde tillämpas inte — som för de andra filtren. Adressen bär
 * då samma lista som utan filter, och `filters.assignee` är `null`.
 */
it('tillämpar inte ett okänt assignee-värde', function () {
    withoutVite();

    [, $owner, $medlem, , $item] = ansvarigfilterMiljo();

    oppnaForekomst($item, [
        'title' => 'Min uppgift',
        'anchor_date' => '2026-10-01',
        'assignee_user_id' => $owner->id,
    ]);

    oppnaForekomst($item, [
        'title' => 'Annans uppgift',
        'anchor_date' => '2026-10-01',
        'assignee_user_id' => $medlem->id,
    ]);

    $svar = actingAs($owner)->get('/tasks?assignee=nagon-annan')->assertOk();

    expect(ansvarigfilterTitlar($svar))->toBe(['Annans uppgift', 'Min uppgift'])
        ->and($svar->inertiaProps()['filters']['assignee'])->toBeNull();
});
