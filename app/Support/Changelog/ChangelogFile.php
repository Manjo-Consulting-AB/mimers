<?php

namespace App\Support\Changelog;

use App\Support\Help\FrontMatter;
use DateTimeInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Läser en postfil till front matter och kropp — M105, [[ADR-0106
 * Ändringsloggen]] § 5. Biblioteket och validatorn delar den, så att de inte
 * kan glida isär om vad en post är.
 */
final class ChangelogFile
{
    /**
     * `title` och `quiet` är null när nyckeln saknas. Finns `title` men inte som
     * sträng blir den tom, och `quiet` är sann bara för `quiet: true`.
     *
     * @return array{version: string, date: string, title: ?string, quiet: ?bool, body: string}|null null när front mattern saknas eller inte är en mappning
     */
    public static function read(string $file): ?array
    {
        $content = file_get_contents($file);

        if ($content === false) {
            return null;
        }

        $parts = FrontMatter::split($content);

        if ($parts === null) {
            return null;
        }

        try {
            $data = Yaml::parse($parts[0], Yaml::PARSE_DATETIME);
        } catch (ParseException) {
            return null;
        }

        if (! is_array($data)) {
            return null;
        }

        $date = $data['date'] ?? '';

        if ($date instanceof DateTimeInterface) {
            $date = $date->format('Y-m-d');
        }

        $version = $data['version'] ?? '';

        $title = null;

        if (array_key_exists('title', $data)) {
            $title = is_string($data['title']) ? trim($data['title']) : '';
        }

        return [
            'title' => $title,
            'quiet' => array_key_exists('quiet', $data) ? $data['quiet'] === true : null,
            'version' => is_string($version) ? $version : '',
            'date' => is_string($date) ? $date : '',
            'body' => $parts[1],
        ];
    }

    /** Posterna är `*.md`; allt annat (som `.gitkeep`) hoppas över. */
    public static function files(string $root): array
    {
        $files = glob(rtrim($root, '/').'/*.md');

        return $files === false ? [] : $files;
    }
}
