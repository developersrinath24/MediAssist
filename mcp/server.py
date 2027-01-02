"""One authenticated patient per stdio process."""
import json
import os
from contextvars import ContextVar
from pathlib import Path

import anyio
import httpx
import mcp.types as types
from mcp.server import Server
from mcp.server.stdio import stdio_server

server = Server("mediassist")
caller = ContextVar("caller", default=os.getenv("MEDIASSIST_TOKEN"))
guide = "mediassist://clinic/faq"
reference = {"reference": {"type": "string", "pattern": "^[a-f0-9]{32}$"}}
catalog = {
    "list_available_slots": ("Find bookable slots by IST date.", {"date": {"type": "string", "format": "date"}}),
    "get_my_consultations": ("List my upcoming visits and holds.", {}),
    "get_consultation_status": ("Check my visit and payment state.", reference),
    "get_payment_status": ("Check my payment and refund status.", reference),
    "search_knowledge_base": ("Find patient policy passages with citations.", {"query": {"type": "string", "minLength": 1, "maxLength": 200}}),
    "create_booking_request": ("Propose a slot hold for patient review.", {"slot_id": {"type": "integer", "minimum": 1}}),
    "cancel_consultation": ("Propose cancellation for patient review.", reference),
}


@server.list_tools()
async def tools():
    return [types.Tool(name=name, description=description, inputSchema={
        "type": "object", "properties": fields, "required": list(fields), "additionalProperties": False
    }) for name, (description, fields) in catalog.items()]


@server.call_tool(validate_input=False)
async def call(name, arguments):
    try:
        with anyio.fail_after(10):
            async with httpx.AsyncClient(timeout=8, trust_env=False) as client:
                response = await client.post("http://app:8080/index.php/api/v1/mcp",
                    headers={"Authorization": "Bearer " + caller.get()},
                    json={"name": name, "arguments": arguments})
            if response.status_code != 200:
                raise ValueError({401: "Login required", 403: "Patient access required",
                                  422: "Invalid arguments or unavailable record",
                                  429: "Request limit reached"}.get(response.status_code, "Service unavailable"))
            return [types.TextContent(type="text", text=json.dumps(response.json()["result"]))]
    except (TimeoutError, httpx.HTTPError, KeyError):
        raise ValueError("Service unavailable. Check sign-in and connectivity.") from None


@server.list_resources()
async def resources():
    return [types.Resource(uri=guide, name="Clinic FAQ", mimeType="text/plain")]


@server.read_resource()
async def read(uri):
    if str(uri) != guide:
        raise ValueError("Unknown resource")
    return Path("faq.txt").read_text()


@server.list_prompts()
async def prompts():
    return [types.Prompt(name="plan_visit", description="Guide a patient through scheduling")]


@server.get_prompt()
async def prompt(name, arguments):
    if name != "plan_visit":
        raise ValueError("Unknown prompt")
    return types.GetPromptResult(messages=[types.PromptMessage(role="user", content=types.TextContent(
        type="text", text="Ask for a date in IST, list available slots and ask me to select one. "
        "Propose a hold only on request. Direct me to MediAssist for approval and payment."))])


async def main():
    async with stdio_server() as (reader, writer):
        await server.run(reader, writer, server.create_initialization_options())


if __name__ == "__main__":
    anyio.run(main)
