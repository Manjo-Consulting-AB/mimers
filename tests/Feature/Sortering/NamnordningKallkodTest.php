<?php

use Symfony\Component\Finder\Finder;

/*
 * M185 · issue 852 · ADR-0134 § 2: "Ett prov stoppar en ny lista som
 * sorterar ett namn utan NameOrder."
 *
 * Provet läser varje fil under app/ och fäller en `orderBy` eller `sortBy`
 * på ett namn (`name`, `title`, `filename`, `label`, `counterparty`, ett
 * textvärde eller en e-postadress, med eller utan tabellprefix) som inte går
 * genom App\Support\Sort\NameOrder. Kommentarer och strängar utanför
 * anropet räknas inte.
 *
 * Undantagen är listor ingen användare ser — var och en med skäl. En ny
 * lista som sorterar på namn läggs INTE till här: den går genom NameOrder.
 */

const NAMNORDNING_KOLUMNER = 'name|title|filename|label|counterparty|value_text|email';

/**
 * Undantag: fil => skäl.
 *
 * @var array<string, string>
 */
const NAMNORDNING_UNDANTAG = [
    'app/Http/Controllers/HeartbeatController.php' => 'Kontrollen läses av ett övervakningsskript; ingen användare ser listan.',
    'app/Actions/User/DeleteUser.php' => 'Raderingen går igenom kontots användare i en fast ordning; ingen användare ser listan.',
    'app/Models/TrustedContact.php' => 'Containrarna prövas av en betrodd kontakts begäran (åtkomst och tvåfaktor); ingen ritar listan.',
];

/**
 * Raderna i `$kod` som sorterar på ett namn utan NameOrder.
 *
 * @return list<string>
 */
function namnordningOtillatnaSorteringar(string $kod): array
{
    $utanKommentarer = '';

    foreach (token_get_all($kod) as $token) {
        if (is_array($token)) {
            if (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $utanKommentarer .= str_repeat("\n", substr_count($token[1], "\n"));

                continue;
            }

            $utanKommentarer .= $token[1];

            continue;
        }

        $utanKommentarer .= $token;
    }

    $traffar = [];

    foreach (explode("\n", $utanKommentarer) as $rad) {
        if (preg_match('/->(?:orderBy|orderByDesc|sortBy|sortByDesc)\(\s*[\'"](?:[a-z_]+\.)?(?:'.NAMNORDNING_KOLUMNER.')[\'"]/', $rad) === 1) {
            $traffar[] = trim($rad);
        }
    }

    return $traffar;
}

it('hittar en sortering på ett namn som inte går genom NameOrder', function () {
    expect(namnordningOtillatnaSorteringar("<?php\n\$q->orderBy('name')->get();"))->toBe(["\$q->orderBy('name')->get();"]);
    expect(namnordningOtillatnaSorteringar("<?php\n\$q->orderBy('item.name', 'desc');"))->toHaveCount(1);
    expect(namnordningOtillatnaSorteringar("<?php\n\$c->sortBy('title')->values();"))->toHaveCount(1);
    expect(namnordningOtillatnaSorteringar("<?php\n\$c->sortByDesc('filename');"))->toHaveCount(1);
});

it('godtar en sortering genom NameOrder, andra kolumner och kommentarer', function () {
    expect(namnordningOtillatnaSorteringar("<?php\nNameOrder::orderBy(\$q, \$user, 'name')->get();"))->toBe([]);
    expect(namnordningOtillatnaSorteringar("<?php\nNameOrder::sortBy(\$c, \$user, 'title');"))->toBe([]);
    expect(namnordningOtillatnaSorteringar("<?php\n\$q->orderBy('id')->orderByDesc('created_at');"))->toBe([]);
    expect(namnordningOtillatnaSorteringar("<?php\n// \$q->orderBy('name')\n/* \$c->sortBy('name') */"))->toBe([]);
});

it('sorterar ingen lista under app/ på ett namn utan NameOrder', function () {
    $roten = dirname(__DIR__, 3);
    $overtradelser = [];

    foreach ((new Finder)->files()->in($roten.'/app')->name('*.php') as $fil) {
        $sokvag = 'app/'.str_replace('\\', '/', $fil->getRelativePathname());

        if (isset(NAMNORDNING_UNDANTAG[$sokvag])) {
            continue;
        }

        foreach (namnordningOtillatnaSorteringar((string) file_get_contents($fil->getRealPath())) as $rad) {
            $overtradelser[] = "{$sokvag}: {$rad}";
        }
    }

    expect($overtradelser)->toBe([]);
});

it('har ett skäl för varje undantag och ingen död sökväg', function () {
    foreach (NAMNORDNING_UNDANTAG as $sokvag => $skal) {
        expect($skal)->not->toBe('');
        expect(file_exists(dirname(__DIR__, 3).'/'.$sokvag))->toBeTrue("{$sokvag} finns inte");
        expect(namnordningOtillatnaSorteringar((string) file_get_contents(dirname(__DIR__, 3).'/'.$sokvag)))
            ->not->toBe([], "{$sokvag} sorterar inte på ett namn och behöver inget undantag");
    }
});
