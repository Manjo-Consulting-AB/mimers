<?php

// rott-pa-basen: issue 77b — ordbyte i prosa (kommentar och testnamn), ingen kodändring; bas och head delar applikationskod.

use App\Actions\Account\DeleteAccount;
use App\Actions\Attachment\PurgeAttachment;
use App\Actions\Trash\PurgeContainer;
use App\Actions\Trash\PurgeContent;
use App\Console\DeletesDormantAccounts;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\ContainerTemplate;
use App\Models\FamilyMember;
use App\Models\Invitation;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Notification as NotificationModel;
use App\Models\Plan;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use App\Models\SecurityLog;
use App\Models\StoredFile;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use function Pest\Laravel\artisan;

/*
 * Issue 29 · Kontolivscykeln, sista steget — raderingen vid 18 månader,
 * 29b. Se App\Console\DeletesDormantAccounts,
 * App\Actions\Account\DeleteAccount, [[Planer och kvoter]] § Kontolivscykel,
 * [[ADR-0009 Kvoter och livscykel]] och config/konton.php.
 *
 * 29a byggde aktivitetsdefinitionen, påminnelsen och stängningen; det här
 * testet täcker raderingen och — det som är själva poängen — de villkor som
 * avgör om ett konto får raderas: aktiv prenumeration (Beslut 2) och den
 * rättsliga spärren. Innehåll i främmande containers spärrar inte (issue
 * 143), och sedan issue 1237 spärrar inte heller delade containrar: kontot
 * raderas oavsett medlemmar, och medlemmarna får `container.deleted` med
 * skälet `account_inactive` ([[ADR-0045 Radering av konto och person]]
 * § Uppföljning 2026-11-14).
 *
 * Jobbets `handle()` anropas direkt, precis som AdvancesAccountLifecycle
 * testas i LivscykelTest. Tiden styrs med Carbon::setTestNow() — gränserna
 * är månader. De flesta tester bygger ett "vilande" konto: skapat och stängt
 * för inaktivitet 2024-06-01, kört 2026-09-04, då det legat orört i 27
 * månader. Fabriken sätter `last_active_at` till now(), så en medlem skapad
 * under en fryst tidpunkt har legat stilla sedan dess.
 *
 * Hjälpfunktionerna har prefixet kontoradering* för att inte krocka med de
 * globala hjälparna i andra Feature-filer (livscykel* i LivscykelTest,
 * gallring* i Trash, radering* i Kvot).
 */

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto, skapat vid den tidpunkt Carbon::setTestNow() står på.
 */
function kontoraderingKonto(): Account
{
    return Account::factory()->create();
}

/**
 * En medlem på kontot, skapad vid den tidpunkt Carbon::setTestNow() står
 * på — `last_active_at` sätts därmed av fabriken till samma now(). Vill du
 * att aktiviteten ska ligga någon annanstans anger du det uttryckligen.
 */
function kontoraderingMedlem(Account $konto, ?Carbon $senasteAktivitet = null, string $roll = 'owner'): User
{
    $medlem = User::factory()->create(
        $senasteAktivitet !== null ? ['last_active_at' => $senasteAktivitet] : [],
    );

    $konto->users()->attach($medlem, ['role' => $roll]);

    return $medlem;
}

/**
 * Ett "vilande" konto: skapat 2024-06-01 med en medlem och direkt stängt för
 * inaktivitet. Kör jobbet med Carbon::setTestNow('2026-09-04 ...') — då har
 * kontot legat orört i 27 månader och passerat alla tre stegen.
 *
 * @return array{0: Account, 1: User}
 */
function kontoraderingVilande(): array
{
    Carbon::setTestNow('2024-06-01 12:00:00');

    $konto = kontoraderingKonto();
    $medlem = kontoraderingMedlem($konto);
    $konto->update(['status' => 'closed', 'read_only_reason' => 'inactivity']);

    return [$konto, $medlem];
}

function kontoraderingContainer(Account $konto): Container
{
    return Container::factory()->for($konto, 'account')->create();
}

function kontoraderingItem(Container $container, Account $konto, User $medlem, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create(array_merge([
        'created_by_user_id' => $medlem->id,
        'created_by_account_id' => $konto->id,
    ], $attribut));
}

function kontoraderingBilaga(Item $item, Account $konto, User $medlem, array $attribut = []): Attachment
{
    return Attachment::factory()->for($item, 'item')->create(array_merge([
        'uploaded_by_user_id' => $medlem->id,
        'billed_account_id' => $konto->id,
    ], $attribut));
}

