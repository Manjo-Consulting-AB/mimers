# M123 · Uppgiftsformuläret

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-03. Formuläret där en uppgift skapas och redigeras kräver i dag att användaren förstår datamodellen: upprepningen heter *Fixed date on the calendar* och *Interval from last done*, datumfältet byter betydelse utan att det syns, *Reminder* beskriver inte vad den gör, beroendena ser ut att sparas med formuläret, och sex handlingar står på samma rad som formuläret. Milstolpen gör formuläret begripligt utan att ändra upprepningsmotorn, datamodellen eller serverns svar. Underlaget är en UX-genomgång 2026-12-03.

**Ordningen:** en Docs-issue (609) och tre implementationsissues. 610 väntar på 609. 611 och 612 är oberoende av 610 men rör `lang/en/ui.php`, och byggs i nummerordning. Docs-issuen är #2043. Issuerna är skapade i GitHub (#2044–#2046) utan Build och sammanfattade här. GitHub-issuerna är bindande. Issue 616 (#2084) lades till 2026-12-04 och väntar på 610 och 612.

## Beslut

Ingen ny ADR. Ingen ändring under `app/`: formuläret visar bara datum som servern redan skickar, och räknar aldrig fram ett datum i webbläsaren. Synligheten rättas i [[Scheman och uppgifter]] av issue 609.

---

### 609. Synligheten i valvet

GitHub #2043. Docs-issue. [[Scheman och uppgifter]] § Todo-listan beskriver att en öppen förekomst syns från att den skapas, och att `lead_days` bara styr påminnelsen. [[ADR-0005 Schema och förekomst]] får ett tillägg.

**Läs:** [[Scheman och uppgifter]] § Todo-listan

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 610. Formuläret förklarar upprepningen

GitHub #2044. Upprepningen heter *Does not repeat*, *According to calendar* och *After completion*. Datumfältets etikett följer typen och om man skapar eller redigerar. *Remind me* säger att det är en notis. En sammanfattning visar regeln och det datum servern redan känner. Listvalet står efter sammanfattningen och döljs där det saknar betydelse.

**Läs:** [[Scheman och uppgifter]] § De två återkommandetyperna, [[Scheman och uppgifter]] § Flödet när en uppgift markeras klar

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The task form now explains how a task repeats and when it is next due, and the reminder says what it does.

**Beror på:** 609

### 611. Beroendena för sig

GitHub #2045. Beroendena står i en egen del, *Dependencies*, efter formuläret och dess Save, och säger att de sparas direkt. Texterna säger om ett beroende gäller varje gång eller bara den här gången. Delen för den här gången ritas bara när det finns en öppen förekomst.

**Läs:** [[Scheman och uppgifter]] § occurrence_dependency

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` A task's dependencies now sit apart from the form and say whether they apply every time or this time only.

**Beror på:** —

### 612. Uppgiftens ⋯-meny

GitHub #2046. *Pause*, *Move…*, *Back to Inbox* och *Delete* flyttar in i en ⋯-meny, med samma villkor som i dag. Navigeringen stod kvar som länkar; issue 616 gör den till knappar. En pausad uppgift säger det överst på sidan.

**Läs:** [[ADR-0054 Inboxen]] § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Pause, Move and Delete on a task are now in a ⋯ menu, and a paused task says so at the top.

**Beror på:** —

### 616. Redigeringsvyns layout

GitHub #2084. Tillagd 2026-12-04 efter en genomgång av staging. Formuläret delas i *Details*, *Repetition* och *Lists* inom en gemensam ram, antal och enhet står på en rad som *Repeat every*, och Save står i formulärets footer. Sidan, navigeringen och formuläret delar en kolumn på `max-w-2xl`. *Back*, *Edit* och *Back to the task* blir knappar, och ⋯-menyn står för sig i samma rad. Formuläret delas med skapandet, så grupperingen gäller där också. Inga fält, villkor eller rutter ändras.

**Läs:** [[ADR-0042 Designsystemet]] § Beslut

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The task form is now grouped into details, repetition and lists, and its navigation uses buttons.

**Beror på:** 610, 612
