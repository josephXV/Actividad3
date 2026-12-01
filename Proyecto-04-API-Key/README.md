# Proyecto 04 · API Key para la API académica

**Responsable:** Franklin · **Proyecto:** `api-academica-apikey`

Cada aplicación integradora recibe su propia clave. El cliente la presenta en `X-API-Key` en cada solicitud protegida. `GET /api/me` devuelve el ID y el nombre de la aplicación registrada. El alta y la desactivación se realizan desde Artisan. La API carece de sesiones, login de usuario y logout por petición.

## Instalación

> **Windows:** doble clic en [`iniciar.bat`](iniciar.bat) instala, prueba y levanta este proyecto por HTTPS automáticamente (ver [Inicio rápido](../README.md#inicio-rápido-en-windows-doble-clic)). Los pasos manuales siguen abajo.

Use PHP 8.3 o superior con `pdo_sqlite`, `mbstring` y `openssl`, Composer 2 y Postman o Newman.

```bash
cd Proyecto-04-API-Key
composer install
cp .env.example .env
php artisan key:generate
php -r "is_file('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
php artisan serve --host=127.0.0.1 --port=8004
```

En PowerShell, use `Copy-Item .env.example .env` para copiar el archivo. Los datos académicos provienen del seeder común. El archivo SQLite y las variables locales quedan fuera de Git.

### Endpoint HTTPS

Con el backend en loopback, ejecute desde la raíz del repositorio en otra terminal.

```bash
bash herramientas/https-cert.sh
node herramientas/https-proxy.js 8443 8004
```

Use `https://127.0.0.1:8443/api` como `base_url` y agregue `herramientas/.certs/localhost.crt` como CA de confianza en Postman. Para Newman configure `NODE_EXTRA_CA_CERTS` como indica la [guía común](../herramientas/README.md#ejecutar-y-generar-evidencias-por-https).

Si ya usa Caddy, puede guardar esta configuración en un `Caddyfile` local y ejecutar `caddy run --config Caddyfile` desde su carpeta.

```caddyfile
{
    auto_https disable_redirects
}

https://localhost:8443 {
    bind 127.0.0.1 ::1
    tls internal
    reverse_proxy 127.0.0.1:8004
}
```

Use `https://localhost:8443/api` como `base_url` y configure la confianza en la CA local de Caddy en el cliente que ejecute las pruebas. Mantenga habilitada la validación de certificados. En un despliegue utilice un certificado válido para el dominio, `APP_DEBUG=false` y un backend accesible únicamente desde el proxy. Configure el proxy para excluir `X-API-Key` de los registros. [HTTPS local en Caddy](https://caddyserver.com/docs/automatic-https#local-https)

## Administración de credenciales

1. Genere las dos claves de práctica. Cada comando imprime el ID y la clave completa al crear el consumidor. Guarde los valores en el entorno local de Postman.

   ```bash
   php artisan apikey:crear "Sistema de Biblioteca"
   php artisan apikey:crear "Sistema de Registro"
   ```

   El seeder opcional `php artisan db:seed --class=ApiClientSeeder` crea esos dos consumidores mediante el mismo servicio. Las ejecuciones posteriores informan cuáles existen.

2. Consulte `php artisan apikey:listar` para ver ID, nombre, prefijo, estado y último uso. Si se pierde una clave, cree otra y desactive la anterior.
3. Ejecute `php artisan apikey:desactivar ID` con el ID real. Las solicitudes posteriores con esa clave reciben `401`. Las demás aplicaciones conservan su acceso.

El servicio genera 32 bytes con `random_bytes`, codifica en hexadecimal y añade el prefijo `ak_`. `api_clients` conserva el hash SHA-256, un prefijo de ocho caracteres para localizar candidatos, el estado, el nombre y las fechas. El middleware compara el hash mediante `hash_equals`. Las claves activas tienen vigencia hasta que se desactiven. Para rotar, cree la nueva, actualice el cliente y desactive la anterior. La API usa el mismo `401` para claves ausentes, inválidas o desactivadas.

El acceso autenticado registra ID del consumidor, método, plantilla de ruta, IP y fecha y actualiza `last_used_at`. El log de uso excluye el valor de la clave. El límite es de **60 solicitudes por minuto por ID de consumidor**, compartidas entre sus rutas protegidas. Al excederlo se devuelve `429`. En varias instancias use un cache compartido para mantener la cuota por consumidor. [Limitación de solicitudes en Laravel](https://laravel.com/docs/13.x/routing#rate-limiting)

## Rutas

| Método | Ruta | Acceso |
|---|---|---|
| GET | `/api/estado` | Público |
| GET | `/api/me` | API Key · identidad de la aplicación |
| GET | `/api/estudiantes` | API Key |
| GET | `/api/estudiantes/{id}` | API Key · `404` si el estudiante no existe |
| POST | `/api/estudiantes` | API Key · `201` al crear o `422` por validación |
| GET | `/api/materias` | API Key |
| GET | `/api/matriculas` | API Key |

```http
GET /api/me HTTP/1.1
Host: localhost:8443
Accept: application/json
X-API-Key: {{api_key}}
```

```json
{ "cliente": { "id": 1, "nombre": "Sistema de Biblioteca" } }
```

## Repetir las pruebas

Ejecute `php artisan test`. La suite `ApiKeyAuthTest` cubre las claves válidas, ausentes, inválidas y desactivadas, la identidad de dos aplicaciones, la ruta pública, el alta protegida, el hash, la trazabilidad, los tres comandos de administración y la cuota independiente por consumidor.

Para Postman, importe la [colección API Key](../Postman/API-Key.postman_collection.json) y su [entorno de ejemplo](../Postman/API-Key.postman_environment.example.json). Seleccione ese entorno y configure los siguientes valores locales.

- `base_url` contiene el endpoint HTTPS, incluido `/api`.
- `api_key` contiene la clave de Biblioteca. `api_key_otra_app` contiene la de Registro. Ajuste los nombres esperados si utiliza nombres distintos.
- `api_key_desactivada` contiene la clave de un tercer cliente. Créelo con `php artisan apikey:crear "Aplicación temporal"`, presente su clave en `GET /api/materias` y compruebe `200`. Después desactive su ID con `php artisan apikey:desactivar ID` y repita `GET /api/materias` con la misma clave. Debe responder `401`. Conserve ese valor en el entorno para que la colección pruebe el estado desactivado.

Ejecute la colección completa contra una base de prueba sembrada. Verificará identificación y ruta pública, recursos académicos, rechazos y desactivación. La solicitud de alta genera un identificador nuevo en cada ejecución. Antes de compartir el entorno, elimine los valores de las tres claves. Las evidencias y el registro de la transición `200 → 401` se encuentran junto a la [comparación del grupo](../Comparacion/Comparacion-mecanismos.md#2-evidencias).

Con Newman puede ejecutar el mismo conjunto desde la raíz del repositorio. Guarde el entorno con los valores de prueba como `Postman/API-Key.postman_environment.local.json`, que Git ignora. El siguiente comando usa el certificado del proxy común. Si usa Caddy, indique la ruta de su CA local.

```bash
npm install --prefix herramientas
NODE_EXTRA_CA_CERTS="$PWD/herramientas/.certs/localhost.crt" \
  node herramientas/node_modules/newman/bin/newman.js run \
  Postman/API-Key.postman_collection.json \
  -e Postman/API-Key.postman_environment.local.json
```