/**
 * Kör raderingsjobbet precis som schemaläggningen gör. Ett eget
 * DeleteAccount kan skickas in för att simulera ett fallerande konto.
 */
function kontoraderingKör(?DeleteAccount $deleteAccount = null): void
{
    $purgeContent = new PurgeContent(new PurgeAttachment);
    $deleteAccount ??= new DeleteAccount(new PurgeContainer($purgeContent));

    (new DeletesDormantAccounts($deleteAccount))->handle();
}

/**
 * En person med ett eget personkonto — mottagaren av `container.deleted` när
 * ett konto hon har åtkomst till raderas. Personkontot behövs för att
 * notisraden ska bära mottagarens `account_id`, inte det raderade kontots:
 * uppslaget är App\Support\Account\ActingAccount:s, samma som i
 * ContainerRaderadNotisTest.
 *
 * @return array{0: User, 1: Account}
 */
function kontoraderingMottagare(): array
{
    $person = User::factory()->create();
    $personkonto = Account::factory()->create(['type' => 'personal']);
    $personkonto->users()->attach($person, ['role' => 'owner']);

    return [$person, $personkonto];
}

/**
 * @return Collection<int, NotificationModel>
 */
function kontoraderingNotiser(): Collection
{
    return NotificationModel::query()
        ->where('type', NotificationModel::TYPE_CONTAINER_DELETED)
        ->orderBy('id')
        ->get();
}

it('ett konto med en delad container raderas efter arton månader', function () {
    [$konto] = kontoraderingVilande();
    $container = kontoraderingContainer($konto);

    [$mottagare, $personkonto] = kontoraderingMottagare();
    beviljaAccess($container, $mottagare, 'read', 'member');

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    // Delade containrar spärrar inte längre (ADR-0045 § Uppföljning
    // 2026-11-14): kontot och containern raderas, och medlemmen förlorar
    // åtkomsten.
    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    expect(Container::withTrashed()->whereKey($container->id)->exists())->toBeFalse();
    expect(ContainerAccess::query()->where('container_id', $container->id)->exists())->toBeFalse();
});

it('medlemmen får container.deleted med skälet account_inactive', function () {
    [$konto] = kontoraderingVilande();
    $container = kontoraderingContainer($konto);

    [$mottagare, $personkonto] = kontoraderingMottagare();
    beviljaAccess($container, $mottagare, 'read', 'member');

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    $notis = kontoraderingNotiser()->sole();

    expect($notis->user_id)->toBe($mottagare->id)
        ->and($notis->account_id)->toBe($personkonto->id)
        ->and($notis->container_id)->toBeNull()
        ->and($notis->payload)->toBe([
            'container' => $container->name,
            'reason' => DeleteAccount::REASON_ACCOUNT_INACTIVE,
        ]);
});

it('ingen blockering loggas för ett konto med delade containrar', function () {
    [$konto] = kontoraderingVilande();
    $container = kontoraderingContainer($konto);

    [$mottagare] = kontoraderingMottagare();
    beviljaAccess($container, $mottagare, 'read', 'member');

    Carbon::setTestNow('2026-09-04 12:00:00');

    /** @var list<string> $meddelanden */
    $meddelanden = [];
    Log::listen(function ($händelse) use (&$meddelanden): void {
        if ($händelse->level === 'warning') {
            $meddelanden[] = $händelse->message;
        }
    });

    kontoraderingKör();

    // Loggraden `shared_container` är borta (issue 1237). En körning som
    // raderar kontot loggar `account.deleted` och aldrig en blockering.
    expect($meddelanden)->toContain('account.deleted');
    expect($meddelanden)->not->toContain('account.deletion_blocked');
});

it('ett konto med en delad container raderas med alla sina containers', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $delad = kontoraderingContainer($konto);
    $annatKonto = Account::factory()->create();

    ContainerAccess::factory()->for($delad, 'container')->create([
        'grantee_type' => 'account',
        'grantee_id' => $annatKonto->id,
        'level' => 'write',
        'kind' => 'managed',
        'granted_by_user_id' => $medlem->id,
    ]);

    // En container utan medlemmar — den raderas också (ADR-0045
    // § Uppföljning 2026-11-14: hela kontot följer med).
    $ensam = kontoraderingContainer($konto);
    $item = kontoraderingItem($ensam, $konto, $medlem);
    $bilaga = kontoraderingBilaga($item, $konto, $medlem);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    expect(Container::withTrashed()->whereKey($delad->id)->exists())->toBeFalse();
    expect(Container::withTrashed()->whereKey($ensam->id)->exists())->toBeFalse();
    expect(Item::withTrashed()->whereKey($item->id)->exists())->toBeFalse();
    expect(Attachment::withTrashed()->whereKey($bilaga->id)->exists())->toBeFalse();
});

