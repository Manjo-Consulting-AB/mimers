/*
 * Återkommandet i ord, se issue 63a § Beslut 2.
 *
 * **Tre kolumner betyder en mening.** `recurrence_type` + `interval_unit` +
 * `interval_count` är "Var tolfte månad, räknat från senast utfört", och vyn
 * skriver aldrig kolumnvärdena sida vid sida — "interval/month/12" är
 * databasens ord och inte användarens.
 *
 * **Valet av nyckel ligger här och inte i mallen.** `t()` har ingen
 * pluralisering (issue 52 § Beslut 4), så varje enhet har två nycklar: en för
 * `1` och en för `:count`. Servern skickar kolumnerna; meningen är härledd
 * och lagras aldrig — samma konstruktion som `remainingLabel()` i
 * trashPresentation.js (issue 62a § Beslut 4).
 *
 * `none` har ingen enhet och ingen räknare: engångsuppgiften är en egen
 * mening och inte ett intervall med noll steg.
 *
 * Egen modul och inte rader i vyn, av samma skäl som itemPresentation.js
 * ligger här: valet går att pröva, en mall går inte.
 */
export function recurrenceLabel(t, schedule) {
    if (schedule.recurrence_type === 'none') {
        return t('item.schedule.recurrence.none');
    }

    const key = `item.schedule.recurrence.${schedule.recurrence_type}.${schedule.interval_unit}`;

    return schedule.interval_count === 1
        ? t(key)
        : t(`${key}_count`, { count: schedule.interval_count });
}

/*
 * Datumfältets etikett, se M123 · issue 2044 § 3.
 *
 * Fältet frågar efter olika datum beroende på typen OCH på om formuläret
 * skapar eller redigerar. `none` har en egen nyckel eftersom datumet är
 * frivilligt där; `fixed` frågar efter seriens start först när schemat finns
 * (vid skapande är seriens start och första förfall samma dag). Valet ligger
 * här och inte i mallen av samma skäl som `recurrenceLabel()`: det går att
 * pröva i node.
 *
 * `isCreating` är `schedule === null` i formuläret.
 */
export function dueDateLabelKey(recurrenceType, isCreating) {
    if (recurrenceType === 'none') {
        return 'item.schedule.form.anchor_date_optional';
    }

    if (isCreating) {
        return 'item.schedule.form.anchor_date';
    }

    return recurrenceType === 'fixed'
        ? 'item.schedule.form.anchor_date_fixed'
        : 'item.schedule.form.anchor_date_next';
}

/*
 * Om något av upprepningsfälten har ändrats sedan formuläret öppnades,
 * se issue 2044 § 5. Servern flyttar den öppna förekomsten när fälten ändras
 * (UpdateSchedule, issue 699 § Beslut 5), och webbläsaren gissar aldrig vart.
 *
 * Fälten jämförs som text: `interval_count` kommer som tal ur resursen men
 * blir en sträng när användaren skriver i fältet, och `null` och tom sträng
 * betyder samma sak — inget val.
 */
export function recurrenceFieldsChanged(current, initial) {
    const keys = ['recurrence_type', 'interval_count', 'interval_unit', 'anchor_date'];

    return keys.some((key) => String(current?.[key] ?? '') !== String(initial?.[key] ?? ''));
}
