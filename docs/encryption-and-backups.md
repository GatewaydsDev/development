# Encryption and backups

Searchable fields stay plaintext so indexes and MySQL views keep working. That includes project names, titles, door schedules, statuses, emails, phone numbers, and dates.

These values are encrypted with `APP_KEY` before they are stored. The cast still reads older plaintext until `php artisan app:encrypt-legacy-secrets` rewrites it. A second run changes nothing.

- `users.microsoft_client_secret`
- `push_subscriptions.public_key` and `push_subscriptions.auth_token`
- `client_payment_methods.customer_profile_id` and `client_payment_methods.payment_profile_id`
- `app_settings` row `user_defaults.password`

Views only check that the Microsoft secret is present, or pass the payment profile ids through for the application to decrypt. They do not filter, join, group, or sort on the secret text. Card brands and last four digits stay plaintext so payment lists can still display them.

The database has no SSN, EIN, tax id, or bank-account columns. Card numbers stay at Authorize.net. Account passwords stay hashed. SAM.gov, Authorize.net, mail, and AWS keys stay in the environment. `date_of_birth` and OSHA `signature_data` stay plaintext because MySQL views format or filter those columns.

## Transport

Set production `APP_URL` to `https://` plus the public site. Production then builds https links and redirects browser and API requests to https. The `/up` health check keeps the scheme of the probe. HTTPS responses include HSTS.

## Database TLS

A database on the same machine needs no TLS settings. When Forge connects to a remote MySQL server, set:

```
MYSQL_ATTR_SSL_CA=/etc/ssl/certs/ca-certificates.crt
MYSQL_ATTR_SSL_VERIFY_SERVER_CERT=true
```

Use the CA bundle that signed the database certificate. Set both values before `php artisan config:cache`. An empty `MYSQL_ATTR_SSL_CA` leaves the connection on its current local settings.

## Host and backups

- Enable encryption on the server disk and on provider volume snapshots.
- Keep database backups off the server, encrypted at rest. Point Forge backups at an encrypted bucket or volume.
- Store `APP_KEY` in the password manager with the Forge env file. Encrypted columns and encrypted sessions can be read only with that same key. Leave `APP_KEY` unchanged across deploys.
- After deploying, run `php artisan app:encrypt-legacy-secrets` once.
