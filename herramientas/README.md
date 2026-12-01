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

Las variables secretas se pasan con `--env-var` (nunca se escriben en la colección). Ejemplos:

```bash
# Proyecto 1 - Sanctum
bash herramientas/evidencias.sh 01-Sanctum Postman/Sanctum.postman_collection.json http://localhost:8001/api --env-var password=password

# Proyecto 2 - JWT
bash herramientas/evidencias.sh 02-JWT Postman/JWT.postman_collection.json http://localhost:8001/api --env-var password=password

# Proyecto 3 - Passport
bash herramientas/evidencias.sh 03-Passport Postman/Passport.postman_collection.json http://localhost:8001/api --env-var client_id=... --env-var client_secret=...

# Proyecto 4 - API Key
bash herramientas/evidencias.sh 04-API-Key Postman/API-Key.postman_collection.json http://localhost:8001/api --env-var api_key=... --env-var api_key_otra_app=...

# Proyecto 5 - Basic Auth
bash herramientas/evidencias.sh 05-Basic-Auth Postman/Basic-Auth.postman_collection.json http://localhost:8001/api --env-var password=password
```

## Recomendaciones para que las capturas salgan bien

- Organizar la colección en **carpetas numeradas** ("1. Autenticación", "2. Recursos académicos",
  "3. Credenciales ausentes o inválidas", "4. Revocación / desactivación"): cada carpeta = una imagen.
- Cada solicitud debe tener una prueba con el código esperado, por ejemplo
  `pm.test('Código 401', () => pm.response.to.have.status(401));`. Así la captura muestra ✓ o ✗.
- Si el login tiene `throttle`, esperar un minuto entre ejecuciones para no recibir 429.
- Además de estas imágenes, conviene tomar 2 o 3 capturas de la ventana de Postman en su
  computadora (por ejemplo, el login y una solicitud rechazada) por si el profesor las pide.
