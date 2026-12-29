# Forge and Ubuntu checks

These settings live on the server. Deploying the PHP application does not change them. Run the checks over SSH as a sudo user, with an SSH key already installed, before changing SSH itself.

Activity audit rows stay in the existing `user_activities` and `user_activity_archives` tables. MySQL views keep the same columns. On MySQL, triggers reject updates and deletes. The nightly archive job is the one path that may move rows older than three months into the archive, and those archive rows cannot be edited or deleted afterward.

## SSH keys only

1. In Forge, open the server, then **SSH keys**, and confirm your key is listed.
2. On the server, read the effective SSH settings:

```bash
sudo sshd -T | grep -E 'passwordauthentication|permitrootlogin|pubkeyauthentication'
```

3. The result should be:

```text
pubkeyauthentication yes
passwordauthentication no
permitrootlogin no
```

4. If password login or root login is still enabled, put this file in place:

```bash
sudo tee /etc/ssh/sshd_config.d/00-gateway-hardening.conf >/dev/null <<'EOF'
PasswordAuthentication no
KbdInteractiveAuthentication no
ChallengeResponseAuthentication no
PermitRootLogin no
PubkeyAuthentication yes
EOF
sudo sshd -t && sudo systemctl reload ssh
```

5. Open a second terminal and confirm key login still works before closing the current session:

```bash
ssh -o PreferredAuthentications=publickey forge@YOUR_SERVER
ssh -o PreferredAuthentications=password -o PubkeyAuthentication=no forge@YOUR_SERVER
```

The password attempt should be refused.

## MySQL port 3306

1. In Forge, open the server, then **Network**. Port **3306** should not be listed for `0.0.0.0/0`. Leave **22** limited to the addresses you use, and leave **80** and **443** open for the site.
2. On the server:

```bash
sudo ufw status numbered
sudo ss -ltnp | grep 3306
grep -R "bind-address" /etc/mysql/mysql.conf.d/mysqld.cnf /etc/mysql/mariadb.conf.d/50-server.cnf
```

3. `ss` should show `127.0.0.1:3306` only. `bind-address` should be `127.0.0.1`.
4. If MySQL is listening on a public address, set `bind-address = 127.0.0.1` in the MySQL config and restart MySQL:

```bash
sudo systemctl restart mysql
```

5. When the database is on a different machine, allow port 3306 only from the app server’s private IP in that host’s firewall, and set `MYSQL_ATTR_SSL_CA` as described in `docs/encryption-and-backups.md`.

## Ubuntu security updates

Forge installs unattended security upgrades when it provisions a server. Confirm they are still active:

```bash
apt-cache policy unattended-upgrades
systemctl is-enabled unattended-upgrades
systemctl is-active unattended-upgrades
cat /etc/apt/apt.conf.d/20auto-upgrades
```

`20auto-upgrades` should contain:

```text
APT::Periodic::Update-Package-Lists "1";
APT::Periodic::Unattended-Upgrade "1";
```

In Forge, open the server and then **Settings**. Leave automatic security updates enabled if that option is shown. The Ubuntu commands above are the check that matters.

If the package is missing:

```bash
sudo apt-get update
sudo apt-get install -y unattended-upgrades
sudo dpkg-reconfigure -plow unattended-upgrades
```

## Deploy banner

The site detects a Forge or FileZilla deploy on its own. Open pages keep polling `/api/app-version` even in a background tab, and show “System is updating — please wait. This page will refresh automatically.” while Git is locked, the frontend manifest is being rebuilt, maintenance mode is on, or release files such as the Git ref, lock files, or `manifest.json` changed in the last five minutes. After that window, the page refreshes onto the new release.

The optional deploy-status commands still work if you want an explicit flag:

```bash
php artisan app:deploy-status start
```

```bash
php artisan app:deploy-status done
```

## Dependency audit during deploy

Put this after `php artisan migrate --force` in the Forge deploy script. `security:audit` writes the result to the deploy log and to the Laravel log, then exits 0, so a known advisory does not skip later deploy steps.

```bash
php artisan security:audit
```

The command also runs `npm audit` and writes that result to the same logs. It still exits 0 so a known advisory does not skip later deploy steps. The same check also runs weekly from the application scheduler. A daily task deletes leftover temporary files that are older than a day. The scheduler must be running in Forge (**Scheduler** on the site, or `schedule:run` every minute).

To fail a manual check when advisories exist, run:

```bash
composer security-audit
```

That command keeps Composer’s own exit code. Use it when you want a blocking review, and use `php artisan security:audit` on the deploy path.

## PostgreSQL connection

Hosted Postgres should use `DB_SSLMODE=require`. The application already chooses `require` when `DB_HOST` is not `127.0.0.1`, `localhost`, or `::1`, and `prefer` on those local hosts.

Create a database role that can use the application tables and is not a superuser. Point `DB_USERNAME` at that role. The default name `postgres` in `config/database.php` is only a local starting value.
