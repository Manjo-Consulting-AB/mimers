---
id: how-do-i-link-to-another-item-in-a-note
title: "How do I link to another item in a note?"
type: faq
category: containers-and-items
updated: "2026-12-17"
order: 85
keywords: []
related: [how-do-i-format-a-note]
---
Type `[[` in a note to open a list of the items you can reach. Keep typing to narrow the list, then choose an item with the mouse or with Enter. Mimers inserts a link such as `[Motorn](item:01JABC…)` and you can keep writing around it. The toolbar above the note field has a *Link to item* button that types `[[` for you.

The same works in an item's description, a container's description, a task's notes, the note you add when you complete a task, a transaction's description, a loan's note, and in a custom field of type text: type `[[` there to link to another item, just as in a note. Number, date, yes/no and series fields never open the list.

The link follows the item, not its name. If someone renames the item or moves it to another place, the link still opens the right item, because Mimers saves the item's id rather than its name.

You can also paste the address of an item, for example `/containers/{container}/items/{item}`, straight into the note. It is treated as the same kind of link, and the text is left as you wrote it.

If you can no longer open the linked item — because it has been deleted or moved out of your reach — the link text is shown struck through instead of as a link. The same happens to anyone else who reads the note without access to the item.

The item you link to shows the link under *Linked from*. The list only contains items the reader can open, and it is not a relation: it does not appear on the map and gives nobody access. See [How do I format a note?](how-do-i-format-a-note) for the rest of the toolbar.
