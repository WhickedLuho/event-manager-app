# Event Management System

An interview project: a web application where every user manages their own events, with a helpdesk chat that answers questions automatically and hands the conversation over to a human agent on request.

It is built as a Laravel REST API and a separate Vue single-page app, and the whole environment runs in Docker Compose.

## Features

- **Events:** create, list, edit the description and delete your own events. The list is paginated (20/30/50/80 per page) and has a search on title and description, a date range, a past/upcoming filter and sorting by date, title or creation time.
- **Sign-in:** login page without public registration. The demo accounts get a random initial password that has to be changed on the first login. Forgotten passwords can be reset by e-mail.
- **Two-factor authentication:** optional TOTP (Google Authenticator and compatible apps) with a QR code and one-time recovery codes.
- **Helpdesk:** a chat panel on every page. The assistant answers from a Markdown knowledge base. When it cannot help, or the user asks for it, the conversation is handed over to a human agent.
- **Agent page:** agents see the waiting and earlier conversations, claim one, reply in real time and close it.
- **Voice calls:** an agent can call the customer of a claimed conversation directly in the browser.

## Requirements and implementation

**Type:** *Required* = asked for in the task, *Preferred* = preference stated in the task, *Bonus* = optional task item, *Added* = my own addition beyond the task.

| Type | Requirement | Implementation |
|---|---|---|
| Required | Separate frontend and backend, REST API over HTTP | Vue 3 SPA and a Laravel 13 JSON API behind one nginx entry point |
| Required | Event title and date/time are required, description is optional | Validated in the API and in the form; dates are stored in UTC and shown in local time |
| Required | Create, list, edit the description, delete | Events page with a data table and dialogs |
| Required | Multiple users with separated events | Every query is scoped to the signed-in user; another user's event returns 404 |
| Required | Login page without public registration | Seeded accounts only; the seeder can be rerun and never overwrites existing users or passwords |
| Required | Protected core functions, checked by the backend | JWT on every API route, a role check for the agent area and per-record policies |
| Required | Password reset | Reset link by e-mail (Mailpit locally) with a single-use token; every session is revoked after the change |
| Required | API authentication: OAuth 2.0, JWT or Basic over TLS | JWT access token (15 minutes) and an HttpOnly refresh cookie (7 days) |
| Required | Secure data storage | Argon2id password hashes; database and Redis reachable only on the internal Docker network |
| Required | Access protection and encryption | HTTPS with security headers, token revocation on logout |
| Required | Helpdesk understands free-text questions and answers automatically | Gemini Flash (the provider is configurable) answers from a Markdown knowledge base, processed by a queue worker |
| Required | Hand over to a human on request | The assistant or the **Talk to a person** button hands the conversation over |
| Required | Separate agent role and interface | `agent` role with its own API routes and page; regular users get 403 |
| Required | Agents see earlier chats and reply to new ones | Queue of waiting, active and closed conversations with the full history |
| Required | Every endpoint and payload documented (OpenAPI or Postman) | OpenAPI 3.1 specification; it can also be imported into Postman |
| Required | Video (5–10 minutes) and presentation | Submitted separately |
| Preferred | Feature-based frontend | `frontend/src/features/` (auth, events, helpdesk, agent, profile, call) |
| Preferred | Service layer on the backend | Thin controllers, business logic in `backend/app/Services/` |
| Preferred | Laravel and Vue.js | Laravel 13 (PHP 8.5) and Vue 3 (TypeScript, Vuetify) |
| Bonus | MFA | TOTP with QR setup, a login step, recovery codes, and disabling with the password and a code |
| Bonus | OWASP Top 10 | Controls mapped to the OWASP Top 10:2025 in [SECURITY.md](SECURITY.md), with links to the code and the tests |
| Bonus | Voice support | Browser-to-browser voice call (WebRTC) between the agent and the customer |
| Added | Forced password change | Random initial passwords; the API blocks everything else until the user sets their own |
| Added | Refresh token rotation | Opaque, hashed refresh tokens rotated on every use; reusing an old one revokes the whole session family |
| Added | Sign-out in every tab | Logging out in one tab signs out the other open tabs too |
| Added | Encryption at rest | MySQL InnoDB encryption (TDE) for every table, and field-level encryption of the MFA secret |
| Added | Rate limits and audit log | Limits on login, MFA, password reset, helpdesk and call endpoints; sign-ins, security changes, event changes, helpdesk and call actions are logged |
| Added | Event list tools | Server-side pagination (20/30/50/80), search, date range, past/upcoming filter and sorting |
| Added | Real-time updates | New messages, handovers and claims arrive instantly over WebSocket (Laravel Reverb) |
| Added | Swagger UI | Interactive API documentation at http://localhost:8460 |
| Added | Continuous integration | GitHub Actions: code style, tests, type-check, build and dependency audit |
| Added | Operations | Resource limits for every container and a backup-before-migration rule ([Docker guide](docker/README.md)) |