it('en obesvarad inbjudan hindrar inte raderingen', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $container = kontoraderingContainer($konto);

    Invitation::factory()->for($container, 'container')->create([
        'status' => 'pending',
        'expires_at' => Carbon::parse('2026-09-10 12:00:00'),
        'invited_by_user_id' => $medlem->id,
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    // Inbjudan har ingen mottagare med konto och ger ingen notis — den
    // försvinner med containern.
    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    expect(Invitation::query()->where('container_id', $container->id)->exists())->toBeFalse();
    expect(kontoraderingNotiser())->toHaveCount(0);
});

it('en återkallad åtkomst hindrar inte raderingen', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $container = kontoraderingContainer($konto);
    $annatKonto = Account::factory()->create();

    ContainerAccess::factory()->for($container, 'container')->create([
        'grantee_type' => 'account',
        'grantee_id' => $annatKonto->id,
        'level' => 'write',
        'kind' => 'managed',
        'granted_by_user_id' => $medlem->id,
        'revoked_at' => Carbon::parse('2025-01-01 12:00:00'),
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    expect(Container::withTrashed()->whereKey($container->id)->exists())->toBeFalse();

    // En återkallad åtkomst ger ingen notis: mottagaren räknas ur GILTIGA
    // åtkomster.
    expect(kontoraderingNotiser())->toHaveCount(0);
});

it('en mjukraderad container raderas också, och medlemmen får notis', function () {
    [$konto] = kontoraderingVilande();
    $container = kontoraderingContainer($konto);

    [$mottagare] = kontoraderingMottagare();
    beviljaAccess($container, $mottagare, 'read', 'member');

    // En soft delete återkallar inte container_access — den sätter bara
    // `deleted_at` på container-raden. Containern gallras med withTrashed()
    // och medlemmen förlorar åtkomsten, precis som för en levande container.
    $container->delete();

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    expect(Container::withTrashed()->whereKey($container->id)->exists())->toBeFalse();

    $notis = kontoraderingNotiser()->sole();
    expect($notis->user_id)->toBe($mottagare->id)
        ->and($notis->payload['reason'])->toBe(DeleteAccount::REASON_ACCOUNT_INACTIVE);
});

it('ett konto med aktiv prenumeration raderas aldrig', function () {
    [$konto] = kontoraderingVilande();

    // Slutet ligger EFTER körningen: en `active`-rad bär sin plan bara före
    // `current_period_end` (issue 265 § Beslut 1). Ett Pro som löpt ut
    // undantar inte, se UtgangenPrenumerationTest.
    Subscription::factory()->create([
        'account_id' => $konto->id,
        'status' => 'active',
        'current_period_end' => Carbon::parse('2027-06-01 12:00:00'),
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue();
});

it('en inaktiv medlem i en familj med aktuell prenumeration raderas aldrig', function () {
    [$medlemsKonto] = kontoraderingVilande();

    $betalare = Account::factory()->create();
    Subscription::factory()
        ->for($betalare, 'account')
        ->for(Plan::query()->where('code', 'pro_plus')->firstOrFail(), 'plan')
        ->create(['current_period_end' => Carbon::parse('2027-06-01 12:00:00')]);
    FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($medlemsKonto, 'account')
        ->create();

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($medlemsKonto->id)->exists())->toBeTrue();
});

it('raderingen av betalarens konto avslutar familjens medlemskap med account_deleted', function () {
    [$betalare] = kontoraderingVilande();
    $medlemsKonto = Account::factory()->create();
    $rad = FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($medlemsKonto, 'account')
        ->create();

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($betalare->id)->exists())->toBeFalse()
        ->and(Account::query()->whereKey($medlemsKonto->id)->exists())->toBeTrue()
        ->and(FamilyMember::query()->whereKey($rad->id)->exists())->toBeFalse();

    $logg = SecurityLog::query()
        ->where('action', SecurityLog::ACTION_FAMILY_MEMBER_LEFT)
        ->sole();

    expect($logg->account_id)->toBe($betalare->id)
        ->and($logg->meta['reason'])->toBe('account_deleted')
        ->and($logg->meta['member'])->toBe($rad->ulid)
        ->and($logg->meta['payer'])->toBe($betalare->ulid);
});

it('raderingen av en medlems konto avslutar medlemskapet med account_deleted', function () {
    [$medlemsKonto] = kontoraderingVilande();

    $betalare = Account::factory()->create();
    Subscription::factory()
        ->for($betalare, 'account')
        ->for(Plan::query()->where('code', 'pro_plus')->firstOrFail(), 'plan')
        ->create(['status' => 'cancelled', 'current_period_end' => Carbon::parse('2027-06-01 12:00:00')]);
    $rad = FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($medlemsKonto, 'account')
        ->create();

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($medlemsKonto->id)->exists())->toBeFalse()
        ->and(Account::query()->whereKey($betalare->id)->exists())->toBeTrue()
        ->and(FamilyMember::query()->whereKey($rad->id)->exists())->toBeFalse();

    $logg = SecurityLog::query()
        ->where('action', SecurityLog::ACTION_FAMILY_MEMBER_LEFT)
        ->sole();

    expect($logg->account_id)->toBe($betalare->id)
        ->and($logg->meta['reason'])->toBe('account_deleted')
        ->and($logg->meta['member'])->toBe($rad->ulid);
});

/*
 * Issue 143 · Kontoraderingen släpper innehåll i andras containers. Se
 * [[ADR-0045 Radering av konto och person]] § Beslut 1 och 2.
 *
 * Före den här issuen SPÄRRADE en bilaga kontot betalar för i en främmande
 * container raderingen (29b § Beslut 5), och ett item, en kostnadsrad eller
 * en avbockad förekomst i en främmande container fick raderingen att falla på
 * en RESTRICT-nyckel. Nu flyttas betalningsansvaret till containerns
 * ägarkonto och författarkolumnerna mot kontot nollställs — innehållet tillhör
 * containern och står kvar.
 */

it('ett konto med bilagor i en främmande container raderas, och ägaren tar över betalningen', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $agare = Account::factory()->create();
    $container = kontoraderingContainer($agare);

    // Varvet har laddat upp manualer i kundens container: itemet tillskrivs
    // kontot och bilagan debiteras kontot — men båda ligger i en container
    // kontot inte äger (ADR-0045 § Beslut 1).
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $medlem->id,
        'created_by_account_id' => $konto->id,
    ]);
    $storedFile = StoredFile::factory()->create(['byte_size' => 2048, 'reference_count' => 1]);
    $bilaga = Attachment::factory()->for($item, 'item')->create([
        'stored_file_id' => $storedFile->id,
        'uploaded_by_user_id' => $medlem->id,
        'billed_account_id' => $konto->id,
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();

    // Bilagan, itemet och containern står kvar — bara betalaren har bytts.
    $bilaga->refresh();
    expect($bilaga->billed_account_id)->toBe($agare->id);
    expect(Container::query()->whereKey($container->id)->exists())->toBeTrue();
    expect(Item::query()->whereKey($item->id)->exists())->toBeTrue();
});

