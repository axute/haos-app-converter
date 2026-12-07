#!/bin/sh
set -e

# Wurzel für /data, /run und /start.sh – leer im Container, nur Tests setzen sie
ROOT="${HAOS_CONVERTER_ROOT:-}"

# Auto-install bash and jq if PM is known
if [ -n "$HAOS_CONVERTER_PM" ]; then
    echo "Detected package manager: $HAOS_CONVERTER_PM. Attempting to install bash and jq..."
    case "$HAOS_CONVERTER_PM" in
        apk)
            apk add --no-cache bash jq curl ca-certificates || echo "Failed to install tools via apk"
            ;;
        apt|apt-get)
            export DEBIAN_FRONTEND=noninteractive
            apt-get update || echo "apt-get update failed"
            apt-get install -y bash jq curl ca-certificates || echo "Failed to install tools via apt-get"
            ;;
        yum|dnf)
            $HAOS_CONVERTER_PM install -y bash jq curl ca-certificates || echo "Failed to install tools via $HAOS_CONVERTER_PM"
            ;;
        microdnf)
            microdnf install -y bash jq curl ca-certificates || echo "Failed to install tools via microdnf"
            ;;
        zypper)
            zypper install -y bash jq curl ca-certificates || echo "Failed to install tools via zypper"
            ;;
        pacman)
            pacman -Sy --noconfirm bash jq curl ca-certificates || echo "Failed to install tools via pacman"
            ;;
        *)
            echo "Auto-install not supported for $HAOS_CONVERTER_PM"
            ;;
    esac
fi

# Install bashio if bash, jq and curl are available but bashio is missing
if command -v bash >/dev/null 2>&1 && command -v jq >/dev/null 2>&1 && command -v curl >/dev/null 2>&1; then
    if ! command -v bashio >/dev/null 2>&1; then
        BASHIO_VERSION="$HAOS_CONVERTER_BASHIO_VERSION"
        echo "bash, jq and curl found, but bashio is missing. Attempting to install bashio v${BASHIO_VERSION}..."
        mkdir -p /tmp/bashio
        curl -L -f -s "https://github.com/hassio-addons/bashio/archive/v${BASHIO_VERSION}.tar.gz" | tar -xzf - --strip 1 -C /tmp/bashio || echo "Failed to download bashio"
        if [ -d /tmp/bashio/lib ]; then
            mkdir -p /usr/lib/bashio
            cp -r /tmp/bashio/lib/* /usr/lib/bashio/
            ln -s /usr/lib/bashio/bashio /usr/bin/bashio
            chmod +x /usr/bin/bashio
            echo "bashio v${BASHIO_VERSION} installed successfully"

            # Re-exec with bash again to ensure bashio is available in the current shell context
            if [ -z "$BASH_VERSION" ]; then
                echo "Switching to bashio after bashio installation..."
                exec bashio "$0" "$@"
            fi
        fi
        rm -rf /tmp/bashio
    fi
fi

# ENV aus options.json exportieren
if [ -f "$ROOT/data/options.json" ]; then
    echo "-------------------------------------------------------"
    echo " Loading Add-on configuration options..."
    echo "-------------------------------------------------------"
    
    if command -v bashio >/dev/null 2>&1; then
        echo "Using bashio and jq to export options..."
        KEYS=$(jq -r 'keys[] | select(. != "env_vars")' "$ROOT/data/options.json")
        for key in $KEYS; do
            value=$(bashio::config "$key")
            export "$key"="$value"
            echo "export $key=\"$value\""
        done

    elif command -v jq >/dev/null 2>&1; then
        echo "Using jq to export options..."
        # Werte mit @sh quotiert: Anführungszeichen, $(…) und Backticks bleiben Text. Nur gültige Variablennamen
        EXPORT_FILE=$(mktemp)
        jq -r 'to_entries[]
            | select(.key != "env_vars" and (.key | test("^[A-Za-z_][A-Za-z0-9_]*$")))
            | "export \(.key)=\(.value | if type == "string" then . else tojson end | @sh)"' "$ROOT/data/options.json" > "$EXPORT_FILE"
        # shellcheck source=/dev/null
        . "$EXPORT_FILE"
        cat "$EXPORT_FILE"
        rm -f "$EXPORT_FILE"
    else
        echo "Using fallback sed parser to export options..."
        # Ohne jq nur einfache Werte (Text, Zahlen, true/false) als "key<TAB>value". Direkt exportieren statt die
        # Zeilen auszuführen, damit ein Wert nie als Befehl läuft
        TAB=$(printf '\t')
        EXPORT_FILE=$(mktemp)
        grep ":" "$ROOT/data/options.json" | sed -E \
            -e 's/^[[:space:]]*//' \
            -e 's/[[:space:]]*,?$//' \
            -e "s/^\"([A-Za-z_][A-Za-z0-9_]*)\":[[:space:]]*\"([^\"]*)\"\$/\\1$TAB\\2/" \
            -e "s/^\"([A-Za-z_][A-Za-z0-9_]*)\":[[:space:]]*([0-9.]+|true|false)\$/\\1$TAB\\2/" \
            | grep "$TAB" > "$EXPORT_FILE" || true

        while IFS="$TAB" read -r key value; do
            export "$key=$value"
            echo "export $key=\"$value\""
        done < "$EXPORT_FILE"

        rm -f "$EXPORT_FILE"
    fi
