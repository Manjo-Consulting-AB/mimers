**Last updated: 30 November 2026**

This page answers the security questions we are asked most. It promises nothing that we do not do. Where something is not done, we say so.

## Encryption

- All traffic to and from Mimers goes over TLS.
- Passwords are stored as bcrypt hashes. Sign-in links and codes are stored as SHA-256 hashes.
- Two-factor (TOTP) secrets and webhook secrets are encrypted in the database.
- For a passkey, the server stores only the public key. The private key never leaves your device.
- Your content (items, notes and attachments) is **not** encrypted at application level. It is protected by access control and by the environment of our host.
- Backups are encrypted with restic before they leave the server. The key is held by Manjo Consulting AB, not by the host.

## Hosting and backups

Mimers runs at Inleed, in Sweden and France (EU).

The database and all files are backed up every night at Inleed. Copies are also kept on a separate server that Manjo Consulting AB owns: the database daily and the files weekly. Data that you have deleted for good stays in backups for up to 12 months. When a backup is restored, the deletions are applied again.

## Who can access your content

At Manjo Consulting AB, only the system administrator has technical access to the server, the database and the backups.

At Inleed, the technicians who operate the system have access. Their access is governed by Inleed's [data processing agreement](https://inleed.se/bitradesavtal.pdf) with us.

We read your content only when operations, security, support or the law requires it (see section 5 of our [Privacy Policy](/privacy)).

You can see your own sign-ins and active sessions on `/settings/security`, and you get an email when someone signs in from a browser you have not used before. Access made directly in the database cannot be shown to you.

## Your account

- You sign in with a password, with an email link or with a passkey. A passkey replaces both the password and the TOTP code, because it is already two factors (your device plus biometrics or a PIN) and cannot be phished. When two-factor is turned on, a TOTP code is required for the password and for the email link.
- The owner of an account can require two-factor from the people they share with. A passkey meets the requirement, but only in a web session that was signed in with a passkey. Agents and API tokens count as two-factor only when the person has TOTP.
- You add and remove passkeys on `/settings/security`, and we send an email when a passkey is added. Passkeys apply to the web, not to the API.
- Web sessions expire after 2 hours of inactivity, unless you tick Remember me when you sign in. Then that browser stays signed in for 30 days. Deleting a session, signing out everywhere else or changing your password signs out every remembered browser.
- API tokens are valid for 90 days.
- An agent's OAuth token is valid for 1 hour. The agent stays connected as long as it is used at least every 30 days, until you disconnect it or change your password.
- You disconnect agents on `/settings/agents`. Changing your password signs out all your other sessions and agents.

## AI

We do not use your content to train AI models, and we do not analyse it for advertising or profiling. An agent that you connect yourself is governed by the terms of that provider.

## Vulnerabilities and patching

Critical vulnerabilities are fixed within 72 hours and high ones within 7 days of becoming known to us. Our dependencies are checked daily.

No external penetration test has been done yet.

## Reporting a vulnerability

Report it through [the contact form](/contact?category=security). We confirm receipt within 3 working days.

**In scope:** `mimers.app` and its subdomains.

**Out of scope:** denial-of-service attacks, social engineering, physical attacks, and reading, changing or deleting other people's data beyond what is needed to show the flaw.

If you test in good faith and follow these rules, we will not report you to the authorities and will not bring legal claims against you. We do not run a bug bounty.

Our `security.txt` is at `/.well-known/security.txt`.

## Incidents

We notify the customer within 24 hours of a breach affecting the customer's data being confirmed. We report to the Swedish Authority for Privacy Protection (IMY) as GDPR Article 33 requires.

## Subprocessors and DPA

See the list of [subprocessors](/subprocessors) and our [Data Processing Agreement](/dpa). Changes to subprocessors are announced 30 days in advance.
