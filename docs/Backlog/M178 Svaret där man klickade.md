# M178 · Svaret där man klickade

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-20 ur Tonys fynd att bekräftelsen på ett skickat mejl står i bannern överst, medan formuläret ser ut som innan. När milstolpen är klar står svaret där användaren klickade, och ett formulär som gjort sitt byts mot svaret.

**Läget i dag, verifierat 2026-12-20:** sju flashkoder från mejlflöden ritas av `FlashMessage.vue` överst i `AppLayout` och `AuthSplitLayout`. Formulären tömmer sina fält, men knapparna står kvar med samma text. `export-requested` rörs inte.

**Ordningen:** en docs-issue (798) och tre implementationsissues (799–801), i en rak följd. 799 bygger komponenten och tabellen som 800 och 801 använder. GitHub-numren är #2588, #2589, #2590 och #2591. GitHub-issuerna är bindande.

## Beslut

[[ADR-0042 Designsystemet]] § Tillägg 2026-12-20: svaret står där man klickade. Regeln är Tonys beslut. Komponenten, tabellen och svaret per yta är utformade av Claude.

---

### 798. Svaret där man klickade i valvet

GitHub #2588. Docs-issue. Tillägget i ADR-0042, den här milstolpen och raderna i [[ADR-index]] och [[Backlog]]. Ingen kod ändras.

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 799. Svaret på plats vid inloggningen

GitHub #2589. Komponenten `SentNotice.vue` och tabellen `FLASH_IN_PLACE` i `FlashMessage.vue`. Inloggningslänken på `/login/magic-link` och verifieringsrutan får svaret på plats. Knapparna heter *Use another address* och *Send again*.

**Läs:** [[ADR-0042 Designsystemet]] § Tillägg 2026-12-20: svaret står där man klickade

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 798

### 800. Svaret på plats i inställningarna

GitHub #2590. Lösenordsbytet, bytet av e-post och raderingen byter formuläret mot svaret. Knappen som tar fram formuläret igen heter *Start over*.

**Läs:** [[ADR-0042 Designsystemet]] § Tillägg 2026-12-20: svaret står där man klickade

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 799

### 801. Svaret på plats vid inbjudningarna

GitHub #2591. Inbjudan till en container och till familjen visar svaret under knappen, med adressen som bjöds in.

**Läs:** [[ADR-0042 Designsystemet]] § Tillägg 2026-12-20: svaret står där man klickade

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** 800
