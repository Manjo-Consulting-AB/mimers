<?php

namespace App\Support\Usage;

use InvalidArgumentException;

/**
 * Namnen på de funktioner som räknas i den anonyma mätningen
 * ([[ADR-0079 Övervakning]] § 4, issue 391). Konstanter, så att de inte
 * sprids som fria strängar; App\Actions\Usage\CountFeatureUse tar bara emot
 * ett namn härifrån.
 */
final class Features
{
    public const TASK_QUICK_CREATE = 'task.quick_create';

    public const TASK_FORM_CREATE = 'task.form_create';

    public const ATTACHMENT_UPLOAD = 'attachment.upload';

    public const ATTACHMENT_MOVE = 'attachment.move';

    public const ATTACHMENT_COPY = 'attachment.copy';

    public const ATTACHMENT_TO_INBOX = 'attachment.to_inbox';

    public const COST_CREATE = 'cost.create';

    /**
     * Räknas för varje GET med `?children=0`, alltså även omladdningar och
     * delade länkar — inte bara själva avstängningen. Mätningen visar
     * sidvisningar med växeln avstängd. Att räkna bara avstängningen kräver
     * frontendändring (utanför rutan).
     */
    public const ITEM_INCLUDE_CHILDREN_OFF = 'item.include_children_off';

    public const ITEM_CREATE_CHILD = 'item.create_child';

    /*
     * Kom igång-centrets egen användning ([[ADR-0118 Kom igång-centret]] § 10).
     * Framsteget räknas som en trappa 0–8 i stället för en rad per person, så
     * mätningen visar hur långt besökarna kommit utan att något sparas om dem.
     */
    public const GETTING_STARTED_PROGRESS_0 = 'getting_started.progress.0';

    public const GETTING_STARTED_PROGRESS_1 = 'getting_started.progress.1';

    public const GETTING_STARTED_PROGRESS_2 = 'getting_started.progress.2';

    public const GETTING_STARTED_PROGRESS_3 = 'getting_started.progress.3';

    public const GETTING_STARTED_PROGRESS_4 = 'getting_started.progress.4';

    public const GETTING_STARTED_PROGRESS_5 = 'getting_started.progress.5';

    public const GETTING_STARTED_PROGRESS_6 = 'getting_started.progress.6';

    public const GETTING_STARTED_PROGRESS_7 = 'getting_started.progress.7';

    public const GETTING_STARTED_PROGRESS_8 = 'getting_started.progress.8';

    /** En knapp per `do`-steg, med stegets egen nyckel i namnet. */
    public const GETTING_STARTED_CTA_CREATE_CONTAINER = 'getting_started.cta.create_container';

    public const GETTING_STARTED_CTA_ADD_ITEM = 'getting_started.cta.add_item';

    public const GETTING_STARTED_CTA_UPLOAD_DOCUMENT = 'getting_started.cta.upload_document';

    public const GETTING_STARTED_CTA_CREATE_TASK = 'getting_started.cta.create_task';

    public const GETTING_STARTED_CTA_ADD_FIELD = 'getting_started.cta.add_field';

    public const GETTING_STARTED_CTA_SECURE_ACCOUNT = 'getting_started.cta.secure_account';

    public const GETTING_STARTED_CTA_SHARE_CONTAINER = 'getting_started.cta.share_container';

    public const GETTING_STARTED_CTA_CONNECT_AGENT = 'getting_started.cta.connect_agent';

    public const GETTING_STARTED_DISMISS = 'getting_started.dismiss';

    public const GETTING_STARTED_REOPEN = 'getting_started.reopen';

    public const GETTING_STARTED_VERIFY_FAILED = 'getting_started.verify_failed';

