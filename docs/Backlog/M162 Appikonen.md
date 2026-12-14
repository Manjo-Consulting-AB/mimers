# M162 · Appikonen

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-14. Efter milstolpen visar Mimers sin symbol, M:et med den blå droppen, när en användare sparar Mimers som app på skrivbordet eller hemskärmen, i stället för en generell ikon.

**Fyndet, Tony 2026-12-14:** den installerade appen visar inte M:et utan något generellt. Orsaken, verifierad i koden: inget webbmanifest, ingen `apple-touch-icon`, och `public/favicon.ico` är en tom fil.

**Ordningen:** en docs-issue (731) och en implementationsissue (732). Docs-issuen är #2405 och implementationsissuen #2406, båda skapade utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0042 Designsystemet]] § Tillägg 2026-12-14: ikonen när Mimers installeras. Det bygger vidare på symbolen och faviconen från issue 537 i [[M101 Logotypen]].

---

### 731. Appikonen i valvet

GitHub #2405. Docs-issue: tillägget i [[ADR-0042 Designsystemet]], den här milstolpen och raden i [[Backlog]].

**Läs:** [[M101 Logotypen]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 732. Webbmanifestet och appikonerna

GitHub #2406. Efteråt har Mimers ett webbmanifest med ikoner i 192 och 512 px, en maskerbar ikon, en `apple-touch-icon` och en riktig `favicon.ico`, alla ritade ur valvets symbol på skalets färg, och huvudet i `app.blade.php` länkar dem.

**Läs:** [[ADR-0042 Designsystemet]] § Tillägg 2026-12-14: ikonen när Mimers installeras

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `fixed` When you save Mimers as an app on your desktop or home screen, it now shows the Mimers logo.

**Beror på:** 731
