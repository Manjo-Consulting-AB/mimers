<?php

namespace App\Actions\Item;

use App\Actions\Access\ResolveItemScope;
use App\Models\Item;
use App\Models\User;

/**
 * Vilka itemlänkar en läsare får öppna — [[ADR-0120 Länkar mellan items i
 * fler fält]] § 4 och [[ADR-0117 Länkar mellan items i anteckningen]] § 2–3.
 *
 * Klassen bröts ut ur `ItemLinkProcessor` när länkarna skulle ut i fler fält:
 * anteckningen ritar dem på servern, men fälten är vanlig text som klienten
 * delar i segment, så klienten behöver kartan i stället för HTML. Uppslaget
 * är detsamma och formuleras bara här.
 *
 * **Kartan innehåller bara det läsaren får se.** En ULID hon saknar `view`
 * på, ett mjukraderat item, ett item i en container i papperskorgen, ett item
 * i en överlämnad container och en ULID som inte finns ger alla samma sak:
 * ingen post i kartan. Prövningen är `ItemPolicy::view()`, samma grind som
 * anteckningens ritning använder (ADR-0117 § 3).
 *
 * **Ett fast antal frågor per sida.** Klassen är registrerad som `scoped` och
 * minns svaren under begäran, per läsare. `preload()` slår upp alla texter på
 * en sida i EN fråga, och `resolve()` efteråt kostar noll frågor för de
 * ULID:er som redan prövats — antalet frågor växer alltså inte med antalet
 * rader (ADR-0120 § 4). Memon nycklas på läsarens id, aldrig på ett
 * objekt-id som kan återanvändas, så en annan läsare kan aldrig få en
 * tidigare läsares karta.
 *
 * **Länkformen.** `item:<ULID>` och `/containers/{container}/items/{item}`,
 * relativ eller på appens egen värd, pekar på itemet med den ULID:en.
 * Containern i adressen ignoreras, eftersom itemet kan ha flyttats
 * (ADR-0117 § 1).
 */
class ResolveItemLinks
{
    /** ULID:ns tecken, 26 stycken; versaler är den form som sparas. */
    private const ULID = '[0-9A-Za-z]{26}';

    /**
     * Blanktecknen som avgränsar ord: exakt det JavaScripts `\s` matchar, så
     * att servern delar texten där `itemLinks.js` delar den. Används inuti en
     * teckenklass tillsammans med `u`-flaggan.
     */
    private const WHITESPACE = '\t\n\x0B\f\r \x{00A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}';

    /** @var array<string, array<string, string>> läsarnyckel → (ULID → adress) */
    private array $resolved = [];

    /** @var array<string, array<string, true>> läsarnyckel → prövade ULID:er */
    private array $checked = [];

    /**
     * Itemets relativa sida för varje ULID läsaren får öppna, och ingenting
     * för de övriga. Ett anrop utan läsare ger en tom karta.
     *
     * @return array<string, string> ULID → relativ adress
     */
    public function resolve(?User $reader, string ...$texts): array
    {
        return $this->resolveTexts($reader, $texts);
    }

    /**
     * Alla ULID:er i texterna prövas i en fråga, innan raderna ritas. En sida
     * med många rader anropar den en gång och `resolve()` per rad efteråt.
     *
     * @param  list<string>  $texts
     */
    public function preload(?User $reader, array $texts): void
    {
        $this->resolveTexts($reader, $texts);
    }

    /**
     * Kartan för ULID:er som anroparen redan har tolkat ur sina texter.
     *
     * @param  list<string>  $ulids
     * @return array<string, string> ULID → relativ adress
     */
    public function resolveUlids(?User $reader, array $ulids): array
    {
        if ($reader === null || $ulids === []) {
            return [];
        }

        $wanted = [];

        foreach ($ulids as $ulid) {
            $wanted[strtoupper($ulid)] = true;
        }

        return $this->lookup($reader, $wanted);
    }

