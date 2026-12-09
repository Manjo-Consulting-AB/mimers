<?php

namespace App\Actions\Category;

use App\Models\Category;

/**
 * Returnerar löpnumret för en kategori och hela dess underträd — "kategorin
 * och allt under den", den formulering som kategorifiltret (issue 15a) och
 * kostnadsrapporten per kategori (issue 46) båda ska dela. En Action i
 * stället för direkt i kontrollern, se [[ADR-0024 Tunna controllers och
 * actions]]; två formuleringar av frågan skulle glida isär på samma sätt
 * som två formuleringar av "giltig access".
 *
 * Hela trädet läses i EN fråga (`id`, `parent_id`) och vandras i PHP,
 * samma mönster som App\Actions\Category\MoveCategory (issue 11 § Beslut
 * 8) — `WITH RECURSIVE` finns inte i sqlite på det sätt testsviten skulle
 * behöva, och trädet är litet per definition (djupet är låst till fem).
 *
 * Actionen vet INGENTING om items — den tar en kategori och ger löpnummer.
 */
class ResolveCategoryDescendants
{
    /**
     * @return list<int> kategorins eget löpnummer följt av varje ättlings
     */
    public function handle(Category $category): array
    {
        $rows = Category::query()
            ->where('container_id', $category->container_id)
            ->get(['id', 'parent_id']);

        $childrenOf = [];

        foreach ($rows as $row) {
            if ($row->parent_id !== null) {
                $childrenOf[$row->parent_id][] = $row->id;
            }
        }

        return $this->collect([$category->id], $childrenOf);
    }

    /**
     * Flera kategorier i EN fråga — samma vandring som `handle()`, men
     * träden för alla berörda containrar läses en gång i stället för en gång
     * per kategori.
     *
     * Formen finns för webbens `/search`, som filtrerar på kategorinamn över
     * flera containrar ([[ADR-0121 Sökningens omfång och filter]] § 5) och
     * där ett anrop till `handle()` per träffande kategori hade låtit
     * frågeantalet växa med antalet containrar. Kategorierna kan höra till
     * olika containrar; varje kategoris underträd vandras i SIN containers
     * träd, precis som `handle()` gör.
     *
     * Mjukraderade kategorier faller bort genom SoftDeletes' globala scope
     * och bryter därmed kedjan, som i `handle()`.
     *
     * @param  list<Category>  $categories
     * @return list<int> varje angiven kategori och dess ättlingar, utan dubbletter
     */
    public function handleMany(array $categories): array
    {
        if ($categories === []) {
            return [];
        }

        $containerIds = array_values(array_unique(array_map(
            static fn (Category $category): int => (int) $category->container_id,
            $categories,
        )));

        $rows = Category::query()
            ->whereIn('container_id', $containerIds)
            ->get(['id', 'container_id', 'parent_id']);

        /** @var array<int, array<int, list<int>>> $childrenOf container_id → parent_id → barn */
        $childrenOf = [];

        foreach ($rows as $row) {
            if ($row->parent_id !== null) {
                $childrenOf[(int) $row->container_id][(int) $row->parent_id][] = (int) $row->id;
            }
        }

        $ids = [];

        foreach ($categories as $category) {
            $ids = array_merge(
                $ids,
                $this->collect([(int) $category->id], $childrenOf[(int) $category->container_id] ?? []),
            );
        }

        return array_values(array_unique($ids));
    }

    /**
     * Vandringen: startpunkterna och allt som hänger under dem, i den ordning
     * `handle()` alltid har gett — startpunkten först, därefter ättlingarna.
     *
     * @param  list<int>  $startIds
     * @param  array<int, list<int>>  $childrenOf  parent_id → barn
     * @return list<int>
     */
    private function collect(array $startIds, array $childrenOf): array
    {
        $ids = [];
        $pending = $startIds;

        while ($pending !== []) {
            $id = array_pop($pending);
            $ids[] = $id;

            foreach ($childrenOf[$id] ?? [] as $childId) {
                $pending[] = $childId;
            }
        }

        return $ids;
    }
}
