# MCP server of the converter

The converter offers its functions as an MCP server (Model Context Protocol). Home Assistant includes it like the
ESPHome Device Builder: its tools appear as an own set under **Settings → System → AI → Model Context Protocol**
(`/api/mcp/mcp-<slug of the converter app>`). Assistants in Home Assistant, or an AI app connected to Home Assistant's
MCP server (e.g. Claude), can then list, create and change apps of the converter.

## Turn it on

### 1. Let Home Assistant find the converter

1. Install or update the **HAOS App Converter** app to a version with the MCP server (2.2.0 or newer, from the
   repository [axute/hassio-addons-converted](https://github.com/axute/hassio-addons-converted), or your own export via
   "Export Converter"). Its `config.yaml` lists `discovery: [mcp]`.
2. Start the app. Its log shows `MCP: announced http://<app hostname>:80/mcp to Home Assistant`.
3. Go to **Settings → Devices & services**. Under **Discovered**, **HAOS App Converter** (Model Context Protocol
   Client) appears. Select **Add** and confirm.

Home Assistant now connects to the converter with a token the app created at its first start (kept in the app's
private `/data/mcp_token`). Nothing to type in.

### 2a. Use it in Assist

1. Go to **Settings → Voice assistants** and open the assistant you use.
2. Pick a conversation agent that can use tools (e.g. OpenAI, Anthropic, Google, Ollama) and open its options
   (gear next to the agent, or the agent's entry under Devices & services → Configure).
3. Under **Control Home Assistant**, tick **HAOS App Converter** (next to **Assist** if you also want device control).

Then ask, for example: "Which apps are in the converter?" or "Is there an update for the LibreOffice app?"

### 2b. Use it from an AI app (e.g. Claude)

Home Assistant's own MCP server passes the converter's tools on:

1. Go to **Settings → System → AI → Model Context Protocol**.
2. Copy the **main URL** (`…/api/mcp`, all tool sets) or the individual URL of **HAOS App Converter**
   (`…/api/mcp/mcp-<slug>`, only the converter's tools). Both need an administrator account.
3. Add it to your AI app. Claude Code, for example:

   ```bash
   claude mcp add --transport http home-assistant https://<your-home-assistant>/api/mcp/mcp-<slug>
   ```

   Then log in once with `/mcp` → home-assistant (OAuth in the browser).

### Turn it off

**Settings → Devices & services → Model Context Protocol Client → HAOS App Converter → ⋮ → Disable.** The app keeps
running; only Home Assistant stops using its tools. Without a token nobody else can reach `/mcp`.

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
