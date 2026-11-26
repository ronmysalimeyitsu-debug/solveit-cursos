#!/usr/bin/env bash
# Copia la landing actual de solveitvzla.com a landing/ como réplica local.
#
# Solo Khris: necesita el repo SolveitLanding clonado en esta computadora.
#     scripts/actualizar-landing.sh "/ruta/a/SolveIT Landing"
#
# Toma solo archivos versionados en git (git archive), así que no se cuelan
# claves ni material interno que exista suelto en esa carpeta. Después
# desactiva todo lo que en local tocaría servicios reales:
#   - chat-widget.js  → responde un simulador local, no el bot de n8n/Kommo
#   - analytics.js    → no carga Microsoft Clarity
#   - enlaces https://solveitvzla.com/... → rutas locales
set -euo pipefail

origen="${1:?Uso: $0 /ruta/a/SolveitLanding}"
repo="$(cd "$(dirname "$0")/.." && pwd)"
destino="$repo/landing"
extras="$repo/scripts/replica"

# Lo que se copia. Fuera quedan, a propósito: pulso.html (datos de clientes),
# pago-ia-basica-solveit.html (PayPal real), Codigo python/, .github/ y SEO.
archivos=(
  index.html styles.css main.js chat-widget.js analytics.js .htaccess
  favicon.svg favicon.ico favicon-48x48.png favicon-96x96.png favicon-192x192.png
  apple-touch-icon.png logos_clean blog
)

commit="$(git -C "$origen" rev-parse --short HEAD)"

rm -rf "$destino"
mkdir -p "$destino"
git -C "$origen" archive --format=tar HEAD -- "${archivos[@]}" | tar -x -C "$destino"

# Enlaces absolutos al sitio real → rutas locales, para navegar dentro de la réplica.
find "$destino" -type f \( -name '*.html' -o -name '*.js' -o -name '*.css' \) -print0 \
  | xargs -0 sed -i -E 's#https://(www\.)?solveitvzla\.com/#/#g'

# Chat: el webhook real crea leads en Kommo. En la réplica responde un simulador.
sed -i -E 's#https://n8n\.solveitvenezuela\.com/webhook/[A-Za-z0-9/_-]+#/_replica/chat.php#g' "$destino/chat-widget.js"

# Analíticas: se reemplaza el archivo entero (sin Clarity) y se agrega el simulador del chat.
cp "$extras/analytics.js" "$destino/analytics.js"
mkdir -p "$destino/_replica"
cp "$extras/chat.php" "$destino/_replica/chat.php"

cat > "$destino/LEEME.md" <<EOF
# Réplica local de solveitvzla.com

Copia de la landing tomada del commit \`$commit\` de SolveitLanding el $(date +%Y-%m-%d).
Se ve en http://localhost:8090 al levantar \`docker compose\`.

- El chat responde un simulador (\`_replica/chat.php\`). No llega al bot real ni crea leads en Kommo.
- \`analytics.js\` no carga Microsoft Clarity.
- Los enlaces a solveitvzla.com apuntan a la réplica.
- Siguen siendo reales los enlaces externos: WhatsApp, Instagram y Calendly. No agendes citas de prueba.

No edites esta carpeta para cambios de fondo: se regenera completa con
\`scripts/actualizar-landing.sh\`. Si el módulo necesita un cambio en la landing
(por ejemplo, un enlace "Cursos" en el menú), pruébalo aquí y descríbelo en el PR;
Khris lo aplica en el sitio real.
EOF

# Comprobación: no puede quedar ninguna llamada a servicios reales.
if grep -rlE 'n8n\.solveitvenezuela\.com|clarity\.ms' "$destino"; then
  echo "ERROR: la réplica todavía llama a servicios reales (archivos arriba)." >&2
  exit 1
fi

echo "Réplica actualizada desde $commit en $destino"
