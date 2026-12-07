#!/bin/sh
# MCP-Server bei Home Assistant anmelden (Supervisor-Discovery "mcp"). Gemeinsam für konvertierte Apps (run.sh, der
# Converter setzt diese Datei beim Erzeugen dort ein) und den Converter selbst (entrypoint.sh).
#
#   announce_mcp <port> <pfad> [token]
#
# Wartet, bis der Port antwortet, und schickt dann einmal {"url": "http://<hostname>:<port><pfad>", "token": …}
# an den Supervisor. Im Hintergrund aufrufen (announce_mcp … &), damit die App nicht wartet.

json_string() {
    # Text als JSON-String: \ und " maskieren
    printf '"%s"' "$(printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g')"
}

mcp_port_open() {
    if command -v curl >/dev/null 2>&1; then
        # Jede HTTP-Antwort zählt, auch 404 oder 405
        curl -s -o /dev/null --max-time 2 "http://127.0.0.1:$1/"
    elif command -v wget >/dev/null 2>&1; then
        wget -q -T 2 -O /dev/null "http://127.0.0.1:$1/" 2>/dev/null || [ "$?" -eq 8 ]
    else
        return 1
    fi
}

announce_mcp() {
    mcp_port="$1"
    # Docker setzt HOSTNAME im Container: der Hostname der App, unter dem Home Assistant sie erreicht
    # shellcheck disable=SC3028
    mcp_host="${HOSTNAME:-$(cat /etc/hostname 2>/dev/null)}"
    mcp_url="http://${mcp_host}:${mcp_port}${2:-/mcp}"
    mcp_config="{\"url\":$(json_string "$mcp_url")"
    if [ -n "${3:-}" ]; then
        mcp_config="$mcp_config,\"token\":$(json_string "$3")"
    fi
    mcp_body="{\"service\":\"mcp\",\"config\":$mcp_config}}"

    tries=0
    until mcp_port_open "$mcp_port"; do
        tries=$((tries + 1))
        if [ "$tries" -ge "${HAOS_CONVERTER_MCP_WAIT:-300}" ]; then
            echo "MCP: port $mcp_port did not answer, server not announced"
            return 1
        fi
        sleep 1
    done

    if command -v curl >/dev/null 2>&1; then
        curl -s -f -o /dev/null -X POST -H "Authorization: Bearer ${SUPERVISOR_TOKEN:-}" \
            -H "Content-Type: application/json" -d "$mcp_body" "${HAOS_CONVERTER_SUPERVISOR_URL:-http://supervisor}/discovery"
    elif command -v wget >/dev/null 2>&1; then
        wget -q -O /dev/null --header="Authorization: Bearer ${SUPERVISOR_TOKEN:-}" \
            --header="Content-Type: application/json" --post-data="$mcp_body" "${HAOS_CONVERTER_SUPERVISOR_URL:-http://supervisor}/discovery"
    else
        echo "MCP: neither curl nor wget available, server not announced"
        return 1
    fi && echo "MCP: announced $mcp_url to Home Assistant" || echo "MCP: announcing $mcp_url failed"
}
