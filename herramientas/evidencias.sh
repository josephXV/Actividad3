#!/usr/bin/env bash
# Ejecuta una colección de Postman con Newman y genera evidencias:
#   - reporte-newman.html  (reporte completo de htmlextra, con secretos ocultos)
#   - 00-resumen.png y una captura PNG por cada carpeta de la colección
#
# Uso (desde la raíz del repositorio, con el proyecto corriendo):
#   bash herramientas/evidencias.sh <carpeta-salida> <coleccion.json> <base_url> [--env-var clave=valor ...]
#
# Ejemplo (Proyecto 1):
#   bash herramientas/evidencias.sh 01-Sanctum Postman/Sanctum.postman_collection.json \
#        http://localhost:8001/api --env-var password=password
set -euo pipefail

if [ $# -lt 3 ]; then
  sed -n '2,13p' "$0"; exit 1
fi

SALIDA_NOMBRE="$1"; COLECCION="$2"; BASE_URL="$3"; shift 3
RAIZ="$(cd "$(dirname "$0")/.." && pwd)"
HERR="$RAIZ/herramientas"
SALIDA="$RAIZ/Comparacion/Evidencias/$SALIDA_NOMBRE"
TMP="$(mktemp -d)"
mkdir -p "$SALIDA"

[ -d "$HERR/node_modules/newman" ] || (cd "$HERR" && npm install --no-audit --no-fund)

ENTORNO_ARGS=()
[ -f "$RAIZ/Postman/Taller.postman_environment.example.json" ] && \
  ENTORNO_ARGS=(-e "$RAIZ/Postman/Taller.postman_environment.example.json")

# La ejecución puede tener pruebas fallidas: igual se generan las evidencias.
"$HERR/node_modules/.bin/newman" run "$RAIZ/$COLECCION" "${ENTORNO_ARGS[@]}" \
  --env-var "base_url=$BASE_URL" "$@" \
  -r cli,json,htmlextra \
  --reporter-json-export "$TMP/run.json" \
  --reporter-htmlextra-export "$TMP/reporte.html" \
  --reporter-htmlextra-title "Evidencias $SALIDA_NOMBRE" \
  --reporter-htmlextra-browserTitle "Evidencias $SALIDA_NOMBRE" || true

node "$HERR/render-evidencias.js" "$RAIZ/$COLECCION" "$TMP/run.json" "$TMP/reporte.html" "$SALIDA" "$SALIDA_NOMBRE"
rm -rf "$TMP"
echo "Evidencias generadas en Comparacion/Evidencias/$SALIDA_NOMBRE"
