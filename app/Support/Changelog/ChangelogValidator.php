<?php

namespace App\Support\Changelog;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Str;

/**
 * Prövar posterna i en katalog — M105 · [[ADR-0106 Ändringsloggen]] § 2 och 5
 * samt Tillägg 2026-12-26.
 *
 * En post med `title` prövas mot tilläggets räknebara regler, en tyst post bara
 * på version och datum. En post utan både `title` och `quiet` är i det gamla
 * formatet och prövas på rubrikerna; den övergången tas bort när de gamla
 * posterna är omskrivna.
 *
 * Returnerar en lista med felmeddelanden; tom lista betyder att katalogen är
 * i ordning.
 */
final class ChangelogValidator
{
    public const HEADINGS = ['New', 'Improved', 'Fixed', 'For AI agents'];

    public const AGENT_HEADING = 'For AI agents';

    public const TITLE_MAX = 60;

    public const LEAD_MAX = 300;

    public const POINT_MAX = 170;

    public const POINTS_MAX = 5;

    public const AGENT_POINTS_MAX = 3;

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

        return [...$errors, ...$this->content($name, $entry['title'], $entry['quiet'], $entry['body'])];
    }

    /** @return list<string> */
    private function content(string $name, ?string $title, ?bool $quiet, string $body): array
    {
        if ($title !== null && $quiet !== null) {
            return ["{$name}: en post har title eller quiet, aldrig båda."];
        }

        if ($quiet !== null) {
            return $quiet ? [] : ["{$name}: quiet får bara vara true."];
        }

        if ($title === null) {
            return $this->headings($name, $body);
        }

        return [...$this->title($name, $title), ...$this->written($name, $body)];
    }

    /** @return list<string> */
    private function title(string $name, string $title): array
    {
        if ($title === '') {
            return ["{$name}: title är tom eller inte en sträng."];
        }

        $errors = [];

        if (mb_strlen($title) > self::TITLE_MAX) {
            $errors[] = "{$name}: title är längre än ".self::TITLE_MAX.' tecken.';
        }

        if (str_ends_with($title, '.')) {
            $errors[] = "{$name}: title slutar med punkt.";
        }

        return $errors;
    }

    /**
     * Brödtexten i en post med `title`: ingressen först, sedan punkterna. Prövas
     * på den ritade HTML:en, så att det som räknas är det läsaren ser.
     *
     * @return list<string>
     */
    private function written(string $name, string $body): array
    {
        $html = Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8"><body>'.$html.'</body>', LIBXML_NOERROR | LIBXML_NOWARNING);
        $root = $document->getElementsByTagName('body')->item(0);

        $errors = [];
        $first = null;
        $agents = false;
        $points = 0;
        $agentPoints = 0;

        foreach ($root->childNodes ?? [] as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $first ??= $node;

            if ($node->tagName === 'h2' && $this->plain($node->textContent) === self::AGENT_HEADING) {
                if ($agents) {
                    $errors[] = "{$name}: rubriken '## ".self::AGENT_HEADING."' förekommer mer än en gång.";
                }

                $agents = true;

                continue;
            }

            $count = $node->getElementsByTagName('li')->length;
            $agents ? $agentPoints += $count : $points += $count;
        }

        if ($first === null || $first->tagName !== 'p') {
            $errors[] = "{$name}: ingressen saknas; brödtexten börjar med den.";
        } elseif (mb_strlen($this->plain($first->textContent)) > self::LEAD_MAX) {
            $errors[] = "{$name}: ingressen är längre än ".self::LEAD_MAX.' tecken.';
        }

        foreach ((new DOMXPath($document))->query('//h1|//h2|//h3|//h4|//h5|//h6') ?: [] as $heading) {
            $text = $this->plain($heading->textContent);

            if ($heading->nodeName !== 'h2' || $heading->parentNode !== $root || $text !== self::AGENT_HEADING) {
                $errors[] = "{$name}: rubriken '{$text}' är inte tillåten; bara '## ".self::AGENT_HEADING."'.";
            }
        }

        if ($points > self::POINTS_MAX) {
            $errors[] = "{$name}: fler än ".self::POINTS_MAX.' punkter.';
        }

        if ($agentPoints > self::AGENT_POINTS_MAX) {
            $errors[] = "{$name}: fler än ".self::AGENT_POINTS_MAX." punkter under '## ".self::AGENT_HEADING."'.";
        }

        foreach ($document->getElementsByTagName('li') as $point) {
            $text = $this->plain($point->textContent);

            if (mb_strlen($text) > self::POINT_MAX) {
                $errors[] = "{$name}: punkten '".mb_substr($text, 0, 40)."…' är längre än ".self::POINT_MAX.' tecken.';
            }
        }

        return $errors;
    }

    private function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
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
