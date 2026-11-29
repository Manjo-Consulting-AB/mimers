<?php

use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\OwnersNoticeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\artisan;

/**
 * Issue 546 · `owners:notify` — [[ADR-0104 Säkerhetslöften]] § 6.
 */
uses(RefreshDatabase::class);

function meddelandefil(string $text = "# Notice\n\nWe add **Acme** as a subprocessor.\n"): string
{
    $path = tempnam(sys_get_temp_dir(), 'owners');
    file_put_contents($path, $text);

    return $path;
}

it('aborts subprocessor with an effective date 29 days ahead and sends nothing', function () {
    Notification::fake();
    User::factory()->create();

    artisan('owners:notify', ['kind' => 'subprocessor', 'file' => meddelandefil(), '--effective' => now()->addDays(29)->format('Y-m-d')])
        ->assertExitCode(1);

    Notification::assertNothingSent();
    expect(SecurityLog::query()->count())->toBe(0);
});

it('requires --effective for subprocessor', function () {
    Notification::fake();
    User::factory()->create();

    artisan('owners:notify', ['kind' => 'subprocessor', 'file' => meddelandefil()])->assertExitCode(1);

    Notification::assertNothingSent();
});

it('sends subprocessor mail with 30 days and links to /subprocessors and /dpa', function () {
    Notification::fake();
    $user = User::factory()->create();

    artisan('owners:notify', ['kind' => 'subprocessor', 'file' => meddelandefil(), '--effective' => now()->addDays(30)->format('Y-m-d')])
        ->assertExitCode(0);

    Notification::assertSentTo($user, OwnersNoticeNotification::class, function (OwnersNoticeNotification $n) use ($user) {
        $mail = $n->toMail($user);
        $html = (string) $mail->render();

        return $mail->subject === 'Changes to Mimers subprocessors'
            && str_contains($html, '>Acme</strong>')
            && str_contains($html, '/subprocessors')
            && str_contains($html, '/dpa')
            && ! str_contains(strtolower($html), 'unsubscribe');
    });
});

it('sends incident and service without --effective, with the subject from kind', function (string $kind, string $subject) {
    Notification::fake();
    $user = User::factory()->create();

    artisan('owners:notify', ['kind' => $kind, 'file' => meddelandefil()])->assertExitCode(0);

    Notification::assertSentTo($user, OwnersNoticeNotification::class, fn (OwnersNoticeNotification $n) => $n->toMail($user)->subject === $subject);
})->with([
    ['incident', 'Security notice from Mimers'],
    ['service', 'Important information about Mimers'],
]);

it('skips unverified users and users that no longer exist', function () {
    Notification::fake();
    $verified = User::factory()->create();
    $unverified = User::factory()->create(['email_verified_at' => null]);
    $deleted = User::factory()->create();
    $deleted->delete();

    artisan('owners:notify', ['kind' => 'incident', 'file' => meddelandefil()])->assertExitCode(0);

    Notification::assertSentTo($verified, OwnersNoticeNotification::class);
    Notification::assertNotSentTo($unverified, OwnersNoticeNotification::class);
    Notification::assertCount(1);
});

it('--dry-run prints the count and subject and sends and logs nothing', function () {
    Notification::fake();
    User::factory()->count(2)->create();

    artisan('owners:notify', ['kind' => 'incident', 'file' => meddelandefil(), '--dry-run' => true])
        ->expectsOutputToContain('Recipients: 2')
        ->expectsOutputToContain('Security notice from Mimers')
        ->assertExitCode(0);

    Notification::assertNothingSent();
    expect(SecurityLog::query()->count())->toBe(0);
});

it('logs system.owners_notified with kind, count and hash but no content', function () {
    Notification::fake();
    User::factory()->count(2)->create();
    $text = "Secret body text\n";

    artisan('owners:notify', ['kind' => 'service', 'file' => meddelandefil($text)])->assertExitCode(0);

    $rad = SecurityLog::query()->where('action', 'system.owners_notified')->sole();

    expect($rad->meta)->toBe(['kind' => 'service', 'recipients' => 2, 'sha256' => hash('sha256', $text)])
        ->and(json_encode($rad->meta))->not->toContain('Secret');
});