## Architecture

```mermaid
flowchart LR
    Browser["Browser<br/>Vue SPA"] -->|HTTPS| Nginx[nginx]
    Nginx -->|"/"| Vite["frontend<br/>Vite"]
    Nginx -->|"/api"| API["backend<br/>Laravel API"]
    Nginx -->|"/app (WebSocket)"| Reverb[reverb]
    API --> MySQL[("MySQL<br/>encrypted at rest")]
    API --> Redis[("Redis<br/>cache, queue, tokens")]
    Redis --> Worker[worker]
    Worker --> Gemini["Gemini API"]
    Worker --> Mailpit[mailpit]
    API --> Reverb
    Worker --> Reverb
    Browser <-.->|"WebRTC audio"| Browser2["Other browser"]
```

- **Authentication:** the access token lives only in memory; the refresh token is an opaque, hashed value in an HttpOnly cookie, rotated on every use. Logout, a password change and disabling MFA revoke the sessions; logout also signs out the other tabs.
- **Backend:** controllers validate (form requests) and authorize (policies), services hold the logic, and important actions are written to an audit log.
- **Helpdesk:** the user's message is saved at once and the assistant's answer comes from a queued job, so a slow AI call never blocks the request. New messages, handovers and claims reach the browsers through private WebSocket channels.
- **Voice:** the audio goes directly between the two browsers, encrypted with DTLS-SRTP. The API keeps only the call state in Redis and relays the connection setup; the audio is not recorded.

## Stack

| Area | Technologies |
|---|---|
| Backend | PHP 8.5, Laravel 13, Eloquent, jwt-auth, Laravel AI SDK, Laravel Reverb |
| Frontend | Vue 3, TypeScript, Vuetify, Vue Router, Axios, Laravel Echo, Vite |
| Storage | MySQL 8.4 with InnoDB encryption, Redis 8 |
| Environment | Docker Compose, nginx, PHP-FPM, Mailpit, Adminer, Swagger UI |
| Quality | PHPUnit, Pint, Vitest, ESLint, Prettier, vue-tsc, GitHub Actions |

## Getting started

Requires Docker Desktop (or Docker Engine) with Compose v2. PHP, Composer and Node.js run inside the containers. Run the commands from the repository root; they are written for PowerShell and work the same way in a Unix shell, except `Copy-Item` and `Remove-Item` (`cp` and `rm`).

**1. Create the environment file.**

```powershell
Copy-Item .env.example .env
```

Edit `.env` and set:

- `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD` and `REDIS_PASSWORD`: any strong values;
- `REVERB_APP_KEY` and `REVERB_APP_SECRET`: random strings;
- `GEMINI_API_KEY`: a Google Gemini API key for the helpdesk assistant. Without it the assistant reports that it is unavailable and offers a human agent.

Leave `APP_KEY` and `JWT_SECRET` empty; step 3 generates them.

**2. Build and start the containers.** The first build takes a few minutes.

```powershell
docker compose build
docker compose up -d
```

The `worker` and `reverb` containers keep restarting until step 3 has installed the PHP dependencies; this is expected.

**3. Install the backend dependencies and generate the keys.**

```powershell
docker compose exec backend composer install
docker compose exec backend php artisan key:generate
docker compose exec backend php artisan jwt:secret --force
docker compose exec backend php artisan config:clear
docker compose restart worker reverb
```

**4. Back up, then create the database and the demo data.**

```powershell
docker compose exec -T mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysqldump -uroot --single-transaction --routines --databases $MYSQL_DATABASE > /backups/backup-$(date +%Y%m%d-%H%M%S).sql'
docker compose exec backend php artisan migrate --seed
```

The seeder prints the initial passwords of the demo accounts **only once**, so save them.

**5. Load the helpdesk knowledge base.**

```powershell
docker compose exec backend php artisan kb:sync
```

**6. Open the app** at https://localhost:8400 and accept the self-signed certificate once. The frontend installs its packages on the first start, so the page may need a minute (`docker compose logs -f frontend`). `docker compose ps` should show every service running, and https://localhost:8400/api/health should return `{"status":"ok",...}`.

### Demo accounts

