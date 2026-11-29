<?php

namespace App\Support\Changelog;

use App\Support\Help\FrontMatter;
use DateTimeInterface;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * Prövar posterna under `resources/changelog/` — M105,
 * [[ADR-0106 Ändringsloggen]] § 5.
 *
 * `version` ska vara `vX.Y.Z` och lika med filnamnet utan `.md`, `date` ska vara
 * en riktig dag på formen `YYYY-MM-DD`, och kroppen får bara bära rubrikerna
 * `## New`, `## Improved`, `## Fixed` och `## For AI agents`, i den ordningen
 * och var och en högst en gång. ChangelogLibrary använder samma prövning för
 * att hoppa över en ogiltig fil, så de två kan inte glida isär.
 */
final class ChangelogValidator
{
    /** @var list<string> */
    public const HEADINGS = ['New', 'Improved', 'Fixed', 'For AI agents'];

    /**
     * Felen för varje `.md`-fil i katalogen, med filnamnet först på raden.
     *
     * @return list<string>
     */
    public function errors(string $directory): array
    {
        $errors = [];

        foreach ($this->files($directory) as $file) {
            foreach ($this->check($file) as $error) {
                $errors[] = basename($file).': '.$error;
            }
        }

        return $errors;
    }

    /**
     * Filerna som slutar på `.md`, i filnamnsordning.
     *
     * @return list<string>
     */
    public function files(string $directory): array
    {
        $files = glob(rtrim($directory, '/').'/*.md');

        if ($files === false) {
            return [];
        }

        $files = array_values(array_filter($files, is_file(...)));
        sort($files);

        return $files;
    }

    /**
     * Felen för en fil. Tom lista betyder att posten är giltig.
     *
     * @return list<string>
     */
    public function check(string $file): array
    {
        return $this->parse($file)['errors'];
    }

    /**
     * Läser filen: felen, och — när det inte finns några — versionen, datumet
     * och kroppen.
     *
     * @return array{errors: list<string>, version: string, date: string, body: string}
     */
    public function parse(string $file): array
    {
        $result = ['errors' => [], 'version' => '', 'date' => '', 'body' => ''];
        $content = is_file($file) ? file_get_contents($file) : false;

        if ($content === false) {
            $result['errors'][] = 'The file cannot be read.';

            return $result;
        }

        $parts = FrontMatter::split($content);

        if ($parts === null) {
            $result['errors'][] = 'The file has no front matter.';

            return $result;
        }

        try {
            $data = Yaml::parse($parts[0], Yaml::PARSE_DATETIME);
        } catch (ParseException $e) {
            $result['errors'][] = 'The front matter is not valid YAML: '.$e->getMessage();

            return $result;
        }

        if (! is_array($data)) {
            $data = [];
        }

        $version = $data['version'] ?? null;
        $date = $data['date'] ?? null;

        if (! is_string($version) || preg_match('/^v\d+\.\d+\.\d+$/', $version) !== 1) {
            $result['errors'][] = 'The version must look like v1.2.3.';
        } elseif ($version !== basename($file, '.md')) {
            $result['errors'][] = 'The version "'.$version.'" does not match the file name.';
        } else {
            $result['version'] = $version;
        }

        if ($date instanceof DateTimeInterface) {
            $date = $date->format('Y-m-d');
        }

        if (! is_string($date) || ! $this->isDay($date)) {
            $result['errors'][] = 'The date must be a real day written YYYY-MM-DD.';
        } else {
            $result['date'] = $date;
        }

        array_push($result['errors'], ...$this->headingErrors($parts[1]));

        if ($result['errors'] === []) {
            $result['body'] = $parts[1];
        }

        return $result;
    }

    private function isDay(string $date): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * @return list<string>
     */
    private function headingErrors(string $body): array
    {
        $errors = [];
        $last = -1;
        $seen = [];
        $fenced = false;

        foreach (preg_split('/\R/', $body) ?: [] as $line) {
            if (preg_match('/^\s{0,3}(```|~~~)/', $line) === 1) {
                $fenced = ! $fenced;

                continue;
            }

            if ($fenced || preg_match('/^## (.*?)\s*$/', $line, $m) !== 1) {
                continue;
            }

            $index = array_search($m[1], self::HEADINGS, true);

            if ($index === false) {
                $errors[] = 'Unknown heading "## '.$m[1].'".';

                continue;
            }

            if (isset($seen[$index])) {
                $errors[] = 'The heading "## '.$m[1].'" appears more than once.';
            } elseif ($index < $last) {
                $errors[] = 'The heading "## '.$m[1].'" is out of order.';
            }

            $seen[$index] = true;
            $last = max($last, $index);
        }

        return $errors;
    }
}
