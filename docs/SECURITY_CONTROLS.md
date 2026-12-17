# Application security controls

This map is for the System Security Plan and POA&M. It covers the Laravel portal only. Wireless networks, mobile-device management, physical badges, and personnel screening are outside this application and are not marked implemented here.

NIST IDs are from SP 800-171 Rev. 2.

## Implemented in the application

| NIST | Control | Where |
| --- | --- | --- |
| 3.5.7 | Passwords require 12 characters, mixed case, a number, and a symbol | `app/Providers/AppServiceProvider.php` |
| 3.1.8 | Three failed sign-ins block the account. Login and sign-in-code routes are throttled | `app/Support/LoginLockout.php`, `routes/auth.php` |
| 3.1.10 | The workspace locks after a shorter idle period than the server sign-out | `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/Layouts/AuthenticatedLayout.tsx` |
| 3.1.11 | Idle time signs the session out | `app/Http/Middleware/ExpireIdleSession.php`, `SESSION_IDLE_TIMEOUT_MINUTES` |
| 3.1.11 | A session also ends after `SESSION_ABSOLUTE_TIMEOUT_MINUTES` (default 12 hours) from sign-in | `config/session.php`, `ExpireIdleSession.php` |
| 3.1.11 | Password, user level, role, and deactivation end older sessions | `app/Support/SessionControl.php`, `users.sessions_invalid_before` |
| 3.1.3 | NDA records stay closed unless the user is allowed, and the view is logged | `app/Support/NdaAccess.php` |
| 3.1.3 | Private files are downloaded through a controller check. Job and client photos are logged with the other file events | `UserActivityLogger::logFileAccess` |
| 3.3.1 | Sign-in, failed sign-in, failed sign-in code, record changes, and file access are logged with user, IP, user agent, time, action, and target | `user_activities`, `app/Support/LoginAudit.php` |
| 3.3.1 | Password changes log the field name, not the password | `app/Observers/AuditModelObserver.php` |
| 3.3.8 | Activity rows cannot be updated or deleted, except the archive job | `app/Services/Database/PostgresSchemaObjects.php` |
| 3.13.8 | Session cookies are HttpOnly, Secure, and SameSite. CSRF is enabled | `config/session.php`, `bootstrap/app.php` |
| 3.13.8 | Hosted Postgres uses `sslmode=require`. Local hosts use `prefer` | `app/Support/DatabaseEngine.php` |
| 3.13.11 | Selected secrets use `SafeEncrypted` | Microsoft client secret, sign-in phone, push keys, payment profile ids |
| 3.1.9 | The sign-in page shows an authorized-use sentence. `SYSTEM_USE_NOTICE` replaces it | `app/Support/SystemUseNotice.php`, `config/security.php` |
| 3.6.2 | The third failed sign-in opens a security incident | `LoginLockout::recordFailure`, `security_incident_reports` |

## POA&M

| NIST | Gap | Next step |
| --- | --- | --- |
| 3.5.3 | Sign-in codes are email or SMS, and only after a user turns them on. The privileged-user middleware is not on the request stack. The master account skips codes. Authenticator-app codes are not built | Decide enrollment before wiring `EnsurePrivilegedTwoFactor`. Keep email and SMS if an authenticator app is added |
| 3.1.4 | Super Admin passes Gate checks before policy methods run | Leave the bypass. Record the accepted roles in the SSP |
| 3.1.3 | There is no CUI flag separate from NDA | Add one only when a record must be handled differently from NDA |
| 3.1.3 | Private downloads use an authorized controller, not a short-lived signed URL | Add a signed URL only for a download that has no controller check |
| 3.13.8 | Content-Security-Policy is report-only and allows inline scripts | Enforce it after a browser pass |
| 3.13.8 | `sslmode` is `require`, not `verify-full` | Move to `verify-full` when the server certificate name is stable |
| 3.1.5 | The database default user name is `postgres` | Create a non-superuser role and set `DB_USERNAME` on the server. See `docs/forge-server-hardening.md` |
| 3.4.1 | Composer still reports Laravel 11 advisories. The deploy audit is allowed to exit 0 | Stay on Laravel 11 until an upgrade is planned |

## Server settings

`APP_DEBUG` defaults to false in `config/app.php`. Production must keep it false.

`SESSION_ABSOLUTE_TIMEOUT_MINUTES` defaults to 720. Set it to 0 to turn the absolute limit off. Idle sign-out stays on `SESSION_IDLE_TIMEOUT_MINUTES`.

`SYSTEM_USE_NOTICE` replaces the sign-in sentence. Leave it empty to keep the built-in sentence.
