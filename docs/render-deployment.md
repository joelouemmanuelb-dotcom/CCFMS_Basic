# Render Deployment Preparation

This project is prepared for a Docker-based Render web service. No service has been created and no deployment has been performed.

## Runtime

- PHP 8.5 with Apache, `pdo_pgsql`, `mbstring`, and OPcache.
- Composer installs production dependencies in a build stage.
- Node 22 and npm build the Vite assets in a separate stage; Node and development dependencies are not copied into the runtime image.
- Apache serves only Laravel's `public` directory, enables Laravel's rewrite rules, logs to container stdout/stderr, and listens on Render's assigned `PORT` (defaulting to 10000 for local container runs).
- The application timezone is configurable with `APP_TIMEZONE`; Render sets it to `Asia/Manila`.

## Render environment variables

`render.yaml` declares non-secret production defaults and leaves connection details and the application key for manual entry in the Render Dashboard.

| Variable | Dashboard setup |
| --- | --- |
| `APP_ENV` | Set to `production`. |
| `APP_DEBUG` | Set to `false`. |
| `APP_KEY` | Required secret. Reuse the established key if this application already has encrypted production data or sessions. If this is a first deployment, generate one once in a secure local environment and store it only in Render. Rotating it invalidates encrypted cookies and can affect encrypted data. |
| `APP_URL` | Set after Render assigns the service URL, using its HTTPS URL. |
| `APP_TIMEZONE` | Set to `Asia/Manila`. |
| `TRUSTED_PROXIES` | `*` for Render's reverse proxy. The application trusts forwarded host, scheme, port, and client address headers only in production. Restrict proxy trust if the service is later exposed through another network path. |
| `DB_CONNECTION` | `pgsql`. |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Enter the values for the existing Supabase project from its Dashboard connection details. Keep the password in Render's secret environment variable UI. Do not use a connection string in source control. Verify the project reference is `muzaqpztxrkdhshtozov` before saving. |
| `DB_SSLMODE` | `require`. The existing Laravel PostgreSQL configuration supports this variable. |
| `SESSION_DRIVER` | `cookie`. The repository has no `sessions` table migration, and the container filesystem is ephemeral. The cookie driver avoids a schema change and works across instances; keep session payloads small and use the stable `APP_KEY`. |
| `SESSION_SECURE_COOKIE`, `SESSION_HTTP_ONLY`, `SESSION_SAME_SITE` | Set to `true`, `true`, and `lax`. Render terminates TLS, and production proxy trust lets Laravel recognize HTTPS requests. |
| `CACHE_STORE` | `database`. The existing schema includes Laravel's `cache` and `cache_locks` tables. |
| `QUEUE_CONNECTION` | `sync` for the current app. No queued job handlers or worker service are configured. If asynchronous jobs are introduced, provision and operate a worker and persistent queue backend before changing this setting. |
| `LOG_CHANNEL`, `LOG_LEVEL` | `stderr` and `info`; Laravel and Apache logs are available from Render's service logs. |

Do not set `APP_KEY` to a generated value in `render.yaml`; do not put secrets in Docker build arguments, image layers, or repository files. The service receives its database details only at runtime.

## Database and migration safety

The configured deployment target is the existing Supabase project with reference `muzaqpztxrkdhshtozov`. The three Phase 6D migrations for Admin Account Change Requests, Unified System History, and Private Account Change History were applied and verified on December 16, 2026. This is based on the Phase 6D deployment report; this preparation task did not reconnect to Supabase.

Features dependent on those tables are the Admin Account Change Requests page and its request workflow, Unified System History and activity feeds, and Profile History's private account-change records. Governance history remains separate. Do not use startup or deploy hooks to migrate automatically. Before deployment, independently confirm the current Supabase project and migration status; any future migration must have its own reviewed backup and explicit deployment step.

`render.yaml` does not provision a database, run migrations, or create a persistent disk. Use the Supabase Dashboard to verify the project reference and obtain the connection values, then enter them in Render's Dashboard. Do not print those values in logs or paste them into this repository.

The Blueprint selects Render's free web-service plan to avoid unintentionally provisioning a paid service. Review current plan limits in the Dashboard before opening the service to interns.

## Storage, queues, and schedules

No application upload/storage calls or scheduled tasks were found in the current routes and application code. Laravel's runtime directories and any future local files are on Render's ephemeral filesystem and are not durable across deploys or restarts. No disk is configured. Before implementing uploads, select object storage such as S3-compatible storage; use a persistent disk only if its single-instance and deployment constraints are acceptable.

The application currently has Laravel's database `jobs`, `job_batches`, and `failed_jobs` schema, but no worker is included. The Blueprint uses synchronous queues so no job can silently remain unprocessed. There is no scheduled workload requiring a cron service today.

## Health and security

Laravel already provides `/up`, which is used as Render's health-check path. It is a liveness check and does not verify Supabase availability; database readiness should be checked separately during the manual release procedure without exposing database diagnostics publicly.

Production configuration sets `APP_DEBUG=false`; Laravel's production error rendering should not reveal stack traces or environment values. The Docker runtime disables PHP error display and sends errors to stderr. Render terminates HTTPS, and trusted proxy headers allow Laravel to generate secure URLs and cookies. Review access controls, CSRF behavior, and secure cookies on the deployed HTTPS URL before sharing it publicly.

## Manual Render Dashboard checklist

1. Review and push this prepared branch yourself; this task did not perform Git operations.
2. In Render, create a Blueprint service from the intended repository and inspect the service settings before applying them. Automatic deploys are disabled in the Blueprint.
3. Select a Render region close to the Supabase project before creating the service; the Blueprint leaves region unspecified, and Render defaults to Oregon when it is omitted.
4. Confirm the service root points to this Laravel project directory and the Dockerfile/context paths resolve.
5. Enter the `APP_KEY`, assigned `APP_URL`, and Supabase connection values as environment variables. Independently compare the Supabase project reference with `muzaqpztxrkdhshtozov` before saving.
6. Confirm no database service, persistent disk, or automatic migration command is present.
7. Build and deploy manually. Check `/up`, Render logs, login, database-backed cache access, and the account/history pages over HTTPS.
8. Confirm the migration status in a separately authorized maintenance step if the database may have changed since Phase 6D. Never rely on container startup to run migrations.