/*
 * Issue 158 · [[ADR-0047 Containerns bild]] § Beslut, "Livscykeln följer
 * containern", och [[ADR-0045 Radering av konto och person]] § Uppföljning
 * 2026-09-27: en containerbild följer containern vid kontoraderingen på samma
 * sätt som en främmande itembilaga. Containern hittas i bilagans EGEN kolumn
 * — `item_id` är null — så utan den grenen hade det raderade kontot behållit
 * betalningen och blockerat raderingen på RESTRICT-nyckeln.
 */
it('kontoraderingen flyttar billed_account_id för en främmande containerbild', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $agare = Account::factory()->create();
    $container = kontoraderingContainer($agare);

    $storedFile = StoredFile::factory()->create(['byte_size' => 4096, 'reference_count' => 1]);
    $bild = Attachment::factory()->create([
        'item_id' => null,
        'container_id' => $container->id,
        'stored_file_id' => $storedFile->id,
        'filename' => 'båten.png',
        'kind' => 'image',
        'uploaded_by_user_id' => $medlem->id,
        'billed_account_id' => $konto->id,
    ]);

    $container->cover_attachment_id = $bild->id;
    $container->save();

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();

    // Bilden står kvar med containern — bara betalaren har bytts, och
    // pekaren är orörd.
    expect($bild->refresh()->billed_account_id)->toBe($agare->id);
    expect($container->refresh()->cover_attachment_id)->toBe($bild->id);
});

