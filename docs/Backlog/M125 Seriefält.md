# M125 · Seriefält

Del av [[Backlog]]. Konventionerna som varje issue förutsätter står i indexet. Läs dem en gång, inte per issue.

Tillagd 2026-12-04. Efter milstolpen kan ett eget fält vara en serie: tal med tidpunkt, för ett item och ett fält. Varje värde har datum och klockslag, så två mätningar samma dag ligger i rätt ordning. Det kan vara motortimmar, lagersaldot för en produkt eller värdet på en portfölj vid varje avstämning. Människa och agent har samma rätt att skriva i serien. Itemet visar senaste värdet, och seriens värden visas som ett diagram.

**Ordningen:** en Docs-issue (617) och tre implementationsissues. 618 väntar på 617. 619 och 620 väntar på 618. Docs-issuen är #2087. Issuerna är skapade i GitHub (#2088–#2090) utan Build och sammanfattade här. GitHub-issuerna är bindande.

## Beslut

[[ADR-0115 Seriefält]], föreslagen 2026-12-04. § 1 till § 4 är Tonys, och resten är utformat av Claude. Serier under *Costs* och diagram på containerns översikt står kvar i [[Tankar]].

---

### 617. Beslutet i valvet

GitHub #2087. Docs-issue. `item_field_point` skrivs in i [[Items och organisation]], typen `series` läggs till i § item_field, och § Sök och filtrering får en mening om senaste värdet. [[ADR-0089 Egna fält på items]] och [[ADR-0087 MCP-server för agenter]] får varsitt tillägg.

**Läs:** [[ADR-0115 Seriefält]]

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** —

**Beror på:** —

### 618. Serien i databasen, REST och exporterna

GitHub #2088. Typen `series`, tabellen `item_field_point`, skrivningen som speglar senaste värdet i `item_field_value`, REST-rutterna för seriens värden, gränsen, kvoten, händelseloggen, versionerna och exporterna.

**Läs:** [[ADR-0115 Seriefält]] § 4 till § 9, [[Items och organisation]] § item_field_value

**Axlar:** `ambiguity` low · `blast_radius` cross-module · `risk_class` elevated

**Användartext:** —

**Beror på:** 617

### 619. Agentens verktyg för serien

GitHub #2089. `series_record` och `series_list`. `items_get` visar senaste värdet, och `fields_create` nämner typen.

**Läs:** [[ADR-0115 Seriefält]] § 10

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` elevated

**Användartext:** `new` Agents can record a value in a series field, like engine hours or stock at a given time.

**Beror på:** 618

### 620. Serien på itemets vy

GitHub #2090. Typen *Series* i typväljaren. Itemets vy visar senaste värdet, och en dialog lägger till ett värde. Diagrammet och listan visar seriens värden, och varje värde går att ändra och ta bort. Hjälpartikeln om egna fält får typen.

**Läs:** [[ADR-0115 Seriefält]] § 11

**Axlar:** `ambiguity` low · `blast_radius` contained · `risk_class` none

**Användartext:** `new` A custom field can be a series of numbers over time, shown as a chart on the item.

**Beror på:** 618
