"""Authenticate each Streamable HTTP request before entering the MCP SDK."""
from contextlib import asynccontextmanager

import httpx
import uvicorn
from mcp.server.streamable_http_manager import StreamableHTTPSessionManager
from starlette.applications import Starlette
from starlette.responses import JSONResponse
from starlette.routing import Route

from server import caller, server

manager = StreamableHTTPSessionManager(app=server, stateless=True, json_response=True)


@asynccontextmanager
async def lifespan(app):
    async with manager.run():
        yield


class Endpoint:
    async def __call__(self, scope, receive, send):
        headers = dict(scope["headers"])
        auth = headers.get(b"authorization", b"").decode("latin1")
        status = 401
        if b"origin" in headers:
            status = 403
        elif auth.startswith("Bearer ") and len(auth) <= 8192:
            try:
                async with httpx.AsyncClient(timeout=4, trust_env=False) as client:
                    result = await client.get("http://app:8080/index.php/api/v1/mcp/session",
                                              headers={"Authorization": auth})
                status = result.status_code
                if status == 200 and result.json().get("authenticated") is True:
                    identity = caller.set(auth[7:])
                    try:
                        await manager.handle_request(scope, receive, send)
                    finally:
                        caller.reset(identity)
                    return
            except (httpx.HTTPError, ValueError):
                status = 503
        if status not in (401, 403):
            status = 503
        challenge = {"WWW-Authenticate": "Bearer"} if status == 401 else {}
        await JSONResponse({"error": "Access denied or unavailable"}, status, headers=challenge)(scope, receive, send)


app = Starlette(routes=[Route("/mcp", Endpoint())], lifespan=lifespan)
uvicorn.run(app, host="0.0.0.0", port=8091, access_log=False)
