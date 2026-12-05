<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Revisionsloggens rad — systemets egen anteckning om vad som hänt i en
 * container, se [[Konton och åtkomst]] § audit_log och issue 40. Den ENDA vägen
 * in är App\Actions\Audit\RecordAuditEvent (issue 40 § Beslut 6) — allt är
 * därför UTESLUTET ur `#[Fillable]`, sätts explicit av Actionen och aldrig
 * via massilldelning, samma resonemang som App\Models\Notification.
 *
 * Ingen `updated_at`, ingen `deleted_at` (Beslut 3): en revisionslogg som
 * kan ändras är inget bevis, och en som kan mjukraderas är sämre än ingen
 * alls. `const UPDATED_AT = null` stänger av Eloquents andra tidsstämpel;
 * migrationen skapar inte kolumnen. Rader ändras aldrig och mjukraderas
 * aldrig — men de gallras: App\Console\PrunesLogs (issue 115) tar bort en
 * containers rader tolv månader efter dess `container.purged`-rad, och
 * containerlösa rader tolv månader efter kontots `account.deleted`
 * ([[ADR-0043 Tre loggar]] § Händelseloggen).
 *
 * `action` är ett ÖPPET namnrum (Beslut 6) — `container.transferred` och
 * `access.revoked` är de två första värdena men fler kan komma, så det finns
 * ingen `ACTIONS`-lista här, bara konstanterna så att anroparna (issue 40)
 * aldrig stavar en sträng.
 *
 * `subject_type` är ett domännamn, inte ett klassnamn (Beslut 4): ingen
 * `morphTo()` och ingen `subject()`-relation, av samma skäl som
 * App\Models\ContainerAccess medvetet saknar `grantee()`. `subject_id` bär
 * subjektets ULID och skrivs och läses bara som identifierare, aldrig som
 * join.
 *
 * Samma sak gäller `item_id` sedan issue 107: en identifierare, ingen
 * främmande nyckel och ingen `item()`-relation. Kolumnen sätts på varje
 * händelse som hör till ett item, oavsett subjekt, och gör att en rad kan
 * läsas upp per item. `account_id`, `user_id` och `container_id` förlorade
 * sina nycklar i samma migrering — [[ADR-0043 Tre loggar]] § Händelseloggen:
 * loggen överlever det den handlar om.
 *
 * `meta` bär data om händelsen — kontonas ULID:er, mottagarens typ och nivå
 * — och aldrig en e-postadress eller något annat som loggens läsare inte
 * behöver (Beslut 9 och 10). Castas till array; tom serialiseras som `{}`
 * av resursen, aldrig `[]`.
 */
