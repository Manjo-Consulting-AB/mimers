<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\ScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Regeln för återkommande underhåll — se [[Scheman och uppgifter]] §
 * schedule och [[ADR-0005 Schema och förekomst]]. Ett item har noll eller
 * flera scheman; förekomsten (den enskilda gången) är en rad i
 * `schedule_occurrence` (issue 22a).
 *
 * `item_id` är medvetet UTESLUTEN ur `#[Fillable]` — sätts explicit på
 * modellinstansen i App\Http\Controllers\Api\ScheduleController efter att
 * itemet lästs från rutten, aldrig via massildelning. Samma mönster som
 * Item gör med `container_id`.
 *
 * `default_gtd_list` är däremot MED i `#[Fillable]` (M26 · issue 235): det är
 * ett av schemats egna fält, och PATCH-rutten skriver det genom kontrollerns
 * `fill()`. Ett nytt schema har inget förval — kolumnen är NULLBAR utan
 * kolumnförval — och modellen sätter därför inget attributförval för den.
 *
 * Inga förekomster skapas här — den enda vägen in är
 * App\Actions\Schedule\OpenNextOccurrence (issue 22 § Beslut 3).
 */
#[Fillable(['title', 'notes', 'recurrence_type', 'interval_unit', 'interval_count', 'anchor_date', 'lead_days', 'is_active', 'default_gtd_list', 'assignee_user_id'])]
#[RouteKey('ulid')]
class Schedule extends Model
{
    /** @use HasFactory<ScheduleFactory> */
    use HasFactory, HasUlid, SoftDeletes;

    /**
     * De giltiga värdena för `recurrence_type`, se migrationens CHECK-villkor
     * och [[Scheman och uppgifter]] § De två återkommandetyperna. Delas
     * mellan FormRequests (App\Http\Requests\Schedule) och ScheduleFactory
     * så listan bara underhålls på ett ställe — samma mönster som
     * Container::KINDS.
     *
     * @var list<string>
     */
    public const RECURRENCE_TYPES = ['none', 'fixed', 'interval'];

    /**
     * De giltiga värdena för `interval_unit`, se migrationens CHECK-villkor.
     *
     * @var list<string>
     */
    public const INTERVAL_UNITS = ['day', 'week', 'month', 'year'];

    /**
     * De listor ett schema får bära som förval, se migrationens CHECK-villkor
     * och [[ADR-0052 Uppgifternas listor och uppgifter utan datum]] § 2.
     * `waiting` blir aldrig förval — att vänta gäller en enskild gång, inte
     * regeln (ADR-0054 § 5: väljs *Waiting* blir förvalet `next`).
     *
     * Ett schema som ligger i inboxen har `default_gtd_list = null`: dess
     * förekomster är obearbetade och har ingen lista förrän uppgiften
     * bearbetats ([[ADR-0054 Inboxen]] § 5 och 6).
     *
     * @var list<string>
     */
    public const DEFAULT_GTD_LISTS = [ScheduleOccurrence::GTD_NEXT, ScheduleOccurrence::GTD_SOMEDAY];

    /**
     * Tabellen heter `schedule`, inte Eloquents standardplural `schedules`.
     */
    protected $table = 'schedule';

    /**
     * Modellens standardvärden, speglar kolumnernas DEFAULT i migrationen.
     * En ny modell som skapas utan `lead_days`/`is_active` i kroppen bär dem
     * direkt — annars läser ScheduleResource null ur den osparade modellen
     * trots att databasen skulle ha satt defaultvärdena.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'lead_days' => 0,
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * `anchor_date` är en DATE-kolumn, castad till datum och serialiserad med
     * `toDateString()` ("2027-05-05") — aldrig `toIso8601String()`, ett
     * förfallodatum har ingen tidszon (issue 21 § Beslut 8).
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anchor_date' => 'date',
            'interval_count' => 'integer',
            'lead_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Itemet schemat hör till — exakt ett, schemat sätts alltid via
     * App\Models\Item::schedules() (eller direkt på item_id) och byter aldrig
     * item. Itemet i sin tur byter aldrig container (issue 21 § Beslut 3),
     * så containern härleds alltid ur itemet.
     *
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Den ansvarige — en person, aldrig ett konto eller en agent, se
     * [[ADR-0123 Ansvarig för en uppgift]] § 1 och 3. `NULL` betyder att
     * uppgiften saknar ansvarig och att påminnelserna går till alla som kan
     * bocka av den (§ 7). Fältet sitter på schemat och följer därför med
     * nästa förekomst av en återkommande uppgift (§ 2).
     *
     * Relationen läses av App\Actions\Schedule\ReleaseUnreachableAssignees
     * och, från issue 691 och framåt, av API:et och notiserna.
     *
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }

    /**
     * Schemats förekomster — den öppna plus historiken (issue 22a). Det är
     * DEN relationen listningen i
     * App\Http\Controllers\Api\ScheduleOccurrenceController::index() går
     * genom, sorterad `due_at` fallande där. En förekomst skapas aldrig här:
     * den enda vägen in är App\Actions\Schedule\OpenNextOccurrence.
     *
     * @return HasMany<ScheduleOccurrence, $this>
     */
    public function occurrences(): HasMany
    {
        return $this->hasMany(ScheduleOccurrence::class);
    }

    /**
     * Schemats AKTIVA förekomst — den som förfaller härnäst, om schemat har
     * en. Namnet står kvar: "öppen" betyder *inte stängd*, alltså `open` eller
     * `in_progress` ([[ADR-0052 Uppgifternas listor och uppgifter utan
     * datum]] § 1). Invarianterna (issue 22 § Beslut 7) garanterar högst en;
     * är det ingen alls returnerar relationen null. Läsningen "saknar schemat
     * en aktiv förekomst?" i App\Http\Controllers\Api\ScheduleController går
     * genom relationens existens.
     *
     * @return HasOne<ScheduleOccurrence, $this>
     */
    public function openOccurrence(): HasOne
    {
        return $this->hasOne(ScheduleOccurrence::class)->active();
    }

    /**
     * Scheman det här schemat BEROR PÅ — de som måste vara avklarade innan
     * det här kan göras, se [[Scheman och uppgifter]] § occurrence_dependency
     * och issue 23. Riktningen är den lagrade: raden i `schedule_dependency`
     * har `schedule_id` = det här schemat och `depends_on_schedule_id` =
     * motparten (§ Beslut 2). Mjukraderade motparter filtreras bort av
     * SoftDeletes globala scope genom relationen.
     *
     * Relationen läggs här för 23b (arvet till förekomsterna) och 24
     * (filtreringen); 23a bygger tabellen, ytan och cykelkontrollen och
     * läser raderna direkt via App\Models\ScheduleDependency.
     *
     * @return BelongsToMany<Schedule, $this>
     */
    public function dependsOn(): BelongsToMany
    {
        return $this->belongsToMany(Schedule::class, 'schedule_dependency', 'schedule_id', 'depends_on_schedule_id');
    }

    /**
     * Scheman som BEROR PÅ det här schemat — omvänt mot dependsOn(). Arvet i
     * 23b och todo-filtreringen i 24 behöver båda riktningarna: "vad väntar
     * på det här schemat?". Själva cykelkontrollen i 23a läser raderna direkt
     * via App\Models\ScheduleDependency och använder inte de här relationerna.
     *
     * @return BelongsToMany<Schedule, $this>
     */
    public function dependents(): BelongsToMany
    {
        return $this->belongsToMany(Schedule::class, 'schedule_dependency', 'depends_on_schedule_id', 'schedule_id');
    }
}
