<?php

// Notisklockan (de övre nycklarna) och sidan Inkorg (`page`).
return [
    'label' => 'Notiser',
    'empty' => 'Inget nytt.',
    'clear' => 'Rensa',

    'task' => [
        'due' => ':title på :item — :date',
        'overdue' => ':title på :item — :date',
        'assigned' => ':assigned_by gjorde dig ansvarig för :title på :item',
    ],
    'loan' => [
        'due' => ':borrower lånar :item — :date',
    ],
    'quota' => [
        'warning' => ':percent % av lagringen används',
    ],
    'versioning' => [
        'skipped' => 'Lagringen är full – inga nya versioner av :container sparas',
    ],
    'transfer' => [
        'requested' => 'Du har blivit erbjuden :container',
    ],
    'access' => [
        'left' => ':person har lämnat containern ”:container”',
    ],
    'release' => [
        'published' => 'Mimers :version är ute. Se vad som är nytt.',
    ],
    'binder' => [
        'ready' => 'Din PDF-pärm för :container är klar',
        'ready_item' => 'Din PDF-pärm för :item är klar',
    ],
    'account_export' => [
        'ready' => 'Din kontoexport är klar',
    ],
    'trusted_contact' => [
        'requested' => ':contact har begärt åtkomst till :account',
    ],
    'family' => [
        'membership_ended' => 'Du ingår inte längre i någon familjeplan',
    ],

    'invitation' => [
        'received' => ':inviter har bjudit in dig till :container',
    ],

    'account' => [
        'inactive' => 'Ditt konto har inte använts på :months månader – det stängs :close_at',
        'downgrade_warning' => 'Ditt konto är skrivskyddat – filer och objekt i dina egna containrar kan raderas',
        'containers_paused' => 'Några av dina containrar vilar',
        'containers_pausing' => 'Din tid med Pro tar snart slut, och några containrar kommer att vila',
    ],

    'subscription' => [
        'renewing' => 'Ditt abonnemang på :plan förnyas :date',
        'payment_failed' => 'Din betalning gick inte igenom',
    ],

    'container' => [
        'deleted' => ':container har tagits bort',
        'paused' => ':container vilar',
        'content_moving' => 'Det som ett nedgraderat konto har lagt till i :container håller på att flyttas till din lagring',
        'deletion_ahead' => 'En container som du har åtkomst till tas bort om tre månader',
    ],

    'agent' => [
        'connected' => ':client har anslutits som agent',
        'deleted' => ':agent tog bort :total saker',
        'deleted_one' => ':agent tog bort 1 sak',
        'access_lost' => 'Dina agenter når inte längre containrarna som ägs av :owner',
    ],

    'page' => [
        'title' => 'Inkorg',
        'heading' => 'Inkorg',

        'tasks_heading' => 'Uppgifter (:count)',
        'empty_tasks' => 'Inget att bearbeta.',
        'attachments_heading' => 'Filer (:count)',
        'empty_attachments' => 'Inga filer här.',

        'capture' => [
            'task_label' => 'Ny uppgift',
            'task_placeholder' => 'Vad behöver göras?',
            'task_submit' => 'Lägg till uppgift',
            'files_label' => 'Lägg till filer',
            'files_drop' => 'Dra och släpp filer här eller välj filer',
            'files_browse' => 'Välj filer',
            'files_hint' => 'Dokument och bilder. Välj en eller flera.',
            'files_submit' => 'Lägg till filer',
            'files_selected' => ':count filer valda',
            'files_selected_one' => '1 fil vald',
        ],

        // Talet och `to_process` läses ihop: *3 uppgifter att bearbeta*.
        'stats' => [
            'tasks' => ':count uppgifter',
            'tasks_one' => '1 uppgift',
            'files' => ':count filer',
            'files_one' => '1 fil',
            'total' => ':count',
            'to_process' => 'att bearbeta',
        ],

        'added' => 'Tillagd :date',

        'process' => 'Bearbeta…',
        'process_heading' => 'Var hör den hemma?',
        'process_confirm' => 'Bearbeta',

        'move_selected' => 'Flytta valda…',
        'selected_count' => 'Valda: :count',
        'move_heading' => 'Var hör filerna hemma?',
        'move_confirm' => 'Flytta',
        'move_error' => 'Det gick inte att flytta filerna.',

        'delete' => 'Ta bort',
        'delete_selected' => 'Ta bort valda',
        'delete_confirm' => 'Ta bort den?',
        'delete_selected_confirm' => 'Ta bort de valda filerna?',

        'row_menu' => 'Åtgärder',

        'delete_error' => 'Det gick inte att ta bort.',
    ],
];
