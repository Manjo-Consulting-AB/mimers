<?php

namespace App\Actions\Item;

use App\Models\Item;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use League\CommonMark\Extension\TaskList\TaskListItemMarker;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\MarkdownParser;

/**
 * Sätter en kryssruta i itemets anteckning — [[ADR-0127 Anteckningens
 * verktyg]] § 4.
 *
 * Texten tolkas med samma konverter som ritningen
 * (RenderItemNotes::converter()), så rutans ordningstal är detsamma som
 * `data-task-index` i HTML:en. Rutans rad tas ur dess blockförälder, och på
 * den raden byts första `[ ]`/`[x]` efter listmarkören. Resten av texten,
 * radslutet inräknat, rörs inte. Sparningen går via UpdateItemNotes, så loggen
 * och versionshistoriken behandlar den som annan anteckningsredigering
 * (ADR-0066 § 10).
 */
class SetItemNoteTask
{
    public function __construct(
        private readonly RenderItemNotes $renderItemNotes,
        private readonly UpdateItemNotes $updateItemNotes,
    ) {}

    /**
     * @throws ValidationException när det inte finns någon ruta med ordningstalet
     */
    public function handle(Item $item, User $actor, int $index, bool $checked): void
    {
        $notes = (string) $item->notes;

        $environment = $this->renderItemNotes->converter()->getEnvironment();
        $document = (new MarkdownParser($environment))->parse($notes);

        $line = null;
        $position = 0;

        foreach ($document->iterator() as $node) {
            if (! $node instanceof TaskListItemMarker) {
                continue;
            }

            if ($position++ !== $index) {
                continue;
            }

            $block = $node->parent();

            while ($block !== null && ! $block instanceof AbstractBlock) {
                $block = $block->parent();
            }

            $line = $block?->getStartLine();

            break;
        }

        $lines = preg_split('/(?<=\n)|(?<=\r)(?!\n)/', $notes) ?: [];

        if ($line === null || ! isset($lines[$line - 1])) {
            throw ValidationException::withMessages([
                'index' => __('validation.exists', ['attribute' => 'index']),
            ]);
        }

        $replaced = preg_replace(
            '/^((?:[ \t>]*(?:[-+*]|\d{1,9}[.)]))+[ \t]+)\[[ xX]\]/',
            '$1'.($checked ? '[x]' : '[ ]'),
            $lines[$line - 1],
            1,
            $count,
        );

        if ($replaced === null || $count === 0) {
            throw ValidationException::withMessages([
                'index' => __('validation.exists', ['attribute' => 'index']),
            ]);
        }

        $lines[$line - 1] = $replaced;
        $next = implode('', $lines);

        if ($next === $notes) {
            return;
        }

        $this->updateItemNotes->handle($item, $actor, $next);
    }
}
