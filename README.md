# ErosAllure Bagisto deployment starter

This is an example production-oriented Docker Compose stack for an **existing** Bagisto 2.4/2.5 GitHub repository. Review it before using it. It assumes a fresh Ubuntu 24.04 VPS, root SSH access during bootstrap, Docker Engine plus Compose plugin, and Bagisto in `./shop` with `artisan` at that directory's root.

## What runs

- Caddy: domain validation, Let's Encrypt HTTPS, and www -> apex redirect.
- Nginx: serves Bagisto's public directory and passes PHP to PHP-FPM.
- PHP-FPM 8.4: Bagisto application and Composer.
- MySQL 8.0: durable `mysql_data` Docker volume.
- Redis 7.4: AOF-enabled durable `redis_data` volume for cache + queued jobs.
- Worker: processes the `default,broadcastable` queues.
- Host cron: executes the Laravel scheduler every minute.

Only TCP ports 80 and 443 are published by Compose; database and Redis aren't exposed.

## 1. VPS setup

Find the VPS IP in Hostinger hPanel. Create these Namecheap DNS records (provided domain DNS is managed by Namecheap): A `@` -> VPS IPv4; CNAME `www` -> `erosallure.com`.

Connect via SSH:

```bash
ssh root@YOUR_VPS_IP
```

Update/install Docker on Ubuntu using https://docs.docker.com/engine/install/ubuntu/ . With the official apt repository configured:

```bash
apt update && apt upgrade -y
apt install -y git curl unzip openssl ufw
apt install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
docker compose version
```

Use the Docker docs for repository bootstrapping. Ensure SSH access remains open before enabling UFW. Open TCP 80 and 443. Avoid publicly publishing MySQL and Redis ports: published Docker ports bypass some UFW rules.

## 2. Install this kit and clone code

```bash
mkdir -p /opt/erosallure
cd /opt/erosallure
# Extract the ZIP's contents HERE (not under a second nested folder).
git clone https://github.com/OWNER/REPO.git shop
# Check: test -f shop/artisan && test -f shop/composer.json
cp shop/.env.example shop/.env
ln -s shop/.env .env
```

For a private repo use an SSH deploy key or a fine-grained access token with least privilege; never paste a GitHub password into scripts or shell history.

**If shop/.env already exists or data is live, do not overwrite or seed blindly.**

## 3. Configure app environment

Merge `production-env-values.txt` into `shop/.env`, keeping package-specific settings from `.env.example`. Create two different passwords with `openssl rand -hex 24` and paste them as the database passwords. Ensure the web app uses `DB_HOST=mysql` and `REDIS_HOST=redis` (service names, not `localhost`).

Keep APP_KEY unchanged for an existing store. If new, generate it after installing Composer dependencies. Bagisto recommends `SESSION_DRIVER=database` for password-reset session invalidation.

Protect the env file; allow www-data read access:

```bash
chown root:33 shop/.env && chmod 640 shop/.env
mkdir -p shop/vendor shop/storage shop/bootstrap/cache
chown -R 33:33 shop/vendor shop/storage shop/bootstrap/cache
```

## 4. Start databases and app

```bash
cd /opt/erosallure
docker compose config --quiet
docker compose build app
docker compose up -d mysql redis app nginx caddy
docker compose ps
docker compose exec -u www-data app composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
```

For **brand-new databases only**:

```bash
docker compose exec -u www-data app php artisan key:generate
docker compose exec app php artisan storage:link
docker compose exec -u www-data app php artisan migrate --force
docker compose exec -u www-data app php artisan db:seed --force
docker compose exec -u www-data app php artisan optimize
docker compose up -d worker
```

If this is an existing database/store, instead restore the matching database and `storage/app` files, retain the original APP_KEY, and check version-compatible migrations. **Do not** run `db:seed` or `key:generate` again on a live store.

Bagisto seeds `admin@example.com` / `admin123` on a clean installation: **change that password immediately**, before promoting your shop publicly.

If you have customized frontend resources, ensure your compiled assets exist in `shop/public/themes/`; the standard distribution already includes prebuilt assets. Remove development-only `*-vite.hot` files on the live host.

## 5. Configure scheduler (host cron)

```bash
crontab -e
```

Add once:

```
* * * * * cd /opt/erosallure && /usr/bin/docker compose exec -T -u www-data app php artisan schedule:run >> /dev/null 2>&1
```

## 6. Inspect the site

```bash
curl -I https://erosallure.com
docker compose ps
docker compose logs --tail=100 app nginx caddy worker
docker compose exec -u www-data app php artisan schedule:list
docker compose exec -u www-data app php artisan indexer:index --mode=full
```

If SSL fails, check Namecheap DNS, TCP 80/443 on the Hostinger firewall, whether another process is listening on those ports, and `docker compose logs caddy`.

Check `https://erosallure.com/admin/login`. Review mail settings: use a real SMTP/transactional email service before accepting orders.

## 7. Backups

A database backup (remember to create an off-VPS copy):

```bash
mkdir -p /root/backups/erosallure
cd /opt/erosallure
set -o pipefail
docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" exec mysqldump --single-transaction --quick --no-tablespaces -u"$MYSQL_USER" "$MYSQL_DATABASE"' | gzip > /root/backups/erosallure/mysql-$(date +%F).sql.gz
tar -czf /root/backups/erosallure/storage-$(date +%F).tgz -C /opt/erosallure/shop storage/app
```

Back up `shop/.env` securely as well because APP_KEY is needed for restoration. Test a restore on a separate instance. VPS-local copies are not enough; copy them offsite encrypted, with retention and monitoring.

## 8. Updates

Take a verified backup first. For source-code changes:

```bash
cd /opt/erosallure/shop
git pull --ff-only
cd /opt/erosallure
docker compose exec -u www-data app composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
docker compose exec -u www-data app php artisan migrate --force
docker compose exec -u www-data app php artisan optimize
docker compose exec -u www-data app php artisan queue:restart
docker compose restart app worker
```

Use a maintenance window for migrations or breaking changes; if Dockerfile/Compose changes, rebuild/recreate containers (`docker compose up -d --build app worker`). Never use `docker compose down -v` against a live store: it removes named data volumes.

## Notes

- Bagisto 2.3 or earlier may require different PHP/asset build configuration.
- Some customized Bagisto apps require additional PHP extensions or package-specific startup steps.
- SMTP, payments, shipping, taxes, channel domain, monitoring, and offsite backups must be configured for a real production shop.
- You can later add Elasticsearch if catalog size/search needs justify it; avoid spending RAM on optional services before measuring performance.
- Don't open MySQL (3306) or Redis (6379) to the public internet.
- UFW alone does not control Docker-published port exposure, so publish only intended services.
