# M184 · Svenska som andra språk

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-22. När milstolpen är klar finns appen, mejlen, exporten, mallarna och hjälpen på svenska. Bara de testare Tony lagt på en lista får svenskan, tills Tony släpper den till alla.

**Ordningen:** docs-issuen (832) och spärren (833) först. Översättningarna 835–840 och 842 kan sedan byggas samtidigt, eftersom de skriver i skilda filer. 834 går före 841, och 842 före 843. Genomgången (844) kommer efter alla översättningar. Släppet till alla är en egen milstolpe, [[M186 Svenskan släpps till alla]].

GitHub-issuerna är bindande: #2678, #2679, #2680, #2681, #2682, #2683, #2684, #2685, #2686, #2687, #2688, #2689, #2690, #2691.

## Beslut

[[ADR-0133 Svenska som andra språk]].

---

### 832. Svenskan i valvet

GitHub #2678. Docs-issue: ADR-0133, den här milstolpen, raderna i [[ADR-index]] och [[Backlog]], och hänvisningar i tre ADR:er. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 833. Spärren, reserven och de första svenska texterna

GitHub #2679. `SWEDISH_TESTERS` avgör vem som får svenska, saknade texter visas på engelska, och `nav`, `common` och `date` översätts.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 6 · [[ADR-0034 Engelska vid lansering]] § Beslut

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 832

### 834. Mejlen går på mottagarens språk

GitHub #2680. `preferredLocale()` svarar med katalogen, mejl till en adress får mottagarens språk och en typ som saknas på svenska skickas på engelska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 5 till § 7 · `app/Support/Notification/EmailChannel.php`

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 833

### 835. Svenska: skalet, felen och uppgiftslistan

GitHub #2681. Startsidan i appen, meddelanden, fel, sök, uppgifter, dokument och ekonomi på svenska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 4

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 833

### 836. Svenska: objektets sida

GitHub #2682. Objektets sida, formulär, flikar och scheman på svenska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 4 · [[ADR-0035 Relationen mellan objekt]] § Beslut

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 833

### 837. Svenska: containern, delningen och inkorgen

GitHub #2683. Containerns sidor, delning, ägarbyte, papperskorg, inkorg och lagring på svenska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 4

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 833

### 838. Svenska: inställningarna och kontot

GitHub #2684. Profil, säkerhet, plan, familj, betrodda kontakter och dödsbo på svenska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 4

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 833

### 839. Svenska: inloggningen, Kom igång och kontakten

GitHub #2685. Inloggning, Kom igång, hjälpens ram, kontakt, kalender och export på svenska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 1 till § 4

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 833

### 840. Svenska: notiserna, historiken och agenterna

GitHub #2686. Notisinställningar, historik, AI-agenter, MCP och webhooks på svenska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 4

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 833

### 841. Svenska: mejlen, exporten och valideringen

GitHub #2687. Mejl, export, PDF-pärm och valideringsfel på svenska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 4 och § 7

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 834

### 842. Svenska: mallarna och hjälpens grund

GitHub #2688. Kategoriförslagen, hjälpens kategorier och sökning, och 39 artiklar på svenska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 1 till § 4 · [[ADR-0094 Hjälpcentret]] § 1 · [[ADR-0101 Mallarna]] § Beslut

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 833

### 843. Svenska: resten av hjälpen

GitHub #2689. De 34 återstående hjälpartiklarna på svenska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 och § 3

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 842

### 844. Genomgången av svenskan

GitHub #2690. Ett prov kräver en svensk text för varje engelsk, och resterna i koden rättas.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 6

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** —

**Beror på:** 835, 836, 837, 838, 839, 840, 841, 843

### 845. Mejlet på det andra språket

GitHub #2691. Notiser länkar till mejlet på det andra språket, och mejl med engångslänk eller till en adress utan konto har båda språken.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 5 och § 7 · [[ADR-0010 Notisarkitektur]]

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 841

### 847. Texterna säger det appen gör

GitHub #2696. Hjälpartiklarna, notistexterna och gränssnittstexterna beskriver det appen faktiskt gör, på engelska och svenska.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 6

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` Help articles and messages now describe more exactly what the app does.

**Beror på:** 844

### 848. Objektet, dokumenten och ekonomin på en smal skärm

GitHub #2697. Objektets sida, dokumentlistorna och ekonomivyerna ryms och går att använda på en smal skärm.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 6

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` The item page, documents and finances now fit better on a narrow screen.

**Beror på:** 844

### 854. Uppföljning till svenskan

GitHub #2733. Uppföljning i svenskan efter genomgången i 844.

**Läs:** [[ADR-0133 Svenska som andra språk]] § 2 till § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 844

### 857. Månadsnamnen under diagrammet på en telefon

GitHub #2748. Svenskans korta månadsnamn går in i varandra under *Utgifter över tid* på 390 px; antalet etiketter under `sm:` sänks från sex till fyra.

**Läs:** [[ADR-0131 Finances en valuta och en period]] § Diagrammen

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —
