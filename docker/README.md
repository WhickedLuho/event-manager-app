# Docker environment

| Service | Purpose | Access |
|---|---|---|
| nginx | HTTPS reverse proxy with security headers: `/api` → Laravel, `/app/` → Reverb, everything else → Vue | https://localhost:8400 (`APP_PORT`) |
| certs | One-shot: creates the self-signed certificate in `docker/nginx/certs/` (delete the files to renew) | – |
| frontend | Vue 3 + Vite dev server (HMR) | through nginx only |
| backend | PHP 8.5-FPM, Laravel | internal only |
| worker | Queue worker: AI replies, e-mails, broadcasts | internal only |
| reverb | Laravel Reverb WebSocket server | through nginx (`/app/`) |
| mysql | MySQL 8.4 with InnoDB TDE | internal only |
| redis | Cache, queue, JWT blacklist | internal only |
| adminer | Database browser (localhost only) | http://localhost:8450 |
| swagger | API documentation, Swagger UI (localhost only) | http://localhost:8460 |
| mailpit | Local mail catcher | http://localhost:8430 (`MAILPIT_PORT`) |

## First start (PowerShell, from the repository root)

```powershell
Copy-Item .env.example .env   # then set the passwords and keys, see the main README
docker compose build
docker compose up -d
docker compose exec backend composer install
docker compose exec backend php artisan key:generate
docker compose exec backend php artisan jwt:secret --force
docker compose exec backend php artisan config:clear
docker compose restart worker reverb
docker compose exec -T mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysqldump -uroot --single-transaction --routines --databases $MYSQL_DATABASE > /backups/backup-$(date +%Y%m%d-%H%M%S).sql'
docker compose exec backend php artisan migrate --seed
docker compose exec backend php artisan kb:sync
```

`worker` and `reverb` restart in a loop until `composer install` has created the `vendor` directory, so they are restarted afterwards. `jwt:secret --force` skips the question about replacing the empty `JWT_SECRET` copied from `.env.example`.

The `frontend` container runs `npm ci` on startup, so the first start takes a minute or two (`docker compose logs -f frontend`). The app then opens at https://localhost:8400 (accept the self-signed certificate warning once); the "API: ok" chip in the header shows that the frontend–nginx–backend chain works.

There is a single `.env` file at the repository root, used by both Compose and Laravel (it is mounted into the containers as `/var/www/html/.env`). Laravel's database settings reference the MySQL values, so every secret appears only once. Docker creates an empty `backend/.env` file as the mount target; it is harmless and git-ignored – do not edit it. The first `composer install` creates `composer.lock`.

## Checks

```powershell
curl.exe -k https://localhost:8400/api/health
docker compose exec backend php artisan test
docker compose exec frontend npm run test
```

Expected response: `{"status":"ok","checks":{"database":"ok","redis":"ok"}}`.

## TDE check

```powershell
"SELECT STATUS_KEY, STATUS_VALUE FROM performance_schema.keyring_component_status WHERE STATUS_KEY='Component_status'; SELECT NAME, ENCRYPTION FROM INFORMATION_SCHEMA.INNODB_TABLESPACES WHERE NAME LIKE '%/%' AND NAME NOT LIKE 'mysql/%' AND NAME NOT LIKE 'sys/%';" | docker compose exec -T mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -uroot -t'
```

The SQL is sent through standard input, which avoids PowerShell quoting issues and keeps the password off the command line.

`Component_status` should be `Active`, and every table should show `ENCRYPTION = Y`.

## Backup and restore

Rule: back up before every database change (migration, schema change, data fix). The mysql container must be running (`docker compose up -d`), and migrations only run after a successful backup; `ls backups` shows the new file.

```powershell
# Back up to the backups/ directory with a timestamped filename
docker compose exec -T mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysqldump -uroot --single-transaction --routines --databases $MYSQL_DATABASE > /backups/backup-$(date +%Y%m%d-%H%M%S).sql'

# Restore (replace the filename with the desired backup). Does not remove tables created after the backup.
docker compose exec -T mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -uroot < /backups/backup-20261209-150000.sql'
```

Dumps are not encrypted (TDE protects only the running database's files), so they stay local in the git-ignored `backups/` directory. Encrypted backups are a production recommendation.

## Adminer

http://localhost:8450 – server: `mysql`, user and password from `.env` (`MYSQL_USER`/`MYSQL_PASSWORD`, or `root`/`MYSQL_ROOT_PASSWORD`). Change the theme with `ADMINER_DESIGN`, then run `docker compose up -d adminer`.

TDE encrypts the files on disk; an authenticated client (Adminer, Laravel) reads plain data through the server – this is expected. Only the MFA secret is also encrypted at field level. Adminer is reachable from the local machine only and is meant for development.

## API documentation

The specification is `docs/api/openapi.yaml` (OpenAPI 3.1).

- Swagger UI: http://localhost:8460 (reload the browser after editing the file).
- Postman: Import → `docs/api/openapi.yaml`.

Swagger UI's "Try it out" works for the bearer-token endpoints (paste the `access_token` from the login response into "Authorize"). It cannot call refresh: Swagger UI does not send the `refresh_token` cookie from another origin. The app itself runs on the same origin, where this works; use Postman for separate testing.

## Resource limits

Every service has CPU and memory limits (`deploy.resources.limits`), in total exactly 4.0 CPUs and about 3.9 GB RAM (mysql 1 GB, frontend 1.5 GB for `npm ci`, Vite and the tests, backend 512 MB, worker 256 MB, reverb and the smaller services 64–128 MB). Redis has its own 100 MB limit (`noeviction`): when full it returns errors instead of being killed at the container limit. Without limits, Docker Desktop shows the whole VM memory for every container and adds them up.

## Helpdesk: worker, Reverb, knowledge base

- The `worker` container processes the queue continuously (AI replies, password-reset e-mails, WebSocket messages); a manual `queue:work` is no longer needed. After code changes: `docker compose restart worker`.
- `reverb` is the WebSocket server; browsers reach it through nginx (`/app/`), PHP through the internal network (`reverb:8080`).
- The browser client (Laravel Echo + pusher-js) gets the public `REVERB_APP_KEY` as `VITE_REVERB_APP_KEY` from docker-compose; after changing the key, recreate the frontend: `docker compose up -d frontend`.
- The knowledge base is the repository's `knowledge/` folder (Markdown), mounted at `/var/www/html/knowledge`. After changes: `docker compose exec backend php artisan kb:sync`.
- The bot needs a Gemini API key in `.env` (`GEMINI_API_KEY`); without it the bot says it is unavailable and offers a human agent. Set your own random values for `REVERB_APP_KEY` and `REVERB_APP_SECRET` in `.env`.

## After changing nginx or Compose settings

nginx re-resolves the service names through Docker's DNS, so recreated containers do not cause 502 errors. After editing `docker/nginx/default.conf`, reload it with `docker compose restart nginx`.
