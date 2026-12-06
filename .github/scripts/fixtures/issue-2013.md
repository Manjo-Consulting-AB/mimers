### Milstolpe

M119 Konto efter dödsfall · backlog-issue 588

### Mål

GitHub #2013. Tabellerna `trusted_contact` och `trusted_contact_container`, och ytan på `/settings/security`. Användaren utser högst fem kontakter med omfång, behörighet och väntetid. Inboxen kan aldrig väljas. Kontakten accepterar inbjudan med ett konto med verifierad e-post. Att lägga till eller ändra kräver en nyligen bekräftad inloggning, mejlar användaren och skriver till säkerhetsloggen. `transfer` till mer än en kontakt för samma container nekas med `trusted_contact.transfer_conflict`. Kontakten ser i sina egna inställningar vems kontakt den är. En notis går till användaren när kontakten accepterar.

### In scope

```shell
app/Actions/TrustedContact/**
app/Http/Controllers/Settings/**
lang/en/ui.php
tests/Feature/TrustedContact/**
```

### Omfångsläge

spårad

### Out of scope

```shell
app/Models/Notification.php
docs/**
```

### Klart när

- [ ] Säkerhetsloggen får `trusted_contact.added` och `trusted_contact.removed`