    /**
     * Itemets ULID om adressen pekar på ett item, annars `null`.
     *
     * `item:<ULID>` är kortformen. `/containers/{container}/items/{item}` är
     * samma länk; containern ignoreras och bara `{item}` avgör, så att en
     * länk skriven före en flytt fortfarande pekar rätt (ADR-0117 § 1).
     */
    public static function itemUlid(string $url): ?string
    {
        if (preg_match('/^item:('.self::ULID.')$/', $url, $match) === 1) {
            return strtoupper($match[1]);
        }

        $path = self::ownPath($url);

        if ($path === null || preg_match('#^/containers/'.self::ULID.'/items/('.self::ULID.')$#', $path, $match) !== 1) {
            return null;
        }

        return strtoupper($match[1]);
    }

    /**
     * @param  list<string>  $texts
     * @return array<string, string>
     */
    private function resolveTexts(?User $reader, array $texts): array
    {
        if ($reader === null) {
            return [];
        }

        $wanted = [];

        foreach ($texts as $text) {
            foreach (self::ulids($text) as $ulid) {
                $wanted[$ulid] = true;
            }
        }

        return $this->lookup($reader, $wanted);
    }

    /**
     * Prövar de ULID:er som inte redan prövats under begäran. De nya slås upp
     * i EN fråga; de gamla kostar ingenting.
     *
     * @param  array<string, true>  $wanted  ULID → true
     * @return array<string, string>
     */
    private function lookup(User $reader, array $wanted): array
    {
        if ($wanted === []) {
            return [];
        }

        // En osparad användare har inget id att nyckla memon på. Att nyckla
        // på ett objekt-id vore fel — det kan återanvändas av ett annat
        // objekt — så en sådan läsare får ingen karta alls.
        $id = $reader->getKey();

        if ($id === null) {
            return [];
        }

        $key = 'user:'.$id;

        $this->resolved[$key] = $this->resolved[$key] ?? [];
        $this->checked[$key] = $this->checked[$key] ?? [];

        $fresh = array_values(array_diff(array_keys($wanted), array_keys($this->checked[$key])));

        if ($fresh !== []) {
            foreach ($this->available($reader, $fresh) as $ulid => $address) {
                $this->resolved[$key][$ulid] = $address;
            }

            foreach ($fresh as $ulid) {
                $this->checked[$key][$ulid] = true;
            }
        }

        return array_intersect_key($this->resolved[$key], $wanted);
    }

    /**
     * Itemets relativa sida för varje ULID läsaren får öppna, och ingenting
     * för de övriga — ett item som är raderat, ligger i en container i
     * papperskorgen eller som läsaren saknar `view` på (ADR-0117 § 3).
     *
     * Alla items hämtas i EN fråga, och containern med sitt ägarkonto i EN
     * fråga var (eager load), så att antalet länkar aldrig ändrar
     * frågeantalet — `ItemPolicy::view()` läser `$item->container->account`
     * (se dess docblock).
     *
     * Omfånget förvärmas för alla containrar på en gång: `ItemPolicy::view()`
     * frågar `ResolveItemScope` per item, men den memoiserar per
     * `{användare, container}`. Ett `forContainers()` för hela mängden innan
     * prövningen gör därför att varje container kostar noll frågor i
     * policyn, också när länkarna pekar ut många olika containrar.
     *
     * @param  list<string>  $ulids
     * @return array<string, string> ULID → relativ adress
     */
    private function available(User $reader, array $ulids): array
    {
        $items = Item::query()
            ->with('container.account')
            ->whereIn('ulid', $ulids)
            ->get();

        app(ResolveItemScope::class)->forContainers(
            $reader,
            $items->pluck('container_id')->unique()->values()->all(),
        );

        $available = [];

        foreach ($items as $item) {
            $container = $item->container;

            // Containern är mjukraderad (eller borta) när relationen är tom;
            // då räknas itemet som otillgängligt, punkt 3 i ADR-0117 § 3.
            if ($container === null || ! $reader->can('view', $item)) {
                continue;
            }

            $available[$item->ulid] = "/containers/{$container->ulid}/items/{$item->ulid}";
        }

        return $available;
    }

