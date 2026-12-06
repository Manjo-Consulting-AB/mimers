<?php

use App\Mail\NotificationMail;
use App\Models\Notification;
use App\Models\User;
use App\Notifications\MagicLinkNotification;
use Illuminate\Mail\Markdown;

/*
 * Issue 2107 · mejlens huvud bär Mimers logotyp i stället för ordet
 * *Mimers* som länktext. Huvudet är den enda publicerade ramverkskomponenten
 * (`resources/views/vendor/mail/html/header.blade.php`); layout, sidfot och
 * knapp faller fortfarande tillbaka på Laravel, och textversionen ritas av
 * `text/`-mallarna som inte publicerats.
 *
 * Bilden är en PNG i dubbel upplösning: 80 px hög, visad i 40 px. SVG
 * fungerar inte i Gmail och Outlook (issuens beslut 2).
 */

/**
 * Huvudet ur ett renderat mejl, så att provet kan skilja logotypen i
 * `<td class="header">` från ordet *Mimers* i sidfoten.
 */
function mejletsHuvud(string $html): string
{
    preg_match('#<td class="header".*?</td>#s', $html, $träff);

    return $träff[0] ?? '';
}

/**
 * Textversionen av en markdown-vy. HTML-versionen går genom `render()`;
 * Laravel har ingen publik motsvarighet för text, men `Markdown::renderText()`
 * är den metod `Mailable::buildMarkdownText()` själv anropar.
 *
 * @param  array<string, mixed>  $data
 */
function mejletsText(string $vy, array $data): string
{
    return app(Markdown::class)->renderText($vy, $data)->toHtml();
}

it('mejllogotypen är en genomskinlig PNG i dubbel upplösning', function () {
    $sökväg = public_path('images/brand/mimers-logo-mail.png');

    expect(file_exists($sökväg))->toBeTrue('Bilden saknas: '.$sökväg);

    $info = getimagesize($sökväg);

    expect($info)->not->toBeFalse();

    // Första förväntan kastar om filen inte går att läsa; kontrollen här
    // finns för att PHPStan ska se att $info är en array nedan.
    if (! is_array($info)) {
        return;
    }

    // 80 px hög för att visas i 40 px; bredden följer SVG:ns proportioner
    // (546 × 166) med samma höjd, med en pixels avrundning tillgodo.
    $väntadBredd = 546 / 166 * 80;

    expect($info[2])->toBe(IMAGETYPE_PNG)
        ->and($info[1])->toBe(80)
        ->and(abs($info[0] - $väntadBredd))->toBeLessThanOrEqual(2)
        ->and(filesize($sökväg))->toBeLessThan(20 * 1024);

    // Övre högra hörnet är tomt i SVG:n. GD:s alfa går från 0 (täckt) till
    // 127 (genomskinlig), så 127 bevisar att bakgrunden är transparent och
    // inte vit — annars hade mejlets ljusa huvud fått en vit ruta.
    $bild = imagecreatefrompng($sökväg);

    expect($bild)->not->toBeFalse();

    if ($bild === false) {
        return;
    }

    $hörn = imagecolorsforindex($bild, imagecolorat($bild, $info[0] - 1, 0));

    expect($hörn['alpha'])->toBe(127);
});

it('ett MailMessage-mejl bär logotypen i huvudet', function () {
    $användare = User::factory()->create();

    $html = (new MagicLinkNotification('https://example.test/magic'))
        ->toMail($användare)
        ->render()
        ->toHtml();

    $huvud = mejletsHuvud($html);

    expect($huvud)->toContain(
        'src="'.config('app.url').'/images/brand/mimers-logo-mail.png"',
        'alt="Mimers"',
    );

    // Ordet ska inte längre stå som länktext i huvudet; bara bilden.
    expect(trim(strip_tags((string) preg_replace('#<img[^>]*>#', '', $huvud))))->toBe('');
});

it('ett NotificationMail-mejl bär logotypen i huvudet', function () {
    $användare = User::factory()->create();

    $mail = new NotificationMail($användare, Notification::TYPE_TASK_DUE, [
        'title' => 'Byt impeller',
        'item' => 'Drev',
        'container' => 'Vindil',
        'date' => '2026-09-20',
    ]);

    $huvud = mejletsHuvud($mail->render());

    expect($huvud)->toContain(
        'src="'.config('app.url').'/images/brand/mimers-logo-mail.png"',
        'alt="Mimers"',
    );

    expect(trim(strip_tags((string) preg_replace('#<img[^>]*>#', '', $huvud))))->toBe('');
});

it('textversionen av mejlen är oförändrad', function () {
    $användare = User::factory()->create();

    $meddelande = (new MagicLinkNotification('https://example.test/magic'))->toMail($användare);
    $text = mejletsText('notifications::email', $meddelande->data());

    $notismail = new NotificationMail($användare, Notification::TYPE_TASK_DUE, [
        'title' => 'Byt impeller',
        'item' => 'Drev',
        'container' => 'Vindil',
        'date' => '2026-09-20',
    ]);
    $notismail->render();
    $notistext = mejletsText('mail.notification', $notismail->buildViewData());

    foreach ([$text, $notistext] as $version) {
        expect($version)->not->toContain('<img')
            ->and($version)->toContain(config('app.name').': '.config('app.url'));
    }
});
