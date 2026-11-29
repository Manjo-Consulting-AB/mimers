<?php

namespace App\Http\Controllers;

use App\Support\Changelog\ChangelogLibrary;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ändringsloggen, `/changelog` — M105, [[ADR-0106 Ändringsloggen]].
 *
 * Posterna är markdownfiler i `resources/changelog/`. Servern skriver
 * sidhuvudet (`meta`) som HelpController::index. Rutten ligger utanför `auth`
 * och `guest`.
 */
class ChangelogController extends Controller
{
    public function index(ChangelogLibrary $library): Response
    {
        return Inertia::render('Changelog', [
            'entries' => $library->entries(),
        ])->withViewData(['meta' => [
            'title' => (string) __('ui.changelog.title'),
            'description' => (string) __('ui.changelog.description'),
            'canonical' => route('info.changelog'),
        ]]);
    }
}