    /**
     * ULID:erna som texterna pekar på, i den form kartan använder.
     *
     * Texten delas i ord, och varje ord prövas mot `itemUlid()`. Ordet kan
     * vara `item:<ULID>` eller en adress, relativ eller på appens egen värd;
     * skiljetecken i slutet av ett ord hör inte till adressen.
     *
     * En absolut adress hittas också när den sitter fast i ett ord —
     * `url:https://…` eller `*https://…` — med samma regel som klienten i
     * `itemLinks.js`: `(?<!\w)https?://`, där `\w` är ASCII. Annars fick klienten ett
     * itemsegment som servern inte hade i kartan, och ett item läsaren får
     * öppna ritades struket.
     *
     * @return list<string>
     */
    private static function ulids(?string $text): array
    {
        // `u`-flaggan nedan ger upp på ogiltig UTF-8, och då försvann varje
        // länk i texten. De trasiga byten byts ut före delningen.
        $value = mb_scrub((string) $text, 'UTF-8');

        if ($value === '') {
            return [];
        }

        preg_match_all('/item:('.self::ULID.')/', $value, $matches);

        $ulids = [];

        foreach ($matches[1] as $ulid) {
            $ulids[strtoupper($ulid)] = true;
        }

        preg_match_all('#[^'.self::WHITESPACE.'()\[\]<>"\']+#u', $value, $words);

        foreach ($words[0] as $word) {
            $ulid = self::itemUlid(rtrim($word, '.,;:!?'));

            if ($ulid !== null) {
                $ulids[$ulid] = true;
            }
        }

        preg_match_all('#(?<![A-Za-z0-9_])(?i:https?://)[^'.self::WHITESPACE.']+#u', $value, $addresses);

        foreach ($addresses[0] as $address) {
            $ulid = self::itemUlid(self::trimAddress($address));

            if ($ulid !== null) {
                $ulids[$ulid] = true;
            }
        }

        return array_keys($ulids);
    }

    /**
     * Tar bort skiljetecken i slutet av en absolut adress — samma regel som
     * klientens `pushAddresses()`: en `)` stannar bara kvar om adressen har en
     * `(` före den.
     */
    private static function trimAddress(string $address): string
    {
        // Räkna parenteserna en gång och stega bakifrån: en loop som kortar
        // strängen och räknar om för varje tecken blir kvadratisk på en lång
        // svans av skiljetecken.
        $open = substr_count($address, '(');
        $close = substr_count($address, ')');
        $end = strlen($address);

        while ($end > 0 && str_contains('.,;:!?)', $address[$end - 1])) {
            if ($address[$end - 1] === ')') {
                if ($open >= $close) {
                    break;
                }

                $close--;
            }

            $end--;
        }

        return substr($address, 0, $end);
    }

    /**
     * Sökvägen om adressen är relativ eller ligger på appens egen värd,
     * annars `null`. Värden jämförs mot `config('app.url')` — samma app,
     * oavsett om användaren kopierade adressen ur webbläsaren.
     */
    private static function ownPath(string $url): ?string
    {
        if (preg_match('#^(?:https?:)?//#i', $url) === 1) {
            $host = parse_url($url, PHP_URL_HOST);
            $own = config('app.url');
            $ownHost = is_string($own) ? parse_url($own, PHP_URL_HOST) : null;

            if (! is_string($host) || ! is_string($ownHost) || strcasecmp($host, $ownHost) !== 0) {
                return null;
            }

            $path = parse_url($url, PHP_URL_PATH);

            return is_string($path) ? $path : null;
        }

        if (str_starts_with($url, '/')) {
            $path = parse_url($url, PHP_URL_PATH);

            return is_string($path) ? $path : null;
        }

        return null;
    }
}
