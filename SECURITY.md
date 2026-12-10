# Security

This document maps the Event Manager's security controls to the [OWASP Top 10:2025](https://owasp.org/Top10/) categories. Every control links to the code that implements it and to the tests that verify it. The stack runs locally with Docker Compose; items marked as production next steps are documented, not built.

## Security overview

- **Authentication:** short-lived JWT access token (15 min, `Authorization` header only, Redis blacklist on logout) plus an opaque 7-day refresh token in an HttpOnly, Secure, SameSite=Strict cookie with rotation and reuse detection. Optional TOTP MFA with one-time recovery codes. Argon2id password hashing.
- **Authorization:** Laravel policies with owner checks (other users' resources answer 404), a dedicated agent role middleware and a backend-enforced initial password change.
- **Data protection:** MySQL 8.4 InnoDB tablespace encryption on every table, refresh tokens, recovery codes and MFA login tokens stored only as SHA-256 hashes, MFA secret encrypted with the application key. MySQL and Redis are not published to the host; Redis requires a password.
- **Transport:** SPA, API and WebSocket share one origin behind nginx; CORS is open only to the local Swagger UI, without credentials. HTTPS with a self-signed certificate on port 8400 (TLS 1.2/1.3), plain HTTP redirected; security headers (CSP, `nosniff`, `X-Frame-Options`, `Referrer-Policy`, etc.) set in nginx.
- **Logging:** synchronous audit log table for authentication, MFA, password, event and helpdesk actions, with secret filtering. Uniform JSON error format without internal details.

## Summary

| Category | Main controls | Verified by |
|---|---|---|
| A01 Broken Access Control | Policies with 404 for foreign resources, agent middleware, private broadcast channels, mass assignment protection | `EventCrudTest`, `UserChatTest`, `AgentConversationTest`, `BroadcastChannelTest`, `UserModelTest`, `guard.spec.ts` |
| A02 Security Misconfiguration | Internal-only DB/Redis, localhost-only dev tools, restricted CORS, nginx security headers, `expose_php=Off`, `server_tokens off` | Compose/nginx review, `ApiErrorFormatTest`, `CorsTest` |
| A03 Software Supply Chain Failures | Lock files, `composer audit` and `npm audit` in CI, pinned base images | CI workflow |
| A04 Cryptographic Failures | Argon2id, HTTPS, TDE, hashed tokens, encrypted MFA secret | `MfaProfileTest`, `LoginTest`, `RefreshTokenTest` |
| A05 Injection | Eloquent bindings, whitelisted sort/filter values, Vue escaping, prompt-injection mitigation | `EventListTest`, `BotReplyTest` |
| A06 Insecure Design | Rate limits, race-safe state transitions, single-use tokens, AI without tools | `AuthHardeningTest`, `AgentConversationTest`, `MfaLoginTest` |
| A07 Authentication Failures | Short JWT, refresh rotation and reuse detection, MFA, uniform responses, token invalidation on password change | `LoginTest`, `LogoutTest`, `RefreshTokenTest`, `MfaLoginTest`, `PasswordChangeTest`, `PasswordResetTest` |
| A08 Software or Data Integrity Failures | Signed JWT, validated structured AI output, CSP, lock files | `MfaLoginTest`, `BotReplyTest` |
| A09 Security Logging and Alerting Failures | Synchronous audit log with secret filtering | `AuditLoggerTest`, `RefreshTokenTest` |
| A10 Mishandling of Exceptional Conditions | Fail closed on Redis failure, uniform error renderer, neutral bot fallback | `AuthHardeningTest`, `ApiErrorFormatTest`, `BotReplyTest` |

## A01 Broken Access Control

**Risk here:** a user reads or changes another user's events or helpdesk conversations, or a regular user reaches agent endpoints.

**Controls**
- [`EventPolicy`](backend/app/Policies/EventPolicy.php): only the owner may view, update or delete an event; everyone else (agents included) gets `denyAsNotFound()`, so the existence of the record is not revealed.
- [`ConversationPolicy`](backend/app/Policies/ConversationPolicy.php): user endpoints are owner-only (404 otherwise); on the agent side only the assigned agent may reply or close.
- [`EnsureAgent`](backend/app/Http/Middleware/EnsureAgent.php) guards `/api/agent/*` ([`routes/api.php`](backend/routes/api.php)).
- [`EnsurePasswordChanged`](backend/app/Http/Middleware/EnsurePasswordChanged.php) blocks business endpoints on the backend until a seeded user replaces the initial password; the frontend guard is only a convenience.
- Private WebSocket channels are authorized with the JWT in [`routes/channels.php`](backend/routes/channels.php) (owner or agent only). Voice call signals use the personal `user.{id}` channel, so call setup data (which contains network addresses) never reaches other agents.
- Voice calls ([`ConversationPolicy`](backend/app/Policies/ConversationPolicy.php), [`CallService`](backend/app/Services/Helpdesk/CallService.php)): only the assigned agent of a `with_agent` conversation can call, only the customer can answer, and only these two can relay signals or hang up; other agents get 403, other users 404.
- Role, MFA and token fields are not mass assignable in [`User`](backend/app/Models/User.php) (`$fillable = ['name', 'email', 'password']`); `password` and `mfa_secret` are hidden from serialization.
- The SPA only follows same-app redirect targets after login ([`frontend/src/router`](frontend/src/router)).

**Verification**
- `EventCrudTest::test_foreign_events_look_like_they_do_not_exist`
- `UserChatTest::test_foreign_conversations_are_not_found`, `test_agents_get_404_for_foreign_conversations_on_the_user_endpoints_too`
- `AgentConversationTest::test_agent_endpoints_are_forbidden_for_users`, `test_only_the_assigned_agent_can_reply`
- `VoiceCallTest` (who may start, answer, signal and end a call)
- `BroadcastChannelTest`, `PasswordChangeTest::test_pending_initial_password_blocks_business_routes_only`, `UserModelTest::test_protected_fields_are_not_mass_assignable`
- Frontend: `guard.spec.ts` (agent-only page, forced password change, same-app paths only)

## A02 Security Misconfiguration

**Risk here:** exposed internal services, verbose errors or missing browser hardening on a multi-container stack.

**Controls**
- [`docker-compose.yml`](docker-compose.yml): MySQL and Redis have no published ports and are reachable only on the internal network; Redis runs with `--requirepass`. Adminer, Mailpit and Swagger UI are bound to `127.0.0.1` only.
- CORS ([`config/cors.php`](backend/config/cors.php)): the SPA is same-origin and needs none; only the local Swagger UI origin is allowed, never with credentials.
- nginx ([`docker/nginx/`](docker/nginx/)) is the single entry point: Reverb's server-to-server HTTP API (`/apps/`) is not proxied; `X-Powered-By` is hidden; `server_tokens off`.
- Security headers in nginx: `Content-Security-Policy` (`default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; connect-src 'self' wss:; font-src 'self' data:; frame-ancestors 'none'; object-src 'none'; base-uri 'self'; form-action 'self'`), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, `Permissions-Policy` (camera, geolocation and payment off, microphone for the app only), `Cross-Origin-Opener-Policy: same-origin`, `Cache-Control: no-store` on `/api/`.
- [`docker/php/php.ini`](docker/php/php.ini): `expose_php = Off`, request size and execution time limits.
- API errors never contain stack traces, even with `APP_DEBUG=true` ([`ApiExceptionRenderer`](backend/app/Exceptions/ApiExceptionRenderer.php), wired in [`bootstrap/app.php`](backend/bootstrap/app.php)).
- Resource limits on every container keep one service from starving the others.

**Verification**
- `ApiErrorFormatTest::test_unexpected_error_hides_details`
- `CorsTest`
- `docker compose config` and `curl -skI https://localhost:8400/` to inspect ports and headers.

**Production next steps**
- Enable HSTS once a real certificate is in place (deliberately off on localhost, where it would stick to every local project); serve the built SPA instead of the Vite dev server; set `APP_DEBUG=false`.
- Drop Adminer, Mailpit and Swagger UI from the production stack.

## A03 Software Supply Chain Failures

**Risk here:** a vulnerable or compromised Composer/npm package or base image ends up in the build.

**Controls**
- [`backend/composer.lock`](backend/composer.lock) and [`frontend/package-lock.json`](frontend/package-lock.json) are committed; the frontend container installs with `npm ci`.
- Official base images only (`mysql:8.4`, `redis:8-alpine`, `nginx:stable-alpine`, `node:24-alpine`, PHP image built from [`docker/php/Dockerfile`](docker/php/Dockerfile)).
- GitHub Actions CI ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) runs `composer audit` and `npm audit` alongside lint, type-check, tests and build.

