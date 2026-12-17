# SMTPing Email Verifier for MailWizz

MailWizz 2.x extension that verifies email addresses with [SMTPing](https://smtping.com).

- **New subscribers**: subscribe forms and the MailWizz API refuse invalid, spamtrap, disposable and other harmful addresses, the same way MailWizz refuses blacklisted ones.
- **List imports**: each import chunk is checked in parallel; blocked addresses are skipped and reported as failures.
- **Existing lists**: pick a list in the extension settings, start a bulk verification, then fetch the results. Blocked addresses are added to the MailWizz email blacklist.
- **No surprise costs**: results are stored for 30 days, so an address is never paid for twice, and campaign sending never spends credits unless you turn it on.
- **Quick checks**: in the extension settings, run an offline check of one email or a catch-all check of one domain by hand. These are manual only; nothing changes for forms, imports, lists or campaigns.
- Fails open: if SMTPing cannot be reached or does not answer within the form timeout (8 seconds by default, adjustable from 3 to 30), addresses go through.

Requires MailWizz 2.0 or later, PHP 7.4 or later with cURL.

## Install

1. Download `smtping-email-verifier.zip` from the [latest release](https://github.com/smtping/smtping-mailwizz/releases/latest).
2. In MailWizz, open **Backend > Extend > Extensions**, click **Upload extension** and select the zip.
3. Click **Enable** next to SMTPing Email Verifier.
4. Click the extension name to open its settings, paste your API key from the [SMTPing dashboard](https://app.smtping.com), tick **Check new subscribers and imports** and save.

## Bands

| band | statuses | default action |
| --- | --- | --- |
| `safe` | valid, valid_catchall, alias | accepted |
| `avoid` | invalid, spamtrap, disposable, blacklisted, complainer, spambot, inbox_full, no_reply | blocked |
| `judgement` | catch_all, risky, risky_legacy, unknown, role and others | accepted (blocked if you choose "Avoid and judgement") |

- `risky`: We tried to check this mailbox, but its mail server could not be reached, refused our check, or accepted the address without any proof. It may exist or not. Send only to people who opened or clicked recently, in small batches. Charged like every verdict. Only unknown is free.
- `unknown`: We could not check this address this time, for example because its DNS did not answer. Unknown is free: check it again later.

## Credits

1 credit per verified address; unknown results are never charged. Every SMTPing account gets 25 free credits per day. See [pricing](https://smtping.com/pricing).

Quick checks in the settings page:

- **Offline check** (`POST /verify/offline`): SMTPing lists and earlier verifications only, no connection to the mail server. 1 credit for a reject or an earlier verdict, free when unknown.
- **Catch-all check** (`POST /checks/catchall`): enter a domain, or an email to check its domain. 1 credit, free when the answer is cached or unknown.

## Changelog

- **1.1.1** (2026-12-17): documents the new `risky` verdict (judgement band, like catch-all): accepted by default, blocked only if you choose "Avoid and judgement". Settings say "blocked" or "harmful" addresses where they said "risky", so they are not confused with this verdict.
- **1.1.0** (2026-12-09): manual offline check and catch-all check in the settings page (`verifyOffline()` and `checkCatchall()` in the API client). Default behaviour and costs are unchanged.

## Links

- [SMTPing API documentation](https://smtping.com/docs)
- Support: support@smtping.com
- Blog: [SMTPedia](https://smtpedia.com)

MIT License
