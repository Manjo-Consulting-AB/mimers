<?php

use App\Actions\Account\RequestEmailChange;
use App\Actions\Contact\SendContactMessage;
use App\Actions\Invitation\CreateInvitation;
use App\Console\DeliversNotifications;
use App\Console\SendsWeeklyDigest;
use App\Mail\ContactMessageMail;
use App\Mail\NotificationMail;
use App\Mail\PerformanceSummaryMail;
use App\Mail\WeeklyDigestMail;
use App\Models\Account;
use App\Models\Container;
use App\Models\Notification as NotificationModel;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Notifications as N;
use App\Notifications\EmailChangeConfirmationNotification;
use App\Notifications\InvitationNotification;
use App\Support\Notification\LocaleResolver;
use App\Support\Notification\OtherLanguageLink;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

use function Pest\Laravel\get;

/*
 * Issue 834 · Mejlen skrivs på mottagarens språk, aldrig på avsändarens, se
 * [[ADR-0133 Svenska som andra språk]] § 7.
 *
 * Hjälparna har prefixet mejlsprak* — Pests funktioner är globala.
 */

/**
 * En användare med ett eget konto.
 */
function mejlsprakAnvandare(string $epost, string $locale): User
{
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

it('skriver inbjudan från en svensk avsändare till en adress utan konto på engelska', function () {
    Notification::fake();
    $avsandare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    App::setLocale('sv');

    mejlsprakBjudIn($avsandare, 'utan-konto@example.com');

    expect(mejlsprakPaInbjudan('utan-konto@example.com'))->toBe('en');
});

it('skriver inbjudan till en svensk mottagare på svenska fast avsändaren har engelska', function () {
    Notification::fake();
    $avsandare = mejlsprakAnvandare('sender@example.com', 'en_GB');
    mejlsprakAnvandare('Testare@Example.com', 'sv_SE');
    App::setLocale('en');

    mejlsprakBjudIn($avsandare, 'TESTARE@example.com');

    expect(mejlsprakPaInbjudan('testare@example.com'))->toBe('sv');
});

it('ger språket för den som har adressen, annars engelska', function () {
    mejlsprakAnvandare('Testare@Example.com', 'sv_SE');
    mejlsprakAnvandare('english@example.com', 'en_GB');

    $resolver = app(LocaleResolver::class);

    expect($resolver->forAddress(' TESTARE@EXAMPLE.COM '))->toBe('sv')
        ->and($resolver->forAddress('english@example.com'))->toBe('en')
        ->and($resolver->forAddress('okand@example.com'))->toBe('en');
});

it('svarar Laravel med en språkkatalog och aldrig med locale-strängen eller null', function () {
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    $engelsk = mejlsprakAnvandare('english@example.com', 'en_GB');
    $utanKonto = User::factory()->create(['locale' => null]);

    expect($testare->preferredLocale())->toBe('sv')
        ->and($engelsk->preferredLocale())->toBe('en')
        ->and($utanKonto->preferredLocale())->toBe('en');
});

it('skriver bekräftelsen vid adressbyte på den bytandes språk', function () {
    Notification::fake();
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');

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
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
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
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    $leverans = mejlsprakLeverans($testare, mejlsprakBaraEngelskTyp(), digest: true);

    app(SendsWeeklyDigest::class)->handle();

    expect($leverans->fresh()->status)->toBe(NotificationDelivery::STATUS_SENT);

    $mejl = Mail::sent(WeeklyDigestMail::class)->first();
    expect($mejl->locale)->toBe('sv')
        ->and($mejl->render())->toContain('This line is only in English.');
});

it('skriver kontaktmejlet till supporten på engelska när avsändaren har svenska', function () {
    Mail::fake();
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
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
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    mejlsprakLeverans($testare, 'task.due', digest: false);

    app(DeliversNotifications::class)->handle();

    $mejl = Mail::sent(NotificationMail::class)->first();
    expect(mejletsÄmne($mejl))->toBe('Byt impeller förfaller 2026-09-20')
        ->and($mejl->render())
        ->toContain('Uppgiften ”Byt impeller” på ”Drev” i containern ”Vindil” förfaller 2026-09-20.')
        ->toContain('Öppna uppgiften');
});

/*
 * Issue 845 · Mejlet på det andra språket, se [[ADR-0133 Svenska som andra
 * språk]] § 7.
 */

/** Textversionen av ett markdownmejl. */
function mejlsprakText(string $vy, array $data): string
{
    return app(Markdown::class)->renderText($vy, $data)->toHtml();
}

/** Språklänken i ett renderat mejl, eller null. */
function mejlsprakLank(string $html): ?string
{
    preg_match('~href="([^"]*/emails/[^"]*)"~', $html, $traff);

    return isset($traff[1]) ? html_entity_decode($traff[1]) : null;
}

/** Levererar en mogen notis och ger mejlet som gick ut. */
function mejlsprakSkickadNotis(User $mottagare, string $typ = 'task.due'): array
{
    Mail::fake();
    $leverans = mejlsprakLeverans($mottagare, $typ, digest: false);

    app(DeliversNotifications::class)->handle();

    return [Mail::sent(NotificationMail::class)->first(), $leverans->notification];
}

/** Skickar en sammanfattning med två påminnelser och ger mejlet och raderna. */
function mejlsprakSkickadSammanfattning(User $mottagare): array
{
    Mail::fake();
    $leveranser = [
        mejlsprakLeverans($mottagare, 'task.due', digest: true),
        mejlsprakLeverans($mottagare, 'task.overdue', digest: true),
    ];

    app(SendsWeeklyDigest::class)->handle();

    return [Mail::sent(WeeklyDigestMail::class)->first(), $leveranser];
}

/** Alla adresser bakom knapparna och länkarna i ett mejls HTML. */
function mejlsprakHrefs(string $html): array
{
    preg_match_all('~href="([^"]*)"~', $html, $traffar);

    return array_map(fn (string $href): string => html_entity_decode($href), $traffar[1]);
}

/**
 * Varje klass under app/Notifications/ och app/Mail/, sorterad. `link` får en
 * sida på det andra språket, `both` har båda språken i mejlet och `outside`
 * står medvetet utanför, med skälet. VerifyEmail är ramverkets och prövas för
 * sig.
 */
function mejlsprakSortering(): array
{
    $url = 'https://example.com/engang/abc123';
    $container = new Container(['name' => 'Vindil']);

    return [
        'link' => [
            NotificationMail::class => 'notis ur notisraden',
            WeeklyDigestMail::class => 'sammanfattning ur notisraderna',
        ],
        'both' => [
            N\ConfirmRegistrationNotification::class => fn () => new N\ConfirmRegistrationNotification($url, '123456'),
            N\DeceasedConfirmedNotification::class => fn () => new N\DeceasedConfirmedNotification($url),
            N\DeceasedReportedNotification::class => fn () => new N\DeceasedReportedNotification($url),
            EmailChangeConfirmationNotification::class => fn (?User $s = null) => new EmailChangeConfirmationNotification($url, $s),
            N\EstateExportReadyNotification::class => fn () => new N\EstateExportReadyNotification($url),
            N\FamilyInvitationNotification::class => fn (?User $s = null) => new N\FamilyInvitationNotification($url, 'Kim', 'Vindil', $s),
            InvitationNotification::class => fn (?User $s = null) => new InvitationNotification($url, $container, $s),
            N\MagicLinkNotification::class => fn () => new N\MagicLinkNotification($url),
            N\OwnershipTransferNotification::class => fn (?User $s = null) => new N\OwnershipTransferNotification($url, $container, $s),
            N\PasswordChangeConfirmationNotification::class => fn () => new N\PasswordChangeConfirmationNotification($url),
            N\TrustedContactInvitationNotification::class => fn (?User $s = null) => new N\TrustedContactInvitationNotification($url, 'Kim', 'Vindil', $s),
            N\UserDeletionConfirmationNotification::class => fn () => new N\UserDeletionConfirmationNotification($url),
        ],
        'outside' => [
            N\EmailChangeRequestedNotification::class => 'säkerhetsbesked utan länk, ingen sparad notis',
            N\NewSignInNotification::class => 'säkerhetsbesked med länk till inställningarna, ingen sparad notis',
            N\OwnersNoticeNotification::class => 'rättsligt meddelande ur en fil på ett språk',
            N\PasskeyAddedNotification::class => 'säkerhetsbesked utan länk, ingen sparad notis',
            N\PasswordChangedNotification::class => 'säkerhetsbesked utan länk, ingen sparad notis',
            N\RecoveryCodesRegeneratedNotification::class => 'säkerhetsbesked utan länk, ingen sparad notis',
            N\RegistrationAttemptNotification::class => 'säkerhetsbesked utan länk, ingen sparad notis',
            N\TrustedContactChangedNotification::class => 'säkerhetsbesked utan länk, ingen sparad notis',
            N\TrustedContactRequestDecidedNotification::class => 'besked utan länk, ingen sparad notis',
            N\TwoFactorResetNotification::class => 'säkerhetsbesked utan länk, ingen sparad notis',
            ContactMessageMail::class => 'går till supporten, alltid engelska',
            PerformanceSummaryMail::class => 'går till driften, alltid engelska',
        ],
    ];
}

it('länkar en svensk användares notis till samma notis på engelska', function () {
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    [$mejl, $notis] = mejlsprakSkickadNotis($testare);
    $html = $mejl->render();

    expect($html)->toContain('Read this email in English')->toContain('förfaller 2026-09-20');

    $lank = mejlsprakLank($html);
    expect($lank)->toContain('/emails/'.$notis->ulid)->toContain('lang=en');

    $skrivningar = [];
    DB::listen(function ($fraga) use (&$skrivningar): void {
        if (preg_match('/^\s*(insert|update|delete|replace)/i', $fraga->sql)) {
            $skrivningar[] = $fraga->sql;
        }
    });

    $svar = get($lank)->assertOk();

    expect($skrivningar)->toBe([])
        ->and($svar->getContent())
        ->toContain('The task "Byt impeller" on "Drev" in the container "Vindil" is due on 2026-09-20.')
        ->toContain('<meta name="robots" content="noindex, nofollow">')
        ->not->toContain('/emails/')
        ->not->toContain('unsubscribe')
        ->and($svar->headers->get('Cache-Control'))->toContain('no-store')
        ->and($svar->headers->get('X-Robots-Tag'))->toContain('noindex')
        ->and($svar->headers->getCookies())->toBe([])
        ->and($notis->deliveries()->whereNotNull('read_at')->count())->toBe(0)
        ->and($testare->fresh()->notifications_read_at)->toBeNull();
});

it('skriver länken på svenska i ett engelskt mejl', function () {
    $testare = mejlsprakAnvandare('testare@example.com', 'en_GB');
    [$mejl] = mejlsprakSkickadNotis($testare);
    $html = $mejl->render();

    expect($html)->toContain('Läs mejlet på svenska')->toContain('/unsubscribe/');

    get(mejlsprakLank($html))->assertOk()->assertSee('förfaller 2026-09-20');
});

it('nekar en ändrad eller utgången signatur', function () {
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    [$mejl] = mejlsprakSkickadNotis($testare);
    $lank = mejlsprakLank($mejl->render());

    get($lank.'0')->assertForbidden();
    get(str_replace('lang=en', 'lang=sv', $lank))->assertForbidden();

    Carbon::setTestNow(now()->addDays(31));
    get($lank)->assertForbidden();
    Carbon::setTestNow();
});

it('svarar likadant för ett okänt id, ett borttaget och ett ändrat underlag', function () {
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    [$mejl, $notis] = mejlsprakSkickadNotis($testare);
    $lank = mejlsprakLank($mejl->render());

    $okand = get(app(OtherLanguageLink::class)->for((string) Str::ulid(), 'en', []))->assertNotFound();

    $notis->payload = [...$notis->payload, 'title' => 'Ny hemlig titel'];
    $notis->save();
    $andrad = get($lank)->assertNotFound();

    $notis->deliveries()->delete();
    $notis->delete();
    $borta = get($lank)->assertNotFound();

    expect($andrad->getContent())->toBe($okand->getContent())
        ->not->toContain('Ny hemlig titel')
        ->and($borta->getContent())->toBe($okand->getContent())
        ->toContain('This email can no longer be shown.')
        ->toContain('Det här mejlet går inte längre att visa.')
        ->and($borta->headers->get('Cache-Control'))->toContain('no-store');
});

it('visar i en sammanfattning bara det som gick ut', function () {
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    [$mejl, $leveranser] = mejlsprakSkickadSammanfattning($testare);
    $lank = mejlsprakLank($mejl->render());

    expect($lank)->toContain('lang=en');

    // En notis som kom efter utskicket hör inte dit.
    mejlsprakLeverans($testare, 'task.assigned', digest: true);

    $sida = get($lank)->assertOk()->assertSee('Here is what is coming up.')->getContent();
    expect(substr_count($sida, 'Byt impeller'))->toBe(2);

    // En rad borta: hellre ingenting än något annat än det som gick ut.
    $leveranser[1]->delete();
    get($lank)->assertNotFound();
});

it('lägger varken adress, namn eller kod i länken', function () {
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    [$mejl, $notis] = mejlsprakSkickadNotis($testare);
    $lank = mejlsprakLank($mejl->render());
    parse_str((string) parse_url($lank, PHP_URL_QUERY), $fraga);
    ksort($fraga);

    expect(parse_url($lank, PHP_URL_PATH))->toBe('/emails/'.$notis->ulid)
        ->and(array_keys($fraga))->toBe(['expires', 'lang', 'signature', 'v'])
        ->and($fraga['v'])->toMatch('/^[0-9a-f]{32}$/')
        ->and((int) $fraga['expires'])->toBeLessThanOrEqual(now()->addDays(30)->getTimestamp())
        ->and($lank)->not->toContain('testare')
        ->not->toContain(rawurlencode($testare->name))
        ->not->toContain('impeller');
});

it('har sorterat varje klass som skickar mejl', function () {
    $sortering = mejlsprakSortering();
    $sorterade = [...array_keys($sortering['link']), ...array_keys($sortering['both']), ...array_keys($sortering['outside'])];
    $finns = [];

    foreach (['Notifications', 'Mail'] as $mapp) {
        foreach (File::allFiles(app_path($mapp)) as $fil) {
            $finns[] = 'App\\'.$mapp.'\\'.str_replace(['/', '.php'], ['\\', ''], $fil->getRelativePathname());
        }
    }

    sort($finns);
    sort($sorterade);

    expect($sorterade)->toBe($finns);
});

it('ger varje mejl med engångslänk båda språken med samma adress och ingen webbsida', function () {
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');

    foreach (mejlsprakSortering()['both'] as $klass => $bygg) {
        App::setLocale('sv');
        $mejl = $bygg($testare)->toMail($testare);
        $html = (string) $mejl->render();
        $hrefs = array_values(array_filter(mejlsprakHrefs($html), fn (string $href): bool => str_contains($href, '/engang/')));

        expect($mejl->markdown)->toBe('mail.bilingual', $klass)
            ->and($html)->toContain('Hej!', 'Hello!', 'Hälsningar', 'Regards')
            ->not->toContain('/emails/')
            ->and(strpos($html, 'Hej!'))->toBeLessThan(strpos($html, 'Hello!'))
            // Två knappar och två reservadresser, alla samma länk.
            ->and($hrefs)->toHaveCount(4, $klass)
            ->and(array_unique($hrefs))->toBe(['https://example.com/engang/abc123']);

        $text = mejlsprakText($mejl->markdown, $mejl->data());
        expect(substr_count($text, ': https://example.com/engang/abc123'))->toBe(2, $klass)
            ->and($text)->toContain('Hej!', 'Hello!');
    }
});

it('skriver båda språken med engelskan först till en adress utan konto, oavsett avsändare', function () {
    $svensk = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    $engelsk = mejlsprakAnvandare('sender@example.com', 'en_GB');
    $adress = (new AnonymousNotifiable)->route('mail', 'utan-konto@example.com');

    foreach (mejlsprakSortering()['both'] as $klass => $bygg) {
        foreach ([$svensk, $engelsk, null] as $avsandare) {
            App::setLocale('en');
            $html = (string) $bygg($avsandare)->toMail($adress)->render();

            expect($html)->toContain('Hello!', 'Hej!')
                ->and(strpos($html, 'Hello!'))->toBeLessThan(strpos($html, 'Hej!'));
        }
    }
});

it('har båda språken i verifieringsmejlet', function () {
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    App::setLocale('sv');

    $mejl = (new VerifyEmail)->toMail($testare);
    $html = (string) $mejl->render();
    $lankar = array_filter(mejlsprakHrefs($html), fn (string $href): bool => str_contains($href, 'signature='));

    expect($html)->toContain('Verifiera e-postadressen', 'Verify Email Address')
        ->not->toContain('/emails/')
        ->and($lankar)->toHaveCount(4)
        ->and(array_unique($lankar))->toHaveCount(1);
});

it('ger en notis med en länk som handlar utan inloggning båda språken och ingen sida', function (string $typ, array $payload, string $monster) {
    $testare = mejlsprakAnvandare('testare@example.com', 'sv_SE');
    $mejl = (new NotificationMail($testare, $typ, $payload, (string) Str::ulid()))->locale('sv');

    $html = $mejl->render();
    $lankar = array_filter(mejlsprakHrefs($html), fn (string $href): bool => str_contains($href, $monster));
    // Textversionen ritas utanför mailablen och behöver språket satt.
    App::setLocale('sv');

    expect($html)->toContain('Hej!', 'Hello!')
        ->not->toContain('/emails/')
        ->and($lankar)->toHaveCount(2)
        ->and(array_unique($lankar))->toHaveCount(1)
        // Textversionen har också båda språken.
        ->and(mejlsprakText('mail.notification', $mejl->buildViewData()))->toContain('# Hej!', '# Hello!');
})->with([
    'agentanslutningen' => ['agent.connected', ['client' => 'Claude', 'connected_at' => '2026-12-22', 'agent_ulid' => '01HZZZZZZZZZZZZZZZZZZZZZZ2'], '/agents/disconnect/'],
    'begäran från en betrodd kontakt' => ['trusted_contact.requested', ['account' => 'Vindil', 'contact' => 'Kim', 'request' => '01HZZZZZZZZZZZZZZZZZZZZZZ3'], '/decide'],
]);

it('ger en engelsk användare båda språken i ett mejl med engångslänk och länken i en notis', function () {
    $engelsk = mejlsprakAnvandare('english@example.com', 'en_GB');
    App::setLocale('en');

    $lank = (new N\MagicLinkNotification('https://example.com/engang/abc'))->toMail($engelsk);

    expect($lank->markdown)->toBe('mail.bilingual')
        ->and((string) $lank->render())->toContain('Hello!', 'Hej!');

    [$notis] = mejlsprakSkickadNotis($engelsk);
    expect($notis->render())->toContain('Läs mejlet på svenska');

    [$samman] = mejlsprakSkickadSammanfattning($engelsk);
    expect($samman->render())->toContain('/emails/');
});

it('hastighetsbegränsar sidan', function () {
    $lank = app(OtherLanguageLink::class)->for((string) Str::ulid(), 'en', []);

    get($lank)->assertNotFound()->assertHeader('X-RateLimit-Limit', '60');
});