it('ägarkontots förbrukning ökar med exakt bilagornas byte_size', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $agare = Account::factory()->create();
    UsageCounter::factory()->create(['account_id' => $agare->id, 'storage_bytes' => 5000]);
    $container = kontoraderingContainer($agare);

    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $medlem->id,
        'created_by_account_id' => $konto->id,
    ]);

    // Två bilagor med olika stora byten: summan är det som flyttas, inte
    // antalet bilagor.
    foreach ([2048, 1024] as $byteSize) {
        $storedFile = StoredFile::factory()->create(['byte_size' => $byteSize]);
        Attachment::factory()->for($item, 'item')->create([
            'stored_file_id' => $storedFile->id,
            'uploaded_by_user_id' => $medlem->id,
            'billed_account_id' => $konto->id,
        ]);
    }

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    // 5000 + 2048 + 1024 — den befintliga förbrukningen rörs inte.
    expect((int) DB::table('usage_counter')->where('account_id', $agare->id)->value('storage_bytes'))
        ->toBe(5000 + 3072);

    // Det raderade kontots räknare städas sist i transaktionen och lämnas
    // inte kvar av flyttens avdrag.
    expect(DB::table('usage_counter')->where('account_id', $konto->id)->exists())->toBeFalse();
});

it('flytten går igenom också när ägarkontot hamnar över sin kvot', function () {
    [$konto, $medlem] = kontoraderingVilande();

    // Ägarkontot ligger på gratisplanen, och bilagan är större än hela dess
    // kvot. Kvoten kontrolleras inte vid flytten (ADR-0045 § Beslut 1):
    // ägarkontot har inte valt bilagorna och ska inte förlora dem för att
    // någon annan försvann. Nästa uppladdning nekas i stället, som vid vilken
    // överskriden kvot som helst.
    $gratis = Plan::query()->where('code', 'free')->firstOrFail();
    $gräns = (int) $gratis->limits['storage_bytes'];

    $agare = Account::factory()->create();
    Subscription::factory()->create([
        'account_id' => $agare->id,
        'plan_id' => $gratis->id,
        'status' => 'active',
    ]);

    $container = kontoraderingContainer($agare);
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $medlem->id,
        'created_by_account_id' => $konto->id,
    ]);
    $storedFile = StoredFile::factory()->create(['byte_size' => $gräns + 1]);
    Attachment::factory()->for($item, 'item')->create([
        'stored_file_id' => $storedFile->id,
        'uploaded_by_user_id' => $medlem->id,
        'billed_account_id' => $konto->id,
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();

    $förbrukning = (int) DB::table('usage_counter')->where('account_id', $agare->id)->value('storage_bytes');
    expect($förbrukning)->toBe($gräns + 1);
    expect($förbrukning)->toBeGreaterThan($gräns);
});

it('ett konto som skapat ett item, en kostnadsrad och bockat av en förekomst i en annans container raderas', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $agare = Account::factory()->create();
    $container = kontoraderingContainer($agare);

    // Före 143 föll raderingen på RESTRICT-nyckeln i den främmande
    // containern. Nu nollställs kolumnen och raden står kvar, utan avsändare
    // (ADR-0045 § Beslut 2).
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $medlem->id,
        'created_by_account_id' => $konto->id,
    ]);

    $kostnad = ItemTransaction::factory()->for($item, 'item')->create([
        'container_id' => $container->id,
        'created_by_user_id' => $medlem->id,
        'created_by_account_id' => $konto->id,
    ]);

    $schema = Schedule::factory()->for($item, 'item')->create();
    $forekomst = ScheduleOccurrence::factory()->for($schema, 'schedule')->create([
        'status' => 'completed',
        'completed_at' => now(),
        'completed_by_user_id' => $medlem->id,
        'completed_by_account_id' => $konto->id,
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();

    $item->refresh();
    expect($item->created_by_account_id)->toBeNull();

    $kostnad->refresh();
    expect($kostnad->created_by_account_id)->toBeNull();

    $forekomst->refresh();
    expect($forekomst->completed_by_account_id)->toBeNull();

    // Kolumnerna mot `user` rörs inte av kontoraderingen — en person raderas
    // i en egen fråga (issue 144).
    expect($item->created_by_user_id)->toBe($medlem->id);
    expect($kostnad->created_by_user_id)->toBe($medlem->id);
    expect($forekomst->completed_by_user_id)->toBe($medlem->id);
});

it('stored_file.reference_count ändras inte av flytten', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $agare = Account::factory()->create();
    $container = kontoraderingContainer($agare);

    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $medlem->id,
        'created_by_account_id' => $konto->id,
    ]);
    $storedFile = StoredFile::factory()->create(['byte_size' => 2048, 'reference_count' => 1, 'purge_after' => null]);
    $bilaga = Attachment::factory()->for($item, 'item')->create([
        'stored_file_id' => $storedFile->id,
        'uploaded_by_user_id' => $medlem->id,
        'billed_account_id' => $konto->id,
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    // Bilagan byter betalare men slutar inte referera bytena — det är bara
    // billed_account_id som skrivs om, aldrig stored_file-raden.
    expect($bilaga->refresh()->billed_account_id)->toBe($agare->id);
    $storedFile->refresh();
    expect($storedFile->reference_count)->toBe(1);
    expect($storedFile->purge_after)->toBeNull();
});

