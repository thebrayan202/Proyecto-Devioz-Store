#!/bin/bash
set -euo pipefail
umask 077
cd "$(dirname "$0")"
src="$PWD"
app="/Applications/XAMPP/xamppfiles/htdocs/stockflow"
php="/Applications/XAMPP/xamppfiles/bin/php"
fail() { echo "$1" >&2; exit 1; }
[[ -f "$app/index.php" && -x "$php" ]] || fail "No encontré stockflow en XAMPP."
[[ "$src" != "$app" ]] || fail "Descomprime la actualización en Descargas, fuera de stockflow."
[[ -w "$app" ]] || fail "Tu cuenta no puede actualizar la carpeta stockflow."
# La actualización solo copia los archivos indicados. Antes de escribir valida cada original.
files=()
while read -r digest file; do
    [[ -n "$file" ]] || continue
    [[ -f "$src/$file" && ! -L "$src/$file" && ! -L "$app/$file" ]] || fail "Revisa el archivo $file."
    if [[ -e "$app/$file" ]]; then
        if cmp -s "$app/$file" "$src/$file"; then continue; fi
        [[ "$digest" != new ]] && printf '%s  %s\n' "$digest" "$app/$file" | shasum -a 256 -c - >/dev/null || fail "Hay cambios locales en $file. Se conserva tu versión."
    elif [[ "$digest" != new ]]; then
        fail "No encontré $file. Se necesita la instalación anterior."
    fi
    if [[ "$file" == *.php ]]; then "$php" -l "$src/$file" >/dev/null; fi
    files+=("$file")
done < "$src/tools/base-xampp.sha256"
if [[ ${#files[@]} == 0 ]]; then echo 'La actualización ya está instalada.'; exit 0; fi

base="$HOME/Devioz-Respaldos"
mkdir -p "$base"
backup=$(mktemp -d "$base/codigo-XXXXXXXX")
mkdir "$backup/archivos"
echo "Copia del código anterior en $backup"
for file in "${files[@]}"; do
    parent=$(dirname "$file")
    [[ ! -L "$app/$parent" ]] || fail "Revisa el directorio $parent."
    if [[ -f "$app/$file" ]]; then
        mkdir -p "$backup/archivos/$parent"
        cp -p "$app/$file" "$backup/archivos/$file"
    fi
done
rollback() {
    echo 'No se pudo terminar. Restaurando el código anterior.'
    while IFS= read -r file; do
        if [[ -f "$backup/archivos/$file" ]]; then
            cp -p "$backup/archivos/$file" "$app/$file"
        else
            rm -f "$app/$file"
        fi
    done < "$backup/cambios"
}
: > "$backup/cambios"
trap rollback EXIT
trap 'exit 1' INT TERM HUP
for file in "${files[@]}"; do
    parent=$(dirname "$file")
    if [[ ! -d "$app/$parent" ]]; then mkdir -m 755 "$app/$parent"; fi
    echo "$file" >> "$backup/cambios"
    install -m 644 "$src/$file" "$app/$file"
    cmp -s "$src/$file" "$app/$file"
done
trap - EXIT INT TERM HUP
echo 'Actualización completada. Se conservaron tu base, las imágenes y la configuración de conexión.'
echo 'Inicia MySQL Database y Apache Web Server en XAMPP y abre http://localhost/stockflow/'
