# Generador de evidencias (Newman + capturas PNG)

Ejecuta la colección de Postman de un proyecto con **Newman** (la herramienta oficial de Postman
para la línea de comandos) y genera en `Comparacion/Evidencias/<carpeta>/`:

| Archivo | Contenido |
|---|---|
| `00-resumen.png` | Tabla con todas las solicitudes, código HTTP y resultado de cada prueba |
| `01-...png`, `02-...png`, … | Una captura por carpeta de la colección (solicitud, encabezados, cuerpo, respuesta y pruebas) |
| `reporte-newman.html` | Reporte completo de `newman-reporter-htmlextra` (se abre en el navegador) |

Los tokens, contraseñas, `client_secret` y API Keys se **ocultan** automáticamente en las imágenes y el reporte.

## Requisitos (una sola vez)

- Node.js 18 o superior
- ```bash
  cd herramientas
  npm install
  npx playwright install chromium
  ```

## Uso

1. Levantar el proyecto en una terminal (con la base recién sembrada):
   ```bash
   cd Proyecto-0X-...
   php artisan migrate:fresh --seed
   php artisan serve --port=8001
   ```
2. En otra terminal, desde la **raíz** del repositorio:
   ```bash
   bash herramientas/evidencias.sh <carpeta-salida> <coleccion.json> <base_url> [--env-var clave=valor ...]
   ```

Las variables secretas se pasan con `--env-var` (nunca se escriben en la colección). Todas las
ejecuciones van **por HTTPS** con el proxy de la sección siguiente y verificando el certificado de
prueba. Ejemplos, desde la raíz del repositorio:

```bash
export NODE_EXTRA_CA_CERTS="$PWD/herramientas/.certs/localhost.crt"
B=https://127.0.0.1:8443/api

# Proyecto 1 - Sanctum
bash herramientas/evidencias.sh 01-Sanctum-https Postman/Sanctum.postman_collection.json $B --env-var password=password

# Proyecto 2 - JWT (la prueba de expiración firma un token con el JWT_SECRET del .env local)
bash herramientas/evidencias.sh 02-JWT-https Postman/JWT.postman_collection.json $B --env-var password=password \
  --env-var "jwt_secret=$(grep '^JWT_SECRET=' Proyecto-02-JWT/.env | cut -d= -f2-)"

# Proyecto 3 - Passport (client_id y client_secret de `php artisan passport:client --client`)
EVIDENCIAS_ENTORNO="$PWD/Postman/Passport.postman_environment.local.json" \
  bash herramientas/evidencias.sh 03-Passport Postman/Passport.postman_collection.json $B

# Proyecto 4 - API Key (claves impresas por `php artisan apikey:crear`; la tercera, ya desactivada)
EVIDENCIAS_ENTORNO="$PWD/Postman/API-Key.postman_environment.example.json" \
  bash herramientas/evidencias.sh 04-API-Key Postman/API-Key.postman_collection.json $B \
  --env-var api_key=CLAVE_BIBLIOTECA --env-var api_key_otra_app=CLAVE_REGISTRO --env-var api_key_desactivada=CLAVE_DESACTIVADA

# Proyecto 5 - Basic Auth
bash herramientas/evidencias.sh 05-Basic-Auth-https Postman/Basic-Auth.postman_collection.json $B --env-var password=password
```

`CLAVE_BIBLIOTECA`, `CLAVE_REGISTRO` y `CLAVE_DESACTIVADA` se reemplazan por las claves que imprime
cada `apikey:crear` (ver [`../Proyecto-04-API-Key/README.md`](../Proyecto-04-API-Key/README.md)).
`Postman/Passport.postman_environment.local.json` es una copia local del entorno de ejemplo con
`client_id` y `client_secret` llenos; el `.gitignore` la excluye del repositorio.

## Ejecutar y generar evidencias por HTTPS

Las credenciales y los tokens solo deben viajar por HTTPS. `php artisan serve` solo habla HTTP, así
que el repositorio incluye un **proxy HTTPS de desarrollo** (solo Node y openssl, sin dependencias
nuevas; en Windows use Git Bash):

| Archivo | Función |
|---|---|
| `https-cert.sh` | Crea un certificado autofirmado para `localhost` en `herramientas/.certs/` (carpeta ignorada por Git: la clave privada nunca se sube) |
| `https-proxy.js` | Escucha en `127.0.0.1` por HTTPS (por defecto `8443`) y reenvía a `php artisan serve` (por defecto `8001`) con `X-Forwarded-Proto: https` |

```bash
bash herramientas/https-cert.sh                                   # una sola vez (válido 30 días)

cd Proyecto-0X-...
php artisan migrate:fresh --seed
php artisan serve --host=127.0.0.1 --port=8001                    # terminal 1

node herramientas/https-proxy.js 8443 8001                        # terminal 2 (desde la raíz del repositorio)

NODE_EXTRA_CA_CERTS="$PWD/herramientas/.certs/localhost.crt" \
  bash herramientas/evidencias.sh 0X-Nombre-https Postman/Nombre.postman_collection.json \
  https://127.0.0.1:8443/api --env-var password=password            # terminal 3
```

- Newman confía en el certificado indicado en `NODE_EXTRA_CA_CERTS`. En Postman, agréguelo como
  certificado CA en *Settings > Certificates* y conserve habilitada la verificación TLS. En `curl`,
  use `--cacert herramientas/.certs/localhost.crt`. En producción use un certificado válido del dominio.
- `EVIDENCIAS_ENTORNO` permite seleccionar un entorno local distinto del ejemplo común. La ejecución
  devuelve el estado de Newman y genera las evidencias si hay un reporte disponible.
- Alternativas con certificado de confianza local: Laravel Herd / Valet (`secure`) o Laragon (SSL).
- Evidencias ya generadas por HTTPS en [el índice de pruebas](../Comparacion/Comparacion-mecanismos.md#2-evidencias).

## Recomendaciones para que las capturas salgan bien

- Organizar la colección en **carpetas numeradas** ("1. Autenticación", "2. Recursos académicos",
  "3. Credenciales ausentes o inválidas", "4. Revocación / desactivación"): cada carpeta = una imagen.
- Cada solicitud debe tener una prueba con el código esperado, por ejemplo
  `pm.test('Código 401', () => pm.response.to.have.status(401));`. Así la captura muestra ✓ o ✗.
- Si el login tiene `throttle`, esperar un minuto entre ejecuciones para no recibir 429.
- Además de estas imágenes, conviene tomar 2 o 3 capturas de la ventana de Postman en su
  computadora (por ejemplo, el login y una solicitud rechazada) por si el profesor las pide.
