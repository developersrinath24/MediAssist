import asyncio
import os
import sys
from mcp import ClientSession, StdioServerParameters
from mcp.client.stdio import stdio_client


async def check():
    params = StdioServerParameters(command=sys.executable, args=["server.py"],
                                  env={"MEDIASSIST_TOKEN": os.environ["MEDIASSIST_TOKEN"]})
    async with stdio_client(params) as streams, ClientSession(*streams) as client:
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


asyncio.run(check())