| Account | Role |
|---|---|
| `user@example.test` | User with demo events |
| `user2@example.test` | User with demo events |
| `agent@example.test` | Helpdesk agent |

Every account must change its initial password on the first login. To try the handover, sign in as a user and as the agent in two different browser profiles (or a normal and a private window).

### Services

| Service | Purpose | Address |
|---|---|---|
| `nginx` | HTTPS entry point with security headers; routes the API, the WebSocket and the frontend | https://localhost:8400 |
| `certs` | Creates the self-signed certificate on the first start, then exits | – |
| `frontend` | Vue/Vite development server | through nginx |
| `backend` | Laravel API on PHP-FPM | internal |
| `worker` | Queue worker: assistant replies, e-mails, broadcasts | internal |
| `reverb` | WebSocket server | through nginx (`/app/`) |
| `mysql` | Database with encryption at rest | internal |
| `redis` | Cache, queue, token blacklist | internal |
| `mailpit` | Catches outgoing e-mails (password reset) | http://localhost:8430 |
| `adminer` | Database browser for development | http://localhost:8450 |
| `swagger` | API documentation | http://localhost:8460 |

The published ports can be changed in `.env`. Backup and restore, the encryption check, resource limits and restarts are described in the [Docker guide](docker/README.md).

### Troubleshooting

- **`Illegal option -` or broken configuration files on Windows:** the files were checked out with CRLF line endings. The repository enforces LF with `.gitattributes`; in an older clone run `git rm --cached -r .` and then `git reset --hard`.
- **"Not secure" in the address bar:** expected with a self-signed certificate; the connection is still encrypted. To remove the warning on Windows, trust the certificate for your user with `certutil -user -addstore Root docker\nginx\certs\localhost.crt`, then restart the browser.
- **Two copies on one machine:** set a different `COMPOSE_PROJECT_NAME` and different ports (`APP_PORT`, `MAILPIT_PORT`, `ADMINER_PORT`, `SWAGGER_PORT`, and `APP_URL` to match) in the second copy's `.env`; otherwise it takes over the first copy's containers and volumes.
- **Slow first load on a phone:** the development server sends hundreds of unbundled files. Reload if the page stops loading.
- **Restart and clear the caches:** `docker compose exec backend php artisan optimize:clear`, then `docker compose restart`.

## API documentation

Swagger UI runs at http://localhost:8460 and reads [docs/api/openapi.yaml](docs/api/openapi.yaml). Open https://localhost:8400 once and accept the certificate first, otherwise the browser blocks Swagger's API calls. Get an `access_token` with `POST /api/auth/login` and paste it into **Authorize**. The same file can be imported into Postman.

## Voice calls

An agent calls the customer of a claimed conversation with **Call customer** on the Agent page. The customer can accept or decline on any page; during the call both sides have a timer, mute and hang up. Closing the conversation, leaving the page or signing out ends the call.

There are no STUN/TURN servers, so calls work on one machine and on the local network. Browsers allow the microphone only over HTTPS. To call a phone on the same Wi-Fi, add the computer's LAN address to the certificate and allow the app port (8400) in the firewall:

```powershell
# in .env: CERT_EXTRA_SAN=IP:192.168.1.10
Remove-Item docker\nginx\certs\localhost.*
docker compose up -d
docker compose restart nginx
```

Then open `https://<LAN-IP>:8400` on the phone and accept the certificate warning.

## Tests and CI

```powershell
docker compose exec backend php artisan test
docker compose exec frontend npm run test
```

[GitHub Actions](.github/workflows/ci.yml) runs on every push and pull request: Pint, PHPUnit and `composer audit` for the backend; ESLint, Prettier, type-check, Vitest, the production build and `npm audit` for the frontend.

## Security

The app runs only over HTTPS (plain HTTP is redirected) with security headers set in nginx. [SECURITY.md](SECURITY.md) maps the controls to the OWASP Top 10:2025.

## Production notes

This setup is for local development and review. For production I would:

- serve the built frontend as static files instead of the Vite development server, with `APP_ENV=production` and `APP_DEBUG=false`;
- use a trusted TLS certificate and leave Adminer, Swagger UI and Mailpit out of the deployment;
- add a TURN server (e.g. coturn) so voice calls work across networks;
- encrypt the database backups and store them off the host;
- use a separate database user for migrations and limit the runtime user to data access;
- keep the secrets in a secret manager instead of a `.env` file.

## Sources

The official documentation of Laravel, Vue, Vuetify, Vite and MySQL, the OWASP Top 10:2025 and the MDN Web Docs on WebRTC.