it('ett fel mitt i raderingen lämnar ingenting halvt', function () {
    [$konto, $medlem] = kontoraderingVilande();

    // Kontots EGEN container gallras av PurgeContainer, och den gallringen
    // ligger efter flytten i samma transaktion. Kastar den rullas flytten och
    // nollställningen tillbaka med allt annat.
    $egen = kontoraderingContainer($konto);
    $egetItem = kontoraderingItem($egen, $konto, $medlem);
    kontoraderingBilaga($egetItem, $konto, $medlem);

    $agare = Account::factory()->create();
    $container = kontoraderingContainer($agare);
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $medlem->id,
        'created_by_account_id' => $konto->id,
    ]);
    $storedFile = StoredFile::factory()->create(['byte_size' => 2048, 'reference_count' => 1]);
    $bilaga = Attachment::factory()->for($item, 'item')->create([
        'stored_file_id' => $storedFile->id,
        'uploaded_by_user_id' => $medlem->id,
        'billed_account_id' => $konto->id,
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');

    $purgeContainer = new class(new PurgeContent(new PurgeAttachment)) extends PurgeContainer
    {
        public function handle(Container $container): void
        {
            throw new RuntimeException('trasig gallring');
        }
    };

    kontoraderingKör(new DeleteAccount($purgeContainer));

    // Ingenting halvt: kontot finns, den egna containern finns, bilagan
    // betalas fortfarande av kontot och itemets författarkonto är orört.
    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue();
    expect(Container::query()->whereKey($egen->id)->exists())->toBeTrue();

    $bilaga->refresh();
    expect($bilaga->billed_account_id)->toBe($konto->id);
    expect($item->refresh()->created_by_account_id)->toBe($konto->id);
});

it('ett konto som inte är stängt raderas aldrig', function () {
    Carbon::setTestNow('2024-06-01 12:00:00');
    $aktivt = kontoraderingKonto();
    kontoraderingMedlem($aktivt);

    $readOnly = kontoraderingKonto();
    kontoraderingMedlem($readOnly);
    $readOnly->update(['status' => 'read_only', 'read_only_reason' => 'payment_failed']);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($aktivt->id)->exists())->toBeTrue();
    expect(Account::query()->whereKey($readOnly->id)->exists())->toBeTrue();
});

it('ett konto stängt av annan orsak än inaktivitet raderas aldrig', function () {
    Carbon::setTestNow('2024-06-01 12:00:00');
    $konto = kontoraderingKonto();
    kontoraderingMedlem($konto);
    $konto->update(['status' => 'closed', 'read_only_reason' => 'over_quota']);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue();
});

it('ett konto som inte passerat arton månader raderas inte', function () {
    Carbon::setTestNow('2025-06-01 12:00:00'); // femton månader före körningen
    $konto = kontoraderingKonto();
    kontoraderingMedlem($konto);
    $konto->update(['status' => 'closed', 'read_only_reason' => 'inactivity']);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue();
});

it('ett vilande ensamkonto raderas med containers, items och bilagor', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $container = kontoraderingContainer($konto);
    $item = kontoraderingItem($container, $konto, $medlem);
    $bilaga = kontoraderingBilaga($item, $konto, $medlem);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    expect(Container::withTrashed()->whereKey($container->id)->exists())->toBeFalse();
    expect(Item::withTrashed()->whereKey($item->id)->exists())->toBeFalse();
    expect(Attachment::withTrashed()->whereKey($bilaga->id)->exists())->toBeFalse();
});

it('mjukraderade containers raderas också', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $container = kontoraderingContainer($konto);
    $item = kontoraderingItem($container, $konto, $medlem);
    $container->delete();

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    expect(Container::withTrashed()->whereKey($container->id)->exists())->toBeFalse();
    expect(Item::withTrashed()->whereKey($item->id)->exists())->toBeFalse();
});

