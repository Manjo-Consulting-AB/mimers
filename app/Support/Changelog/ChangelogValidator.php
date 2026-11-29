<?php

namespace App\Support\Changelog;

/**
 * Prövar posterna i en katalog — M105 · [[ADR-0106 Ändringsloggen]] § 2 och 5.
 *
 * Returnerar en lista med felmeddelanden; tom lista betyder att katalogen är
 * i ordning.
 */
final class ChangelogValidator
{
    public const HEADINGS = ['New', 'Improved', 'Fixed', 'For AI agents'];

    /** @return list<string> */
    public function validate(?string $root = null): array
    {
        $errors = [];

        foreach (ChangelogFile::files($root ?? resource_path('changelog')) as $file) {
            array_push($errors, ...$this->validateFile($file));
        }

        return $errors;
    }

    /** @return list<string> */
    public function validateFile(string $file): array
    {
        $name = basename($file);
        $entry = ChangelogFile::read($file);

        if ($entry === null) {
            return ["{$name}: front mattern saknas eller är inte en mappning."];
        }

        $errors = [];

        if (preg_match('/^v\d+\.\d+\.\d+$/', $entry['version']) !== 1) {
            $errors[] = "{$name}: version '{$entry['version']}' är inte på formen vX.Y.Z.";
        }

        if ($entry['version'] !== basename($name, '.md')) {
            $errors[] = "{$name}: version '{$entry['version']}' är inte filnamnet.";
        }

        if (! $this->validDate($entry['date'])) {
            $errors[] = "{$name}: date '{$entry['date']}' är inte YYYY-MM-DD.";
        }

        return [...$errors, ...$this->headings($name, $entry['body'])];
    }

    private function validDate(string $date): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /** @return list<string> */
    private function headings(string $name, string $body): array
    {
        $errors = [];
        $last = -1;
        $seen = [];
        $fenced = false;

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            if (preg_match('/^\s*(```|~~~)/', $line) === 1) {
                $fenced = ! $fenced;

                continue;
            }

            if ($fenced || preg_match('/^##\s+(.*?)\s*#*\s*$/', $line, $m) !== 1 || str_starts_with($line, '###')) {
                continue;
            }

            $index = array_search($m[1], self::HEADINGS, true);

            if ($index === false) {
                $errors[] = "{$name}: okänd rubrik '## {$m[1]}'.";

                continue;
            }

            if (isset($seen[$index])) {
                $errors[] = "{$name}: rubriken '## {$m[1]}' förekommer mer än en gång.";
            } elseif ($index < $last) {
                $errors[] = "{$name}: rubriken '## {$m[1]}' står i fel ordning.";
            }

            $seen[$index] = true;
            $last = max($last, $index);
        }

        return $errors;
    }
}
