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

```bash
cd Proyecto-03-Passport
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan config:clear
php artisan passport:keys
php artisan passport:client --client --name="Sistema de Biblioteca"
php artisan serve --port=8001
```

Passport requiere las claves RSA en `storage/oauth-private.key` y `storage/oauth-public.key`.
Estas claves y `database/database.sqlite` están ignoradas por Git. Si se regeneran las claves, los
tokens emitidos anteriormente dejan de ser válidos.

```bash
php artisan passport:keys --force
php artisan passport:purge
php artisan migrate:fresh --seed
php artisan passport:client --client --name="Sistema de Biblioteca"
```

`migrate:fresh --seed` solo debe ejecutarse sobre la base local de desarrollo y se utiliza aquí
para recrear luego el cliente OAuth.

La expiración y los scopes se configuran en `app/Providers/AppServiceProvider.php`:

```php
Passport::tokensExpireIn(now()->addHour());
Passport::tokensCan([...]);
```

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

**Token de solo lectura:**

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
- **Revocar:** `POST /api/logout` marca el access token actual como revocado.
- **Comprobación posterior:** el mismo token obtiene 401 después de revocarlo.

## 6. Pruebas

Suite: `tests/Feature/PassportAuthTest.php`. Las pruebas usan SQLite `:memory:` mediante
`phpunit.xml`, sin modificar la base de desarrollo.

```bash
php artisan test
```

Se verifican emisión real, acceso válido, ausencia de token, token inválido, token expirado,
scope insuficiente, revocación y rechazo posterior.

Colección: `Postman/Passport.postman_collection.json`. Ejecutar con el servidor en el puerto 8001:

```bash
node herramientas/node_modules/newman/bin/newman.js run \
  Postman/Passport.postman_collection.json \
  --env-var base_url=http://127.0.0.1:8001/api \
  --env-var client_id=<id> --env-var client_secret=<secret>
```

## 7. Evidencias

```bash
bash herramientas/evidencias.sh 03-Passport \
  Postman/Passport.postman_collection.json \
  http://127.0.0.1:8001/api \
  --env-var client_id=<id> \
  --env-var client_secret=<secret>
```

Las evidencias quedan en `Comparacion/Evidencias/03-Passport/`.

## 8. Seguridad

- Usar HTTPS en entornos reales; el `client_secret` y el access token son credenciales portadoras.
- No guardar credenciales reales ni tokens en JSON, capturas, reportes, commits o logs.
- No usar Password Grant.
- Rotar el `client_secret` si se expone y revocar tokens comprometidos.
- Mantener fuera de Git `.env`, SQLite, claves privadas/publicas de Passport, vendor y
  `node_modules`.
- Passport 13 guarda los secretos de clientes con hash; el secreto plano solo se muestra al crear
  el cliente.
