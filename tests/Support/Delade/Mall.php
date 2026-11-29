<?php

// rott-pa-basen: flyttade hjälpare utan testfall (issue 1880), inget att pröva mot basen.

use App\Models\Account;
use App\Models\Category;
use App\Models\Container;
use App\Models\ContainerTemplate;
use App\Models\ItemField;
use App\Models\User;
use Illuminate\Support\Collection;

/*
 * Hjälpare som flera testfiler delar, utbrutna ur tests/Feature/Mall/MallCrudTest.php (issue 1880).
 * Under `artisan test --parallel` laddar varje process bara sina egna
 * testfiler, så en hjälpare som anropas från en annan fil måste bo här.
 * Laddas av tests/Pest.php, som läser in hela tests/Support/Delade.
 */

/**
 * Ett konto med en ägare (token) och en container.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container}
 */
function mallKontext(): array
{
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();

    return [$account, $user, $headers, $container];
}

/**
 * En mall på kontot med ett givet innehåll.
 *
 * @param  array<string, mixed>  $content
 */
function mallMall(Account $account, array $content): ContainerTemplate
{
    return ContainerTemplate::factory()->forAccount($account)->create([
        'content' => $content,
    ]);
}

/**
 * Containerns kategoriträd som nästlade namn, i samma ordning som servern
 * bygger det — för att kunna jämföra en container med en annan utan att
 * jämföra löpnummer. Ett löv har ingen `children`-nyckel, precis som i
 * mallens JSON.
 *
 * @return list<array{name: string, children?: list<mixed>}>
 */
function mallTrad(Container $container): array
{
    $kategorier = Category::query()
        ->where('container_id', $container->id)
        ->orderBy('position')
        ->orderBy('id')
        ->get();

    return mallGrenar($kategorier, 0);
}

/**
 * @param  Collection<int, Category>  $kategorier
 * @return list<array{name: string, children?: list<mixed>}>
 */
function mallGrenar($kategorier, int $parentId): array
{
    $grenar = [];

    foreach ($kategorier->filter(fn (Category $kategori): bool => (int) $kategori->parent_id === $parentId) as $kategori) {
        $gren = ['name' => $kategori->name];
        $barn = mallGrenar($kategorier, (int) $kategori->id);

        if ($barn !== []) {
            $gren['children'] = $barn;
        }

        $grenar[] = $gren;
    }

    return $grenar;
}

/**
 * Containerns fält som rubrik och typ, i position-ordning.
 *
 * @return list<array{label: string, type: string}>
 */
function mallFalt(Container $container): array
{
    return ItemField::query()
        ->where('container_id', $container->id)
        ->whereNull('item_id')
        ->orderBy('position')
        ->orderBy('id')
        ->get()
        ->map(fn (ItemField $field): array => ['label' => $field->label, 'type' => $field->type])
        ->all();
}
