#!/bin/sh
set -e

# Pfad aus Umgebungsvariable oder Standardpfad
DATA_DIR="${CONVERTER_DATA_DIR:-/var/www/html/data}"

# Sicherstellen, dass das data-Verzeichnis existiert – .cache gleich mit, damit es unten www-data gehört
mkdir -p "$DATA_DIR/.cache"

# Berechtigungen für das data-Verzeichnis setzen, damit der Webserver (www-data) schreiben kann
chown -R www-data:www-data "$DATA_DIR"
chmod -R 775 "$DATA_DIR"

# Token für den MCP-Server (/mcp): einmal erzeugen und behalten. In Home Assistant im privaten /data der App,
# sonst im Datenverzeichnis. PHP liest es (McpToken), Home Assistant bekommt es mit der Discovery.
if [ -d /data ]; then
    MCP_TOKEN_FILE="/data/mcp_token"
else
    MCP_TOKEN_FILE="$DATA_DIR/.cache/mcp_token"
fi
if [ ! -s "$MCP_TOKEN_FILE" ]; then
    (umask 077 && php -r 'echo bin2hex(random_bytes(32));' > "$MCP_TOKEN_FILE")
fi
chown root:www-data "$MCP_TOKEN_FILE"
chmod 640 "$MCP_TOKEN_FILE"
export CONVERTER_MCP_TOKEN_FILE="$MCP_TOKEN_FILE"

# Unter Home Assistant (SUPERVISOR_TOKEN gesetzt): /mcp beim Supervisor anmelden, sobald Apache antwortet.
# Die App braucht dafür "discovery: [mcp]" in ihrer config.yaml (schreibt "Export Converter").
if [ -n "${SUPERVISOR_TOKEN:-}" ]; then
    # shellcheck source=helper/announce_mcp.sh
    . /var/www/html/helper/announce_mcp.sh
    announce_mcp 80 /mcp "$(cat "$MCP_TOKEN_FILE")" &
fi

# Den ursprünglichen Befehl (Apache) ausführen
exec apache2-foreground