**Verification**
- CI pipeline; locally `composer audit` (in the backend container) and `npm audit` (in `frontend/`).

**Production next steps**
- Pin images by digest (several dev tools use `:latest`) and enable Dependabot or Renovate.

## A04 Cryptographic Failures

**Risk here:** leaked passwords, tokens or MFA secrets from the database, backups or the network.

**Controls**
- Passwords: Argon2id (`HASH_DRIVER=argon2id` in [`.env.example`](.env.example)), `hashed` cast in [`User`](backend/app/Models/User.php).
- Refresh tokens (`random_bytes(64)`) and recovery codes are stored only as SHA-256 hashes ([`RefreshTokenService`](backend/app/Services/Auth/RefreshTokenService.php), [`MfaService`](backend/app/Services/Auth/MfaService.php)); the MFA login token is stored hashed in Redis ([`AuthService`](backend/app/Services/Auth/AuthService.php)). Fast hashing is sufficient because these are long random values, not user-chosen secrets.
- MFA secret uses Laravel's `encrypted` cast (AES-256 with the application key).
- At rest: MySQL InnoDB TDE with `default_table_encryption = ON` and the file keyring component; the keyring lives on a separate volume ([`docker/mysql/`](docker/mysql/)).
- In transit: HTTPS on port 8400 with TLS 1.2/1.3, certificate generated by the one-shot `certs` Compose service; HTTP on that port is redirected to HTTPS. The refresh cookie has the `Secure` flag ([`RefreshTokenCookie`](backend/app/Support/RefreshTokenCookie.php)).
- Voice call audio goes peer to peer with WebRTC, which always encrypts it (DTLS-SRTP); the server never receives the audio, only the connection setup messages, and does not store those either. The microphone is allowed for the app itself only (`Permissions-Policy: microphone=(self)`) and is requested only after the user clicks Call or Accept.

