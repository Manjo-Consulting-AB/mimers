<?php

namespace App\Http\Controllers;

use App\Actions\GettingStarted\EvaluateProgress;
use App\Actions\Usage\CountFeatureUse;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use App\Support\GettingStarted\Steps;
use App\Support\Help\HelpCatalog;
use App\Support\Help\HelpLibrary;
use App\Support\Usage\Features;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

/**
 * Kom igång-centret — sidan `/getting-started` och knapparnas väg, M130 ·
 * issue #2124, [[ADR-0118 Kom igång-centret]] § 5, § 8 och § 9.
 *
 * **Sidan ritar det `EvaluateProgress` och `Steps` redan vet.** Lägena, den
 * rekommenderade nyckeln och räknarna kommer ur samma anrop som dashboardens
 * kort gör, så de två ytorna aldrig kan visa olika nästa steg (§ 6). Stegens
 * rubrik, inledning och knapptext bor i `lang/en/ui.php`; servern skickar
 * nycklar och lägen, och klienten slår upp orden ([[ADR-0021
 * Frontendteknik]] § Beslut). Artiklarna ritas på servern med hjälpcentrets
 * egen rendering — `HelpLibrary` och `HelpCatalog::rendered()` — precis som
 * `HelpController::article` gör; klienten skriver dem med `v-html` ur
 * `article.html`, samma undantag som hjälpsidorna.
 *
 * **Mätningen bor här och i `go` (§ 10).** Varje visning räknar trappsteget
 * för antalet klara steg, och varje knapptryck räknar sin knapp — också en
 * teaser, som skickas till planen. Namnen kommer ur `Features`, och
 * `CountFeatureUse` skriver bara dag, namn och plan; ingenting per person.
 *
 * **Ett avsnitt med ett `incomplete`-steg öppnas, Advanced stängs.** Sidan får
 * `open` per avsnitt, räknat ur lägena, så att startläget är serverbestämt och
 * går att pröva — men det sparas inte: nästa besök räknar samma sak igen
 * (§ 8). Modulerna inne i avsnittet är stängda från början, och varje steg
 * fälls ut för sig.
 *
 * **`go` skickar vidare och äger ingen egen sanning om målen.** Stegets
 * `target` är namnet på ett mål i appen, inte en adress (App\Support\
 * GettingStarted\Steps), och översättningen till en rutt bor här. En okänd
 * nyckel och ett `learn`-steg ger 404: de har inget ställe att gå till. Ett
 * `not_applicable`-steg går till `/settings/plan` — det är en teaser, inte en
 * knapp till en funktion personen inte har (§ 5).
 *
 * **Behörigheten formuleras aldrig här.** Den egna containern avgränsas med
 * `Container::scopeListable()` och ägarkontot, det räknade itemet med samma
 * villkor som `EvaluateProgress` § 3 använder, aldrig med en egen avskrift av
 * åtkomstreglerna ([[Konton och åtkomst]] § Behörighetsregler).
 *
 * **Rutterna ligger bakom `auth`**, som dashboarden: en utloggad besökare har
 * varken steg att pröva eller en container att skickas till.
 */
class GettingStartedController extends Controller
{
    /**
     * GET /getting-started — rekommendationen, framstegen och de fyra
     * avsnitten med modulerna.
     */
    public function show(
        Request $request,
        Steps $steps,
        EvaluateProgress $evaluateProgress,
        HelpLibrary $library,
    ): Response {
        $user = $request->user();
        $progress = $evaluateProgress->handle($user);

        // Framsteget räknas en gång per visning, som en trappa 0–8 (§ 10).
        app(CountFeatureUse::class)->handle(Features::forProgress($progress['completed']), $user);

        // Ett avsnitt med ett `incomplete`-steg öppnas från början (§ 8). Ett
        // `learn`-steg har inget läge och är därför aldrig `incomplete`; ett
        // `not_applicable`-steg är fullt så klart som det kan bli. *Advanced*
        // är stängt även när ett steg där är ofärdigt. Modulerna inne i ett
        // öppet avsnitt är stängda från början — varje steg fälls ut för sig.
        $sections = [];

        foreach ($steps->all() as $step) {
            $sections[$step['section']] ??= false;

            if ($step['section'] === 'advanced') {
                continue;
            }

            $state = $step['type'] === 'do' ? ($progress['steps'][$step['key']] ?? null) : null;

            if ($state === 'incomplete') {
                $sections[$step['section']] = true;
            }
        }

        $renderedSections = [];

        foreach ($sections as $key => $open) {
            $renderedSections[] = ['key' => $key, 'open' => $open];
        }

        $catalog = $library->catalog();
        $rendered = [];

        foreach ($steps->all() as $step) {
            $rendered[] = [
                'key' => $step['key'],
                'section' => $step['section'],
                'type' => $step['type'],
                // Ett `learn`-steg prövas inte och har inget läge (§ 4).
                'state' => $step['type'] === 'do' ? ($progress['steps'][$step['key']] ?? null) : null,
                'articles' => $this->articles($catalog, $step['articles']),
            ];
        }

        return Inertia::render('GettingStarted', [
            'progress' => [
                'recommended' => $progress['recommended'],
                'completed' => $progress['completed'],
                'total' => $progress['total'],
            ],
            // Avsnittens öppet-läge, i visningsordning. Klienten äger sedan
            // läget; servern räknar bara startläget (§ 8).
            'sections' => $renderedSections,
            'steps' => $rendered,
            // Kortets läge på dashboarden. Sidan visar *Show on the dashboard*
            // när det är dolt och *Hide from the dashboard* annars (§ 9).
            'dashboardCard' => ['hidden' => $this->cardIsHidden($user)],
        ]);
    }

