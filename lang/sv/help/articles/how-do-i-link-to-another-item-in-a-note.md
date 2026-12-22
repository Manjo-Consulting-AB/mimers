---
id: how-do-i-link-to-another-item-in-a-note
title: "Hur länkar jag till ett annat objekt i en anteckning?"
type: faq
category: containers-and-items
updated: "2026-12-22"
order: 85
keywords: [länk, länkar, länka, hänvisa, anteckning, anteckningar, länkas från, hakparentes, adress]
related: [how-do-i-format-a-note]
---
Skriv `[[` i en anteckning så öppnas en lista med de objekt du kommer åt. Skriv vidare för att korta listan och välj sedan ett objekt med musen eller med Enter. Mimers lägger in en länk, till exempel `[Motorn](item:01JABC…)`, och du kan fortsätta skriva runt den. Verktygsfältet ovanför anteckningen har knappen *Länk till objekt* som skriver `[[` åt dig.

Det fungerar likadant i ett objekts beskrivning, en containers beskrivning, en uppgifts anteckningar, anteckningen du lägger till när du bockar av en uppgift, en transaktions beskrivning, anteckningen på en utlåning och i ett eget fält av typen text. Skriv `[[` där för att länka till ett annat objekt, precis som i en anteckning. Fält för tal, datum, ja eller nej och serier öppnar aldrig listan.

Länken följer objektet och inte namnet. Om någon byter namn på objektet eller flyttar det till en annan plats öppnar länken ändå rätt objekt, eftersom Mimers sparar objektets id och inte namnet.

Du kan också klistra in adressen till ett objekt, till exempel `/containers/{container}/items/{item}`, direkt i anteckningen. Den räknas som samma slags länk, och texten står kvar som du skrev den.

Kan du inte längre öppna det länkade objektet, för att det har tagits bort eller flyttats utom räckhåll för dig, visas länktexten överstruken i stället för som en länk. Samma sak händer för andra som läser anteckningen utan åtkomst till objektet.

Objektet som du länkar till visar länken under *Länkas från*. Listan har bara med objekt som läsaren kan öppna. Den är inte en relation: den syns inte på kartan och ger ingen åtkomst. Resten av verktygsfältet beskrivs här: [Hur formaterar jag en anteckning?](how-do-i-format-a-note)