**Verification**
- `MfaProfileTest::test_secret_is_stored_encrypted`, `LoginTest::test_login_returns_access_token_and_secure_refresh_cookie`
- `SELECT NAME, ENCRYPTION FROM information_schema.INNODB_TABLESPACES;` shows `Y` for application tables.

**Production next steps**
- TLS between application and MySQL/Redis on the internal network; managed database with KMS-backed encryption instead of a file keyring.
- Encrypted backups with regular restore tests; secrets manager instead of `.env`.

## A05 Injection

**Risk here:** SQL injection through list filters and sorting, stored XSS through event or chat text, prompt injection against the helpdesk bot.

**Controls**
- All queries use Eloquent/query builder bindings; no raw SQL with user input.
- Sort column, direction, page size and time filter are whitelisted in [`ListEventsRequest`](backend/app/Http/Requests/Events/ListEventsRequest.php); every input goes through a Form Request in [`backend/app/Http/Requests`](backend/app/Http/Requests).
- Vue templates escape output; the frontend does not use `v-html`. CSP with `default-src 'self'` and no `unsafe-inline` scripts limits the impact of any injected markup.
- Prompt injection: [`HelpdeskAgent`](backend/app/Ai/Agents/HelpdeskAgent.php) receives user text only as chat messages, never inside the system instructions; the agent has no tools and no user data, and its output is constrained to a JSON schema (`answer`, `handover`). [`AiHelpdeskAssistant`](backend/app/Services/Helpdesk/AiHelpdeskAssistant.php) sends only the knowledge base and the last few user/bot messages.

**Verification**
- `EventListTest::test_rejects_invalid_parameters`, `test_search_treats_wildcards_literally`
- `BotReplyTest`

## A06 Insecure Design

