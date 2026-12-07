<?php

use App\Support\GettingStarted\Steps;

/*
 * M130 · #2122 · `App\Support\GettingStarted\Steps`.
 *
 * Listan i koden är beslutet i [[ADR-0118 Kom igång-centret]] § 2 och § 3:
 * stegen i ordning, med `key`, `section`, `type`, `articles` och — för `do` —
 * `target`. Ordningen är också rekommendationens ordning (§ 6), så provet
 * låser den ordagrant.
 */

it('har de elva stegen i ordningen och med fälten ur ADR-0118 § 3', function () {
    expect((new Steps)->all())->toBe([
        [
            'key' => 'containers_and_items',
            'section' => 'basics',
            'type' => 'learn',
            'articles' => ['what-is-mimers', 'what-is-a-container', 'what-is-an-item'],
        ],
        [
            'key' => 'structure',
            'section' => 'basics',
            'type' => 'learn',
            'articles' => ['how-do-i-organise-my-items'],
        ],
        [
            'key' => 'create_container',
            'section' => 'first_workspace',
            'type' => 'do',
            'articles' => ['what-is-a-container'],
            'target' => 'container_create',
        ],
        [
            'key' => 'add_item',
            'section' => 'first_workspace',
            'type' => 'do',
            'articles' => ['what-is-an-item'],
            'target' => 'item_create',
        ],
        [
            'key' => 'upload_document',
            'section' => 'first_workspace',
            'type' => 'do',
            'articles' => ['what-can-i-upload'],
            'target' => 'item_files',
        ],
        [
            'key' => 'create_task',
            'section' => 'make_it_yours',
            'type' => 'do',
            'articles' => ['how-do-i-set-up-recurring-maintenance', 'where-do-i-see-what-needs-doing'],
            'target' => 'task_create',
        ],
        [
            'key' => 'add_field',
            'section' => 'make_it_yours',
            'type' => 'do',
            'articles' => ['can-i-add-my-own-fields-to-items'],
            'target' => 'container_fields',
        ],
        [
            'key' => 'costs',
            'section' => 'make_it_yours',
            'type' => 'learn',
            'articles' => ['can-i-record-what-things-cost'],
        ],
        [
            'key' => 'secure_account',
            'section' => 'make_it_yours',
            'type' => 'do',
            'articles' => ['how-do-i-turn-on-two-factor-authentication'],
            'target' => 'security_settings',
        ],
        [
            'key' => 'share_container',
            'section' => 'advanced',
            'type' => 'do',
            'articles' => ['how-do-i-share-a-container'],
            'target' => 'container_sharing',
        ],
        [
            'key' => 'connect_agent',
            'section' => 'advanced',
            'type' => 'do',
            'articles' => ['can-i-use-mimers-with-claude-or-another-ai-assistant'],
            'target' => 'agent_settings',
        ],
    ]);
});

it('do() ger bara do-stegen, i listans ordning', function () {
    $do = (new Steps)->do();

    expect(array_column($do, 'key'))->toBe([
        'create_container',
        'add_item',
        'upload_document',
        'create_task',
        'add_field',
        'secure_account',
        'share_container',
        'connect_agent',
    ]);

    foreach ($do as $step) {
        expect($step['type'])->toBe('do')
            ->and($step)->toHaveKey('target');
    }
});

it('find() hittar rätt steg och null för en okänd nyckel', function () {
    $steps = new Steps;

    expect($steps->find('create_task'))->toMatchArray([
        'key' => 'create_task',
        'section' => 'make_it_yours',
        'type' => 'do',
        'target' => 'task_create',
    ])->and($steps->find('finns_inte'))->toBeNull();
});

it('konstruktorn ersätter listan, så provet kan ställa frågor mot en egen uppsättning', function () {
    $egen = [
        [
            'key' => 'bara_ett',
            'section' => 'basics',
            'type' => 'learn',
            'articles' => [],
        ],
    ];

    $steps = new Steps($egen);

    expect($steps->all())->toBe($egen)
        ->and($steps->do())->toBe([])
        ->and($steps->find('bara_ett'))->toBe($egen[0]);
});
