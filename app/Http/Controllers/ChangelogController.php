<?php

namespace App\Http\Controllers;

use App\Support\Changelog\ChangelogEntry;
use App\Support\Changelog\ChangelogLibrary;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Ändringsloggen, `/changelog` — M105, [[ADR-0106 Ändringsloggen]] § 1, 5 och 8.
 *
 * Tunn ([[ADR-0024 Tunna controllers och actions]]): biblioteket läser och
 * ritar, controllern skickar `entries` och sidhuvudet. Rutten ligger utanför
 * `auth` och `guest`, som /help.
 */
class ChangelogController extends Controller
{
    public function index(ChangelogLibrary $library): Response
    {
        return Inertia::render('Changelog', [
            'entries' => array_map(
                static fn (ChangelogEntry $entry): array => $entry->toArray(),
                $library->entries(),
            ),
        ])->withViewData(['meta' => [
            'title' => (string) __('ui.changelog.title'),
            'description' => (string) __('ui.changelog.description'),
            'canonical' => route('info.changelog'),
        ]]);
    }
}
