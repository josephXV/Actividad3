# Proyecto 3 – `api-academica-passport`: OAuth 2.0 con Laravel Passport

**Responsable:** Emesis Mairena Sevilla

## 1. ¿Qué hace?

Este proyecto protege la API académica con OAuth 2.0 usando **Laravel Passport** y el
**Client Credentials Grant**. El Sistema de Biblioteca actúa como una aplicación externa que se
identifica con un `client_id` y `client_secret`; no inicia sesión como una persona ni usa una
contraseña de usuario.

```text
Sistema de Biblioteca
  POST /oauth/token {grant_type, client_id, client_secret, scope}
  -> Authorization Server (Laravel Passport)
  <- access token Bearer (1 hora)

Sistema de Biblioteca
  GET /api/estudiantes Authorization: Bearer <token>
  -> Resource Server (esta API)
  -> passport middleware valida firma, vigencia, revocación y scopes
```

### Terminología

- **Resource Owner:** no existe una persona propietaria en Client Credentials. La institución es
  propietaria de los recursos académicos.
- **OAuth Client:** Sistema de Biblioteca. Identifica la aplicación mediante `client_id`.
- **Authorization Server:** Passport, que autentica al cliente y emite el access token.
- **Resource Server:** esta API; valida el token y decide si entrega un recurso.
- **Access Token:** credencial temporal portadora. Su vigencia en este proyecto es una hora.
- **Client Secret:** credencial confidencial del cliente. Debe permanecer fuera del repositorio.
- **Scopes:** permisos limitados dentro del token:
  `estudiantes:read`, `estudiantes:write`, `materias:read`, `matriculas:read`.

## 2. Instalación y configuración

