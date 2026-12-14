#!/usr/bin/env bash
# Clear Laravel/Filament caches and reset ownership & permissions.
# Usage: sudo ./clean.sh [owner]
#   owner  user[:group] that owns the project files (default: root:root)
#          e.g. sudo ./clean.sh jfsenechal:www-data
set -euo pipefail

if [[ ${EUID} -ne 0 ]]; then
    echo "This script must be run as root (sudo $0 [owner])" >&2
    exit 1
fi

if [[ $# -gt 1 ]]; then
    echo "Usage: sudo $0 [owner]   (owner = user[:group], default root:root)" >&2
    exit 1
fi

OWNER="${1:-root:root}"
OWNER_USER="${OWNER%%:*}"
OWNER_GROUP="${OWNER#*:}"
[[ ${OWNER_GROUP} == "${OWNER}" ]] && OWNER_GROUP=""

if ! id -u "${OWNER_USER}" >/dev/null 2>&1; then
    echo "Unknown user: ${OWNER_USER}" >&2
    exit 1
fi

if [[ -n ${OWNER_GROUP} ]] && ! getent group "${OWNER_GROUP}" >/dev/null; then
    echo "Unknown group: ${OWNER_GROUP}" >&2
    exit 1
fi

cd "$(dirname "$(readlink -f "$0")")"

WEB_USER="www-data:www-data"
WRITABLE_DIRS=(storage bootstrap/cache)

# Caches & logs (removed before artisan boots so stale manifests can't break it)
rm -rf bootstrap/cache/*.php bootstrap/cache/filament/ storage/framework/views/*.php storage/logs/*.log

# optimize:clear covers config, route, view, event, cache and compiled files
php artisan optimize:clear --quiet
php artisan filament:optimize-clear --quiet

# Ownership
chown -R "${OWNER}" .
chown -R "${WEB_USER}" "${WRITABLE_DIRS[@]}"

# Permissions: 755 dirs / 644 files, skipping .git, vendor and node_modules (keeps their binaries executable)
find . \( -path ./.git -o -path ./vendor -o -path ./node_modules \) -prune -o -type d -exec chmod 755 {} + \
    -o -type f -exec chmod 644 {} +
chmod 755 artisan clean.sh

# Writable dirs: 775 dirs / 664 files, setgid so new files inherit the www-data group
find "${WRITABLE_DIRS[@]}" -type d -exec chmod 2775 {} +
find "${WRITABLE_DIRS[@]}" -type f -exec chmod 664 {} +

# ACLs so both the owner (CLI, dev tools) and the web server group can always write,
# including files the other one creates later (default ACLs are inherited by new files)
WRITABLE_ACL="u:${OWNER_USER}:rwX,g:www-data:rwX"
setfacl -R -m "${WRITABLE_ACL}" "${WRITABLE_DIRS[@]}"
find "${WRITABLE_DIRS[@]}" -type d -exec setfacl -d -m "${WRITABLE_ACL}" {} +

# .env readable by the owner and the web server only
[[ -f .env ]] && chown "${OWNER_USER}:www-data" .env && chmod 640 .env
