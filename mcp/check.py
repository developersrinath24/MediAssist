import asyncio
import json
import os
import sys
from mcp import ClientSession, StdioServerParameters
from mcp.client.stdio import stdio_client
from mcp.client.streamable_http import streamablehttp_client


async def check():
    params = StdioServerParameters(command=sys.executable, args=["server.py"],
                                  env={"MEDIASSIST_TOKEN": os.environ["MEDIASSIST_TOKEN"]})
    url = os.getenv("MCP_HTTP_URL")
    transport = stdio_client(params)
    if url:
        if url != "http://mcp-http:8091/mcp":
            raise ValueError("Use the local Compose MCP endpoint")
        transport = streamablehttp_client(url, headers={"Authorization": "Bearer " + os.environ["MEDIASSIST_TOKEN"]})
    async with transport as streams, ClientSession(*streams[:2]) as client:
        await client.initialize()
        tools = await client.list_tools()
        print([tool.name for tool in tools.tools])
        assert len(tools.tools) == 7
        resource = (await client.list_resources()).resources[0]
        assert "ten minutes" in (await client.read_resource(resource.uri)).contents[0].text
        assert (await client.get_prompt((await client.list_prompts()).prompts[0].name)).messages
        result = await client.call_tool("get_my_consultations", {})
        if result.isError:
            raise RuntimeError(result.content[0].text)
        assert (await client.call_tool("get_my_consultations", {"patient_id": 1})).isError
        print("PASS: handshake, discovery, FAQ, prompt, patient lookup and identity rejection")
        if len(sys.argv) == 3:
            await demo(client, sys.argv[1], int(sys.argv[2]))


async def demo(client, date, slot):
    """Use only a disposable patient with one confirmed, paid visit."""
    async def invoke(name, **args):
        result = await client.call_tool(name, args)
        if result.isError:
            raise RuntimeError(name + ": " + result.content[0].text)
        return json.loads(result.content[0].text)

    slots = await invoke("list_available_slots", date=date)
    assert any(row["slot_id"] == slot for row in slots)
    print("PASS list_available_slots", date, "slot", slot)
    visits = await invoke("get_my_consultations")
    assert len(visits) == 1
    ref = visits[0]["reference"]
    print("PASS get_my_consultations | one upcoming visit")
    visit = await invoke("get_consultation_status", reference=ref)
    assert visit["status"] == "CONFIRMED"
    print("PASS get_consultation_status", visit["status"])
    payment = await invoke("get_payment_status", reference=ref)
    assert payment["status"] == "SUCCEEDED" and payment["amount"] == 76525
    print("PASS get_payment_status", payment["status"], "INR 765.25")
    hits = await invoke("search_knowledge_base", query="What is the full refund cutoff?")
    assert any("24 hours" in hit["text"] for hit in hits)
    print("PASS search_knowledge_base | 24 hours |", hits[0]["source"])
    for name, args in [("create_booking_request", {"slot_id": slot}),
                       ("cancel_consultation", {"reference": ref})]:
        proposal = await invoke(name, **args)
        assert proposal["pending"] and "review " in proposal["instruction"]
        print("PASS", name, "| pending patient approval")
    assert await invoke("get_my_consultations") == visits
    assert any(row["slot_id"] == slot for row in await invoke("list_available_slots", date=date))
    print("PASS original consultation intact and proposed slot still available")


if __name__ == "__main__":
    asyncio.run(check())
