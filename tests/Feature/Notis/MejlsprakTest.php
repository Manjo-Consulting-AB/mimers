<?php

use App\Actions\Account\RequestEmailChange;
use App\Actions\Contact\SendContactMessage;
use App\Actions\Invitation\CreateInvitation;
use App\Console\DeliversNotifications;
use App\Console\SendsWeeklyDigest;
use App\Mail\ContactMessageMail;
use App\Mail\NotificationMail;
use App\Mail\WeeklyDigestMail;
use App\Models\Account;
use App\Models\Container;
use App\Models\Notification as NotificationModel;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Notifications\EmailChangeConfirmationNotification;
use App\Notifications\InvitationNotification;
use App\Support\Notification\LocaleResolver;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

/*
 * Issue 834 · Mejlen skrivs på mottagarens språk, aldrig på avsändarens, se
 * [[ADR-0133 Svenska som andra språk]] § 5 till § 7.
 *
 * Hjälparna har prefixet mejlsprak* — Pests funktioner är globala.
 */

/**
 * En användare med ett eget konto. `$testare` sätter adressen på
 * `SWEDISH_TESTERS`-listan.
 */
function mejlsprakAnvandare(string $epost, string $locale, bool $testare = false): User
{
    if ($testare) {
        config(['languages.swedish_testers' => [
            ...(array) config('languages.swedish_testers', []),
            mb_strtolower($epost),
        ]]);
    }

    $anvandare = User::factory()->create(['email' => $epost, 'locale' => $locale]);
    Account::factory()->create(['locale' => $locale])->users()->attach($anvandare, ['role' => 'owner']);

    return $anvandare;
}

/** Bjuder in `$epost` till en ny container som ägs av `$avsandare`. */
function mejlsprakBjudIn(User $avsandare, string $epost): void
{
    $container = Container::factory()->create(['account_id' => $avsandare->accounts()->first()->id]);

    app(CreateInvitation::class)->handle($avsandare, $container, $epost, 'read', null);
}

/** Språket inbjudan till `$epost` bär. */
function mejlsprakPaInbjudan(string $epost): ?string
{
    $sprak = null;

    Notification::assertSentOnDemand(
        InvitationNotification::class,
        function (InvitationNotification $notis, array $kanaler, object $mottagare, ?string $locale) use (&$sprak, $epost): bool {
            if (($mottagare->routes['mail'] ?? null) !== $epost) {
                return false;
            }

            $sprak = $locale;

            return true;
        },
    );

    return $sprak;
}

/**
 * En notistyp som bara finns i den engelska `notiser.php`. Den läggs till för
 * provets skull, så att provet står sig när svenskan översätts.
 */
function mejlsprakBaraEngelskTyp(): string
{
    // Filen läses in först: Lang::addLines() på en oläst grupp hade ersatt den.
    Lang::get('notiser.digest.subject', [], 'en');

    Lang::addLines([
        'notiser.only_english.subject' => 'Only in English: :title',
        'notiser.only_english.line' => 'This line is only in English.',
    ], 'en');

    return 'only.english';
}

/** En mogen e-postleverans av typen till mottagaren. */
function mejlsprakLeverans(User $mottagare, string $typ, bool $digest): NotificationDelivery
{
    $notis = NotificationModel::factory()->create([
        'account_id' => $mottagare->accounts()->first()->id,
        'user_id' => $mottagare->id,
        'type' => $typ,
        'payload' => uppgiftsPayload(),
        'available_at' => now()->subDay(),
    ]);

    return NotificationDelivery::factory()->create(['notification_id' => $notis->id, 'digest' => $digest]);
}

it('skriver inbjudan från en svensk testare till en adress utan konto på engelska', function () {
    Notification::fake();
    $avsandare = mejlsprakAnvandare('testare@example.com', 'sv_SE', testare: true);
    App::setLocale('sv');

    mejlsprakBjudIn($avsandare, 'utan-konto@example.com');

    expect(mejlsprakPaInbjudan('utan-konto@example.com'))->toBe('en');
});

it('skriver inbjudan till en svensk mottagare på svenska fast avsändaren har engelska', function () {
    Notification::fake();
    $avsandare = mejlsprakAnvandare('sender@example.com', 'en_GB');
    mejlsprakAnvandare('Testare@Example.com', 'sv_SE', testare: true);
    App::setLocale('en');

    mejlsprakBjudIn($avsandare, 'TESTARE@example.com');

    expect(mejlsprakPaInbjudan('testare@example.com'))->toBe('sv');
});

