<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Issue 2696 · M184, se [[ADR-0081 All lagrad data räknas mot kvoten]] § 6 och
 * [[ADR-0133 Svenska som andra språk]] § 2 och § 3. Texterna ska säga det
 * App\Console\EnforcesDowngrades gör: efter tre månader raderas data för gott,
 * bara tills kontot ryms i gratisplanen — filer först, objekt bara om det inte
 * räcker — och aldrig en container.
 */

/**
 * De texter som beskriver nedgraderingen, per språk.
 *
 * @return array<string, string>
 */
function nedgraderingTexter(string $sprak): array
{
    $texter = [];

    foreach ([
        'ui.plan.downgrade',
        'ui.notifications.list.type.account',
        'ui.notifications.account',
        'notiser.account_downgrade_warning',
    ] as $katalog) {
        $gren = Lang::get($katalog, [], $sprak);

        foreach (is_array($gren) ? Arr::dot($gren) : [] as $nyckel => $varde) {
            if (is_string($varde)) {
                $texter["{$katalog}.{$nyckel}"] = $varde;
            }
        }
    }

    foreach (['ui.inbox.downgrade_warning'] as $nyckel) {
        $texter[$nyckel] = (string) Lang::get($nyckel, [], $sprak);
    }

    foreach ([
        'what-happens-if-i-downgrade-my-plan',
        'what-happens-when-my-subscription-expires',
        'will-my-items-and-information-be-deleted-if-i-downgrade',
    ] as $id) {
        $texter["help.{$id}"] = File::get(lang_path("{$sprak}/help/articles/{$id}.md"));
    }

    return $texter;
}

it('säger aldrig att containrar raderas vid nedgradering eller att objekt aldrig raderas', function (string $sprak) {
    $forbjudet = $sprak === 'en'
        ? '/items (are|will be) never deleted|never deletes? (your )?items|newest containers|everything in your own containers/i'
        : '/objekt tas aldrig bort|raderas aldrig objekt|nyaste containrarna|allt i dina egna containrar|containrar (tas|raderas) bort/i';

    $texter = nedgraderingTexter($sprak);

    expect($texter)->not->toBeEmpty();

    foreach ($texter as $nyckel => $text) {
        expect(preg_match($forbjudet, $text))->toBe(0, "{$sprak} {$nyckel} lovar eller hotar fel sak: {$text}");
    }

    // Och det som stämmer står där: containrar raderas aldrig av en nedgradering.
    $aldrig = $sprak === 'en' ? 'Containers are never deleted' : 'Containrar raderas aldrig';

    expect($texter['ui.plan.downgrade.lead'])->toContain($aldrig)
        ->and($texter['notiser.account_downgrade_warning.line'])->toContain($aldrig);
})->with(['en', 'sv']);

it('säger att mottagaren har blivit erbjuden containern', function () {
    foreach (['transfer_requested', 'ownership_transfer'] as $typ) {
        expect(Lang::get("notiser.{$typ}.subject", [], 'en'))->toBe('You have been offered the container ":container"')
            ->and(Lang::get("notiser.{$typ}.subject", [], 'sv'))->toBe('Du har blivit erbjuden containern ”:container”');
    }
});

it('har ett ord på båda språken för varje subjectType och varje ändrat fält som Actions skriver', function () {
    $subject = [];
    $falt = [];

    foreach (File::allFiles(app_path('Actions')) as $fil) {
        $kod = $fil->getContents();

        preg_match_all("/subjectType: '([a-z_]+)'/", $kod, $a);
        $subject = array_merge($subject, $a[1]);

        preg_match_all("/'changed' => \[([^\]]*)\]/", $kod, $b);

        foreach ($b[1] as $lista) {
            preg_match_all("/'([a-z_]+)'/", $lista, $namn);
            $falt = array_merge($falt, $namn[1]);
        }
    }

    $subject = array_unique(array_merge($subject, ['item']));
    $falt = array_unique(array_merge($falt, ['assignee_user_id']));

    expect($subject)->not->toBeEmpty()->and($falt)->not->toBeEmpty();

    foreach (['en', 'sv'] as $sprak) {
        foreach ($subject as $typ) {
            expect(Lang::has("ui.audit.subject.{$typ}", $sprak, false))->toBeTrue("{$sprak}: audit.subject.{$typ} saknas");
        }

        foreach ($falt as $namn) {
            expect(Lang::has("ui.audit.field.{$namn}", $sprak, false))->toBeTrue("{$sprak}: audit.field.{$namn} saknas");
        }
    }

    expect(Lang::get('ui.audit.subject.item', [], 'en'))->toBe('Items')
        ->and(Lang::get('ui.audit.subject.item', [], 'sv'))->toBe('Objekt')
        ->and(Lang::get('ui.audit.field.assignee_user_id', [], 'en'))->toBe('the assignee')
        ->and(Lang::get('ui.audit.field.assignee_user_id', [], 'sv'))->toBe('den ansvariga');
});

it('har rättat de sju hjälpartiklarna på båda språken med nytt updated', function () {
    $krav = [
        'how-do-i-get-an-account' => ['en' => '](/register)', 'sv' => '](/register)', 'updated' => '2026-12-29'],
        'whats-the-difference-between-the-two-types-of-repeating-tasks' => ['en' => '**According to calendar.**', 'sv' => '**Enligt kalendern.**'],
        'how-do-reminders-reach-me' => ['en' => 'apply to email only', 'sv' => 'bara mejlen'],
        'how-do-i-log-in-without-a-password' => ['en' => 'passkey', 'sv' => 'passkey'],
        'what-happens-to-my-access-when-i-transfer-ownership' => ['en' => 'When you send the offer', 'sv' => 'När du skickar erbjudandet'],
        'how-do-i-change-my-email-address' => ['en' => 'current password', 'sv' => 'nuvarande lösenord'],
        'what-happens-to-an-account-when-its-owner-dies' => ['en' => 'choose the category', 'sv' => 'välj kategorin'],
    ];

    foreach ($krav as $id => $nal) {
        foreach (['en', 'sv'] as $sprak) {
            $text = File::get(lang_path("{$sprak}/help/articles/{$id}.md"));

            expect($text)->toContain($nal[$sprak])
                ->toContain('updated: "'.($nal['updated'] ?? '2026-12-22').'"');
        }
    }
});
