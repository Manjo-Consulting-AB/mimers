# M191 Vilande containrar

2026-12-24. Ett konto med fler containrar än planen tillåter har en aktiv container, och de andra vilar: de går att läsa och ta bort, men de är tysta och syns inte i någon sammanställning. Besluten står i [[ADR-0138 Vilande containrar]].

**Körordning:** 877 → 878 → 879 → 880 → 881 → 882. Milstolpen levereras i en och samma tagg och ska vara klar före Paddle-milstolpen. GitHub-issuerna är bindande.

---

### 877. Vilande containrar i valvet

GitHub #2795. Docs-issue: ADR-0138, den här milstolpen, kolumnerna i datamodellen och raderna i [[ADR-index]], [[Backlog]] och ADR-0009. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

### 878. Regeln och valet av aktiv container

GitHub #2796. `DormantContainers` svarar på vilka containrar som vilar, och plansidan låter ägaren välja den aktiva en gång.

**Läs:** [[ADR-0138 Vilande containrar]] § 1, 2 och Utformat av Claude

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` If you have more containers than your plan includes, you choose which one stays active.

**Beror på:** 877

### 879. En vilande container går att läsa och ta bort

GitHub #2797. Behörigheterna nekar allt som lägger till eller ändrar, och tillåter läsning, export och radering.

**Läs:** [[ADR-0138 Vilande containrar]] § 3 och 6

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` Paused containers can be read, exported and deleted, but not changed. Nothing is removed when you move to Free.

**Beror på:** 878

### 880. En vilande container är tyst

GitHub #2798. Inga påminnelser, inget kalenderflöde och inget innehåll i sammanställningarna och sökningen.

**Läs:** [[ADR-0138 Vilande containrar]] § 4, 5 och 8

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` Paused containers send no reminders and are left out of overviews and search.

**Beror på:** 878

### 881. Den vilande containern i gränssnittet

GitHub #2799. Märket *Paused* i listorna, en förklaring i containern och en rad i sökningen.

**Läs:** [[ADR-0138 Vilande containrar]] § 5

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** —

**Beror på:** 879, 880

### 882. Meddelandena och hjälpen om vilande containrar

GitHub #2800. Meddelanden när containrar börjar vila och sju dagar innan, och rättade texter i hjälpen och på plansidan.

**Läs:** [[ADR-0138 Vilande containrar]] § 7

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` We let you know which containers are paused, and seven days ahead when a Pro period from a code or an ownership transfer ends.

**Beror på:** 881
