<?php

namespace App\Actions\Trash;

use App\Actions\Audit\RecordAuditEvent;
use App\Actions\Usage\AdjustUsage;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Container;
use App\Models\Item;
use App\Models\Tag;
use App\Support\Usage\MetadataLedger;
use Illuminate\Support\Facades\DB;

/**
 * Gallrar en mjukraderad container med HELA sitt innehåll — papperskorgen
 * för raderade containers, issue 20c. Den enda vägen till permanent radering
 * av en container: items, bilagor, kategorier, taggar, åtkomster och
 * inbjudningar försvinner med den. Den som anropar
 * (App\Console\PurgesExpiredTrash) väljer vilken container som ska bort och
 * har redan bevisat att retentionen passerats — actionen är verktyget, inte
 * grinden, precis som PurgeContent.
 *
 * Att radera en container satte bara `deleted_at` på container-raden (issue
 * 8): innehållet ligger kvar, oftast HELT levande. Allt ska ändå bort, och
 * ordningen är inte en detalj — FK:erna är RESTRICT genomgående
 * ([[Datamodell – översikt]]), så containern kan inte forceDelete:as så
 * länge items, kategorier, taggar, åtkomster eller inbjudningar pekar på
 * den.
 *
 * Innehållet gallras nedifrån och upp genom App\Actions\Trash\PurgeContent
 * (Beslut 5) — samma metoder som 20b anropar, ingen andra formulering av
 * hur ett item tas bort: `item()` tar med sig bilagorna (genom
 * PurgeAttachment, Beslut 3), `item_tag`-pivoterna och `item_link` åt båda
 * hållen, `category()` nollställer pekarna in i sig, `tag()` tar sina
 * pivotrader. Alla uppslag tar med mjukraderade rader: innehåll som raderats
 * för sig (20a) ska också bort, och det är CONTAINERNS `deleted_at` som
 * avgör — inte innehållets.
 *
 * `container_access`, `invitation` och `calendar_feed` (issue 36a § Beslut
 * 7) pekar på containern och har ingen mening utan den, så de tas hårt
 * (Beslut 5 punkt 5) — glöms de faller `forceDelete()` på ett
 * främmandenyckelfel varje natt. `ownership_transfer` hör till samma grupp
 * (ADR-0045 § Beslut 3): raden överlever att ett ägarbyte dras tillbaka, men
 * inte att containern gallras.
 *
 * Hela containern hanteras i EN transaktion (Beslut 7): misslyckas något
 * rullas allt tillbaka och nästa natt tar om containern. En halvt raderad
 * container är ett tillstånd ingen kod vet hur den ska tolka.
 *
 * Kontot rörs aldrig (Beslut 8) — att gallra den sista containern på ett
 * konto raderar inte kontot.
 *
 * Loggen rensas inte (issue 107). Så länge `container_id` bar ON DELETE
 * RESTRICT fällde varje loggrad `forceDelete()` nedan — containern gick inte
 * att ta bort medan en rad pekade på den — och gallringen föll varje natt.
 * Raderna ska leva vidare i tolv månader efter containern ([[ADR-0043 Tre
 * loggar]]), så det är `forceDelete()` som skulle ha gett vika, inte loggen.
 * `container_id` är därför en identifierare utan nyckel sedan issue 107, och
 * containerns SISTA rad skrivs här, `container.purged`, i samma transaktion
 * som resten: en gallring som rullas tillbaka lämnar varken en container
 * eller en rad som påstår att den försvann.
 *
 * `AdjustUsage` anropas här med `new`, inte konstruktorinjicering — medvetet,
 * se [[ADR-0024 Tunna controllers och actions]]. Räknaren är en beroendefri,
 * tillståndslös lövaction utan egna beroenden att injicera eller mocka, och
 * den här actionen är befintlig kod som 26a bara lägger ett anrop i; att trä
 * räknaren genom konstruktorn vore omarbetning utan mottagare.
 */