    /**
     * Trappan i ordning; indexet ÄR antalet klara steg.
     *
     * @var list<string>
     */
    private const GETTING_STARTED_PROGRESS = [
        self::GETTING_STARTED_PROGRESS_0,
        self::GETTING_STARTED_PROGRESS_1,
        self::GETTING_STARTED_PROGRESS_2,
        self::GETTING_STARTED_PROGRESS_3,
        self::GETTING_STARTED_PROGRESS_4,
        self::GETTING_STARTED_PROGRESS_5,
        self::GETTING_STARTED_PROGRESS_6,
        self::GETTING_STARTED_PROGRESS_7,
        self::GETTING_STARTED_PROGRESS_8,
    ];

    /**
     * De åtta `do`-stegens nycklar → knappens namn.
     *
     * @var array<string, string>
     */
    private const GETTING_STARTED_CTA = [
        'create_container' => self::GETTING_STARTED_CTA_CREATE_CONTAINER,
        'add_item' => self::GETTING_STARTED_CTA_ADD_ITEM,
        'upload_document' => self::GETTING_STARTED_CTA_UPLOAD_DOCUMENT,
        'create_task' => self::GETTING_STARTED_CTA_CREATE_TASK,
        'add_field' => self::GETTING_STARTED_CTA_ADD_FIELD,
        'secure_account' => self::GETTING_STARTED_CTA_SECURE_ACCOUNT,
        'share_container' => self::GETTING_STARTED_CTA_SHARE_CONTAINER,
        'connect_agent' => self::GETTING_STARTED_CTA_CONNECT_AGENT,
    ];

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::TASK_QUICK_CREATE,
            self::TASK_FORM_CREATE,
            self::ATTACHMENT_UPLOAD,
            self::ATTACHMENT_MOVE,
            self::ATTACHMENT_COPY,
            self::ATTACHMENT_TO_INBOX,
            self::COST_CREATE,
            self::ITEM_INCLUDE_CHILDREN_OFF,
            self::ITEM_CREATE_CHILD,
            ...self::GETTING_STARTED_PROGRESS,
            ...array_values(self::GETTING_STARTED_CTA),
            self::GETTING_STARTED_DISMISS,
            self::GETTING_STARTED_REOPEN,
            self::GETTING_STARTED_VERIFY_FAILED,
        ];
    }

    /**
     * Namnet för ett framsteg med `$completed` klara steg. Fler klara steg än
     * de åtta `do`-stegen finns inte, och en siffra utanför trappan är ett
     * programmeringsfel — samma grind som `CountFeatureUse::handle()`.
     */
    public static function forProgress(int $completed): string
    {
        if (! array_key_exists($completed, self::GETTING_STARTED_PROGRESS)) {
            throw new InvalidArgumentException("Okänt framsteg [{$completed}]; trappan är 0–8.");
        }

        return self::GETTING_STARTED_PROGRESS[$completed];
    }

    /**
     * Knappens namn för ett `do`-steg. En nyckel som inte är ett `do`-steg
     * kastar: bara de åtta knapparna räknas.
     */
    public static function forCta(string $key): string
    {
        if (! array_key_exists($key, self::GETTING_STARTED_CTA)) {
            throw new InvalidArgumentException("Okänt kom igång-steg [{$key}]; knapparna finns bara för `do`-stegen.");
        }

        return self::GETTING_STARTED_CTA[$key];
    }

    /**
     * Snabbraden skickar bara titel, återkomsttyp och lista; formuläret skickar
     * fler fält. Skillnaden läses ur de validerade fälten, eftersom ytan
     * (resources/**) inte bär någon egen markör. Samma regel gäller webben och
     * API:et. Fält med värdet null räknas inte (en klient som skickar
     * `notes: null` är fortfarande snabbrad). Ett nytt valfritt fält i
     * snabbraden kräver att listan här uppdateras.
     *
     * @param  array<string, mixed>  $validated
     */
    public static function forTaskCreate(array $validated): string
    {
        $extra = array_diff(array_keys(array_filter($validated, fn ($v) => $v !== null)), ['title', 'recurrence_type', 'gtd_list']);

        return $extra === [] ? self::TASK_QUICK_CREATE : self::TASK_FORM_CREATE;
    }
}
