# M110 · Releasenotisen namnger versionen

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-30. Ett fynd från Tony i staging v0.50.0: notisen i klockan om en ny version säger *You have a new notification.* Den ska namnge versionen. Orsaken är att issue 561 ([[M108 Fynd 2026-11-30]] § 561) lade meningen i `notificationPresentation.js` och `inbox.*`, medan klockans rader ritas av `NotificationRow.vue`, som slår upp `notifications.list.type.*`. Nyckeln saknades, och reservtexten visades. Länken till `/changelog` är rätt och ändras inte. Det här är en rättelse; beslutet står redan i [[ADR-0106 Ändringsloggen]] § Tillägg 2026-11-30.

**Ordningen:** en Docs-issue och en implementationsissue. Docs-issuen är #1946. Issuen är skapad i GitHub (#1945) och sammanfattad här. GitHub-issuen är bindande.

## Beslut

Tonys beslut 2026-11-30:

- Raden säger att en ny version finns och vilken. Formuleringen: **`Mimers :version is out. See what's new.`** Det är samma mening som klockans `inbox.release.published` redan har. Raden är en länk, så *See what's new.* säger vad ett klick ger.
- Issue 566 lägger till nyckeln `notifications.list.type.release.published` och ett test som kräver en radmening för varje notistyp i appen.
- Länken till `/changelog` ändras inte.
- Ingen ADR. Beslutet står redan i [[ADR-0106 Ändringsloggen]] § Tillägg 2026-11-30.
- Nedbrytning: en Docs-issue och en implementationsissue.

---

### 566. Releasenotisen i klockan namnger versionen

GitHub #1945. Efteråt säger klockans rad för en `release.published`-notis vilken version som är ute, med meningen *Mimers :version is out. See what's new.*, i stället för den generiska reservtexten. Ett test kräver en radmening för varje notistyp i appen.

**Läs:** GitHub-issuen #1945, [[ADR-0106 Ändringsloggen]] § Tillägg 2026-11-30, [[ADR-0077 Notislistan i appen]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `fixed` The notification about a new release now says which version is out, instead of a generic "You have a new notification".

**Beror på:** denna docs-issue
