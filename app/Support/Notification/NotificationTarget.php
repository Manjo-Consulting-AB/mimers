<?php

namespace App\Support\Notification;

use App\Models\Container;
use App\Models\Item;
use App\Models\Loan;
use App\Models\Notification;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;

/**
 * Adressen en notisrad pekar på, eller `null` när det inte finns någon sida.
 *
 * **Ett enda uppslag.** Klassen flyttades hit ur HandleInertiaRequests i
 * issue 383 ([[ADR-0077 Notislistan i appen]] § 3): klockans lista och
 * `in_app`-listan ska peka på samma ställe, och två kopior av `match`-satsen
 * hade glidit isär den dag en typ fick ett mål. HandleInertiaRequests och
 * App\Actions\Notification\ListInAppNotifications använder båda den här
 * klassen; ingen av dem stavar en rutt själv.
 *
 * **Bara de tre typer som har ett mål länkar** (issue 127 § Beslut). En
 * kvotvarning, en inaktivitetsvarning och ett raderat containerbesked gäller
 * KONTOT eller något som inte finns kvar, och ritas som text. Adressen byggs
 * här och inte i JavaScript: den bär två ULID:n som bara servern känner
 * (issue 51 § Beslut 7).
 *
 * Klassen är en injicerbar stödklass, samma form som
 * App\Support\Notification\NotificationPreferences.
 */
final class NotificationTarget
{
    /**
     * Adressen en rad pekar på, eller `null` när det inte finns någon sida.
     */
    public function for(Notification $notification): ?string
    {
        return match ($notification->type) {
            Notification::TYPE_TASK_DUE, Notification::TYPE_TASK_OVERDUE => $this->taskTarget($notification),
            // ADR-0123 § 13: raden om ett nytt ansvar går till itemets sida,
            // som uppgiftsnotiserna. `subject` är schemat och inte
            // förekomsten; ett raderat schema eller item ger `null`, precis
            // som för `taskTarget`.
            Notification::TYPE_TASK_ASSIGNED => $this->scheduleTarget($notification),
            Notification::TYPE_LOAN_DUE => $this->loanTarget($notification),
            Notification::TYPE_TRANSFER_REQUESTED => route('transfers.index', [], false),
            // Issue 406 § 4: notisen om en agents radering länkar till
            // papperskorgen, där hela tillfället kan återställas
            // ([[ADR-0087 MCP-server för agenter]] Riktning 8 och 14).
            Notification::TYPE_AGENT_DELETED => route('trash.index', [], false),
            // Issue 409 och uppföljningen: åtkomsten är kvar och gäller igen
            // när ägaren uppgraderar, så raden leder till sidan där kontot ser
            // och hanterar sina anslutna agenter ([[ADR-0087 MCP-server för
            // agenter]] Riktning 11 och 12).
            Notification::TYPE_AGENT_ACCESS_LOST => route('settings.agents', [], false),
            // Issue 412 · [[ADR-0088 Versionshistorik för items]] Riktning 3:
            // ägaren får veta att lagringen är full och ska kunna göra något
            // åt det, så raden länkar till lagringsytan. Sidan väljer konto
            // själv (valfritt `?account=`), så ingen ULID behövs.
            Notification::TYPE_VERSIONING_SKIPPED => route('settings.storage', [], false),
            // Issue 1457 · [[Planer och kvoter]] § Nedgradering: raden säger
            // vad som händer i steg 4, och planvyn är ytan där kontot kan
            // uppgradera eller se fristen.
            Notification::TYPE_ACCOUNT_DOWNGRADE_WARNING => route('settings.plan', [], false),
            // Issue 882 · ADR-0138 § 7: ägarens två besked leder till plansidan,
            // där den aktiva containern väljs. `container.paused` leder till
            // containern.
            Notification::TYPE_ACCOUNT_CONTAINERS_PAUSED, Notification::TYPE_ACCOUNT_CONTAINERS_PAUSING,
            // Issue 2815 · ADR-0139: förnyelsen och den misslyckade betalningen.
            Notification::TYPE_SUBSCRIPTION_RENEWING, Notification::TYPE_SUBSCRIPTION_PAYMENT_FAILED => route('settings.plan', [], false),
            Notification::TYPE_CONTAINER_PAUSED => $this->pausedTarget($notification),
            // Issue 1518 · [[ADR-0091 PDF-pärmen]]: pärmen hämtas på
            // containerns exportsida, där raden också visar status.
            Notification::TYPE_BINDER_READY => $this->binderTarget($notification),
            // Issue 1701 · [[ADR-0098 Kontoexporten]]: filen hämtas från
            // exportlistan på profilen (issue 1702), och ankaret tar läsaren
            // direkt dit i stället för till sidans topp (issue 2264).
            Notification::TYPE_ACCOUNT_EXPORT_READY => route('settings.profile', [], false).'#account-exports',
            // Issue 1529: ägaren ser på delningssidan vem som finns kvar.
            Notification::TYPE_ACCESS_LEFT => $this->leftTarget($notification),
            // ADR-0106 § Tillägg 2026-11-30: raden länkar till posten.
            Notification::TYPE_RELEASE_PUBLISHED => $this->releaseTarget($notification),
            // Issue 589 · [[ADR-0112 Konto efter dödsfall]] § 3: raden leder
            // till säkerhetssidan, där användaren godkänner eller nekar
            // begäran. Mejlets knapp går i stället till den signerade
            // beslutsidan — se resources/views/mail/notification.blade.php.
            Notification::TYPE_TRUSTED_CONTACT_REQUESTED => route('settings.security', [], false).'#trusted-contacts',
            // Issue 794 · ADR-0128 Pro+ Familj: raden leder till familjeavsnittet
            // på plansidan (issue 862).
            Notification::TYPE_FAMILY_MEMBERSHIP_ENDED => route('settings.plan', [], false).'#family',
            default => null,
        };
    }

