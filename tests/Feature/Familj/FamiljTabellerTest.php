<?php

use App\Models\Account;
use App\Models\FamilyInvitation;
use App\Models\FamilyMember;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/*
 * M177 · Pro+ Familj · issue #2557 (tabellerna och plannyckeln). Se
 * [[ADR-0128 Pro+ Familj]] och [[Planer och kvoter]] § family_member och
 * § family_invitation.
 *
 * Varje "Klart när"-punkt har ett namngivet prov här eller i PlanTest /
 * PlanSummaryTest: schemat, kaskadraderingen, `outstanding()` och modellernas
 * relationer ligger här; plannyckeln och PlanSummary ligger i planproven.
 *
 * Hjälparna har prefixet `familj` — Pests funktioner är globala och hela
 * sviten körs i en process.
 */

/**
 * Kolumnnamnen i en tabell, i den ordning schemat skapade dem.
 *
 * @return list<string>
 */
function familjKolumner(string $tabell): array
{
    return collect(Schema::getColumns($tabell))->pluck('name')->all();
}

/**
 * En kolumn i en tabell.
 *
 * @return array<string, mixed>|null
 */
function familjKolumn(string $tabell, string $namn): ?array
{
    return collect(Schema::getColumns($tabell))->firstWhere('name', $namn);
}

/**
 * Den främmande nyckeln på en kolumn.
 *
 * @return array<string, mixed>|null
 */
function familjNyckel(string $tabell, string $kolumn): ?array
{
    return collect(Schema::getForeignKeys($tabell))->firstWhere('columns', [$kolumn]);
}

/**
 * Indexet med exakt de här kolumnerna.
 *
 * @param  list<string>  $kolumner
 * @return array<string, mixed>|null
 */
function familjIndex(string $tabell, array $kolumner): ?array
{
    return collect(Schema::getIndexes($tabell))->firstWhere('columns', $kolumner);
}

it('skapar family_member och family_invitation med kolumner, nycklar och index', function () {
    expect(familjKolumner('family_member'))->toBe([
        'id',
        'ulid',
        'payer_account_id',
        'account_id',
        'storage_cap_bytes',
        'joined_at',
        'created_at',
        'updated_at',
    ]);

    expect(familjKolumner('family_invitation'))->toBe([
        'id',
        'ulid',
        'payer_account_id',
        'invited_by_user_id',
        'email',
        'token_hash',
        'storage_cap_bytes',
        'expires_at',
        'accepted_at',
        'revoked_at',
        'created_at',
        'updated_at',
    ]);

    // family_member: båda nycklarna mot account kaskaderar, och account_id är
    // unikt — ett konto är med i högst en familj.
    $betalare = familjNyckel('family_member', 'payer_account_id');
    expect($betalare)->not->toBeNull()
        ->and($betalare['foreign_table'])->toBe('account')
        ->and($betalare['on_delete'])->toBe('cascade');

    $medlem = familjNyckel('family_member', 'account_id');
    expect($medlem)->not->toBeNull()
        ->and($medlem['foreign_table'])->toBe('account')
        ->and($medlem['on_delete'])->toBe('cascade');

    $uniktMedlem = familjIndex('family_member', ['account_id']);
    expect($uniktMedlem)->not->toBeNull()
        ->and($uniktMedlem['unique'])->toBeTrue();

    expect(familjIndex('family_member', ['payer_account_id']))->not->toBeNull();

    $tak = familjKolumn('family_member', 'storage_cap_bytes');
    expect($tak)->not->toBeNull()
        ->and($tak['nullable'])->toBeTrue();

    expect(familjKolumn('family_member', 'joined_at')['nullable'])->toBeFalse();

    // family_invitation: betalarkontot kaskaderar, personen nollas, och
    // tokcn har ett unikt index.
    $inbjudanBetalare = familjNyckel('family_invitation', 'payer_account_id');
    expect($inbjudanBetalare)->not->toBeNull()
        ->and($inbjudanBetalare['foreign_table'])->toBe('account')
        ->and($inbjudanBetalare['on_delete'])->toBe('cascade');

    $person = familjNyckel('family_invitation', 'invited_by_user_id');
    expect($person)->not->toBeNull()
        ->and($person['foreign_table'])->toBe('user')
        ->and($person['on_delete'])->toBe('set null');

    expect(familjKolumn('family_invitation', 'invited_by_user_id')['nullable'])->toBeTrue();

    $token = familjIndex('family_invitation', ['token_hash']);
    expect($token)->not->toBeNull()
        ->and($token['unique'])->toBeTrue();

    expect(familjIndex('family_invitation', ['payer_account_id', 'accepted_at', 'revoked_at']))->not->toBeNull();

    expect(familjKolumn('family_invitation', 'storage_cap_bytes')['nullable'])->toBeTrue()
        ->and(familjKolumn('family_invitation', 'expires_at')['nullable'])->toBeFalse()
        ->and(familjKolumn('family_invitation', 'accepted_at')['nullable'])->toBeTrue()
        ->and(familjKolumn('family_invitation', 'revoked_at')['nullable'])->toBeTrue();
});