it('ger språket för den som har adressen, annars engelska', function () {
    mejlsprakAnvandare('Testare@Example.com', 'sv_SE', testare: true);
    // Svensk locale men inte på listan: spärren gäller även adressen.
    mejlsprakAnvandare('utanfor@example.com', 'sv_SE');

    $resolver = app(LocaleResolver::class);

    expect($resolver->forAddress(' TESTARE@EXAMPLE.COM '))->toBe('sv')
        ->and($resolver->forAddress('utanfor@example.com'))->toBe('en')
        ->and($resolver->forAddress('okand@example.com'))->toBe('en');
});

it('svarar Laravel med en språkkatalog och aldrig med locale-strängen eller null', function () {
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE', testare: true);
    $engelsk = mejlsprakAnvandare('english@example.com', 'en_GB');
    $utanKonto = User::factory()->create(['locale' => null]);

    expect($testare->preferredLocale())->toBe('sv')
        ->and($engelsk->preferredLocale())->toBe('en')
        ->and($utanKonto->preferredLocale())->toBe('en');
});

it('skriver bekräftelsen vid adressbyte på den bytandes språk', function () {
    Notification::fake();
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE', testare: true);

    app(RequestEmailChange::class)->handle($testare, 'ny-adress@example.com');

    Notification::assertSentOnDemand(
        EmailChangeConfirmationNotification::class,
        fn (EmailChangeConfirmationNotification $notis, array $kanaler, object $mottagare, ?string $locale): bool => $locale === 'sv',
    );
});

it('sätter språk på varje mejl till en adress under app/', function () {
    $antal = 0;
    $utanSprak = [];

    foreach (File::allFiles(app_path()) as $fil) {
        // Kommentarerna bort: docblocken nämner anropet utan att göra det.
        $kod = '';

        foreach (PhpToken::tokenize($fil->getContents()) as $token) {
            $kod .= $token->is([T_COMMENT, T_DOC_COMMENT]) ? '' : $token->text;
        }

        preg_match_all('/::route\(\s*\'mail\'[^;]*;/', $kod, $traffar);

        foreach ($traffar[0] as $anrop) {
            $antal++;

            if (! str_contains($anrop, '->locale(')) {
                $utanSprak[] = $fil->getRelativePathname();
            }
        }
    }

    expect($antal)->toBeGreaterThanOrEqual(6)
        ->and($utanSprak)->toBe([]);
});

it('skickar en typ som bara finns på engelska till en svensk mottagare som sent', function () {
    Mail::fake();
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE', testare: true);
    $leverans = mejlsprakLeverans($testare, mejlsprakBaraEngelskTyp(), digest: false);

    app(DeliversNotifications::class)->handle();

    expect($leverans->fresh()->status)->toBe(NotificationDelivery::STATUS_SENT);

    $mejl = Mail::sent(NotificationMail::class)->first();
    expect($mejl->locale)->toBe('sv')
        ->and(mejletsÄmne($mejl))->toBe('Only in English: Byt impeller')
        ->and($mejl->render())->toContain('This line is only in English.');
});

it('tar med en typ som bara finns på engelska i en svensk veckosammanfattning', function () {
    Mail::fake();
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE', testare: true);
    $leverans = mejlsprakLeverans($testare, mejlsprakBaraEngelskTyp(), digest: true);

    app(SendsWeeklyDigest::class)->handle();

    expect($leverans->fresh()->status)->toBe(NotificationDelivery::STATUS_SENT);

    $mejl = Mail::sent(WeeklyDigestMail::class)->first();
    expect($mejl->locale)->toBe('sv')
        ->and($mejl->render())->toContain('This line is only in English.');
});

it('skriver kontaktmejlet till supporten på engelska när avsändaren har svenska', function () {
    Mail::fake();
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE', testare: true);
    App::setLocale('sv');

    app(SendContactMessage::class)->handle('other', 'Testare', 'testare@example.com', 'Hej.', $testare);

    // Mejlet är engelska, men bär fortfarande avsändarens språk som uppgift.
    Mail::assertSent(
        ContactMessageMail::class,
        fn (ContactMessageMail $mail): bool => $mail->locale === 'en' && $mail->contentLocale === 'sv',
    );
});

it('skickar ämne och text på svenska till en svensk mottagare', function () {
    Mail::fake();
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE', testare: true);
    mejlsprakLeverans($testare, 'task.due', digest: false);

    app(DeliversNotifications::class)->handle();

    $mejl = Mail::sent(NotificationMail::class)->first();
    expect(mejletsÄmne($mejl))->toBe('Byt impeller förfaller 2026-09-20')
        ->and($mejl->render())
        ->toContain('Uppgiften ”Byt impeller” på ”Drev” i containern ”Vindil” förfaller 2026-09-20.')
        ->toContain('Öppna uppgiften');
});
