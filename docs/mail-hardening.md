# Mail hardening

Use this checklist so local, staging, and test traffic never sends synthetic recipients through production Microsoft 365.

## Application

1. Keep `MAIL_SANDBOX_ONLY=true` on local and staging. Production should set `MAIL_SANDBOX_ONLY=false`.
2. Leave `MAIL_MAILER=log` or `array` outside production. Mailpit can use `MAIL_MAILER=smtp`, `MAIL_HOST=127.0.0.1`, and `MAIL_PORT=1025`.
3. Optional: set `MAIL_SANDBOX_SINK` to a non-production catch mailbox. Leave it empty to drop synthetic recipients.
4. Test fixtures use `MAIL_FIXTURE_*` addresses on `sink.test`. Do not point those fixtures at `gateway-ds.com`.
5. Transactional From addresses come from `MICROSOFT_MAIL_FROM`, `MICROSOFT_NOTIFICATION_FROM`, `MICROSOFT_TWO_FACTOR_FROM`, `CONTACT_FORM_TO`, and assigned `users.microsoft_mailbox` values.
6. Production rejects a Graph send when the From mailbox is not one of those configured senders.

## Microsoft 365 and DNS

These steps are manual. The app cannot finish them.

1. **SPF.** Publish one SPF TXT record for `gateway-ds.com` that includes Microsoft 365 (`include:spf.protection.outlook.com`) and no unused senders.
2. **DKIM.** Enable DKIM for `gateway-ds.com` in Microsoft 365 Defender. Publish the two selector CNAMEs Microsoft provides, then turn signing on.
3. **DMARC.** Publish `_dmarc.gateway-ds.com` starting at `p=none` with rua reporting, then move to `quarantine` or `reject` after the reports are clean.
4. **Connectors.** Review Exchange connectors so only Microsoft 365 and approved apps can relay as `@gateway-ds.com`.
5. **Graph app audit.** Confirm the Entra app has `Mail.Send` only for the intended mailboxes, admin consent is current, the client secret is rotated, and unused secrets are removed.
6. **Aliases.** Use verified mailboxes or aliases for sales, notifications, and `GDS 2 Factor`. Do not send 2-factor or admin alerts from an unverified personal alias.
7. **NDR watch.** After a deploy, confirm Message Trace has no `550 5.1.10`, `User blocked`, or 2-factor mail to `.example`, `.test`, or other fixture domains.

## Bounce and error paths

Graph and sandbox failures return a short status. They do not include message bodies, access tokens, or recipient addresses.