it('down tar bort tabellerna och up skapar dem igen', function () {
    $migration = require database_path('migrations/2026_12_19_000000_create_family_tables.php');

    $migration->down();

    expect(Schema::hasTable('family_member'))->toBeFalse()
        ->and(Schema::hasTable('family_invitation'))->toBeFalse();

    $migration->up();

    expect(Schema::hasTable('family_member'))->toBeTrue()
        ->and(Schema::hasTable('family_invitation'))->toBeTrue();
});

it('modellerna bär ulid, tabellnamn och relationerna', function () {
    $betalare = Account::factory()->create();
    $medlem = Account::factory()->create();

    $rad = FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($medlem, 'account')
        ->create();

    expect($rad->id)->toBeInt()
        ->and($rad->ulid)->toBeString()
        ->and(strlen($rad->ulid))->toBe(26)
        ->and($rad->getRouteKeyName())->toBe('ulid')
        ->and($rad->payer->is($betalare))->toBeTrue()
        ->and($rad->account->is($medlem))->toBeTrue();

    // Account bär båda riktningarna: medlemsraden och betalarens rader.
    expect($medlem->fresh()->familyMembership->is($rad))->toBeTrue()
        ->and($betalare->fresh()->familyMembers->pluck('id')->all())->toBe([$rad->id]);

    $anvandare = User::factory()->create();
    $inbjudan = FamilyInvitation::factory()->create([
        'payer_account_id' => $betalare->id,
        'invited_by_user_id' => $anvandare->id,
    ]);

    expect($inbjudan->ulid)->toBeString()
        ->and(strlen($inbjudan->ulid))->toBe(26)
        ->and($inbjudan->getRouteKeyName())->toBe('ulid')
        ->and($inbjudan->payer->is($betalare))->toBeTrue()
        ->and($inbjudan->invitedBy->is($anvandare))->toBeTrue();
});

it('outstanding utesluter accepterade, återkallade och utgångna inbjudningar', function () {
    $betalare = Account::factory()->create();

    $levande = FamilyInvitation::factory()->create([
        'payer_account_id' => $betalare->id,
        'expires_at' => now()->addDays(14),
    ]);

    FamilyInvitation::factory()->create([
        'payer_account_id' => $betalare->id,
        'accepted_at' => now(),
    ]);

    FamilyInvitation::factory()->create([
        'payer_account_id' => $betalare->id,
        'revoked_at' => now(),
    ]);

    FamilyInvitation::factory()->create([
        'payer_account_id' => $betalare->id,
        'expires_at' => now()->subMinute(),
    ]);

    expect(FamilyInvitation::query()->outstanding()->pluck('id')->all())->toBe([$levande->id]);
});

it('raderar medlemsraden med medlemskontot och familjens rader med betalarkontot', function () {
    $betalare = Account::factory()->create();
    $medlem1 = Account::factory()->create();
    $medlem2 = Account::factory()->create();

    $rad1 = FamilyMember::factory()->create([
        'payer_account_id' => $betalare->id,
        'account_id' => $medlem1->id,
    ]);
    $rad2 = FamilyMember::factory()->create([
        'payer_account_id' => $betalare->id,
        'account_id' => $medlem2->id,
    ]);
    $inbjudan = FamilyInvitation::factory()->create(['payer_account_id' => $betalare->id]);

    $medlem1->delete();

    expect(FamilyMember::query()->find($rad1->id))->toBeNull()
        ->and(FamilyMember::query()->find($rad2->id))->not->toBeNull();

    $betalare->delete();

    expect(FamilyMember::query()->find($rad2->id))->toBeNull()
        ->and(FamilyInvitation::query()->find($inbjudan->id))->toBeNull()
        ->and(Account::query()->find($medlem2->id))->not->toBeNull();
});

it('nollar invited_by_user_id när personen raderas', function () {
    $anvandare = User::factory()->create();
    $inbjudan = FamilyInvitation::factory()->create(['invited_by_user_id' => $anvandare->id]);

    $anvandare->delete();

    expect($inbjudan->fresh()->invited_by_user_id)->toBeNull();
});
