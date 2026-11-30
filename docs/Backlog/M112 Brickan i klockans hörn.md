# M112 · Brickan i klockans hörn

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-11-30. Ett fynd från Tony i staging: siffran för olästa notiser på klockan ritas mitt över ikonen, så den skymmer klockan. Den ska sitta uppe till höger på ikonens hörn, som på andra sociala medier: en röd rund bricka som hänger ut över hörnet. Orsaken är att brickan i `NotificationBell.vue` är `min-w-5` (20 px), alltså lika bred som ikonen (`h-5 w-5`). Den flyttas bara 4 px (`-right-1 -top-1`) och täcker därför nästan hela klockan. Samma klasser finns på båda formerna, sidhuvudets knapp och fliken i bottenraden. Det här är en rättelse av utseendet.

**Ordningen:** en Docs-issue och en implementationsissue. Docs-issuen är #1954. Issuen är skapad i GitHub (#1955) och sammanfattad här. GitHub-issuen är bindande.

## Beslut

Tonys beslut 2026-11-30:

- Brickan sitter på ikonens övre högra hörn, med sin mittpunkt på hörnet. Den är mindre än ikonen och har en kant i ytans färg som skiljer den från klockan, som i förlagan. Klockans kontur syns.
- Båda formerna får samma bricka: sidhuvudet och fliken i bottenraden.
- Antalet, `9+`, döljningen vid noll och skärmläsarens namn ändras inte.
- Ingen ADR, eftersom det här är en rättelse av utseendet.
- Nedbrytning: en Docs-issue och en implementationsissue.

---

### 568. Klockans bricka sitter i hörnet

GitHub #1955. Efteråt sitter siffran för olästa notiser på ikonens övre högra hörn i stället för över klockan, i både sidhuvudet och bottenraden.

**Läs:** GitHub-issuen #1955, [[ADR-0077 Notislistan i appen]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `fixed` The unread count on the bell now sits in the bell's top-right corner instead of covering the icon.

**Beror på:** denna docs-issue
