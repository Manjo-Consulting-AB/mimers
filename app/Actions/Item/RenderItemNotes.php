<?php

namespace App\Actions\Item;

use App\Actions\Access\ResolveItemScope;
use App\Models\Item;
use App\Models\User;
use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\Node\Inline\AbstractInline;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Ritar itemets anteckning som HTML — [[ADR-0066 Itemets anteckning]] § 2
 * och [[ADR-0117 Länkar mellan items i anteckningen]] § 1–3 och 5.
 *
 * Samma ritning används av sidan och av svaret när anteckningen sparas, så de
 * två aldrig kan visa olika saker för samma text.
 *
 * **HTML i texten ritas som text.** `html_input: escape` låter användaren
 * skriva `<script>` utan att webbläsaren kör det; saneringen ligger i
 * ritningen och aldrig i klienten (ADR-0066 § 2 och 3).
 *
 * **Osäkra länkar blir inga länkar.** `allow_unsafe_links: false` gör att en
 * `javascript:`-adress renderas som text och aldrig som `href`.
 *
 * **Externa länkar öppnas i en ny flik** med `rel="noopener noreferrer
 * nofollow"`, så att en anteckning inte kan använda sidan som mellanhand.
 *
 * **En länk till ett item ritas för den som läser.** Målet `item:<ULID>` och
 * en adress `/containers/{container}/items/{item}` (relativ eller på appens
 * egen värd) pekar på itemet med den ULID:en; containern i adressen ignoreras,
 * eftersom itemet kan ha flyttats (ADR-0117 § 1). Läsaren skickas med som
 * `$reader`: har hon `view` på itemet blir det en relativ länk till itemets
 * sida i samma flik, annars ritas länktexten som `<del>` utan `href` och utan
 * ett ord om målet (ADR-0117 § 2 och 3). Ett anrop UTAN läsare ritar alla
 * itemlänkar strukna, så att ingen ny anropare kan läcka av misstag.
 *
 * **Pärmen ritar länken som text.** `handleForExport()` låter en tillgänglig
 * itemlänk bli elementets innehåll utan `<a>`, eftersom pärmen läses utan
 * session (ADR-0117 § 5).
 *
 * En tom eller blank anteckning ger `null` — `Str::markdown('')` hade gett en
 * tom sträng, men `null` är det svar vyn ska kunna skilja från en ruta med
 * innehåll.
 */
class RenderItemNotes
{
    public function handle(?string $notes, ?User $reader = null): ?string
    {
        return $this->render($notes, $reader, itemLinksAsText: false);
    }

    /**
     * PDF-pärmens form: en tillgänglig itemlänk blir vanlig text — elementets
     * innehåll utan `<a>` — medan en otillgänglig blir `<del>` som i
     * `handle()` ([[ADR-0117 Länkar mellan items i anteckningen]] § 5).
     */
    public function handleForExport(?string $notes, ?User $reader = null): ?string
    {
        return $this->render($notes, $reader, itemLinksAsText: true);
    }

    private function render(?string $notes, ?User $reader, bool $itemLinksAsText): ?string
    {
        if ($notes === null || trim($notes) === '') {
            return null;
        }

        $converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'external_link' => [
                'internal_hosts' => [],
                'open_in_new_window' => true,
                'nofollow' => 'external',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
        ]);

        $environment = $converter->getEnvironment();
        $environment->addExtension(new ExternalLinkExtension);
        $environment->addExtension(new ItemLinkExtension($reader, $itemLinksAsText));

        return (string) $converter->convert($notes);
    }
}

/**
 * Låter itemlänkarna i en anteckning ritas per läsare — [[ADR-0117 Länkar
 * mellan items i anteckningen]] § 2.
 *
 * Lyssnaren ligger på `DocumentParsedEvent`, alltså EFTER tolkningen: då finns
 * varje länk som en `Link`-nod, också den som Markdownens egen autolänk har
 * skapat, och alla ULID:er kan samlas in och slås upp i en fråga
 * (`ItemLinkProcessor::availableUlids()`).
 */
