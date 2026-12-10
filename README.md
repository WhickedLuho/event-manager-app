# Event Management System

I am building this interview project with a Laravel REST API and a separate Vue frontend. The goal is to manage each user's own events and provide an AI helpdesk with human handoff.

**Work in progress:** backend authentication and the frontend scaffold are in place. Event management, the helpdesk and the remaining UI are still under development.

## Stack

| Area | Technologies |
|---|---|
| Backend | PHP 8.5, Laravel 13, Eloquent, Composer |
| Frontend | Vue 3, TypeScript, Vuetify, Vite, Axios, Node.js 24 |
| Storage | MySQL 8.4 with InnoDB encryption, Redis 8 |
| Authentication | JWT access/refresh tokens, Argon2id, TOTP MFA with recovery codes |
| Environment | Docker Compose, Nginx, PHP-FPM, Mailpit |
| Testing | PHPUnit, Vitest |
| Helpdesk | Laravel Reverb, Laravel AI SDK (Gemini Flash), Markdown knowledge base |

## Local setup

Requires Docker with Compose v2. PHP, Composer and Node.js run inside the containers.

1. Copy `.env.example` to `.env` in the repository root and set the MySQL and Redis credentials.
2. Run these commands from the repository root for a new environment:

```sh
docker compose build
docker compose up -d
docker compose exec backend composer install
docker compose exec backend php artisan key:generate
docker compose exec backend php artisan jwt:secret
docker compose exec backend php artisan config:clear
```

3. Back up the database before applying migrations, then create the schema and demo accounts:

```sh
docker compose exec -T mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysqldump -uroot --single-transaction --routines --databases $MYSQL_DATABASE > /backups/backup-$(date +%Y%m%d-%H%M%S).sql'
docker compose exec backend php artisan migrate --seed
```

The seeder creates `user@example.test`, `user2@example.test` and `agent@example.test`. Initial passwords are printed only when the accounts are created; users must change them after login.

The frontend installs its dependencies automatically on startup. The first start may take a few minutes.

Load the helpdesk knowledge base (Markdown files in `knowledge/`) and set `GEMINI_API_KEY` in `.env` for the AI assistant:

```sh
docker compose exec backend php artisan kb:sync
```

Queued jobs (AI replies, password-reset emails, broadcasts) are processed by the `worker` container automatically.

## Containers

| Service | Purpose | Default access |
|---|---|---|
| `nginx` | Entry point over HTTPS (self-signed certificate); security headers; routes API and frontend requests | https://localhost:8400 |
| `certs` | One-shot: creates the self-signed TLS certificate on the first start, then exits | Not published |
| `frontend` | Vue/Vite development server and automatic dependency installation | Not published |
| `backend` | Laravel API running on PHP-FPM | Not published |
| `mysql` | Database with InnoDB encryption and a separate keyring volume | Not published |
| `redis` | Cache, queued jobs and JWT blacklist | Not published |
| `worker` | Queue worker for AI replies, emails and broadcasts | Not published |
| `reverb` | Laravel Reverb WebSocket server | Through nginx (`/app/`) |
| `mailpit` | Captures local emails for inspection | http://localhost:8430 |
| `adminer` | Development database browser | http://localhost:8450 |
| `swagger` | OpenAPI documentation UI | http://localhost:8460 |

Ports can be changed in `.env`. Services without a public URL are accessed through the Compose network. Named volumes retain database/keyring data, Redis state and dependencies between container restarts.

API health check: https://localhost:8400/api/health.

## API documentation

Open Swagger UI at http://localhost:8460. It reads [docs/api/openapi.yaml](docs/api/openapi.yaml), mounted read-only into the container. Open https://localhost:8400 once and accept the certificate first, otherwise the browser blocks Swagger's API calls.

Use `POST /api/auth/login` to obtain an `access_token`, then paste the token into **Authorize** for protected endpoints. Test the refresh-cookie flow through the app or Postman. The same OpenAPI file can be imported into Postman.

## Tests

```sh
docker compose exec backend php artisan test
docker compose exec frontend npm run test
```

Further environment, backup and recovery details: [Docker guide](docker/README.md).

## Security

The app runs over HTTPS (self-signed certificate on https://localhost:8400; plain HTTP is redirected) with security headers set in nginx. [SECURITY.md](SECURITY.md) maps the controls to the OWASP Top 10:2025, with links to the code and the tests that verify them.

## Continuous integration

[GitHub Actions](.github/workflows/ci.yml) runs on every push and pull request: Pint, PHPUnit and `composer audit` for the backend; ESLint, Prettier, type-check, Vitest, the production build and `npm audit` for the frontend.
