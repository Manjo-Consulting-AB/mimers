<?php

use App\Models\EmailSuppression;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

use function Pest\Laravel\artisan;

/*
 * Issue 905 · `support:release-email`, se [[ADR-0140 Supportens kommandon]] § 2.
 */

const SUPPORT_SKRAPPOSTVARNING = 'Personen har anmält ett mejl som skräppost. Släpp bara adressen om personen själv har bett om det.';

const SUPPORT_MAILGUNTEXT = 'Ta också bort adressen hos Mailgun: Sending → Suppressions, domänen mg.example.com, listorna Bounces, Complaints och Unsubscribes. Annars stoppar Mailgun mejlen ändå.';

beforeEach(function () {
    config(['services.mailgun.domain' => 'mg.example.com']);
});

function supportSparrad(string $skal = EmailSuppression::REASON_HARD_BOUNCE): EmailSuppression
{
    return EmailSuppression::factory()->create([
        'email' => 'kund@example.com',
        'reason' => $skal,
        'created_at' => '2026-07-08 09:10:00',
    ]);
}

it('tar bort raden vid ja', function () {
    supportSparrad();

    artisan('support:release-email', ['email' => 'kund@example.com'])
        ->expectsOutput('Skäl: hard_bounce')
        ->expectsOutput('Spärrad: 2026-07-08 09:10 UTC')
        ->expectsConfirmation('Släppa adressen?', 'yes')
        ->expectsOutput(SUPPORT_MAILGUNTEXT)
        ->assertExitCode(0);

    expect(EmailSuppression::isSuppressed('kund@example.com'))->toBeFalse();
});

it('träffar samma rad med versaler och blanksteg', function () {
    supportSparrad();

    artisan('support:release-email', ['email' => '  KUND@Example.COM '])
        ->expectsConfirmation('Släppa adressen?', 'yes')
        ->assertExitCode(0);

    expect(EmailSuppression::isSuppressed('kund@example.com'))->toBeFalse();
});

it('ändrar inget vid nej', function () {
    $före = supportSparrad()->fresh()?->getAttributes();
    $logg = Log::spy();

    artisan('support:release-email', ['email' => 'kund@example.com'])
        ->expectsConfirmation('Släppa adressen?', 'no')
        ->doesntExpectOutput(SUPPORT_MAILGUNTEXT)
        ->assertExitCode(0);

    expect(EmailSuppression::query()->sole()->getAttributes())->toBe($före);

    $logg->shouldNotHaveReceived('info');
});

it('frågar inte med --force', function () {
    supportSparrad();

    // En oväntad fråga fäller provet: konsolen är mockad.
    artisan('support:release-email', ['email' => 'kund@example.com', '--force' => true])
        ->expectsOutput(SUPPORT_MAILGUNTEXT)
        ->assertExitCode(0);

    expect(EmailSuppression::isSuppressed('kund@example.com'))->toBeFalse();
});

it('varnar vid en skräppostanmälan', function () {
    supportSparrad(EmailSuppression::REASON_SPAM_COMPLAINT);

    artisan('support:release-email', ['email' => 'kund@example.com'])
        ->expectsOutput(SUPPORT_SKRAPPOSTVARNING)
        ->expectsConfirmation('Släppa adressen?', 'no')
        ->assertExitCode(0);
});

it('varnar inte för de andra skälen', function (string $skal) {
    supportSparrad($skal);

    artisan('support:release-email', ['email' => 'kund@example.com'])
        ->doesntExpectOutput(SUPPORT_SKRAPPOSTVARNING)
        ->expectsConfirmation('Släppa adressen?', 'no')
        ->assertExitCode(0);
})->with([EmailSuppression::REASON_HARD_BOUNCE, EmailSuppression::REASON_UNSUBSCRIBE]);

it('ger texten om Mailgun för en adress utan spärr', function () {
    artisan('support:release-email', ['email' => 'ingen@example.com'])
        ->expectsOutput('Adressen är inte spärrad hos Mimers.')
        ->expectsOutput(SUPPORT_MAILGUNTEXT)
        ->assertExitCode(0);
});

it('avvisar ett argument utan snabel-a', function () {
    artisan('support:release-email', ['email' => 'kund'])
        ->expectsOutput('Ange en e-postadress.')
        ->assertExitCode(1);
});

it('lämnar andra rader, loggar utan adressen och gör inga anrop utåt', function () {
    supportSparrad(EmailSuppression::REASON_UNSUBSCRIBE);
    EmailSuppression::factory()->create(['email' => 'annan@example.com']);

    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    Queue::fake();
    $logg = Log::spy();

    artisan('support:release-email', ['email' => 'kund@example.com', '--force' => true])
        ->assertExitCode(0);

    expect(EmailSuppression::query()->pluck('email')->all())->toBe(['annan@example.com']);

    // Hela kontexten jämförs, så adressen kan inte följa med.
    $logg->shouldHaveReceived('info')->once()->with('support.email_released', ['reason' => 'unsubscribe']);

    Http::assertNothingSent();
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
});