> **Windows:** doble clic en [`iniciar.bat`](iniciar.bat) instala, prueba y levanta este proyecto por HTTPS automáticamente (ver [Inicio rápido](../README.md#inicio-rápido-en-windows-doble-clic)). Los pasos manuales siguen abajo.

Use **PHP 8.4.1 o superior**, Composer 2, SQLite y las extensiones `pdo_sqlite`, `mbstring`, `openssl` y `sodium`. Las versiones fijadas para este proyecto requieren ese mínimo de PHP. `composer check-platform-reqs --lock` permite comprobar el entorno.

Si usa PHP portable en Windows y OpenSSL no encuentra su configuración, indique la ruta de `openssl.cnf` de la instalación antes de ejecutar las pruebas y `passport:keys`. Para XAMPP instalado en `C:\xampp`, use `export OPENSSL_CONF='C:/xampp/apache/conf/openssl.cnf'` en Git Bash o `$env:OPENSSL_CONF='C:/xampp/apache/conf/openssl.cnf'` en PowerShell. Ajuste la ruta si usa otra distribución.

```bash
cd Proyecto-03-Passport
composer install
cp .env.example .env
php artisan key:generate
php -r "is_file('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
php artisan passport:keys
php artisan passport:client --client --name="Sistema de Biblioteca"
php artisan serve --host=127.0.0.1 --port=8003
```

En PowerShell puede copiar el archivo con `Copy-Item .env.example .env`. Passport genera las claves RSA en `storage/oauth-private.key` y `storage/oauth-public.key`. El alta del cliente muestra el identificador y el secreto de prueba. Conserve ambos en su entorno local. Las claves RSA, la base SQLite y el archivo `.env` quedan fuera de Git. [Instalación y claves de Passport](https://laravel.com/docs/13.x/passport)

### Demostración por HTTPS

Mantenga el servidor de la API en loopback y use HTTPS en el cliente. Desde la raíz del repositorio, genere el certificado de desarrollo y levante el proxy en otra terminal.

```bash
bash herramientas/https-cert.sh
node herramientas/https-proxy.js 8443 8003
```

El endpoint del evaluador local es `https://127.0.0.1:8443`. Para Postman, agregue `herramientas/.certs/localhost.crt` como certificado CA de confianza y conserve habilitada la verificación TLS. En producción use el certificado válido del dominio y limite el acceso al backend al proxy de confianza. [Agregar un certificado CA en Postman](https://learning.postman.com/docs/use/send-requests/authorization/certificates/#add-a-ca-certificate)

### Vigencia y scopes

La expiración y los scopes se configuran en `app/Providers/AppServiceProvider.php`:

```php
Passport::tokensExpireIn(now()->addHour());
Passport::tokensCan([...]);
```

Cada ruta exige el scope correspondiente. Para la demostración, un mismo cliente solicita un token de lectura y, por separado, un token con los permisos necesarios para probar el alta y las demás consultas. En un entorno institucional, la política de asignación debe limitar qué scopes puede solicitar cada cliente registrado.

## 3. Rutas

| Método | Ruta | Scope / acceso |
|---|---|---|
| POST | `/oauth/token` | Público; usa Client Credentials |
| GET | `/api/me` | Token válido |
| POST | `/api/logout` | Token válido; revoca el token actual |
| GET | `/api/estudiantes` | `estudiantes:read` |
| GET | `/api/estudiantes/{id}` | `estudiantes:read` |
| POST | `/api/estudiantes` | `estudiantes:write` |
| GET | `/api/materias` | `materias:read` |
| GET | `/api/matriculas` | `matriculas:read` |

El middleware `App\Http\Middleware\AutenticacionPassport` valida el token antes del route model
binding, por lo que una solicitud sin autenticación recibe 401 y no intenta cargar el recurso.

## 4. Solicitudes y respuestas

**Token de solo lectura por HTTPS.** La solicitud se envía al host `127.0.0.1:8443` del proxy local.

```http
POST /oauth/token
Accept: application/json
Content-Type: application/x-www-form-urlencoded

grant_type=client_credentials
&client_id={{client_id}}
&client_secret={{client_secret}}
&scope=estudiantes:read
```

```json
{
  "token_type": "Bearer",
  "expires_in": 3600,
  "access_token": "<token>"
}
```

**Recurso protegido:**

```http
GET /api/estudiantes
Authorization: Bearer <token>
Accept: application/json
```

Códigos HTTP:

| Código | Significado |
|---|---|
| 200 | Solicitud exitosa |
| 201 | Estudiante registrado |
| 401 | Credencial ausente, inválida, expirada o revocada |
| 403 | Token válido sin scope suficiente |
| 404 | Estudiante o ruta inexistente |
| 422 | Datos de registro inválidos |

## 5. Ciclo de vida del token

- **Generar:** el Authorization Server verifica `client_id`, `client_secret`, grant y scopes.
- **Usar:** el cliente envía `Authorization: Bearer <access_token>`.
- **Validar:** Passport verifica firma, vigencia, cliente y revocación; el middleware también
  verifica los scopes.
- **Expirar:** `Passport::tokensExpireIn(now()->addHour())` produce una vigencia real de una hora.
- **Renovar:** Client Credentials obtiene otro access token autenticando al cliente en `/oauth/token`. Este flujo no emite un refresh token.
- **Revocar:** `POST /api/logout` marca el access token actual como revocado.
- **Comprobación posterior:** el mismo token obtiene 401 después de revocarlo.
- **Rotar claves RSA:** regenerarlas con `php artisan passport:keys --force` invalida los tokens firmados con las claves anteriores. Use este procedimiento cuando corresponda rotar la clave de firma del servidor.

## 6. Pruebas

La suite `tests/Feature/PassportAuthTest.php` usa SQLite en memoria y genera sus propias claves RSA de prueba. Puede ejecutarse después de instalar las dependencias, con la configuración local de Laravel disponible. Las pruebas usan un cliente temporal por caso.

```bash
php artisan test
```

Se verifican emisión real, acceso válido, ausencia de token, token inválido, token expirado, scope insuficiente, revocación y rechazo posterior. Consulte la [salida de la suite](../Comparacion/Evidencias/03-Passport-tests.txt).

### Postman y Newman

Importe la [colección Passport](../Postman/Passport.postman_collection.json) y el [entorno de ejemplo](../Postman/Passport.postman_environment.example.json). Seleccione el entorno y asigne `client_id` y `client_secret` del cliente de prueba. `base_url` debe terminar en `/api`. La colección calcula el origen de `/oauth/token` a partir de ese valor y guarda los tokens de la ejecución para probar autorización y revocación.

Ejecute las carpetas en orden. La prueba de expiración está en PHPUnit. Para reproducir por CLI desde la raíz, guarde el entorno con los valores locales como `Postman/Passport.postman_environment.local.json`, que Git ignora.

```bash
npm install --prefix herramientas
NODE_EXTRA_CA_CERTS="$PWD/herramientas/.certs/localhost.crt" \
  node herramientas/node_modules/newman/bin/newman.js run \
  Postman/Passport.postman_collection.json \
  -e Postman/Passport.postman_environment.local.json
```

## 7. Evidencias

Las [capturas y el reporte](../Comparacion/Evidencias/03-Passport/) muestran la emisión y la identidad del cliente, el acceso autorizado, el rechazo por scopes insuficientes y la revocación sobre HTTPS. Para regenerarlos instale primero Chromium para Playwright (`npm exec --prefix herramientas -- playwright install chromium`). Ejecute desde la raíz con el backend y el proxy activos.

```bash
NODE_EXTRA_CA_CERTS="$PWD/herramientas/.certs/localhost.crt" \
  EVIDENCIAS_ENTORNO="$PWD/Postman/Passport.postman_environment.local.json" \
  bash herramientas/evidencias.sh 03-Passport \
  Postman/Passport.postman_collection.json https://127.0.0.1:8443/api
```

Compruebe que el reporte indique cero solicitudes, scripts y aserciones fallidas y que el secreto y los tokens estén ocultos antes de versionar las evidencias.

## 8. Seguridad

- Usar HTTPS en toda solicitud que transmita el `client_secret` o el access token, incluso en la demostración.
- No guardar credenciales reales ni tokens en JSON, capturas, reportes, commits o logs.
- No usar Password Grant.
- Rotar el `client_secret` si se expone y revocar tokens comprometidos.
- Mantener fuera de Git `.env`, SQLite, claves privadas/publicas de Passport, vendor y
  `node_modules`.
- Passport 13 guarda los secretos de clientes con hash; el secreto plano solo se muestra al crear
  el cliente.
