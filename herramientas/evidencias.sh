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
ENTORNO="${EVIDENCIAS_ENTORNO:-$RAIZ/Postman/Taller.postman_environment.example.json}"
umask 077
TMP="$(mktemp -d)"
trap 'rm -f -- "$TMP/run.json" "$TMP/reporte.html"; rmdir -- "$TMP"' EXIT
mkdir -p "$SALIDA"

[ -d "$HERR/node_modules/newman" ] || (cd "$HERR" && npm install --no-audit --no-fund)

if [ ! -f "$ENTORNO" ]; then
  echo "No se encontró el entorno Postman: $ENTORNO" >&2
  exit 1
fi

# Si Newman alcanza a generar el reporte, se conserva la evidencia incluso cuando falla una prueba.
ESTADO_NEWMAN=0
"$HERR/node_modules/.bin/newman" run "$RAIZ/$COLECCION" -e "$ENTORNO" \
  --env-var "base_url=$BASE_URL" "$@" \
  -r cli,json,htmlextra \
  --reporter-json-export "$TMP/run.json" \
  --reporter-htmlextra-export "$TMP/reporte.html" \
  --reporter-htmlextra-title "Evidencias $SALIDA_NOMBRE" \
  --reporter-htmlextra-browserTitle "Evidencias $SALIDA_NOMBRE" || ESTADO_NEWMAN=$?

if [ ! -s "$TMP/run.json" ]; then
  echo "Newman no generó un reporte de ejecución." >&2
  exit 1
fi

node "$HERR/render-evidencias.js" "$RAIZ/$COLECCION" "$TMP/run.json" "$TMP/reporte.html" "$SALIDA" "$SALIDA_NOMBRE"
echo "Evidencias generadas en Comparacion/Evidencias/$SALIDA_NOMBRE"
exit "$ESTADO_NEWMAN"
