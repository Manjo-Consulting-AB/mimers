# M160 · Hjälptexten bakom ett i

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-14. Efter milstolpen står taggfiltrets hjälptext på *Finances* bakom ett informations-i bredvid rubriken *Tags*, och rubrikerna i filterraden ser likadana ut.

**Fyndet, Tony 2026-12-14:** hjälptexten under *Tags* gjorde att rubrikerna i filterraden inte var lika.

**Ordningen:** en docs-issue (727) och en implementationsissue (728). Docs-issuen är #2396 och implementationsissuen #2397, skapad utan Build. GitHub-issuerna är bindande.

## Beslut

[[ADR-0124 Taggar på transaktioner]] § Tillägg 2026-12-14. Det ändrar var hjälptexten från issue 717 står, inte vad den säger.

---

### 727. Hjälptexten bakom ett i i valvet

GitHub #2396. Docs-issue: tillägget i [[ADR-0124 Taggar på transaktioner]], den här milstolpen och raden i [[Backlog]].

**Läs:** [[ADR-0124 Taggar på transaktioner]] § 9

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 728. Taggfiltrets hjälptext bakom ett i

GitHub #2397. Efteråt står taggfiltrets hjälptext bakom ett informations-i bredvid rubriken *Tags*, visas vid hovring och vid klick, och rubrikerna i filterraden ser likadana ut.

**Läs:** [[ADR-0124 Taggar på transaktioner]] § Tillägg 2026-12-14: hjälptexten bakom ett i

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `improved` The help text for the tag filter in Finances now sits behind an info icon next to the heading.

**Beror på:** 727
