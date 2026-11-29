<?php

// rott-pa-basen: flyttade hjälpare utan testfall (issue 1880), inget att pröva mot basen.

use App\Models\Account;
use App\Models\Container;
use App\Models\User;
use App\Notifications\UserDeletionConfirmationNotification;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\from;

/*
 * Hjälpare som flera testfiler delar, utbrutna ur tests/Feature/Konto/PersonraderingsytaTest.php (issue 1880).
 * Under `artisan test --parallel` laddar varje process bara sina egna
 * testfiler, så en hjälpare som anropas från en annan fil måste bo här.
 * Laddas av tests/Pest.php, som läser in hela tests/Support/Delade.
 */

/**
 * Ett konto med personen som enda medlem — kontot som raderas.
 */
function raderingsytaEgetKonto(User $person): Account
{
    $konto = Account::factory()->create();
    $konto->users()->attach($person, ['role' => 'owner']);

    return $konto;
}

/**
 * Ett konto med personen och en annan medlem — kontot som lämnas.
 */
function raderingsytaDelatKonto(User $person): Account
{
    $konto = Account::factory()->create();
    $konto->users()->attach($person, ['role' => 'member']);
    $konto->users()->attach(User::factory()->create(), ['role' => 'owner']);

    return $konto;
}

function raderingsytaContainer(Account $konto): Container
{
    return Container::factory()->for($konto, 'account')->create();
}

/**
 * Länken ur mejlet till kontots egen adress. Tokenet finns bara där — svaret
 * på POST bär det aldrig.
 */
function raderingsytaLänk(User $person): string
{
    $url = null;

    Notification::assertSentTo(
        $person,
        UserDeletionConfirmationNotification::class,
        function (UserDeletionConfirmationNotification $notis) use (&$url): bool {
            $url = $notis->url;

            return true;
        }
    );

    if ($url === null) {
        throw new RuntimeException('Ingen bekräftelselänk hittades.');
    }

    return $url;
}

/**
 * Begär en radering och returnerar länken ur mejlet. Kastar om begäran inte
 * gick igenom — varje prov som använder hjälparen förväntar sig ett lyckat
 * utskick, och ett tyst misslyckande hade gjort provet grönt av fel skäl.
 *
 * @param  array<string, mixed>  $overrides
 */
function raderingsytaBegär(User $person, array $overrides = []): string
{
    from('/settings/security')
        ->post('/settings/delete-user', $overrides)
        ->assertRedirect('/settings/security')
        ->assertSessionHas('status', 'user-deletion-requested');

    return raderingsytaLänk($person);
}
