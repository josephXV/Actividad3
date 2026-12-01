#!/usr/bin/env bash
# Crea un certificado autofirmado de DESARROLLO para localhost en herramientas/.certs/
# (carpeta ignorada por Git: la clave privada nunca se sube al repositorio).
# Requiere openssl (viene con Git Bash en Windows, y con macOS/Linux).
set -euo pipefail
DIR="$(cd "$(dirname "$0")" && pwd)/.certs"
mkdir -p "$DIR"
# MSYS_NO_PATHCONV evita que Git Bash convierta "/CN=localhost" en una ruta de Windows.
MSYS_NO_PATHCONV=1 openssl req -x509 -newkey rsa:2048 -nodes -days 30 \
  -keyout "$DIR/localhost.key" -out "$DIR/localhost.crt" \
  -subj "/CN=localhost" \
  -addext "subjectAltName=DNS:localhost,IP:127.0.0.1" 2>/dev/null
echo "Certificado creado en herramientas/.certs/ (válido 30 días)"
