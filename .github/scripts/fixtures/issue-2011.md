### Milstolpe

M119 Konto efter dödsfall · backlog-issue 586

### Mål

GitHub #2011. `estate:confirm-death` sätter `deceased_status = 'confirmed'`. Sessioner, API-token, passkeys, agentbehörigheter och kalenderflöden återkallas. Inloggning nekas med `auth.account_closed` i webben, API:et, MCP och kalenderflödet. Prenumerationen avslutas utan ny debitering, och notiserna till personen upphör. Medlemmarna läser men skriver inte, enligt regel 4 i § Behörighetsregler, och får ett besked som säger att containern inte längre kan ändras men inte varför.

### In scope

```shell
app/Actions/Estate/**
app/Http/Middleware/**
routes/web.php
tests/Feature/Estate/**
```

### Omfångsläge

spårad

### Out of scope

```shell
app/Models/Notification.php
docs/**
```

### Klart när

- [ ] Säkerhetsloggen får `account.deceased_confirmed` och `account.deceased_revoked`
