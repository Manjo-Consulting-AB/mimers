<?php

namespace App\Support\Changelog;

use App\Support\Help\HelpMarkdown;

/**
 * Läser ändringsloggens poster — M105, [[ADR-0106 Ändringsloggen]] § 1 och 5.
 *
 * Posterna är `resources/changelog/{version}.md`. Kroppen ritas med
 * HelpMarkdown (`html_input: strip`), så ingen egen markdownmotor behövs.
 * Sorteringen är på version, nyast först, och inte på filnamnets textordning:
 * `v0.10.0` kommer före `v0.9.0`. En ogiltig fil hoppas över hel — sidan visar
 * aldrig en halv post. Roten går att byta i konstruktorn, som i InfoPage.
 */
final class ChangelogLibrary
{
    private readonly string $root;

    private readonly ChangelogValidator $validator;

    private readonly HelpMarkdown $markdown;

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?? resource_path('changelog'), '/');
        $this->validator = new ChangelogValidator;
        $this->markdown = new HelpMarkdown;
    }

    /**
     * @return list<array{version: string, date: string, html: string}>
     */
    public function entries(): array
    {
        $entries = [];

        foreach ($this->validator->files($this->root) as $file) {
            $parsed = $this->validator->parse($file);

            if ($parsed['errors'] !== []) {
                continue;
            }

            $entries[] = [
                'version' => $parsed['version'],
                'date' => $parsed['date'],
                'html' => $this->markdown->toHtml($parsed['body']) ?? '',
            ];
        }

        usort($entries, static fn (array $a, array $b): int => version_compare(
            ltrim($b['version'], 'v'),
            ltrim($a['version'], 'v'),
        ));

        return $entries;
    }
}