    /**
     * `/changelog#{version}`, eller `null` när versionen saknas i payloaden.
     */
    private function releaseTarget(Notification $notification): ?string
    {
        $version = $notification->payload['version'] ?? null;

        return is_string($version) && $version !== ''
            ? route('info.changelog', [], false).'#'.$version
            : null;
    }

    /**
     * Containerns delningssida, eller `null` när containern inte längre finns.
     */
    private function leftTarget(Notification $notification): ?string
    {
        $container = $notification->container;

        return $container === null
            ? null
            : route('containers.sharing', [$container], false);
    }

    /**
     * Den vilande containern: den går att läsa, så raden leder dit.
     */
    private function pausedTarget(Notification $notification): ?string
    {
        $container = $notification->container;

        return $container === null ? null : route('containers.show', [$container], false);
    }

    /**
     * Pärmen till exportlistan på containerns exportsida, eller `null` när
     * containern inte längre finns (mjukraderad faller bort genom
     * SoftDeletes). Ankaret `#exports` hoppar förbi pärmformuläret och landar
     * där nedladdningslänken står (issue 2264).
     */
    private function binderTarget(Notification $notification): ?string
    {
        $container = $notification->container;

        return $container === null
            ? null
            : route('containers.export', [$container], false).'#exports';
    }

    /**
     * Uppgiften till sitt item: förekomsten är radens subject, och vägen går
     * genom schemat.
     */
    private function taskTarget(Notification $notification): ?string
    {
        $occurrence = $notification->subject;

        return $occurrence instanceof ScheduleOccurrence
            ? $this->itemTarget($occurrence->schedule?->item, $notification->container)
            : null;
    }

    /**
     * Uppgiften till sitt item: schemat är radens subject, och vägen går
     * genom itemet — samma mål som förekomstens `taskTarget` ovan
     * ([[ADR-0123 Ansvarig för en uppgift]] § 13). Ett mjukraderat schema
     * faller bort genom SoftDeletes och ger `null`.
     */
    private function scheduleTarget(Notification $notification): ?string
    {
        $schedule = $notification->subject;

        return $schedule instanceof Schedule
            ? $this->itemTarget($schedule->item, $notification->container)
            : null;
    }

    /**
     * Lånet till sitt item: lånet är radens subject (issue 127 § Beslut).
     */
    private function loanTarget(Notification $notification): ?string
    {
        $loan = $notification->subject;

        return $loan instanceof Loan
            ? $this->itemTarget($loan->item, $notification->container)
            : null;
    }

    /**
     * En itemväg, eller `null` när målet inte längre finns.
     *
     * Ett mjukraderat item — eller en container i papperskorgen — faller bort
     * genom SoftDeletes' globala scope och ger `null`: raden blir en text i
     * stället för en länk till en 404. Samma svar som händelseloggen ger en
     * gallrad rad, och av samma skäl.
     */
    private function itemTarget(?Item $item, ?Container $container): ?string
    {
        if ($item === null || $container === null) {
            return null;
        }

        return route('containers.items.show', [$container, $item], false);
    }
}
