# M189 De öppna sidorna

2026-12-23. Sidorna bakom startsidans sidfot får samma uttryck som startsidan. Besluten står i [[ADR-0136 De öppna sidornas uttryck]].

**Körordning:** 866 → 867 → 868 → 869 → 870. 871 väntar på Tonys godkännande av texten. 895 → 896 kom till 2026-12-27. GitHub-issuerna är bindande. 897 → 898 följer efter 896. 899 → 900 följer efter 898.

---

### 866. De öppna sidorna i valvet

GitHub #2768. Docs-issue: ADR-0136, den här milstolpen och raderna i [[ADR-index]], [[Backlog]], ADR-0119 och ADR-0132. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

### 867. Filmen centreras i delningsavsnittet

GitHub #2769. Mobilen med filmen under *Share without losing control* står mitt i sin kolumn i stället för till höger.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 866

### 868. Gästens skal på de öppna sidorna

GitHub #2770. Startsidans meny och sidfot blir egna komponenter, och en gäst får dem på alla öppna sidor. En inloggad behåller appens skal.

**Läs:** [[ADR-0136 De öppna sidornas uttryck]] § 1, 2 och 4

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` Help, pricing and information pages now share the look of the start page when you are not logged in.

**Beror på:** 867

### 869. Textsidorna blir läsbara

GitHub #2771. Sidhuvud, smalare textspalt, innehållsförteckning på långa sidor och tabeller som kort på mobilen.

**Läs:** [[ADR-0136 De öppna sidornas uttryck]] § 2 och 3

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` Terms, privacy and the other information pages are easier to read, also on a phone.

**Beror på:** 868

### 870. Prissidan och kontaktsidan i startsidans uttryck

GitHub #2772. Planernas kort, jämförelsen och kontaktformuläret får startsidans uttryck.

**Läs:** [[ADR-0136 De öppna sidornas uttryck]] § 2 · [[ADR-0119 Startsidan och prissidan]] § 2–8

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 869

### 871. About börjar med båten

GitHub #2773. Ny text på `/about`. Byggs först när Tony har godkänt texten.

**Läs:** [[ADR-0136 De öppna sidornas uttryck]] § 5

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 869

### 895. 404-sidan i valvet

GitHub #2883. Docs-issue: tillägget i ADR-0136 och raderna i [[ADR-index]] och [[Backlog]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** Inget

### 896. En egen 404-sida

GitHub #2884. En gäst får en säljande sida i startsidans uttryck, en inloggad en kort och hjälpsam i appens skal. Ett borttaget objekt ger samma sida som en okänd adress.

**Läs:** [[ADR-0136 De öppna sidornas uttryck]] § 2, 4 och Tillägg 2026-12-27

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` none

**Användartext:** `improved` A page that does not exist now helps you find your way back.

**Beror på:** 895

### 897. 404-sidan för objekt i valvet

GitHub #2886. Docs-issue: tillägget i ADR-0136 och raderna i ADR-0065, [[ADR-index]] och [[Backlog]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 896

### 898. En egen 404-sida för objekt

GitHub #2887. Ett objekt i papperskorgen kan återställas direkt från sin gamla adress. I övriga fall är sidan densamma, vad orsaken än är.

**Läs:** [[ADR-0136 De öppna sidornas uttryck]], båda tilläggen 2026-12-27 · [[ADR-0065 Den samlade papperskorgen]] § 3 och 8

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` If you open an old link to an item in the trash, you can restore it right there.

**Beror på:** 897

### 899. 404-sidan för containrar i valvet

GitHub #2888. Docs-issue: tillägget i ADR-0136 och raderna i ADR-0065, [[ADR-index]] och [[Backlog]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 898

### 900. En egen 404-sida för containrar

GitHub #2889. En container i papperskorgen kan återställas direkt från sin gamla adress, och från adressen till ett objekt i den. I övriga fall är sidan densamma, vad orsaken än är.

**Läs:** [[ADR-0136 De öppna sidornas uttryck]], tilläggen 2026-12-27 · [[ADR-0065 Den samlade papperskorgen]] § 3 och 8

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `improved` If you open an old link to a container in the trash, you can restore it right there.

**Beror på:** 899