**Risk here:** brute force and abuse of public endpoints, double processing under concurrency, an AI component that can act on behalf of users.

**Controls**
- Rate limits in [`AppServiceProvider`](backend/app/Providers/AppServiceProvider.php): `login` (5/min per e-mail+IP), `mfa-verify` (5/min per MFA token, 20/min per IP), `password-forgot` (3/h per address, 10/h per IP), `password-reset`, `refresh`, `api` (60/min per user), `helpdesk` (10/min per user, also capping AI calls).
- Helpdesk state transitions use conditional `UPDATE ... WHERE status IN (...)` in [`HelpdeskService`](backend/app/Services/Helpdesk/HelpdeskService.php), so only one concurrent claim or close wins.
- Single-use tokens: MFA login token is consumed atomically with `Cache::pull`; refresh rotation uses `lockForUpdate`; reset tokens are single-use with a 60-minute expiry ([`config/auth.php`](backend/config/auth.php)).
- The bot is read-only by design: no tools, no database access, structured output only.
- The API contract is documented in [`docs/api/openapi.yaml`](docs/api/openapi.yaml).

**Verification**
- `AuthHardeningTest::test_refresh_is_rate_limited`, `LoginTest::test_login_is_rate_limited`, `MfaLoginTest::test_verify_is_rate_limited_per_mfa_token`, `PasswordResetTest::test_forgot_is_rate_limited_per_address`
- `AgentConversationTest::test_a_conversation_can_be_claimed_only_once`, `MfaLoginTest::test_the_mfa_token_works_only_once`

## A07 Authentication Failures

**Risk here:** credential stuffing, account enumeration, stolen or replayed tokens, sessions surviving a password change.

**Controls**
- [`AuthService`](backend/app/Services/Auth/AuthService.php): same 401 for unknown e-mail and wrong password, with a dummy hash to equalize timing; password reset gives uniform answers ([`PasswordResetService`](backend/app/Services/Auth/PasswordResetService.php)).
- Password policy: minimum 12 characters, mixed case, number (`Password::defaults` in [`AppServiceProvider`](backend/app/Providers/AppServiceProvider.php)); seeded users must change the initial password.
- Access token: 15 minutes ([`config/jwt.php`](backend/config/jwt.php)), parsed only from the `Authorization` header, blacklisted in a dedicated Redis database on logout ([`JwtBlacklistStorage`](backend/app/Support/JwtBlacklistStorage.php)). [`AuthenticateApi`](backend/app/Http/Middleware/AuthenticateApi.php) also rejects tokens issued before `tokens_valid_after`, so a password change or reset ends all existing sessions.
- Refresh token: opaque, 7 days, HttpOnly + Secure + SameSite=Strict, `Path=/api/auth`; rotated on every use, and reuse of a rotated token revokes the whole family ([`RefreshTokenService`](backend/app/Services/Auth/RefreshTokenService.php)). SameSite=Strict on a same-origin app also prevents CSRF.
- The SPA keeps the access token in memory only, never in `localStorage` ([`session.ts`](frontend/src/features/auth/session.ts)). Signing out in one tab ends the session in every tab of the browser at once (BroadcastChannel), not only at access token expiry.
- MFA: TOTP with ±1 step drift, replay protection via `mfa_last_used_step`, 8 one-time recovery codes, a 5-minute opaque MFA login token that is not a JWT; disabling MFA needs password and code ([`MfaService`](backend/app/Services/Auth/MfaService.php)).

**Verification**
- `LoginTest::test_wrong_password_and_unknown_email_get_the_same_response`, `AuthHardeningTest::test_access_token_in_the_query_string_is_not_accepted`
- `LogoutTest::test_logout_blacklists_the_access_token_and_revokes_the_refresh_token`
- `RefreshTokenTest::test_reusing_a_rotated_token_revokes_the_whole_family`, `test_expired_refresh_token_is_rejected`
- `PasswordChangeTest::test_password_change_invalidates_older_access_and_refresh_tokens`, `test_weak_password_is_rejected`
- `PasswordResetTest::test_reset_gives_the_same_error_for_an_unknown_address_and_a_bad_token`
- `MfaLoginTest`, `MfaProfileTest::test_a_totp_code_cannot_be_replayed`
- Frontend: `session.spec.ts`, `http.spec.ts`, `MfaStep.spec.ts`, `MfaCard.spec.ts`