class PurgeContainer
{
    public function __construct(
        private readonly PurgeContent $purgeContent,
    ) {}

    public function handle(Container $container): void
    {
        DB::transaction(function () use ($container): void {
            // withTrashed() — innehållet i containern är oftast inte
            // mjukraderat (containerns deleted_at avgör), men det som
            // raderats för sig ska också med.
            foreach (Item::withTrashed()->where('container_id', $container->id)->get() as $item) {
                $this->purgeContent->item($item);
            }

            // Containerns BILD (issue 158 · [[ADR-0047 Containerns bild]]
            // § Beslut, "Livscykeln följer containern"): en bilaga som hör
            // till containern själv och inte till något item, alltså den
            // enda som `item()`-loopen ovan inte når. Rensas genom
            // PurgeAttachment som alla andra bilagor — den minskar
            // `reference_count` och lämnar bytena på disken med
            // `purge_after` satt.
            //
            // FÖRE `forceDelete()` nedan: `attachment.container_id` är ON
            // DELETE RESTRICT, så containern kan inte tas bort medan raden
            // pekar på den. `container.cover_attachment_id` är ON DELETE SET
            // NULL och hade nollställts av sig själv — men bara den ena av
            // de två nycklarna, och en kvarlämnad containerbild hade fällt
            // hela gallringen varje natt.
            foreach (Attachment::withTrashed()->where('container_id', $container->id)->get() as $bilaga) {
                $this->purgeContent->attachment($bilaga);
            }

            foreach (Category::withTrashed()->where('container_id', $container->id)->get() as $category) {
                $this->purgeContent->category($category);
            }

            foreach (Tag::withTrashed()->where('container_id', $container->id)->get() as $tag) {
                $this->purgeContent->tag($tag);
            }

            // Fältdefinitionerna och deras värden (issue 417). Items är
            // redan gallrade, så det som återstår är containerns fält — och
            // eventuella värden som hängde på dem. Utan den här raden faller
            // `forceDelete()` på containern på ett främmandenyckelfel, för
            // `item_field.container_id` är ON DELETE RESTRICT. Räknaren
            // minskas FÖRE raderingarna ([[ADR-0081 All lagrad data räknas
            // mot kvoten]] § 2).
            MetadataLedger::releaseWhere(
                'item_field',
                fn ($query) => $query->where('container.id', $container->id),
            );
            MetadataLedger::releaseWhere(
                'item_field_point',
                fn ($query) => $query->where('container.id', $container->id),
            );

            DB::table('item_field_point')
                ->whereIn('item_field_id', DB::table('item_field')->where('container_id', $container->id)->select('id'))
                ->delete();
            DB::table('item_field_value')
                ->whereIn('item_field_id', DB::table('item_field')->where('container_id', $container->id)->select('id'))
                ->delete();
            DB::table('item_field')->where('container_id', $container->id)->delete();

            // Notiser som pekar på containern — issue 30 § Beslut 8 och 37b.
            // Nycklarna är ON DELETE RESTRICT, så utan städningen kastar
            // forceDelete nedan ett integritetsfel i papperskorgens gallring
            // (20c). Båda leveransraderna först, notisraderna sedan —
            // ordningen är given av nycklarna: webhook_delivery pekar på
            // notification. En endpoint som raderas tar med sig sina
            // leveransrader (se WebhookEndpointController::destroy), men här
            // är det notisen som försvinner, inte endpointen — endpointen
            // ägs av kontot och ska ligga kvar. Notiser raderas, de
            // arkiveras inte.
            DB::table('webhook_delivery')
                ->whereIn('notification_id', DB::table('notification')->where('container_id', $container->id)->select('id'))
                ->delete();
            DB::table('notification_delivery')
                ->whereIn('notification_id', DB::table('notification')->where('container_id', $container->id)->select('id'))
                ->delete();
            DB::table('notification')->where('container_id', $container->id)->delete();

            DB::table('container_access')->where('container_id', $container->id)->delete();
            DB::table('invitation')->where('container_id', $container->id)->delete();
            DB::table('calendar_feed')->where('container_id', $container->id)->delete();

            // Containerns urval av valutor för kostnader (issue 1254 ·
            // [[ADR-0078 Valutor ur ISO 4217]] § 4). Raderna är en inställning
            // och har ingen mening utan containern; `container_id` är ON DELETE
            // RESTRICT, så utan städningen faller `forceDelete()` nedan på ett
            // främmandenyckelfel varje natt — samma grupp som `container_access`
            // och `calendar_feed` ovan.
            DB::table('container_allowed_currency')->where('container_id', $container->id)->delete();

            // Ägarbytena på containern (ADR-0045 § Beslut 3). Raden är
            // historik och dras tillbaka med `status = 'revoked'` — den
            // "raderas aldrig" — men den har ingen mening utan sin container,
            // och `container_id` är ON DELETE RESTRICT. Utan städningen
            // fastnar en container som någon gång varit till salu i
            // papperskorgen för alltid. Historiken går inte förlorad: accepten
            // finns kvar i `audit_log` utan främmande nyckel (issue 107).
            DB::table('ownership_transfer')->where('container_id', $container->id)->delete();

            // Agentreglernas revisioner (M95 · issue 512) pekar på containern
            // med RESTRICT och måste bort före den.
            DB::table('agent_rules_revision')->where('container_id', $container->id)->delete();

            // issue 26a § Beslut 6 — containerräknaren minskas bara för en
            // container som fortfarande var LEVANDE precis innan forceDelete.
            // Den vanliga vägen (mjukradering, 30 dagar, sedan gallring)
            // minskade redan räknaren vid mjukraderingen; ett andra avdrag
            // vore dubbelräkning.
            //
            // Radens tillstånd läses UNDER radlåset precis innan forceDelete
            // (granskningsfynd 1): instansen laddades av anroparen helt
            // utanför transaktionen, och en oskyddad `deleted_at`-avläsning kan
            // vara förlegad och dubbelräkna under samtidighet.
            $rad = Container::withTrashed()
                ->whereKey($container->getKey())
                ->lockForUpdate()
                ->first();

            if ($rad === null) {
                return;
            }

            $varLevande = $rad->deleted_at === null;
            $accountId = $rad->account_id;

            // Byggarformen, inte Model::forceDelete, ger ANTALET raderade
            // rader: Model::forceDelete returnerar bara sant för instansen
            // (den fanns), oavsett om DELETE:en träffade något, och skyddar
            // därför inte mot ett andra anrop som laddat om containern
            // (granskningsfynd 2).
            $raderade = Container::withTrashed()
                ->whereKey($container->getKey())
                ->forceDelete();

            if ($raderade === 0) {
                return;
            }

            // Containerradens egen text minskar ägarens räknare (issue 1302):
            // raderna i containern har redan gått genom PurgeContent ovan,
            // och betalaren för själva containern är alltid ägaren.
            MetadataLedger::release($rad);

            if ($varLevande) {
                (new AdjustUsage)->handle($accountId, containersDelta: -1);
            }

            // Containerns sista rad (issue 107): gallringen i issue 115 räknar
            // tolv månader från den, och den är det enda som säger att
            // containerid:t i loggen en gång var en container och inte bara
            // ett tal. `user_id` är null — det är jobbet som gallrar, ingen
            // användare (issue 40 § Beslut 11) — och inget item hör hit.
            //
            // Efter `$raderade`-kontrollen: en container som redan var borta
            // får ingen andra rad, och en rad skrivs aldrig för en gallring
            // som inte blev av. Containern är redan borta ur tabellen när
            // raden skrivs; sedan issue 107 är `container_id` en identifierare
            // utan främmande nyckel, och modellen i minnet bär sitt id.
            (new RecordAuditEvent)->handle(
                action: AuditLog::ACTION_CONTAINER_PURGED,
                account: Account::find($accountId),
                container: $container,
            );
        });
    }
}
