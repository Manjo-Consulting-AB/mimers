# M167 · Anteckningens verktyg

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-17. Efter milstolpen slutar anteckningsfältet växa vid 50 rader och scrollar därefter. Det får en kort verktygsrad som skriver Markdown åt den som inte kan det, och anteckningen går att öppna i helskärm. Kryssrutorna går att bocka av, målet visar vilka items som länkar hit, versionshistoriken visar vad som ändrats och en sökträff visar var den träffade.

**Tonys beslut (2026-12-17):** taket på 50 rader, de fem förslagen om det systemet redan stödjer, helskärmen och en verktygsrad byggd i Vue utan nytt paket.

**Ordningen:** först en docs-issue (760). Sedan anteckningsrutan i tur och ordning, eftersom alla tre rör `ItemNotes.vue`: taket (761), verktygsraden (762), helskärmen (763) och kryssrutorna (764). Därefter *Linked from* (765), versionshistoriken (766) och sökträffen (767). Hjälpen kommer sist (768), eftersom den beskriver allt det andra. GitHub-numren står under varje rubrik. Det är GitHub-issuerna som är bindande.

## Beslut

[[ADR-0127 Anteckningens verktyg]]

---

### 760. Anteckningens verktyg i valvet

GitHub #2481. Docs-issue: ADR-0127, tilläggen i ADR-0066 och ADR-0117, raden i ADR-indexet, den här milstolpen och raden i [[Backlog]].

**Läs:** —

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 761. Fältet slutar växa vid 50 rader

GitHub #2482. Redigeringsfältet växer med texten upp till 50 rader och scrollar därefter. Läsläget visar hela anteckningen.

**Läs:** [[ADR-0127 Anteckningens verktyg]] § 1

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` A long note no longer pushes the rest of the item page down while you edit it; the field stops at 50 lines and scrolls.

**Beror på:** 760

### 762. Verktygsraden

GitHub #2483. En verktygsrad ovanför fältet i redigeringsläget med fetstil, kursiv, genomstruken, rubrik, listor, checklista, länk och länk till item, med kortkommandon, ångra i ett steg och markeringen kvar.

**Läs:** [[ADR-0127 Anteckningens verktyg]] § 2 · [[ADR-0117 Länkar mellan items i anteckningen]] § 7

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` Notes have a small toolbar for bold, italic, headings, lists, checklists and links, so you can format a note without knowing Markdown.

**Beror på:** 761

### 763. Anteckningen i helskärm

GitHub #2484. En knapp på anteckningens kort öppnar anteckningen i hela fönstret, i läs- och redigeringsläget, också på mobil.

**Läs:** [[ADR-0127 Anteckningens verktyg]] § 3 · [[ADR-0111 Kartan i helskärm]] § 6

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` You can open an item's note in full screen to read or write without anything else on the page.

**Beror på:** 762

### 764. Kryssrutor som går att bocka av

GitHub #2485. Den som har `update` bockar av en kryssruta direkt i den ritade anteckningen. Servern byter `[ ]` mot `[x]` på rätt rad.

**Läs:** [[ADR-0127 Anteckningens verktyg]] § 4 · [[ADR-0066 Itemets anteckning]] § 2, 6, 7 och 10

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` You can tick off a checklist in a note directly, without opening the note for editing.

**Beror på:** 763

### 765. Linked from

GitHub #2486. Itemets sida visar de items vars anteckning eller beskrivning länkar hit, filtrerade med samma åtkomstvillkor som sökningen.

**Läs:** [[ADR-0127 Anteckningens verktyg]] § 5 · [[ADR-0117 Länkar mellan items i anteckningen]] § 1–4

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** `new` An item now shows which of your other items link to it from their notes or description.

**Beror på:** 764

### 766. Vad som ändrats i anteckningen

GitHub #2487. Versionsdialogen visar en ändrad anteckning som en jämförelse rad för rad i stället för hela den gamla texten.

**Läs:** [[ADR-0127 Anteckningens verktyg]] § 6 · [[ADR-0088 Versionshistorik för items]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Version history shows which lines of a note changed instead of the whole old text.

**Beror på:** 765

### 767. Sökträffens utdrag

GitHub #2488. En sökträff där namnet inte innehåller sökordet visar ett utdrag ur beskrivningen eller anteckningen med sökorden markerade.

**Läs:** [[ADR-0127 Anteckningens verktyg]] § 7 · [[ADR-0120 Länkar mellan items i fler fält]] § 5

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` Search results show the part of the description or note that matched when the name did not.

**Beror på:** 766

### 768. Hjälpen om anteckningen

GitHub #2489. En hjälpartikel om att formatera anteckningen, en länk dit under fältet och artikeln om länkar uppdaterad.

**Läs:** [[ADR-0127 Anteckningens verktyg]] § 8

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` A new help article explains how to format notes, tick off checklists, use full screen and see which items link to an item.

**Beror på:** 767
