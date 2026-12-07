# MCP server of the converter

The converter offers its functions as an MCP server (Model Context Protocol). Home Assistant includes it like the
ESPHome Device Builder: its tools appear as an own set under **Settings → System → AI → Model Context Protocol**
(`/api/mcp/mcp-<slug of the converter app>`). Assistants in Home Assistant, or an AI app connected to Home Assistant's
MCP server (e.g. Claude), can then list, create and change apps of the converter.

## Setup

1. Export the converter ("Export Converter") with a version that has the MCP server and install or update the app. Its
   `config.yaml` then lists `discovery: [mcp]`.
2. At startup the converter announces `http://<app hostname>:80/mcp` together with a token to the Supervisor.
3. Home Assistant shows **HAOS App Converter** as discovered (Settings → Devices & services). Confirm it once.

The token is created at the first start and kept in the app's private `/data/mcp_token`. Home Assistant sends it as
`Authorization: Bearer …`; without it `/mcp` answers 401.

## Tools

| Tool | Kind | What it does |
|---|---|---|
| `list_apps` | read | All apps with slug, name, version, image, tag and security rating |
| `get_app` | read | All settings of one app |
| `get_image_tags` | read, registry | Tags of an image, `latest` first, then versions newest first |
| `inspect_image` | read, registry | Architectures, environment variables, ports, package manager (if already detected) |
| `check_app_update` | read, registry | Newer tags of an app (fix, minor, major) |
| `create_app` | write | App from name, image, tag, ports, environment variables, ingress port |
| `update_app` | write | Change settings; everything not given stays (saved like the edit form) |
| `set_app_image_tag` | write | Switch an app to another tag |
| `set_version_fixation` | write | Turn version fixation on or off |
| `delete_app` | delete | Remove an app (not the converter itself) |

Every tool carries `readOnlyHint` / `destructiveHint`; with Home Assistant's read-only mode only the reading tools
remain.

## Security

- `/mcp` needs the token. Its Host header must be `localhost` or the app's own hostname (DNS rebinding protection).
- Under Home Assistant the converter's web interface only answers requests through ingress (from the Supervisor,
  172.30.32.2); other containers in the internal network get 403. `/mcp` is the only path open to them, and only with
  the token.

## Development

The server lives in `src/Mcp/` (package `mcp/sdk`, used only there) and calls `src/Service/`, the same code as the
web interface. It runs without sessions: every request stands alone. Without Home Assistant (e.g. `docker compose up`, port 8985) the token is stored in
`.cache/mcp_token` of the data directory:

```bash
TOKEN=$(cat data/.cache/mcp_token)
curl -s http://localhost:8985/mcp -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/json' \
  -H 'Accept: application/json, text/event-stream' -H 'MCP-Protocol-Version: 2025-06-18' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```