#[Fillable([])]
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory, HasUlid;

    /**
     * Revisionsloggen har ingen `updated_at` — se klassdocblocket ovan och
     * migrationens docblock (Beslut 3).
     */
    public const UPDATED_AT = null;

    public const ACTION_CONTAINER_TRANSFERRED = 'container.transferred';

    public const ACTION_ACCESS_REVOKED = 'access.revoked';

    /**
     * Containerns sista rad, skriven av App\Actions\Trash\PurgeContainer
     * (issue 107). Gallringen i issue 115 räknar tolv månader från den.
     */
    public const ACTION_CONTAINER_PURGED = 'container.purged';

    /**
     * Kontots sista rad, skriven av App\Actions\Account\DeleteAccount
     * (issue 107) — för de rader som saknar container. Issue 115 räknar tolv
     * månader från den på samma sätt.
     */
    public const ACTION_ACCOUNT_DELETED = 'account.deleted';

    /*
     * Innehållshändelserna (issue 109). Varje skrivning på ett item och det
     * som hänger på det — itemet självt, taggarna, relationerna, bilagorna
     * och kostnadsraderna — får sitt eget namn här, så anroparna aldrig
     * stavar en sträng. Alla bär `item_id`; [[ADR-0043 Tre loggar]]
     * § Händelseloggen.
     */

    public const ACTION_ITEM_CREATED = 'item.created';

    public const ACTION_ITEM_UPDATED = 'item.updated';

    public const ACTION_ITEM_DELETED = 'item.deleted';

    public const ACTION_ITEM_RESTORED = 'item.restored';

    /**
     * Itemet bytte placering ([[ADR-0069 Flytta ett item inom containern]]
     * § 8). `meta` bär `{from, to}`: förälderns ULID, eller `null` för
     * toppnivån. Flytten skriver ingen `item_link.*`-rad.
     */
    public const ACTION_ITEM_MOVED = 'item.moved';

    /**
     * Taggmängden byttes. Egen handling och inte ett fält på `item.updated`:
     * en tagg är en koppling till en annan tabell, och `meta` bär vilka
     * taggar som lades till och togs bort som ULID:er — aldrig deras namn.
     */
    public const ACTION_ITEM_TAGS_CHANGED = 'item.tags_changed';

    public const ACTION_ITEM_LINK_CREATED = 'item_link.created';

    public const ACTION_ITEM_LINK_DELETED = 'item_link.deleted';

    /**
     * En borttagen relation kom tillbaka ur papperskorgen
     * ([[ADR-0097 Borttagna relationer i papperskorgen]] § 7). `meta` är
     * densamma som `item_link.deleted` bär: `{from, to, relation}`.
     */
    public const ACTION_ITEM_LINK_RESTORED = 'item_link.restored';

    public const ACTION_ATTACHMENT_CREATED = 'attachment.created';

    public const ACTION_ATTACHMENT_DELETED = 'attachment.deleted';

    public const ACTION_ATTACHMENT_RESTORED = 'attachment.restored';

    /**
     * Bilagan flyttades till ett annat item (M27 · issue 242, [[ADR-0053
     * Flytt och kopiering]] § 7). Inom samma container bär `meta`
     * `from_item`/`to_item` som ULID:er; mellan containrar skriver flytten i
     * stället två rader — en i vardera loggen — med `meta.direction` `out`
     * respektive `in`, och **ingen av dem nämner motparten**.
     */
    public const ACTION_ATTACHMENT_MOVED = 'attachment.moved';

    /**
     * En kopia av bilagan lades på ett annat item (M27 · issue 242). EN rad,
     * i målcontainern: källan förändrades inte, och en rad där hade beskrivit
     * en händelse som inte hände (ADR-0053 § 7).
     */
    public const ACTION_ATTACHMENT_COPIED = 'attachment.copied';

    public const ACTION_COST_ENTRY_CREATED = 'cost_entry.created';

    public const ACTION_COST_ENTRY_UPDATED = 'cost_entry.updated';

    public const ACTION_COST_ENTRY_DELETED = 'cost_entry.deleted';

    /*
     * Namnen följer begreppet sedan issue 1784. De LAGRADE värdena är oförändrade
     * (`cost_entry.*`): raderna i revisionsloggen är historik och skrivs inte om.
     */
    public const ACTION_TRANSACTION_CREATED = self::ACTION_COST_ENTRY_CREATED;

    public const ACTION_TRANSACTION_UPDATED = self::ACTION_COST_ENTRY_UPDATED;

    public const ACTION_TRANSACTION_DELETED = self::ACTION_COST_ENTRY_DELETED;

    /*
     * Uppgifts- och utlåningshändelserna (issue 110). Scheman, förekomster,
     * beroenden och lån — allt som skrivs på en uppgift eller en utlåning.
     * Varje rad bär `item_id`; [[ADR-0043 Tre loggar]] § Händelseloggen.
     */

    public const ACTION_SCHEDULE_CREATED = 'schedule.created';

    /**
     * Schemat ändrades — eller pausades, eller återupptogs: pausen är samma
     * skrivning som en ändring av titeln, bara `meta.changed` skiljer dem.
     */
    public const ACTION_SCHEDULE_UPDATED = 'schedule.updated';

    public const ACTION_SCHEDULE_DELETED = 'schedule.deleted';

    /**
     * Uppgiften flyttades till ett annat item (M27 · issue 240, [[ADR-0053
     * Flytt och kopiering]] § 7). Inom samma container bär `meta`
     * `from_item`/`to_item` som ULID:er; mellan containrar skriver flytten i
     * stället två rader — en i vardera loggen — med `meta.direction` `out`
     * respektive `in`, och **ingen av dem nämner motparten**.
     */
    public const ACTION_SCHEDULE_MOVED = 'schedule.moved';

    /**
     * Förekomsten bockades av. Den nya förekomsten `CloseOccurrence` öppnar i
     * samma transaktion loggas INTE — den är en följd av avbockningen, inte
     * en handling (issue 110).
     */
    public const ACTION_SCHEDULE_OCCURRENCE_COMPLETED = 'schedule_occurrence.completed';

    /**
     * Förekomsten hoppades över — en EGEN handling, inte en avbockning med en
     * annan flagga: historiken skiljer dem, och nästa `interval`-förfall
     * räknas ur ett annat datum (issue 22b § Beslut 4).
     */
    public const ACTION_SCHEDULE_OCCURRENCE_SKIPPED = 'schedule_occurrence.skipped';

    /**
     * En avbockad förekomst öppnades igen (issue 1120). Den förekomst som
     * raderades när nästa var orörd loggas INTE — den var en följd av
     * avbockningen. Skrivningen ligger i App\Actions\Schedule\ReopenOccurrence.
     */
    public const ACTION_SCHEDULE_OCCURRENCE_REOPENED = 'schedule_occurrence.reopened';

    /**
     * Listan eller statusen på en förekomst byttes (M26 · issue 235). `meta`
     * bär namnen på de fält som ändrades i `changed` — historikraden ritar
     * fältorden ur dem — och `from`/`to` per fält, och ingenting annat: en
     * PATCH som bara rör statusen ska inte se ut som att den rörde listan.
     * Skrivningen ligger i App\Actions\Schedule\ChangeOccurrence.
     */
    public const ACTION_SCHEDULE_OCCURRENCE_CHANGED = 'schedule_occurrence.changed';

    /**
     * Beroendena bär sina två ULID:er i `meta` och ingen `subject_type`:
     * raden i `schedule_dependency`/`occurrence_dependency` har ingen egen
     * ULID — paret identifierar den (issue 23 § Beslut 1, issue 23b
     * § Beslut 1), samma form som `item_link.created` bär.
     */
    public const ACTION_SCHEDULE_DEPENDENCY_CREATED = 'schedule_dependency.created';

    public const ACTION_SCHEDULE_DEPENDENCY_DELETED = 'schedule_dependency.deleted';

    public const ACTION_OCCURRENCE_DEPENDENCY_CREATED = 'occurrence_dependency.created';

    public const ACTION_OCCURRENCE_DEPENDENCY_DELETED = 'occurrence_dependency.deleted';

    public const ACTION_LOAN_CREATED = 'loan.created';

    public const ACTION_LOAN_UPDATED = 'loan.updated';

    /**
     * Lånet lämnades tillbaka — `returned_at` gick från null till ett datum.
     * Egen handling och inte `loan.updated`: återlämningen är den händelse
     * utlåningen finns för, och historiken (issue 116) formulerar den som en
     * egen mening.
     */
    public const ACTION_LOAN_RETURNED = 'loan.returned';

    public const ACTION_LOAN_DELETED = 'loan.deleted';

    /*
     * Container- och åtkomsthändelserna (issue 111). Varje skrivning på
     * containern själv, på det som hänger på den — kategorier, taggar och
     * kalenderflöden — och på åtkomsten, inbjudningarna och överlåtelsen.
     * `container.transferred` och `access.revoked` ovan rörs inte.
     * [[ADR-0043 Tre loggar]] § Händelseloggen.
     */

    public const ACTION_CONTAINER_CREATED = 'container.created';

    /**
     * Containern ändrades. `meta.changed` är namnen på fälten som ändrades;
     * `name` är fritext och följer bara med som namn.
     */
    public const ACTION_CONTAINER_UPDATED = 'container.updated';

    /**
     * Containern hamnade i papperskorgen. Mjukraderingen är användarens
     * handling — gallringen (`container.purged`) är jobbets.
     */
    public const ACTION_CONTAINER_DELETED = 'container.deleted';

    public const ACTION_CONTAINER_RESTORED = 'container.restored';

    /**
     * Containerns urval av valutor för kostnader ändrades — issue 1254 ·
     * [[ADR-0078 Valutor ur ISO 4217]] § 4. `meta.values.allowed_currencies`
     * bär gamla och nya listan; en PUT som inte ändrar något loggas inte.
     */
    public const ACTION_CONTAINER_CURRENCIES_UPDATED = 'container.currencies_updated';

    /**
     * Containerns agentregler ändrades ([[ADR-0100 Agentregler]]).
     * `meta.revision` bär revisionsnumret — aldrig texten.
     */
    public const ACTION_CONTAINER_AGENT_RULES_UPDATED = 'container.agent_rules_updated';

    public const ACTION_CATEGORY_CREATED = 'category.created';

    public const ACTION_CATEGORY_UPDATED = 'category.updated';

    public const ACTION_CATEGORY_DELETED = 'category.deleted';

    /**
     * Den färdiga kategorimallen tillämpades — EN rad för hela handlingen,
     * inte en per kategori den skapar (issue 111). Att avfärda mallen är
     * ingen skrivning och loggas inte alls.
     */
    public const ACTION_CATEGORY_TEMPLATE_APPLIED = 'category.template_applied';

    /**
     * En fältdefinition flyttades till papperskorgen — issue 423. Skrivs av
     * MCP-verktyget `fields_delete`, eftersom det är en agentradering som
     * räknas mot taket och syns i notisen ([[ADR-0087 MCP-server för agenter]]
     * Riktning 8 och 13). Rubriken är fritext och följer aldrig med i `meta`.
     */
    public const ACTION_FIELD_DELETED = 'field.deleted';

    /**
     * Ett värde skrevs i en serie ([[ADR-0115 Seriefält]] § 8 och issue 618).
     * `meta` bär fältets ULID och rubrik, tidpunkten, värdet och det tidigare
     * värdet och den tidigare tidpunkten — så ett borttaget eller överskrivet
     * värde går att läsa och skriva in igen. Serien har ingen papperskorg.
     */
    public const ACTION_FIELD_POINT_RECORDED = 'field_point.recorded';

    /**
     * Ett värde i en serie ändrades, eller en befintlig tidpunkt skrevs över
     * med ett nytt värde ([[ADR-0115 Seriefält]] § 6 och 8).
     */
    public const ACTION_FIELD_POINT_UPDATED = 'field_point.updated';

    /**
     * Ett värde i en serie togs bort ([[ADR-0115 Seriefält]] § 8).
     */
    public const ACTION_FIELD_POINT_DELETED = 'field_point.deleted';

    /**
     * En aktiv export raderades från exportsidan, och filen togs bort från
     * disken — issue 1564. Bara en export som gick att hämta loggas: en
     * utgången eller misslyckad rad hade ingen fil, och att plocka bort den ur
     * listan är ingen händelse. `subject_id` är exportens ULID och `meta.kind`
     * är `zip` eller `binder`.
     */
    public const ACTION_EXPORT_DELETED = 'export.deleted';

    public const ACTION_TAG_CREATED = 'tag.created';

    public const ACTION_TAG_UPDATED = 'tag.updated';

    public const ACTION_TAG_DELETED = 'tag.deleted';

    /**
     * Kalenderflödet utfärdades. **Flödets token följer aldrig med i
     * `meta`** — varken klartexten eller hashen (issue 111, issue 36a
     * § Beslut 5).
     */
    public const ACTION_CALENDAR_FEED_CREATED = 'calendar_feed.created';

    public const ACTION_CALENDAR_FEED_REVOKED = 'calendar_feed.revoked';

    /**
     * En åtkomst beviljades direkt, utan inbjudan. `meta` bär mottagarens
     * typ, nivå och sort — aldrig en e-postadress (issue 40 § Beslut 10).
     */
    public const ACTION_ACCESS_GRANTED = 'access.granted';

    /**
     * En levande åtkomst bytte nivå eller utgång.
     */
    public const ACTION_ACCESS_UPDATED = 'access.updated';

    // Issue 401 — agenternas rättigheter ([[ADR-0087 MCP-server för agenter]]).
    public const ACTION_ACCESS_AGENT_LEVEL_CHANGED = 'access.agent_level_changed';

    public const ACTION_AGENT_ENABLED_IN_CONTAINER = 'agent.enabled_in_container';

    public const ACTION_AGENT_DISABLED_IN_CONTAINER = 'agent.disabled_in_container';

    /**
     * Tvåfaktorkravet slogs på eller av (issue 450, [[ADR-0092 Tvåfaktor som
     * krav för delade containrar]]). `container.*` bär containern, `account.*`
     * kontot. Mottagarnas namn följer aldrig med i `meta`.
     */
    public const ACTION_CONTAINER_TWO_FACTOR_REQUIRED = 'container.two_factor_required';

    public const ACTION_CONTAINER_TWO_FACTOR_RELEASED = 'container.two_factor_released';

    public const ACTION_ACCOUNT_TWO_FACTOR_REQUIRED = 'account.two_factor_required';

    public const ACTION_ACCOUNT_TWO_FACTOR_RELEASED = 'account.two_factor_released';

    /**
     * Inbjudan skickades. `item_id` är satt när inbjudan gäller ett enskilt
     * item.
     */
    public const ACTION_INVITATION_CREATED = 'invitation.created';

    public const ACTION_INVITATION_REVOKED = 'invitation.revoked';

    /**
     * Nivån på en väntande inbjudan ändrades (issue 430). Adressen står
     * aldrig i `meta` — bara itemet och nivån.
     */
    public const ACTION_INVITATION_UPDATED = 'invitation.updated';

    /**
     * Inbjudan accepterades — avsändarens mening, och den rad som gör
     * övergången från inbjudan till åtkomst läsbar i historiken.
     */
    public const ACTION_INVITATION_ACCEPTED = 'invitation.accepted';

    /**
     * Inbjudan avböjdes. `status`-kolumnen heter `rejected`, och namnet
     * följer kolumnen, som `schedule_occurrence.skipped` gör.
     */
    public const ACTION_INVITATION_REJECTED = 'invitation.rejected';

    public const ACTION_OWNERSHIP_TRANSFER_OFFERED = 'ownership_transfer.offered';

    public const ACTION_OWNERSHIP_TRANSFER_REVOKED = 'ownership_transfer.revoked';

    public const ACTION_OWNERSHIP_TRANSFER_REJECTED = 'ownership_transfer.rejected';

    /**
     * Tabellen heter `audit_log`, inte Eloquents standardplural `audit_logs`.
     */
    protected $table = 'audit_log';

    /**
     * Get the attributes that should be cast.
     *
     * `meta` är JSON (i sqlite en TEXT-kolumn) och castas till array — utan
     * castet vore den en sträng. `created_at` saknar `updated_at` att spegla
     * mot och castas därför uttryckligen.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * Kontot händelsen rör — den som ägde containern när händelsen skedde,
     * eller kontot en kontonivåhändelse gäller. Null för systemhändelser
     * utan konto.
     *
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * Den handlande användaren — den som accepterade ett ägarbyte eller
     * återkallade en åtkomst. Null för händelser ett jobb orsakat; resursen
     * hittar då inte på en systemanvändare (issue 40 § Beslut 11).
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Agenten som handlade för användarens räkning, när en gjorde det
     * ([[ADR-0087 MCP-server för agenter]] Riktning 3 och 8, issue 428).
     * Null när personen gjorde det själv.
     *
     * **Kolonnen har ingen främmande nyckel, och relationen gör det inte
     * heller.** En agent som tagits bort lämnar sin siffra i `agent_id` —
     * loggen överlever det den handlar om, som för `user_id` — och då svarar
     * relationen null. PresentAuditEvents skiljer de två fallen på
     * `agent_id`, inte på relationen: null där är både "ingen agent" och
     * "agenten finns inte längre".
     *
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * Containern händelsen gäller, när den gäller en — null för
     * kontonivåhändelser.
     *
     * @return BelongsTo<Container, $this>
     */
    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }
}
