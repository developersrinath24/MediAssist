# AI-assisted development disclosure

## Tools and tasks

I used OpenAI Codex through ChatGPT to review the assessment, plan the implementation and work on MediAssist. Early in the project I entered code from step-by-step guidance. Later I asked Codex to edit the repository directly, run tests, investigate failures and draft pull request descriptions. I reviewed and merged the feature branches.

| Tool | How I used it |
| --- | --- |
| ChatGPT and Codex | Reviewed PHP controllers, database migrations and authorization rules. Implemented and tested scheduling, payment handling, assistant tools, document retrieval and MCP integration. Drafted setup instructions and the architecture review. |
| Codex computer use in Chrome | Checked patient and admin screens, exercised the published ElevenLabs agent and inspected client tool links and saved transcripts. |
| Gemini and ElevenLabs | Tested application integrations with fictional scenarios. Gemini selected knowledge passages and ElevenLabs handled live conversations. The voice tool checks used typed prompts with the microphone muted. |

The [project instructions](AGENTS.md) consolidate the conventions and security requirements used during development. I added this file during the disclosure review. Earlier instructions were supplied through the conversation and assessment.

## An AI mistake I corrected

The AI initially described the MCP work as ready for review after testing seven tools over stdio. I merged that version in PR #14. A second reading of Part D showed that the assessment explicitly required an authenticated remote transport. The stdio tests could pass even though an HTTP client could not connect.

I had Codex add a stateless Streamable HTTP endpoint, validate the patient token on each request and enforce a per-token limit alongside the patient limit. The live MCP Inspector CLI then called all seven tools over HTTP. Follow-up reads and database checks showed that both proposals remained pending and the original visit stayed confirmed. Missing and invalid credentials returned HTTP 401. The fix was merged in PR #15.

See the [Inspector results](docs/screenshots/mcp-inspector-http.jpg) and [approval checks](docs/screenshots/mcp-inspector-approvals.jpg).

## Secrets and confidential data

- I entered provider keys in the local ignored `backend/.env` file and kept their values out of chat and version control. The backend generates signed voice URLs. The browser receives a pseudonymous patient alias.
- I used fictional accounts, simulated payments and fictional healthcare questions for integration checks. I removed the disposable MCP fixtures after testing. The assessment screenshots omit consultation references and approval instructions.
- I limited credential checks to configuration presence, key matching and provider response status. The MCP audit records argument names and outcomes. It excludes argument values and bearer tokens.
- For the Gemini retrieval test, the provider received fictional questions and matching policy passages. ElevenLabs processes audio and conversation content under its own retention settings. The transcript checkbox controls the copy stored by MediAssist. Basic redaction can miss sensitive details, so the demo uses fictional information.
