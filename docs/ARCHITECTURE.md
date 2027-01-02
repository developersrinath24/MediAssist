# MediAssist architecture

## System diagram

```mermaid
flowchart LR
    Browser[Patient, doctor and admin browsers] -->|Session and CSRF| Web[CI4 web controllers]
    Client[MCP client] <-->|stdio| MCP[Python MCP server]
    Remote[Native MCP HTTP client] <-->|Streamable HTTP with bearer token| Bridge[Stateless MCP endpoint]
    Bridge -->|Validate each request and forward tool calls| API
    MCP -->|Patient JWT| API[CI4 REST API]
    Mobile[API client] -->|Bearer JWT| API
    Web --> Services[CI4 services]
    API --> Services
    Services --> SQL[(MySQL)]
    Services -->|Scheduling tool loop| LLM[OpenAI]
    Services -->|Request signed URL| Voice[ElevenLabs]
    Browser <-->|SDK audio and events over signed WebSocket| Voice
    Services -->|Order and refund requests| Pay[Razorpay test gateway]
    Pay -->|Signed webhook| API
    Jobs[Booking expiry and refund sync workers] --> Services
    Services -->|Admin uploads and patient queries| RAG[Python knowledge service]
    RAG --> Queue[(SQLite document queue)]
    Queue --> Worker[Ingestion worker]
    Worker -->|Local embeddings| DB[(Embedded Qdrant)]
    RAG -->|Filtered search| DB
    Services -->|Optional passage selection| Gemini[Gemini]
```

## How requests cross service boundaries

**Scheduling.** The web assistant and MCP bridge share PHP business services. The MCP process receives one patient's access token and has no database credentials. The API authenticates each call. A proposal stores a token hash and a snapshot of the terms. The patient reviews the proposal in the web session. Approval claims it once and checks the terms again. A successful reservation holds the slot for ten minutes. The expiry worker releases unpaid holds.

**Voice.** The patient endpoint signs a session on the server. The browser passes the signed URL, language and pseudonymous alias to the SDK. Both tools display links. The destination pages enforce access again. The browser reports the conversation ID and duration-related events. The server measures elapsed time and saves an optional transcript for admin review. Closing the tab abruptly can leave a started record. Browser-reported conversation details are unsuitable as proof of payment or authorization.

**Knowledge.** The worker extracts uploaded content, splits it into overlapping passages and indexes vectors with role and version metadata. The catalog, queue and embedded index share a persistent volume. Run one retrieval replica and back up that volume separately from MySQL. Keep the retrieval network private because the service trusts its callers.

## Five principal risks

| Risk | Attack and mitigation | Remaining exposure |
| --- | --- | --- |
| Prompt injection | A document or user message could instruct the model to cancel a visit. Validate tool inputs, restrict retrieval by role and version, and require patient approval for changes. Gemini can select only a returned passage ID. | A misleading approved document can still be quoted. Review uploads before publication. |
| Broken object-level authorization | A caller could supply another patient's visit reference. Derive identity from the session or JWT, reject extra tool arguments and scope booking and payment lookups to the owner. | Anyone holding a valid stolen bearer token can act within its scope until expiry or revocation. |
| Forged or repeated payment events | Verify the signature against the raw webhook body, deduplicate event IDs and check order, currency and amount before applying a state transition. | Missed deliveries require reconciliation with the gateway. |
| Disclosure of patient information | Limit tool fields, log argument names, redact common identifiers and restrict transcript review to admins. Voice transcript storage requires local opt-in. | External providers process requests under their own retention settings. Use fictional demo data. |
| Credential theft | Keep provider secrets in ignored server configuration. Issue short-lived signed URLs and inject patient tokens through the MCP environment. | A privileged Docker user can inspect container environments. Restrict Docker access and rotate exposed credentials. |