fi

# Benutzerdefinierte env_vars laden (falls vorhanden)
if [ -f "$ROOT/data/options.json" ] && command -v gomplate >/dev/null 2>&1; then
    # Wir prüfen ob "env_vars" in der options.json existiert (einfache Prüfung via grep)
    if grep -q "\"env_vars\"" "$ROOT/data/options.json"; then
        echo "-------------------------------------------------------"
        echo " Extracting user defined env_vars using gomplate..."
        echo "-------------------------------------------------------"
        # Gomplate extrahiert die Variablen in einem Format wie: KEY1=VAL1 KEY2=VAL2
        # Wir nutzen ein einfaches Template um die Liste zu generieren
        USER_ENVS=$(gomplate -d options="$ROOT/data/options.json" -i '{{ range (ds "options").env_vars }}{{ . }} {{ end }}')
        
        if [ -n "$USER_ENVS" ]; then
            echo "Loading user variables: $USER_ENVS"
            for env_pair in $USER_ENVS; do
                # Wir splitten KEY=VAL und exportieren
                key=$(echo "$env_pair" | cut -d'=' -f1)
                value=$(echo "$env_pair" | cut -d'=' -f2-)
                if [ -n "$key" ]; then
                    export "$key"="$value"
                    echo "export $key=\"$value\""
                fi
            done
        fi
    fi
fi

# Source start.sh if exists
if [ -f "$ROOT/start.sh" ]; then
    echo "Sourcing /start.sh..."
    # shellcheck source=/dev/null
    . "$ROOT/start.sh"
fi

# MCP-Server der App bei Home Assistant anmelden (Supervisor-Discovery "mcp"). Läuft im Hintergrund weiter,
# während unten der eigentliche Befehl der App startet: erst warten, bis der Port antwortet, dann einmal senden.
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
    # Docker setzt HOSTNAME im Container: der Hostname der App, unter dem Home Assistant sie erreicht
    # shellcheck disable=SC3028
    mcp_host="${HOSTNAME:-$(cat /etc/hostname 2>/dev/null)}"
    mcp_url="http://${mcp_host}:${HAOS_CONVERTER_MCP_PORT}${HAOS_CONVERTER_MCP_PATH:-/mcp}"
    mcp_config="{\"url\":$(json_string "$mcp_url")"
    if [ -n "${HAOS_CONVERTER_MCP_TOKEN_VAR:-}" ]; then
        case "$HAOS_CONVERTER_MCP_TOKEN_VAR" in
            *[!A-Za-z0-9_]*|[0-9]*) echo "MCP: invalid token variable name, sending no token" ;;
            *)
                eval "mcp_token=\${$HAOS_CONVERTER_MCP_TOKEN_VAR:-}"
                if [ -n "$mcp_token" ]; then
                    mcp_config="$mcp_config,\"token\":$(json_string "$mcp_token")"
                else
                    echo "MCP: $HAOS_CONVERTER_MCP_TOKEN_VAR is empty, sending no token"
                fi
                ;;
        esac
    fi
    mcp_body="{\"service\":\"mcp\",\"config\":$mcp_config}}"

    tries=0
    until mcp_port_open "$HAOS_CONVERTER_MCP_PORT"; do
        tries=$((tries + 1))
        if [ "$tries" -ge "${HAOS_CONVERTER_MCP_WAIT:-300}" ]; then
            echo "MCP: port $HAOS_CONVERTER_MCP_PORT did not answer, server not announced"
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

if [ -n "${HAOS_CONVERTER_MCP_PORT:-}" ]; then
    announce_mcp &
fi

# Originalwerte laden: der Converter schreibt jedes Argument in einfachen Anführungszeichen ('sh' '-c' 'a && b').
# Ältere Versionen schrieben die Argumente nur mit Leerzeichen verbunden
orig_entrypoint=$(cat "$ROOT/run/original_entrypoint" 2>/dev/null || echo "")
orig_cmd=$(cat "$ROOT/run/original_cmd" 2>/dev/null || echo "")
[ "$orig_entrypoint" = "null" ] && orig_entrypoint=""
[ "$orig_cmd" = "null" ] && orig_cmd=""

# Wenn HA ein CMD gesetzt hat, wird es als Argument übergeben
if [ "$#" -gt 0 ]; then
    exec "$@"
fi

is_quoted() {
    case "$1" in
        ''|"'"*) return 0 ;;
        *) return 1 ;;
    esac
}

if is_quoted "$orig_entrypoint" && is_quoted "$orig_cmd"; then
    # Die Werte hat der Converter selbst quotiert: eval stellt genau die ursprünglichen Argumente wieder her
    eval "set -- $orig_entrypoint $orig_cmd"
else
    # Altes Format: an Leerzeichen trennen wie bisher, aber ohne * oder ? als Dateimuster aufzulösen
    set -f
    # shellcheck disable=SC2086
    set -- $orig_entrypoint $orig_cmd
    set +f
fi

if [ "$#" -eq 0 ]; then
    echo "No entrypoint or command to run" >&2
    exit 1
fi
exec "$@"
