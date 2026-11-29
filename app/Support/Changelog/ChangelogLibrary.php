<?php

namespace App\Support\Changelog;

use App\Support\Help\HelpMarkdown;

/**
 * Läser ändringsloggens poster — M105, [[ADR-0106 Ändringsloggen]] § 5.
 *
 * Posterna är `resources/changelog/{version}.md`. Roten går att byta i
 * konstruktorn, som i App\Support\InfoPage. En fil som validatorn fäller hoppas
 * över: sidan visar aldrig en halv post. Sorteringen är på version, nyast
 * först, inte på filnamnet som text.
 */
final class ChangelogLibrary
{
    private readonly string $root;

    private readonly HelpMarkdown $markdown;

    private readonly ChangelogValidator $validator;

    public function __construct(?string $root = null)
    {
        $this->root = rtrim($root ?? resource_path('changelog'), '/');
        $this->markdown = new HelpMarkdown;
        $this->validator = new ChangelogValidator;
    }

    /** @return list<ChangelogEntry> */
    public function entries(): array
    {
        $entries = [];

        foreach (ChangelogFile::files($this->root) as $file) {
            if ($this->validator->validateFile($file) !== []) {
                continue;
            }

            $parsed = ChangelogFile::read($file);

            if ($parsed === null) {
                continue;
            }

            $entries[] = new ChangelogEntry(
                $parsed['version'],
                $parsed['date'],
                $this->markdown->toHtml($parsed['body']) ?? '',
            );
        }

        usort(
            $entries,
            static fn (ChangelogEntry $a, ChangelogEntry $b): int => version_compare(ltrim($b->version, 'v'), ltrim($a->version, 'v')),
        );

        return $entries;
    }
}
