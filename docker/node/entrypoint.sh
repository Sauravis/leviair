#!/bin/sh
set -e

# Reinstala dependencias solo cuando cambia package-lock.json.
LOCK_HASH="$(md5sum package-lock.json | cut -d' ' -f1)"
STAMP="node_modules/.leviair-lock-hash"

if [ "$(cat "$STAMP" 2>/dev/null)" != "$LOCK_HASH" ]; then
    echo "[leviair] Instalando dependencias de npm..."
    npm install --no-audit --no-fund
    echo "$LOCK_HASH" > "$STAMP"
fi

exec npm run dev -- --host 0.0.0.0 --port 5173 --strictPort