    /**
     * GET /getting-started/go/{key} — 302 till stegets mål i appen, eller 404
     * för en nyckel som inte är ett `do`-steg.
     */
    public function go(
        Request $request,
        string $key,
        Steps $steps,
        EvaluateProgress $evaluateProgress,
    ): RedirectResponse {
        $step = $steps->find($key);

        // Ett `learn`-steg lär ut men har inget mål (§ 2); en okänd nyckel
        // finns inte alls.
        if ($step === null || $step['type'] !== 'do') {
            abort(404);
        }

        $user = $request->user();

        // Knappen räknas innan omdirigeringen — också en teaser, som går
        // till planen i stället för till funktionen (§ 10).
        app(CountFeatureUse::class)->handle(Features::forCta($key), $user);

        $state = $evaluateProgress->handle($user)['steps'][$key] ?? null;

        // En teaser leder till planen, inte till en funktion personen inte har.
        if ($state === 'not_applicable') {
            return redirect()->route('settings.plan');
        }

        return $this->target($user, $step['target'] ?? '');
    }

    /**
     * Stegets artiklar med sin text ritad — samma form som
     * `HelpController::article` bär: id, titel och HTML.
     *
     * @param  list<string>  $ids
     * @return list<array{id: string, title: string, html: string}>
     */
    private function articles(HelpCatalog $catalog, array $ids): array
    {
        $articles = [];

        foreach ($ids as $id) {
            $article = $catalog->article($id);

            // En trasig referens ska inte ge en tom rad; katalogen svarar
            // null för det som inte syns (utkast i produktion).
            if ($article === null) {
                continue;
            }

            $articles[] = [
                'id' => $article->id,
                'title' => $article->title,
                'html' => $catalog->rendered($article)->html,
            ];
        }

        return $articles;
    }

    /**
     * Målet för ett `do`-stegs `target`.
     */
    private function target(User $user, string $target): RedirectResponse
    {
        return match ($target) {
            'container_create' => redirect()->route('containers.create'),
            'item_create' => $this->withOwnContainer($user, 'containers.items.create'),
            'item_files' => $this->itemFiles($user),
            'task_create' => redirect()->route('tasks.create'),
            'container_fields' => $this->withOwnContainer($user, 'containers.fields'),
            'container_sharing' => $this->withOwnContainer($user, 'containers.sharing'),
            'security_settings' => redirect()->route('settings.security'),
            'agent_settings' => redirect()->route('settings.agents'),
            default => throw new LogicException("Okänt kom igång-mål: {$target}"),
        };
    }

    /**
     * En rutt som kräver den egna containern. Utan en sådan går knappen till
     * formuläret som skapar den — målet finns inte ännu.
     */
    private function withOwnContainer(User $user, string $route): RedirectResponse
    {
        $container = $this->ownContainer($user);

        return $container === null
            ? redirect()->route('containers.create')
            : redirect()->route($route, [$container]);
    }

    /**
     * Det räknade item som skapades först, annars inboxen.
     *
     * `items.show` kräver både containern och itemet; containern nås genom
     * itemets relation, så svaret blir samma container som itemet ligger i.
     * `?tab=attachments` öppnar filfliken — utan den faller vyn tillbaka på
     * översikten, och knappen *Upload a document* hade inte hamnat där man
     * laddar upp (§ 3).
     */
    private function itemFiles(User $user): RedirectResponse
    {
        $item = $this->countedItem($user);

        return $item === null
            ? redirect()->route('inbox')
            : redirect()->route('containers.items.show', [$item->container, $item, 'tab' => 'attachments']);
    }

    /**
     * Den egna container som skapades senast — samma avgränsning som
     * `EvaluateProgress` § 3: ägarkontots, inte en inbox, inte raderad.
     */
    private function ownContainer(User $user): ?Container
    {
        $account = $this->account($user);

        if ($account === null) {
            return null;
        }

        return Container::query()
            ->where('account_id', $account->id)
            ->listable()
            ->latest('created_at')
            ->latest('id')
            ->first();
    }

    /**
     * Det räknade item som skapades först, enligt samma villkor som
     * `EvaluateProgress::whereCountedItem()`: item i en egen container, eller
     * skapat av personen i en container hon fortfarande når. Inboxens item
     * räknas aldrig.
     */
    private function countedItem(User $user): ?Item
    {
        $account = $this->account($user);

        if ($account === null) {
            return null;
        }

        return Item::query()
            ->where(function (Builder $query) use ($user, $account): void {
                $query->whereHas('container', function (Builder $container) use ($account): void {
                    $container->where('account_id', $account->id)->listable();
                })->orWhere(function (Builder $query) use ($user, $account): void {
                    $query->where('created_by_user_id', $user->id)
                        ->whereHas('container', fn (Builder $container) => $container
                            ->accessibleBy($user, [$account->id])
                            ->listable());
                });
            })
            ->oldest('created_at')
            ->oldest('id')
            ->first();
    }

    /**
     * Personen har kryssat bort kortet när raden `getting_started` finns i
     * `dismissed_tip` (§ 9).
     */
    private function cardIsHidden(User $user): bool
    {
        return $user->dismissedTips()->where('tip_key', 'getting_started')->exists();
    }

    /**
     * En användare per konto (ADR-0118 § 3), så kontot är det enda i
     * relationen. `null` bara för en person utan konto.
     */
    private function account(User $user): ?Account
    {
        return $user->accounts()->first();
    }
}