it('referensräknaren på delade byten hålls rätt', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $annatKonto = Account::factory()->create();
    $annatMedlem = kontoraderingMedlem($annatKonto);

    // Samma stored_file delas mellan en bilaga i kontots egen container och
    // en i en annan aktiv container.
    $storedFile = StoredFile::factory()->create(['reference_count' => 2]);

    $bContainer = kontoraderingContainer($konto);
    $bItem = kontoraderingItem($bContainer, $konto, $medlem);
    $bBilaga = Attachment::factory()->for($bItem, 'item')->create([
        'stored_file_id' => $storedFile->id,
        'uploaded_by_user_id' => $medlem->id,
        'billed_account_id' => $konto->id,
    ]);

    $aContainer = kontoraderingContainer($annatKonto);
    $aItem = kontoraderingItem($aContainer, $annatKonto, $annatMedlem);
    $aBilaga = Attachment::factory()->for($aItem, 'item')->create([
        'stored_file_id' => $storedFile->id,
        'uploaded_by_user_id' => $annatMedlem->id,
        'billed_account_id' => $annatKonto->id,
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    $storedFile->refresh();
    expect($storedFile->reference_count)->toBe(1);
    expect($storedFile->purge_after)->toBeNull();
    expect(Attachment::query()->whereKey($aBilaga->id)->exists())->toBeTrue();
    expect(Container::query()->whereKey($aContainer->id)->exists())->toBeTrue();
    expect(Attachment::query()->whereKey($bBilaga->id)->exists())->toBeFalse();
});

it('usage_counter, subscription och medlemskap försvinner med kontot', function () {
    [$konto, $medlem] = kontoraderingVilande();
    UsageCounter::factory()->create(['account_id' => $konto->id]);
    Subscription::factory()->create(['account_id' => $konto->id, 'status' => 'cancelled']);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    expect(DB::table('usage_counter')->where('account_id', $konto->id)->exists())->toBeFalse();
    expect(DB::table('subscription')->where('account_id', $konto->id)->exists())->toBeFalse();
    expect(DB::table('account_user')->where('account_id', $konto->id)->exists())->toBeFalse();
});

/*
 * Issue 421 · Mallarna hör till kontot och följer det i graven.
 *
 * `container_template.account_id` och `billed_account_id` är ON DELETE
 * RESTRICT, och en mjukraderad mall står kvar i tabellen — utan städningen
 * fastnar kontolivscykelns nattliga jobb på integritetsnyckeln.
 */

it('ett konto med mallar, levande och mjukraderade, raderas', function () {
    [$konto] = kontoraderingVilande();
    ContainerTemplate::factory()->forAccount($konto)->create();
    ContainerTemplate::factory()->forAccount($konto)->create()->delete();

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    expect(DB::table('container_template')->where('account_id', $konto->id)->exists())->toBeFalse();
    expect(DB::table('container_template')->where('billed_account_id', $konto->id)->exists())->toBeFalse();
});

/*
 * Issue 144 · Ägarbyten och kontoåtkomster städas när kontot raderas. Se
 * [[ADR-0045 Radering av konto och person]] § Beslut 3.
 *
 * Ägarbytesraden överlever att ett ägarbyte dras tillbaka — men inte att
 * containern gallras eller att ett av kontona raderas. `from_account_id` och
 * `to_account_id` är ON DELETE RESTRICT, och ett varv som redan lämnat över
 * en båt hade annars fällt sin egen radering för alltid.
 */

it('ett konto som varit avsändare eller mottagare i ett ägarbyte raderas', function () {
    [$konto] = kontoraderingVilande();
    $agare = Account::factory()->create();
    $container = kontoraderingContainer($agare);

    // Avsändaren: varvet har redan lämnat över båten, och raden pekar nu på
    // ett konto som raderas medan containern ägs av någon annan.
    $avsandare = skapaÄgarbyteRad($container, [
        'from_account_id' => $konto->id,
        'status' => 'accepted',
    ]);

    // Mottagaren: ett inkommande ägarbyte som avslogs.
    $mottagare = skapaÄgarbyteRad($container, [
        'from_account_id' => $agare->id,
        'to_account_id' => $konto->id,
        'status' => 'rejected',
    ]);

    // En åtkomst som getts till kontot. `grantee_id` är en identifierare utan
    // främmande nyckel, så den blockerar ingenting — men en åtkomst till ett
    // konto som inte finns ska inte ligga kvar.
    $atkomst = ContainerAccess::factory()->for($container, 'container')->create([
        'grantee_type' => 'account',
        'grantee_id' => $konto->id,
        'level' => 'read',
        'kind' => 'guest',
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse()
        ->and(DB::table('ownership_transfer')->where('id', $avsandare->id)->exists())->toBeFalse()
        ->and(DB::table('ownership_transfer')->where('id', $mottagare->id)->exists())->toBeFalse()
        ->and(ContainerAccess::query()->whereKey($atkomst->id)->exists())->toBeFalse()
        // Den främmande containern och dess ägarkonto är orörda.
        ->and(Container::query()->whereKey($container->id)->exists())->toBeTrue()
        ->and(Account::query()->whereKey($agare->id)->exists())->toBeTrue();
});

it('användarraden finns kvar', function () {
    [$konto, $medlem] = kontoraderingVilande();

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
    expect(User::query()->whereKey($medlem->id)->exists())->toBeTrue();
});

it('raderingen loggas innan den committas', function () {
    [$konto] = kontoraderingVilande();

    Carbon::setTestNow('2026-09-04 12:00:00');
    $logg = Log::spy();
    kontoraderingKör();

    $logg->shouldHaveReceived('warning')->once()->withArgs(
        fn (string $meddelande, array $kontext) => $meddelande === 'account.deleted'
            && ($kontext['account_ulid'] ?? null) === $konto->ulid,
    );
});

it('ett fallerande konto stoppar inte körningen', function () {
    Carbon::setTestNow('2024-06-01 12:00:00');
    $trasig = kontoraderingKonto();
    kontoraderingMedlem($trasig);
    $trasig->update(['name' => 'Trasig', 'status' => 'closed', 'read_only_reason' => 'inactivity']);

    $friskt = kontoraderingKonto();
    kontoraderingMedlem($friskt);
    $friskt->update(['status' => 'closed', 'read_only_reason' => 'inactivity']);

    Carbon::setTestNow('2026-09-04 12:00:00');
    $logg = Log::spy();

    $deleteAccount = new class(new PurgeContainer(new PurgeContent(new PurgeAttachment))) extends DeleteAccount
    {
        public function handle(Account $account, string $reason): void
        {
            if ($account->name === 'Trasig') {
                throw new RuntimeException('trasig konto');
            }

            parent::handle($account, $reason);
        }
    };

    kontoraderingKör($deleteAccount);

    expect(Account::query()->whereKey($trasig->id)->exists())->toBeTrue();
    expect(Account::query()->whereKey($friskt->id)->exists())->toBeFalse();
    $logg->shouldHaveReceived('error')->once()->withArgs(
        fn (string $meddelande, array $kontext) => $meddelande === 'account.deletion_failed'
            && ($kontext['account_ulid'] ?? null) === $trasig->ulid,
    );
});

it('jobbet är schemalagt dagligen med call, inte command', function () {
    // artisan(...) tvingar konsol-kerneln att bootstrapas, vilket i sin tur
    // laddar routes/console.php — den laddas annars inte under en vanlig
    // HTTP-/testrequest. "inspire" är ett ofarligt, redan existerande
    // kommando, valt bara för att trigga bootstrapet.
    artisan('inspire');

    $händelse = collect(app(ConsoleSchedule::class)->events())
        ->first(fn ($event) => $event->description === 'delete-dormant-accounts');

    expect($händelse)->not->toBeNull();
    expect($händelse->getExpression())->toBe('0 0 * * *');

    // Schemalagd som en closure (Schedule::call), inte som ett
    // Artisan-kommando — se AGENTS.md § Subprocesser i driftmiljön.
    expect($händelse->command ?? null)->toBeNull();
});

it('flytten tar också med de slängda bilagornas byten till ägarkontot', function () {
    [$konto, $medlem] = kontoraderingVilande();
    $agare = Account::factory()->create();
    UsageCounter::factory()->create(['account_id' => $agare->id, 'storage_bytes' => 5000]);
    $container = kontoraderingContainer($agare);

    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $medlem->id,
        'created_by_account_id' => $konto->id,
    ]);

    // En levande (2048) och en slängd (1024) bilaga: papperskorgen räknas i
    // kontots förbrukning (ADR-0009, uppföljning 2026-11-11), så båda flyttas.
    $levande = StoredFile::factory()->create(['byte_size' => 2048]);
    Attachment::factory()->for($item, 'item')->create([
        'stored_file_id' => $levande->id,
        'uploaded_by_user_id' => $medlem->id,
        'billed_account_id' => $konto->id,
    ]);
    $slängd = StoredFile::factory()->create(['byte_size' => 1024]);
    Attachment::factory()->for($item, 'item')->create([
        'stored_file_id' => $slängd->id,
        'uploaded_by_user_id' => $medlem->id,
        'billed_account_id' => $konto->id,
        'deleted_at' => Carbon::parse('2024-06-01 12:00:00'),
    ]);

    Carbon::setTestNow('2026-09-04 12:00:00');
    kontoraderingKör();

    expect((int) DB::table('usage_counter')->where('account_id', $agare->id)->value('storage_bytes'))
        ->toBe(5000 + 3072);
});
