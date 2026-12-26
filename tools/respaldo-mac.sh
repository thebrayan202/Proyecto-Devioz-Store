#!/bin/bash
# Mac con XAMPP. Conserva cada copia fuera de la carpeta pública.
set -euo pipefail
umask 077
cd "$(dirname "$0")/.."
bin=/Applications/XAMPP/xamppfiles/bin
db=${DB_NAME:-devioz_shop_reparada}
[[ "$db" =~ ^[a-zA-Z0-9_]+$ ]] || exit 1
base="$HOME/Devioz-Respaldos"
mkdir -p "$base"
temp=$(mktemp -d "$base/.temporal.XXXXXX")
trap 'rm -rf "$temp"' EXIT
"$bin/mysqldump" --single-transaction --quick --hex-blob --routines --triggers --user="${DB_USER:-root}" --host="${DB_HOST:-localhost}" --port="${DB_PORT:-3306}" "$db" >"$temp/tienda.sql"
test -s "$temp/tienda.sql"
dest="$base/$db-$(date +%Y%m%d-%H%M%S)-$$.tar.gz"
tar -czf "$temp/respaldo.tar.gz" assets/uploads -C "$temp" tienda.sql
tar -tzf "$temp/respaldo.tar.gz" >/dev/null
mv "$temp/respaldo.tar.gz" "$dest"
echo "Copia comprobada en $dest"
