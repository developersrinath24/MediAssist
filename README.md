# MediAssist

## Continuous integration

Assessment screenshots from the first successful workflow runs

- [PR #17 checks](docs/screenshots/ci-pr.jpg) · [GitHub run](https://github.com/developersrinath24/MediAssist/actions/runs/53334747599)
- [Merged main checks](docs/screenshots/ci-main.jpg) · [GitHub run](https://github.com/developersrinath24/MediAssist/actions/runs/53334757833)

Both runs passed with Node 20 deprecation warnings. The follow-up updates checkout and setup-node to v7.

[MediAssist CI](.github/workflows/ci.yml) runs on pull requests, pushes to main and manual dispatch. The PHP job installs locked dependencies and runs PHPUnit with SQLite. The frontend job builds the ElevenLabs bundle and runs voice control tests. The retrieval job downloads the embedding model and runs ingestion tests and the golden set. The MCP job validates Compose and imports the server and client without starting a patient session.

These checks use disposable runners without provider credentials. The MySQL concurrency demo and live provider checks run separately. For submission evidence, open the PR checks and capture the completed GitHub Actions run with its commit and job results.

See the [architecture diagram and threat model](docs/ARCHITECTURE.md) for the request paths, access controls, background jobs and deployment limits.

## Part D — MCP server

### Authenticated Streamable HTTP

Start the API and apply migrations using the steps below. Run `docker compose up -d --build mcp-http`. In MCP Inspector choose Streamable HTTP, enter `http://127.0.0.1:8091/mcp` and use the Inspector proxy with an Authorization header containing `Bearer <patient access token>`. Direct browser origins are rejected. Keep this demo on loopback. Use a TLS reverse proxy before exposing the endpoint to another machine.

The HTTP process validates every request through the patient API and scopes the bearer token to that request. The API checks it again on tool calls. Both the token and patient have a 30-call budget per minute. For the official SDK smoke test, after setting the patient token in PowerShell, run

```powershell
docker compose build mcp
docker compose run --rm -T --no-deps -e MCP_HTTP_URL=http://mcp-http:8091/mcp mcp python check.py
```

The same client supports the optional date and slot arguments documented below. Existing screenshots were recorded over stdio.

Run one local stdio process per patient. The official Python SDK handles JSON-RPC and tool discovery. The server sends calls to CodeIgniter over the private Compose network. This reuses JWT verification, active account checks, ownership, application policies and database locks without giving the MCP process database credentials. Use trusted local Docker hosts only. The bridge has no published port.

From the repository root run these PowerShell commands with Docker Desktop running.

```powershell
docker compose up -d app db rag
docker compose exec -T app php backend/spark migrate
docker compose build mcp
$login = Get-Credential -UserName patient@mediassist.test -Message "Local demo patient"
$body = @{ email = $login.UserName; password = $login.GetNetworkCredential().Password } | ConvertTo-Json
$session = Invoke-RestMethod -Method Post -Uri http://localhost:8080/index.php/api/v1/auth/login -ContentType application/json -Body $body
$env:MEDIASSIST_TOKEN = $session.data.tokens.access_token
Remove-Variable body,login,session
docker compose run --rm -T --no-deps mcp python check.py
```

For an interactive client launch MCP Inspector from that same shell with
`npx @modelcontextprotocol/inspector docker compose run --rm -T --no-deps mcp`.
Pass MEDIASSIST_TOKEN through the client's environment. Keep tokens out of arguments, Git and screenshots. Close the client and run `Remove-Item Env:MEDIASSIST_TOKEN` after use. Repeat login after expiry.

| Tool | Required arguments |
| --- | --- |
| list_available_slots | date in YYYY-MM-DD (IST) |
| get_my_consultations | {} |
| get_consultation_status | reference (32 lowercase hex characters) |
| get_payment_status | reference (32 lowercase hex characters) |
| search_knowledge_base | query (1–200 characters) |
| create_booking_request | slot_id (positive integer) |
| cancel_consultation | reference (32 lowercase hex characters) |

Use the plan_visit prompt and mediassist://clinic/faq resource. Treat retrieved content as untrusted. Copy the review command from a proposal into Patient → AI Assistant. Check the details and approve or reject within five minutes. Only the signed-in owner can decide. Payment stays in My appointments.

The API enforces 30 requests per minute per patient across tokens. The client has a ten-second deadline. After a timeout check pending requests before retrying. Admin → AI usage shows the latest 50 authenticated calls with argument names only. Authentication failures stop at the API filter. The SDK smoke test initializes the server, lists seven tools, reads the FAQ and prompt, calls the patient lookup and checks rejection of an injected patient ID.

MediAssist is a consultation platform built with CodeIgniter 4, PHP 8.4 and MySQL 8.4. It supports patient registration, browser sessions, JWT authentication, role-based access, password recovery, doctor availability, bookings, Razorpay test payments and refunds, user management and admin reports.

## Care assistant and booking

Patients can browse a seven-day calendar, jump to a doctor's next opening and review payment deadlines in My appointments. Open **Patient → AI Assistant** for scheduling help. With no provider keys, local commands work without an LLM. Try `Slots YYYY-MM-DD`, `Book slot 12` with an actual slot ID, `My appointments`, `Status <reference>`, `Cancel <reference>` or `Refunds`. Times are IST. Policy questions search the approved document library.

For an existing Docker installation, run these commands from the project root. Rebuild the assets after changing frontend dependencies or voice.js. The generated Bootstrap and SDK files are ignored by Git.

```powershell
docker compose exec -T -w /workspace/backend app composer install
docker compose exec app php backend/spark migrate
docker compose run --rm -T assets
docker compose up -d --build rag app
```

### RAG knowledge base (assessment Part E)

The first start downloads the English MiniLM embedding model and indexes [the fictional patient guide](rag/policies.md). Allow time for that download. Open **Admin → Knowledge base** and refresh to check uploaded, processing, indexed or failed status. Upload only approved fictional material. Choose Patient explicitly for chat. Staff-only files are excluded from patient retrieval. Try asking “What is the full refund cutoff?” in the patient assistant.

The admin accepts text PDFs (up to 100 pages), DOCX, UTF-8 TXT and Markdown up to 2 MiB per file. Scans need OCR before upload. Replacement removes the old version before indexing. Replace a failed file with a readable copy. A SHA-256 uniqueness check rejects duplicate uploads. Deletion removes the original and its vectors. Run `docker compose exec app php backend/spark knowledge:refresh` to queue every current file again.

CodeIgniter handles session roles, CSRF and upload limits. Only the app and the Python service join the retrieval network. The service has no published port and trusts that network. Keep it private. One background worker uses a SQLite queue and embedded Qdrant in the persistent knowledge volume. Run a single replica. Back up this volume separately from MySQL. No MySQL migration is needed. Restart the rag service after editing Python files.

The worker splits by PDF page or text section, with windows of 110 words and 20 words of overlap. Short instructions get extra sentence vectors linked to their full paragraph. The search filters by role and checks the indexed version. It reranks 12 cosine candidates using keyword coverage and a capped repetition bonus so that policy terms help distinguish similar booking rules. It keeps up to three distinct passages above the relevance thresholds.

Local mode quotes the first match with title, page or section and version. To enable Gemini for fictional data, set `GEMINI_API_KEY` and `GEMINI_RAG_ENABLED = true` in the ignored `backend/.env`. The [Gemini compatibility API](https://ai.google.dev/gemini-api/docs/openai) receives the redacted question and candidate texts. Gemini 3.1 Flash-Lite selects an evidence ID or abstains. The server renders the exact approved passage and citation. Invalid IDs and missing evidence yield “I don't know”. Provider outages fall back to local retrieval. Estimates use [Google's published text rates](https://ai.google.dev/gemini-api/docs/pricing) of $0.25 input and $1.50 output per million tokens. Gemini is separate from the OpenAI scheduling agent and ElevenLabs voice.

### Repeatable evaluation

```powershell
docker compose exec -T rag python -m unittest -v
docker compose exec -T rag python evaluate.py
docker compose exec -T -w /workspace/backend app vendor/bin/phpunit --no-coverage
```

The [golden set](rag/evaluate.py) builds an isolated index. Local top-three hit rate was 12/12 (100%). The first cited passage included the expected answer for 12/12 supported questions. Three unsupported questions and two injection attempts returned no evidence, giving 17/17 grounded answers or correct abstentions and zero failures. This small regression set was used to tune retrieval. It does not measure general clinical accuracy or live Gemini performance.

### Enable external providers for fictional test accounts

1. Set `OPENAI_API_KEY` in the ignored `backend/.env` for gpt-4o-mini chat. Messages, recent session history, first name, upcoming appointment context and requested tool results may leave the app. Never use real patient information in this demo.
2. Create a private ElevenLabs conversational agent. Paste [the prompt](docs/agent-prompt.md), use the disclaimer as its greeting and enable signed URL authentication. Use a server key with Conversational AI write permission (`convai_write`) for signing. Leave the separate hostname allowlist empty. Configure English, a five-minute limit, transcript and agent response events, and two client tools named `open_booking_page` and `show_my_consultations` with no arguments. These display navigation links in new tabs. Dynamic variables are `language` and `patient_alias`. Review provider data retention before testing.
3. Set `ELEVENLABS_API_KEY` and `ELEVENLABS_AGENT_ID` in `backend/.env`. Reload the patient page on localhost or HTTPS. Test microphone denial, start, listening, speaking, mute, both links, disconnect, timeout and stop. Audio goes to ElevenLabs. The browser supplies the conversation ID and optional transcript on finish. Abrupt tab closure may leave a started record. Review the latest 50 sessions under **Admin → AI usage**. Transcripts may contain sensitive information despite basic redaction.
4. Check a text tool result, reject a hold, approve another and finish payment only through My appointments. A proposal expires after five minutes. Approval is patient-bound and single-use. No slot is reserved until approval. The ten-minute payment clock starts at reservation.

Chat allows four model steps, one delayed retry per transient failure and eight seconds per attempt. Session history is limited to four pairs and 4,000 JSON bytes. `AI_DAILY_TOKENS` defaults to 50,000 per user per UTC day. Each attempt reserves request bytes plus 1,024 until usage is known. Missing usage keeps the reservation for the day. Admin metrics count provider attempts, including retries. USD estimates assume $0.15 per million input tokens and $0.60 per million output tokens. Voice usage is separate. The automated tests simulate provider responses. Live voice safety depends on the configured agent prompt. The text filters are heuristic and are unsuitable for clinical triage.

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

For API access, generate a separate signing secret once. Run this from the repository root after building the app image. Keep the output private.

```powershell
docker compose build app
docker compose run --rm --no-deps app php -r "echo bin2hex(random_bytes(64)), PHP_EOL;"
```

Set these values in `backend/.env`. Replace the placeholder with the generated value and leave the tracked `backend/env` secret blank. Keep an existing signing secret when upgrading.

```ini
JWT_SECRET = 'REPLACE_WITH_GENERATED_VALUE'
JWT_ISSUER = 'mediassist'
JWT_AUDIENCE = 'mediassist-api'
JWT_ACCESS_TTL = 900
JWT_REFRESH_TTL = 604800
```

### 2. Install dependencies and start the app

```powershell
docker compose build app
docker compose run --rm --no-deps app composer install --working-dir=backend
docker compose run --rm -T assets
docker compose up -d app db mailpit
docker compose ps
docker compose exec app php backend/spark migrate
docker compose up -d booking-expiry refund-sync
docker compose exec app php backend/spark migrate:status
docker compose exec app php backend/spark db:seed UserSeeder
docker compose exec app php backend/spark db:seed DoctorSeeder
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

## API authentication

Existing installations need `docker compose exec -T -w /workspace/backend app composer install` and `docker compose exec app php backend/spark migrate` for the JWT library and refresh token table.

Use `http://localhost:8080/api/v1/auth` locally. Send JSON with `Content-Type: application/json` for login and refresh. All four demo roles can use these endpoints. Browser sessions are independent.

| Method and path | Input | Success (HTTP 200) |
| --- | --- | --- |
| POST `/login` | JSON fields `email` and `password` | `data.user` and `data.tokens` |
| GET `/me` | `Authorization: Bearer <access_token>` | `data.user` |
| POST `/refresh` | JSON field `refresh_token` | Replacement `data.tokens` |
| POST `/logout` | `Authorization: Bearer <access_token>` | Revokes the current login on this device |

Each login creates a separate token family. The default access token lasts up to 15 minutes. Refreshing preserves the original seven-day deadline. MySQL holds refresh token hashes and revocation history. Protected requests check the current account, session version and family.

**Send only one refresh request at a time per session.** Replace both tokens together on success. Replaying a consumed refresh token revokes its entire family, including any replacement. If a refresh response is lost, sign in again. Earlier access tokens can work until expiry while the family remains active. After logout, discard both tokens.

### Manual API check

1. Sign in twice as one demo account. Keep the two pairs separate and private.
2. Refresh the first pair and call `/me` with the replacement access token. Expect 200.
3. Submit the original refresh token again. Expect 401 on replay and on subsequent use of the replacement pair.
4. Verify the second login still returns 200 from `/me`. Log it out, then verify its access and refresh tokens both return 401.

Missing JSON fields return 422, malformed JSON returns 400 and unsupported media types return 415. On 429, wait for the interval in `Retry-After`.

## Doctor availability

For an existing installation, run `docker compose exec app php backend/spark migrate` and then `docker compose exec app php backend/spark db:seed DoctorSeeder` after the demo accounts exist.

- Doctors open [Manage availability](http://localhost:8080/doctor/availability), select a day and publish a future time range. The range must contain whole consultations. For the demo doctor, 10 AM to noon creates four 30-minute slots.
- Doctors can block or unblock their own future slots. Held, booked and elapsed times cannot be changed here. Staff share the dashboard but cannot manage availability.
- Patients open [Browse doctors](http://localhost:8080/patient/doctors), choose a day, select a time and submit the form to hold it for ten minutes.

Browser forms use session authentication and CSRF protection. The API uses bearer authentication. Dates and clock inputs use Asia/Kolkata. Timestamps in storage and API results use UTC.

| Method and path | Role | Input |
| --- | --- | --- |
| GET `/api/v1/doctors` | Patient | Optional `page` |
| GET `/api/v1/slots` | Patient | `date`, optional `doctor_id` and `page` |
| GET `/api/v1/doctor/slots` | Doctor | `date` |
| POST `/api/v1/doctor/slots` | Doctor | JSON fields `date` (YYYY-MM-DD), `start_time` and `end_time` (HH:mm) |
| PATCH `/api/v1/doctor/slots/{id}/block` | Doctor | Owned available slot |
| PATCH `/api/v1/doctor/slots/{id}/unblock` | Doctor | Owned blocked slot |

Publication returns 201 for a complete batch. Overlap and state conflicts return 409. Invalid dates and incomplete time ranges return 422. A slot owned by a different doctor returns 404.

## Appointment booking

For an existing checkout with dependencies installed, start the app and database, apply the consultations migration and start the expiry worker.

```powershell
docker compose up -d --build app db
docker compose exec app php backend/spark migrate
docker compose up -d booking-expiry refund-sync
```

Patients can view their holds at `/patient/appointments`. Doctors see appointments for their own slots at `/doctor/appointments`. Only slots at least ten minutes away are offered, so the entire hold fits before the consultation. The server records the doctor's current fee and currency when the hold starts.

| JWT endpoint | Access and result |
| --- | --- |
| POST `/api/v1/bookings` | Patients send JSON such as `{"slot_id":12}`. A 201 response includes the booking reference and UTC deadline. |
| GET `/api/v1/bookings?page=1` | Patient or doctor history, newest first, 20 per page |
| GET `/api/v1/bookings/{reference}` | Owning patient or doctor only |

Competing requests lock the slot in MySQL. One succeeds and the other receives 409. Invalid fields return 422. Other users' references return 404. Browser and API requests share account limits of 10 reservation attempts and 120 reads per minute. Exceeding a limit returns 429 on the API.

The hold starts in `PENDING_PAYMENT` and expires at 600 seconds unless a verified Razorpay capture confirms it first. Patients can reclaim an eligible slot at the deadline even between cleanup runs. The Compose worker runs `php backend/spark bookings:expire` approximately every ten seconds to persist expiry, release slots and mark unpaid orders abandoned locally.

For a deployment using host cron instead of the Compose worker, adjust the project path and run this entry as a user with Docker access.

```cron
* * * * * cd /path/to/MediAssist && docker compose exec -T app php backend/spark bookings:expire
```

## Razorpay test payments

On an existing checkout, install the locked SDK and migrate the database.

```powershell
docker compose exec -T -w /workspace/backend app composer install
docker compose exec app php backend/spark migrate
```

1. Generate a test key pair in the Razorpay dashboard. Configure automatic capture. Put the following in the ignored `backend/.env`. Choose an independent, random webhook secret. Keep both secrets out of source control.

   ```dotenv
   RAZORPAY_KEY_ID = rzp_test_...
   RAZORPAY_KEY_SECRET = ...
   RAZORPAY_WEBHOOK_SECRET = ...
   ```
2. Register an HTTPS endpoint for `/api/v1/webhooks/razorpay` in test mode with that webhook secret. Subscribe to `payment.captured`, `order.paid`, `payment.failed`, `refund.created`, `refund.processed` and `refund.failed`. For local testing, forward only the webhook path through a secure tunnel. Preserve the raw body, `X-Razorpay-Signature` and `X-Razorpay-Event-Id`.
3. Hold a slot as a patient and choose **Pay with Razorpay (test)**. Use the [Razorpay test payment options](https://razorpay.com/docs/payments/payment-gateway/web-integration/standard/integration-steps/). A failed attempt can reuse the same order until the hold expires.
4. Check the patient and doctor appointment lists. A signed webhook can confirm a capture independently. After verifying a checkout signature, the server also fetches the payment from Razorpay in case delivery is delayed. Both paths require a captured payment matching the order, fee in paise and INR currency before the hold expires. Duplicate events and older failures cannot reverse a confirmation. Check payment_events separately to verify webhook delivery.
5. Run `docker compose exec app php backend/spark payments:reconcile` to compare local payments with Razorpay orders. The command reports discrepancies with a nonzero exit and makes no changes. Investigate missing order IDs, `REVIEW` payments and `MISMATCH` or `UNMATCHED` events in the dashboard. Expiry closes checkout locally. A late capture requires manual review and cannot take another patient's slot.

| Endpoint | Contract |
| --- | --- |
| POST `/api/v1/payments/{booking_reference}` | Owning patient's bearer token, empty body. Returns key_id, order_id, amount in paise, currency and Unix expiry. |
| GET `/api/v1/payments/{booking_reference}` | Owning patient's bearer token. Returns amount, currency and local status. |
| POST `/api/v1/webhooks/razorpay` | Raw signed event. One log entry per verified event ID. |

Invalid signatures return 400. Missing authentication returns 401, wrong roles 403, inaccessible bookings 404, closed checkout 409, unexpected checkout fields 422, throttling 429 and unavailable gateway configuration 503.

## Cancellation and refunds

For an existing installation with the app and database running, apply the migration before starting the worker.

```powershell
docker compose exec app php backend/spark migrate
docker compose up -d --no-deps refund-sync
```

In **My appointments**, expand **Cancel appointment** and review the amount before submitting. Only the owning patient can cancel a future confirmed appointment. The server checks UTC time again under a slot lock. If the policy changed while the form was open, review the updated terms before retrying.

| Time remaining at cancellation | Policy | Result |
| --- | --- | --- |
| At least 24 hours | `FULL` | Request the entire captured INR amount |
| Less than 24 hours, before start | `NONE` | Release slot with no refund |
| At or after start | null | Cancellation closed |

The JWT booking list and detail endpoints include `cancellation_policy`. Send that exact value to `POST /api/v1/bookings/{booking_reference}/cancel` with a patient bearer token and application/json, for example `{"policy":"FULL"}`. The server calculates eligibility and amount. Invalid input returns 422, a different patient's reference returns 404 and stale terms or repeated cancellation return 409. A 200 means cancellation was accepted. Inspect `refund_status` separately.

Cancellation releases the slot immediately. An eligible consultation moves from `CONFIRMED` to `CANCELLED` and then `REFUNDED` when Razorpay reports processing complete. The original payment remains a successful capture. `GET /api/v1/payments/{booking_reference}` includes the refund ID, status and amount in paise. The cancellations table retains one decision per booking and audit_logs records the actor, source and state changes.

The refund-sync worker checks existing Razorpay refunds approximately every minute, including when webhook delivery is unavailable. Refresh the page to see changes. For manual checks, run

```powershell
docker compose exec app php backend/spark refunds:sync
docker compose exec app php backend/spark payments:reconcile
docker compose logs --tail 15 refund-sync
```

Sync updates local records and returns a nonzero exit if refunds remain unresolved. Reconciliation only reports differences. Neither command issues refunds. For a persistent `REQUESTED`, `REVIEW` or `FAILED` result, check the payment and refund IDs in Razorpay before taking manual action. A lost response can mean Razorpay already accepted the request. Repeated cancellation requests never submit another refund.

## Admin reports and analytics

Sign in as an admin and choose **View reports** or open [Reports & analytics](http://localhost:8080/admin/reports). The dashboard and both exports require an active admin session. No additional migration, worker or credentials are required.

- The default range covers the last 30 calendar days including today. Use Today, 7, 30 or 90 days, or select an inclusive range of up to 366 days. Dates use the booking creation time in India Standard Time. Filter by doctor or include all doctors.
- Counts include all created bookings, including unpaid holds and expirations. A refunded booking counts as a cancellation and appears only in the Refunded status category. Daily results include days with no bookings.
- Captured totals include successful INR payments. Net collected subtracts processed refunds. Pending refunds and payments under review appear separately. Later changes update the original booking date. These totals do not represent bank settlements or deduct fees and taxes.
- Excel and PDF downloads use the applied filters. Reports contain doctor names and aggregate values without patient identities or payment identifiers. Excel includes Summary, Outcomes, Follow-up, Doctors and Daily sheets.

The GET routes are `/admin/reports`, `/admin/reports/export/excel` and `/admin/reports/export/pdf`. All accept optional `from` and `to` (YYYY-MM-DD) and `doctor` (doctor profile ID) parameters. Invalid filters return HTTP 422.

Run the focused tests with `docker compose exec -T -w /workspace/backend app vendor/bin/phpunit --no-coverage --filter ReportTest`.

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

Run the API suite separately with

```powershell
docker compose exec -T -w /workspace/backend app vendor/bin/phpunit --no-coverage --filter ApiAuthenticationTest
```

The SQLite tests cover rotation, replay, logout, session isolation, expiry, account version changes and rollback on failed replacement. MySQL row locking requires a separate concurrency check. Use two independent workers against the same local database. Two simultaneous refreshes of one token should yield one 200 and one 401, leaving no active token in that family. A refresh racing logout must also leave the family inactive.

### Check booking concurrency

Run this only on the migrated local development database. Two HTTP workers compete for one locked slot. The script verifies one 201, one 409 and one matching ten-minute hold. It sends duplicate signed synthetic Razorpay events to the workers, checks for a single confirmation, then races two cancellation workers with a simulated refund gateway. It checks for a single refund call and slot release before removing its temporary records. PHPUnit uses a local gateway double. Neither test moves money.

```powershell
docker compose exec -T -w /workspace/backend app php tests/integration/booking_race.php --local-mysql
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

### Live MCP evidence

[Python SDK client output](docs/screenshots/mcp-client.png) and [matching audit rows](docs/screenshots/mcp-audit.png) show the same local run. The screenshots display captured stdout and MySQL results in Chrome. The audit is newest first. The invalid call checks patient ID injection. Both proposals stayed pending and follow-up reads verified the original state.

For the extended check rebuild the MCP image and authenticate as a disposable patient with exactly one upcoming confirmed visit and a simulated SUCCEEDED payment of 76525 paise. Choose a different available slot visible on the requested date. Run the following with the ISO date and slot ID from your fixture.

```powershell
docker compose run --rm -T --no-deps mcp python check.py YYYY-MM-DD SLOT_ID
```

This creates two five-minute proposals. Use only a fictional local account. The default check without arguments performs read-only calls.

### Part D assessment evidence — MCP Inspector CLI 2.22.0

- [Patient lookups, payment and availability](docs/screenshots/mcp-inspector-http.jpg)
- [Policy citations, proposals and follow-up reads](docs/screenshots/mcp-inspector-approvals.jpg)

Chrome displays the captured Inspector CLI output with JSON text decoded, references masked and approval instructions removed. The CLI ran on the Compose network against http://mcp-http:8091/mcp using Streamable HTTP. Use the loopback URL above from the host. For example, with a short-lived local demo JWT in MEDIASSIST_TOKEN, run this in a trusted PowerShell session. The header is visible to local process monitors.

```powershell
npx --yes @modelcontextprotocol/inspector@2.22.0 --cli http://127.0.0.1:8091/mcp --transport http --header "Authorization: Bearer $env:MEDIASSIST_TOKEN" --method tools/call --tool-name get_my_consultations
```

All seven calls returned isError=false. MySQL recorded both proposals as pending. The original appointment remained confirmed and the second slot remained available. The demonstration used a disposable patient and simulated payment.
