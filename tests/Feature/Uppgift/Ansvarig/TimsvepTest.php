<?php

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Schedule\ListAssignableUsers;
use App\Actions\Schedule\ReleaseUnreachableAssignees;
use App\Console\ReleasesUnreachableAssignees;
use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

use function Pest\Laravel\artisan;

/*
 * Issue 2309 · M149 · Timsvepet över ansvariga som tappat `write` — se
 * App\Console\ReleasesUnreachableAssignees och
 * [[ADR-0123 Ansvarig för en uppgift]] § 8.
 *
 * Svepet är skyddsnätet för det ingen action ser, främst en gästrad vars
 * `expires_at` passerats. Det går över containrar med minst ett schema med
 * en ansvarig, i bitar om 100, och ett fel i en container stoppar inte de
 * andra — felet loggas som `assignee_release.failed` med containerns ULID.
 *
 * kontoMedMedlem() är den delade hjälparen i
 * tests/Support/Testhjalpare.php. svepGrund(), svepAccess() och svepSchema()
 * är filens egna.
 */

/**
 * Ett ägarkonto med en person, en container och ett item.
 *
 * @return array{0: Account, 1: User, 2: Container, 3: Item}
 */
function svepGrund(): array
{
    [$account, $owner] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create();

    return [$account, $owner, $container, $item];
}

function svepAccess(Container $container, User $grantee, string $level, string $kind, ?Carbon $expiresAt = null): ContainerAccess
{
    return ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => null,
        'grantee_type' => 'user',
        'grantee_id' => $grantee->id,
        'level' => $level,
        'kind' => $kind,
        'expires_at' => $expiresAt,
        'revoked_at' => null,
        'granted_by_user_id' => User::factory()->create()->id,
    ]);
}

function svepSchema(Item $item, User $assignee): Schedule
{
    return Schedule::factory()->for($item, 'item')->create([
        'assignee_user_id' => $assignee->id,
    ]);
}

it('svepet nollställer en gäst vars expires_at passerats', function () {
    [, , $container, $item] = svepGrund();

    $gäst = User::factory()->create();
    svepAccess($container, $gäst, 'write', 'guest', expiresAt: now()->subMinute());
    $schema = svepSchema($item, $gäst);

    app(ReleasesUnreachableAssignees::class)->handle();

    expect($schema->fresh()->assignee_user_id)->toBeNull();
});

it('svepet lämnar en giltig ansvarig kvar', function () {
    [, $owner, $container, $item] = svepGrund();

    $giltig = User::factory()->create();
    svepAccess($container, $giltig, 'write', 'member');
    $schema = svepSchema($item, $giltig);

    $ägd = svepSchema($item, $owner);

    app(ReleasesUnreachableAssignees::class)->handle();

    expect($schema->fresh()->assignee_user_id)->toBe($giltig->id)
        ->and($ägd->fresh()->assignee_user_id)->toBe($owner->id);
});

it('ett fel i en container hindrar inte nästa', function () {
    // Den trasiga containern skapas först, så svepets ordning (id stigande)
    // träffar den före den friska.
    [, , $trasigContainer, $trasigtItem] = svepGrund();
    $gästTrasig = User::factory()->create();
    svepAccess($trasigContainer, $gästTrasig, 'write', 'guest', expiresAt: now()->subMinute());
    $trasigtSchema = svepSchema($trasigtItem, $gästTrasig);

    [, , $friskContainer, $frisktItem] = svepGrund();
    $gästFrisk = User::factory()->create();
    svepAccess($friskContainer, $gästFrisk, 'write', 'guest', expiresAt: now()->subMinute());
    $frisktSchema = svepSchema($frisktItem, $gästFrisk);

    $svep = new class(app(ListAssignableUsers::class), app(RecordAuditEvent::class), $trasigContainer->id) extends ReleaseUnreachableAssignees
    {
        public function __construct(
            ListAssignableUsers $assignableUsers,
            RecordAuditEvent $recordAuditEvent,
            private readonly int $trasigContainerId,
        ) {
            parent::__construct($assignableUsers, $recordAuditEvent);
        }

        public function handle(Container $container): int
        {
            if ((int) $container->id === $this->trasigContainerId) {
                throw new RuntimeException('trasig container');
            }

            return parent::handle($container);
        }
    };

    app()->instance(ReleaseUnreachableAssignees::class, $svep);
    $logg = Log::spy();

    app(ReleasesUnreachableAssignees::class)->handle();

    $logg->shouldHaveReceived('warning')
        ->withArgs(fn (string $meddelande, array $kontext): bool => $meddelande === 'assignee_release.failed'
            && ($kontext['container_ulid'] ?? null) === $trasigContainer->ulid)
        ->once();

    expect($trasigtSchema->fresh()->assignee_user_id)->toBe($gästTrasig->id)
        ->and($frisktSchema->fresh()->assignee_user_id)->toBeNull();
});

it('schemaläggs med Schedule::call en gång i timmen', function () {
    // artisan(...) tvingar konsol-kerneln att bootstrapas, vilket i sin tur
    // laddar routes/console.php — samma grepp som i
    // tests/Feature/Auth/GallraSessionerTest.php.
    artisan('inspire');

    $händelse = collect(app(ConsoleSchedule::class)->events())
        ->first(fn ($event) => $event->description === 'release-unreachable-assignees');

    expect($händelse)->not->toBeNull()
        ->and($händelse->getExpression())->toBe('0 * * * *')
        // Schemalagd som en closure (Schedule::call), inte som ett
        // Artisan-kommando — se AGENTS.md § Subprocesser i driftmiljön.
        ->and($händelse)->toBeInstanceOf(CallbackEvent::class);
});
