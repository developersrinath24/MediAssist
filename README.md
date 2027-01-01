# MediAssist

MediAssist is a consultation platform built with CodeIgniter 4, PHP 8.4 and MySQL 8.4. It supports patient registration, session login, role-based dashboards, password recovery and admin user management with Excel and PDF exports. The dashboard cards for appointments, reports and the AI assistant are placeholders.

## Run locally with Docker Desktop

Use Docker Compose v2 with Linux containers. Run these PowerShell commands from the repository root. Use fictional accounts and images only.

### 1. Configure the two environment files

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Test-Path backend/.env)) { Copy-Item backend/env backend/.env }
```

In the root `.env`, replace both MySQL password placeholders with different local values. MySQL reads them when initializing an empty volume. Changing the file later does not reset passwords in an existing database.

In `backend/.env`, set the following values once. Replace both placeholders. Use the same application password as `MYSQL_PASSWORD` and keep the root password out of the backend. Choose a separate demo password of 12–72 bytes. Keep both local files out of Git.

```ini
CI_ENVIRONMENT = development
app.baseURL = 'http://localhost:8080/'
database.default.hostname = db
database.default.port = 3306
database.default.database = mediassist
database.default.username = mediassist
database.default.password = 'REPLACE_WITH_MYSQL_PASSWORD'
database.default.DBDriver = MySQLi
DEMO_USER_PASSWORD = 'REPLACE_WITH_LOCAL_DEMO_PASSWORD'

email.fromEmail = noreply@mediassist.test
email.fromName = MediAssist
email.protocol = smtp
email.SMTPHost = mailpit
email.SMTPPort = 1025
email.SMTPCrypto = ""
email.mailType = text
```

### 2. Install dependencies and start the app

```powershell
docker compose build app
docker compose run --rm --no-deps app composer install --working-dir=backend
docker compose up -d
docker compose ps
docker compose exec app php backend/spark migrate
docker compose exec app php backend/spark migrate:status
docker compose exec app php backend/spark db:seed UserSeeder
```

On the first start, MySQL may still be initializing when Compose reports the container as running. Check `docker compose logs db --tail 30` for readiness on port 3306, then retry the migration before seeding.

Open [Login](http://localhost:8080/login) or [Register](http://localhost:8080/register). The root URL displays the framework welcome page. Use `docker compose stop` to pause services and `docker compose up -d` to resume. The named `mysql_data` volume holds the database.

## Demo access

All demo accounts use your local `DEMO_USER_PASSWORD`. The seeder runs in development or testing. It skips matching accounts and reports conflicts without resetting existing credentials.

| Account | Role | Allowed dashboard |
| --- | --- | --- |
| admin@mediassist.test | Admin | /admin |
| doctor@mediassist.test | Doctor | /doctor |
| staff@mediassist.test | Staff | /doctor |
| patient@mediassist.test | Patient | /patient |

`/dashboard` redirects to the current role's dashboard. Guests are redirected to login. A signed-in user visiting a different role's dashboard receives HTTP 403. The authentication filter checks account status, current role, session version and inactivity on protected requests.

## Admin user management

If upgrading from the authentication branch, rebuild the app for the GD and ZIP extensions and install the locked export dependencies. Keep the existing database volume.

```powershell
docker compose up -d --build
docker compose exec -T -w /workspace/backend app composer install
docker compose exec app php backend/spark migrate
```

Sign in as the demo admin and open [Manage users](http://localhost:8080/admin/users). Only admins can access this page and its downloads.

- Search, filter by role or status, sort the results and switch to deleted accounts. Open a user to review their profile and picture.
- Admins can edit other accounts, change their status or soft-delete them. Restored accounts remain inactive until an admin activates them.
- Account updates invalidate existing sessions on the next protected request. If another admin has already changed the record, reopen it before submitting again.
- Wait for the results to load, then choose **Export Excel** or **Export PDF**. Reports include all matching pages in the selected order. Keep downloaded files private.

The server reads 250 records at a time and uses temporary disk space while generating reports. Exports over 5,000 rows for Excel or 500 rows for PDF download as a ZIP with numbered files. Large reports can still reach PHP memory or request time limits.

## Run regression tests

```powershell
docker compose exec -T -w /workspace/backend app vendor/bin/phpunit --no-coverage
```

The default PHPUnit configuration uses a separate in-memory SQLite database. Keep the test database isolated because the suite runs migrations and rollbacks. The authentication tests are in `backend/tests/feature/AuthenticationTest.php`.

To run only the admin and export tests, including account permissions, stale updates, spreadsheet cell types and multipart PDFs, use

```powershell
docker compose exec -T -w /workspace/backend app vendor/bin/phpunit --no-coverage --filter 'Admin|UserExport'
```

### Check the full flow with MySQL and Mailpit

1. Register a fictional adult with a JPEG or PNG up to 2 MB and 4000 × 4000 pixels. Use a separate account so the demo credentials stay consistent. Verify that duplicate registration fails.
2. Sign in and visit `/admin` as the patient. Expect HTTP 403. Leave the patient signed in.
3. In a private window, open [Forgot password](http://localhost:8080/forgot-password). Request a link and open it from [Mailpit](http://localhost:8025) in that same private window. Preserve the entire link including the fragment. The reset form requires JavaScript.
4. Set a new password. Verify the previous session redirects to login on its next protected request, the old password fails and the new password works. Submitting the same link again must fail.

Reset links expire after 15 minutes. A newer request replaces the previous link. The database stores only the token hash. Mailpit keeps the email containing the original link for local inspection.

## Development limits

- Mailpit captures local mail. Production requires an SMTP provider, HTTPS, secure cookies and production settings. Recovery sends mail synchronously, so response times can differ by account.
- Session files, throttle counters and profile uploads use local storage. Multiple app servers would require shared storage or equivalent services.
- The debug toolbar is disabled because it can retain form submissions. Treat any existing files under `backend/writable/debugbar` as sensitive.
- The registration form loads Bootstrap and jQuery from CDNs. Internet access is required for the styling and live email check.