## A08 Software or Data Integrity Failures

**Risk here:** forged tokens, untrusted data accepted as structured input, tampered scripts in the browser.

**Controls**
- JWTs are signed (HS256 with a server-side secret); the MFA token and access token are not interchangeable.
- The AI response is validated against the expected structure in [`AiHelpdeskAssistant`](backend/app/Services/Helpdesk/AiHelpdeskAssistant.php); anything else is rejected and becomes a neutral notice.
- Knowledge base articles come only from the read-only mounted `knowledge/` directory via `php artisan kb:sync`; a missing source does not wipe existing articles.
- CSP `script-src` falls back to `'self'`; no third-party scripts are loaded. Dependencies are pinned by lock files (see A03).

**Verification**
- `MfaLoginTest::test_the_mfa_token_is_not_an_access_token`, `test_an_access_token_is_not_an_mfa_token`
- `BotReplyTest`, `KnowledgeSyncTest::test_a_missing_directory_fails_without_touching_the_articles`

## A09 Security Logging and Alerting Failures

**Risk here:** attacks (failed logins, token reuse, MFA changes) or data changes go unnoticed and cannot be reconstructed.

**Controls**
- [`AuditLogger`](backend/app/Services/AuditLogger.php) writes synchronously to the `audit_logs` table (no queue, so entries cannot be lost) with user, action, entity, IP and user agent.
- Logged actions: `auth.login.success|failed`, `auth.logout`, `auth.token.reuse_detected`, `auth.password.changed|reset|reset_requested`, `auth.mfa.enabled|disabled|failed|recovery_code_used|recovery_codes_regenerated`, `event.created|updated|deleted`, `helpdesk.handover.requested`, `helpdesk.agent.assigned`, `helpdesk.conversation.closed`, `call.started|accepted|declined|ended` (with the end reason and the call duration; no recording).
- Metadata keys containing `password`, `token`, `secret`, `code`, `recovery`, `authorization`, `cookie` or `api_key` are stripped; failed logins do not record the typed e-mail.
- Access tokens are never accepted in URLs, so they do not end up in access logs. Unexpected exceptions are logged server-side (daily Laravel log).

**Verification**
- `AuditLoggerTest::test_it_stores_an_entry_without_secrets`, `RefreshTokenTest::test_reusing_a_rotated_token_revokes_the_whole_family`

**Production next steps**
- Ship logs to a central store with rotation and retention; alert on `auth.token.reuse_detected`, bursts of `auth.login.failed` and `auth.mfa.failed`.

## A10 Mishandling of Exceptional Conditions

**Risk here:** a failing dependency (Redis, AI provider) silently disables a security check or leaks internals.

**Controls**
- Fail closed: if Redis (JWT blacklist, rate limiter, cache) is unreachable, [`ApiExceptionRenderer`](backend/app/Exceptions/ApiExceptionRenderer.php) returns 503 instead of skipping the check.
- Every API error has the format `{message, code, errors?}`; 5xx responses carry a generic message only, details go to the log.
- Refresh reuse detection commits the family revocation even though the request fails ([`RefreshTokenService`](backend/app/Services/Auth/RefreshTokenService.php)).
- AI provider failure, timeout or invalid output becomes a neutral system message in the chat ([`GenerateBotReply`](backend/app/Jobs/GenerateBotReply.php)); the job re-checks the conversation state before storing a late reply.
- The SPA ends the session only when the refresh is actually rejected, not on network errors, and never loops on repeated 401s ([`frontend/src/shared/api`](frontend/src/shared/api)).

**Verification**
- `AuthHardeningTest::test_redis_failure_returns_503`
- `ApiErrorFormatTest` (401/403/404/422/429/500 cases)
- `BotReplyTest::test_an_ai_failure_becomes_a_neutral_system_notice`
- Frontend: `http.spec.ts` (`does not loop when the repeated request is rejected again`), `session.spec.ts`
