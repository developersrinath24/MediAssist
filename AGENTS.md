# MediAssist development rules

Use these instructions when working on MediAssist. Read the relevant assessment section and the existing implementation before editing. Check each mandatory requirement against the code and record what you actually tested.

## Project conventions

- Keep business rules in CodeIgniter 4 services under `backend/app/Services`. Controllers handle HTTP input, authorization and responses. Reuse the same booking, payment and cancellation rules across the web app, API and assistant tools.
- Use PHP 8.4, PSR-4 namespaces, four spaces, typed parameters and return types where practical. Follow the surrounding CodeIgniter conventions. Use migrations for schema changes and seeders for fictional demo data.
- Store timestamps in UTC. Convert appointment times to IST at the display boundary. Keep gateway amounts in integer paise.
- Edit the voice SDK integration in `frontend/voice.js`. Rebuild with `docker compose run --rm -T assets`. Use the official ElevenLabs SDK and custom controls. Keep the MCP transport in `mcp/` and document processing in `rag/`.

## Security and privacy

- Keep credentials in ignored environment files. Never paste keys, JWTs, signed URLs, approval codes or real patient records into prompts, logs, screenshots or commits. Use fictional fixtures and redact identifiers from evidence.
- Derive identity and role from the authenticated session or validated JWT. Check record ownership in the service. Reject unexpected tool arguments. Protect browser mutations with CSRF checks.
- Bind query parameters and escape output for its rendering context. Render model text with `textContent`. Treat uploads, retrieved passages and model responses as untrusted.
- Require explicit patient approval before booking or cancellation. Recheck ownership, expiry, terms and availability when claiming an action. Preserve transaction locks and replay protection.
- Verify Razorpay signatures against the original payload and check order, currency and amount. Use test payments for QA.
- Follow `docs/agent-prompt.md` for healthcare boundaries. Keep emergency handling ahead of normal scheduling. Check transcript consent before saving conversation text.

## Verification

Run the relevant feature tests and report failures. For backend regressions use `docker compose exec -T -w /workspace/backend app vendor/bin/phpunit --no-coverage`. Include cross-account and invalid-input cases for authenticated tools. Identify simulated responses, live provider checks and any unverified behavior in the PR. Review the staged diff for secrets and unrelated files before committing.
