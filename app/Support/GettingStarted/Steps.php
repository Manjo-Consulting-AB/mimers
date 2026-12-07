<?php

namespace App\Support\GettingStarted;

/**
 * Stegen i kom igång-centret — vilka de är och i vilken ordning de visas.
 * Se [[ADR-0118 Kom igång-centret]] § 2 och § 3.
 *
 * **Ordningen är bestämd och bor här.** Listan är en ordnad array av steg och
 * ingen tabell håller dem (§ 1: klart-läget räknas, det sparas inte). Ett nytt
 * steg är en ändring i `STEPS`, ingen migrering. Ordningen är också
 * rekommendationens ordning — det första `do`-steget som är `incomplete` blir
 * *nästa steg* (§ 6).
 *
 * **Två typer, inga fler.** `learn` lär ut och har inget klart-läge. `do` har
 * ett villkor som servern prövar och ett `target`: namnet på målet i appen,
 * inte en adress. Sidan översätter namnet till en rutt (issue #2124), så
 * listan behöver aldrig känna till URL:er.
 *
 * **Klassen bär ingen text.** Rubrik, inledning och knapptext ligger i
 * `lang/en/ui.php` under `getting_started.{nyckel}` (§ 7), och artiklarna är
 * id:n ur hjälpcentret. En ny nyckel utan sträng blir en synlig lucka i
 * `lang/` i stället för en tystnad i koden.
 *
 * **Listan är klassens data och därför en konstruktorparameter.** Standard är
 * `STEPS`, och parametern finns för att provet ska kunna ersätta listan —
 * samma skarv som `App\Support\Tips`.
 */
final class Steps
{
    /**
     * Stegen i visningsordning. Ordningen HÄR är rekommendationens ordning —
     * ändra den inte utan att ändra vad som rekommenderas först.
     *
     * @var list<array{key: string, section: string, type: string, articles: list<string>, target?: string}>
     */
    public const STEPS = [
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
    ];

    /**
     * @param  list<array{key: string, section: string, type: string, articles: list<string>, target?: string}>  $steps  Stegen i visningsordning.
     */
    public function __construct(private readonly array $steps = self::STEPS) {}

    /**
     * Hela listan i visningsordning, både `learn` och `do`.
     *
     * @return list<array{key: string, section: string, type: string, articles: list<string>, target?: string}>
     */
    public function all(): array
    {
        return $this->steps;
    }

    /**
     * Bara `do`-stegen, i listans ordning. De är de enda som har ett läge och
     * de enda rekommendationen väljer mellan (§ 4 och § 6).
     *
     * @return list<array{key: string, section: string, type: string, articles: list<string>, target?: string}>
     */
    public function do(): array
    {
        return array_values(array_filter(
            $this->steps,
            fn (array $step): bool => $step['type'] === 'do',
        ));
    }

    /**
     * Steget med nyckeln `$key`, eller `null` för en okänd nyckel.
     *
     * @return array{key: string, section: string, type: string, articles: list<string>, target?: string}|null
     */
    public function find(string $key): ?array
    {
        foreach ($this->steps as $step) {
            if ($step['key'] === $key) {
                return $step;
            }
        }

        return null;
    }
}
