<?php

namespace App\Support\Changelog;

/**
 * En post i ändringsloggen — M105, [[ADR-0106 Ändringsloggen]] § 5. En tyst
 * post har `title` null och tom `html` (Tillägg 2026-12-27).
 */
final class ChangelogEntry
{
    public function __construct(
        public readonly string $version,
        public readonly string $date,
        public readonly string $html,
        public readonly ?string $title,
    ) {}

    /** @return array{version: string, date: string, title: ?string, html: string} */
    public function toArray(): array
    {
        return ['version' => $this->version, 'date' => $this->date, 'title' => $this->title, 'html' => $this->html];
    }
}