final class ItemLinkExtension implements ExtensionInterface
{
    public function __construct(
        private readonly ?User $reader,
        private readonly bool $itemLinksAsText,
    ) {}

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addRenderer(ItemLinkStrike::class, new ItemLinkStrikeRenderer);

        $environment->addEventListener(
            DocumentParsedEvent::class,
            new ItemLinkProcessor($this->reader, $this->itemLinksAsText),
        );
    }
}

/**
 * Ritar om itemlänkarna i ett färdigtolkat dokument.
 *
 * Prioritet 0 gör att lyssnaren körs FÖRE `ExternalLinkProcessor` (−50), så en
 * absolut adress på appens egen värd hinner bli relativ och slipper
 * `target="_blank"`. Externa länkar rörs inte och får sina attribut som förut.
 */
final class ItemLinkProcessor
{
    /** ULID:ns tecken, 26 stycken; versaler är den form som sparas. */
    private const ULID = '[0-9A-Za-z]{26}';

    public function __construct(
        private readonly ?User $reader,
        private readonly bool $itemLinksAsText,
    ) {}

    public function __invoke(DocumentParsedEvent $event): void
    {
        /** @var list<array{node: Link, ulid: string}> $links */
        $links = [];

        foreach ($event->getDocument()->iterator() as $node) {
            if (! $node instanceof Link) {
                continue;
            }

            $ulid = self::itemUlid($node->getUrl());

            if ($ulid !== null) {
                $links[] = ['node' => $node, 'ulid' => $ulid];
            }
        }

        if ($links === []) {
            return;
        }

        $available = $this->reader === null
            ? []
            : $this->availableUlids($this->reader, array_values(array_unique(array_column($links, 'ulid'))));

        foreach ($links as $link) {
            $target = $available[$link['ulid']] ?? null;

            if ($target === null) {
                self::strike($link['node']);

                continue;
            }

            if ($this->itemLinksAsText) {
                self::unwrap($link['node']);
            } else {
                $link['node']->setUrl($target);
            }
        }
    }

    /**
     * Itemets ULID om adressen pekar på ett item, annars `null`.
     *
     * `item:<ULID>` är kortformen. `/containers/{container}/items/{item}` är
     * samma länk; containern ignoreras och bara `{item}` avgör, så att en
     * länk skriven före en flytt fortfarande pekar rätt (ADR-0117 § 1).
     */
    private static function itemUlid(string $url): ?string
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
    private function availableUlids(User $reader, array $ulids): array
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
     * Gör länkens innehåll till dokumentets innehåll på länkens plats: ett
     * `<del>` runt texten, utan `href` och utan ett ord om målet.
     */
    private static function strike(Link $link): void
    {
        $strike = new ItemLinkStrike;
        $children = $link->children();

        $link->replaceWith($strike);

        foreach ($children as $child) {
            $strike->appendChild($child);
        }
    }

    /**
     * Tar bort länken och låter innehållet stå kvar — pärmens form för en
     * tillgänglig länk (ADR-0117 § 5).
     */
    private static function unwrap(Link $link): void
    {
        /** @var Node $child */
        foreach ($link->children() as $child) {
            $link->insertBefore($child);
        }

        $link->detach();
    }
}

/**
 * En itemlänk som läsaren inte får öppna, ritad som `<del>` runt sin text.
 *
 * Noden finns i stället för att skriva `<del>` som rå HTML: `html_input:
 * escape` filtrerar varje `HtmlInline`-nod, också en som ritningen själv
 * skapar, så ett riktigt nodträd med en egen renderare är det enda sättet att
 * få ut ett `<del>` utan att samtidigt släppa igenom användarens HTML.
 */
final class ItemLinkStrike extends AbstractInline {}

/**
 * Renderaren för ItemLinkStrike: elementets innehåll inuti `<del>`, aldrig
 * något om målet.
 */
final class ItemLinkStrikeRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        ItemLinkStrike::assertInstanceOf($node);

        return '<del>'.$childRenderer->renderNodes($node->children()).'</del>';
    }
}
