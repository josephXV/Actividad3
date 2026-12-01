# Proyecto 1 – `api-academica-sanctum`: tokens personales con Laravel Sanctum

**Responsable:** Joseph (base del repositorio + Proyecto 1)

## 1. ¿Qué hace?

El usuario envía correo y contraseña a `POST /api/login`. Si son correctos, Sanctum crea un
**token personal** (personal access token). El cliente lo envía en cada petición posterior como
`Authorization: Bearer <token>`. El middleware `auth:sanctum` busca el token en la tabla
`personal_access_tokens` (donde se guarda **solo su hash SHA-256**), verifica que no haya
expirado y carga al usuario dueño.

```
Cliente ──POST /api/login {email,password}──► AuthController@login
        ◄── 200 {token: "3|Xyz..."}  ─────────  Hash::check + createToken()
Cliente ──GET /api/estudiantes  Authorization: Bearer 3|Xyz...──► auth:sanctum ──► EstudianteController
```

## 2. Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Usuarios de prueba creados por el seeder (contraseña = valor de `DEMO_USER_PASSWORD`, o `password` si se deja vacío):

| Nombre | Correo |
|---|---|
| Administrador Académico | `admin@academica.test` |
| Docente de Prueba | `docente@academica.test` |

## 3. Configuración de Sanctum

1. Instalación de la infraestructura de API (incluye Sanctum y `routes/api.php`):
   ```bash
   php artisan install:api
   ```
   Esto agrega `laravel/sanctum` a `composer.json`, publica `config/sanctum.php` y la migración
   `create_personal_access_tokens_table`.
2. Trait en el modelo — `app/Models/User.php`:
   ```php
   use Laravel\Sanctum\HasApiTokens;

   class User extends Authenticatable
   {
       use HasApiTokens, HasFactory, Notifiable;
   ```
3. Expiración — `config/sanctum.php`:
   ```php
   'expiration' => env('SANCTUM_EXPIRATION', 60 * 24), // minutos
   ```
   Además, cada token se crea con su propio `expires_at` (columna en `personal_access_tokens`).

| Variable `.env` | Uso |
|---|---|
| `SANCTUM_EXPIRATION` | Minutos de vigencia de cada token (por defecto 1440 = 24 h) |
| `DEMO_USER_PASSWORD` | Contraseña ficticia para los usuarios del seeder |

## 4. Rutas (`routes/api.php`)

| Método | Ruta | Middleware | Descripción |
|---|---|---|---|
| POST | `/api/login` | `throttle:10,1` | Emite un token (máx. 10 intentos por minuto) |
| POST | `/api/logout` | `auth:sanctum` | Revoca **solo** el token usado en la petición |
| POST | `/api/logout-all` | `auth:sanctum` | Revoca todos los tokens del usuario |
| GET | `/api/me` | `auth:sanctum` | Usuario autenticado + datos del token actual |
| GET | `/api/estudiantes` | `auth:sanctum` | Listar estudiantes |
| GET | `/api/estudiantes/{id}` | `auth:sanctum` | Consultar estudiante (con matrículas) |
| POST | `/api/estudiantes` | `auth:sanctum` | Registrar estudiante (201 / 422) |
| GET | `/api/materias` | `auth:sanctum` | Listar materias |
| GET | `/api/matriculas` | `auth:sanctum` | Listar matrículas |

Código: `app/Http/Controllers/Api/AuthController.php`.

## 5. Ciclo de vida de la credencial

| Etapa | Cómo |
|---|---|
| **Generar** | `POST /api/login` → `$user->createToken($nombre, ['*'], $expira)->plainTextToken`. El texto plano se muestra **una sola vez**. Campo opcional `device_name` para nombrar el token (p. ej. "postman", "movil"). |
| **Usar** | Encabezado `Authorization: Bearer <id>|<token>` |
| **Validar** | `auth:sanctum` → busca por id, compara hash SHA-256 con `hash_equals`, revisa `expires_at` y actualiza `last_used_at` |
| **Expirar** | Automática al pasar `SANCTUM_EXPIRATION` minutos → 401 |
| **Revocar** | `POST /api/logout` borra el registro del token actual; `POST /api/logout-all` borra todos. Un token borrado deja de funcionar de inmediato (es *stateful*: se consulta la BD en cada petición). |
| **Limpieza** | `php artisan sanctum:prune-expired --hours=24` elimina tokens vencidos (se puede programar en el *scheduler*). |

## 6. Ejemplos

**Login correcto – 200**
```http
POST /api/login
Content-Type: application/json
Accept: application/json

{ "email": "admin@academica.test", "password": "{{password}}", "device_name": "postman" }
```
```json
{
  "message": "Autenticación exitosa",
  "user": { "id": 1, "name": "Administrador Académico", "email": "admin@academica.test" },
  "token_type": "Bearer",
  "token": "1|q8M3...",
  "expires_at": "2026-12-02T10:00:00+00:00"
}
```

**Contraseña incorrecta – 401**
```json
{ "message": "Credenciales incorrectas" }
```

**Sin token, token inválido, revocado o expirado – 401**
```json
{ "message": "No autenticado: credenciales ausentes, inválidas o expiradas." }
```

## 7. Pruebas

### Automatizadas (`tests/Feature/SanctumAuthTest.php` y `tests/Unit/ModelosTest.php`)

```bash
php artisan test
```

| Prueba mínima del taller | Test | Resultado esperado |
|---|---|---|
| Login con credenciales correctas | `test_login_con_credenciales_correctas_devuelve_token` | 200 + token |
| Login con contraseña incorrecta | `test_login_con_contrasena_incorrecta_devuelve_401` | 401 |
| `/me` con token válido | `test_me_con_token_valido` | 200 |
| `/estudiantes` sin token | `test_estudiantes_sin_token_devuelve_401` | 401 |
| `/estudiantes` con token inválido | `test_estudiantes_con_token_invalido_devuelve_401` | 401 |
| Logout y token deja de funcionar | `test_logout_revoca_el_token` | 200 y luego 401 |
| Dos tokens, revocar solo el actual | `test_dos_tokens_revocar_solo_el_actual` | A → 401, B → 200 |
| Token expirado (extra) | `test_token_expirado_es_rechazado` | 401 |
| Validación 422 / 404 / 201 (extra) | `test_login_sin_datos_devuelve_422`, `test_estudiante_inexistente_devuelve_404`, `test_registrar_estudiante_valida_y_crea` | 422 / 404 / 201 |

Pruebas unitarias (`tests/Unit/ModelosTest.php`, sin base de datos): `User` usa `HasApiTokens`,
oculta `password` y `remember_token`, guarda la contraseña con hash, y las relaciones académicas
están declaradas (`hasMany` / `belongsTo`). En total: **16 pruebas, 53 aserciones**.

Salida de la ejecución: [`../Comparacion/Evidencias/01-Sanctum-tests.txt`](../Comparacion/Evidencias/01-Sanctum-tests.txt).

### Postman

Colección: [`../Postman/Sanctum.postman_collection.json`](../Postman/Sanctum.postman_collection.json)
(usar con `../Postman/Taller.postman_environment.example.json`). El login guarda el token en la
variable `token` automáticamente; la carpeta "4. Revocación" genera dos tokens y demuestra que
revocar uno no afecta al otro.

### Ejecutar por HTTPS

El token personal viaja en el encabezado `Authorization`; quien lo intercepte puede usarlo hasta que
expire o se revoque, por eso se debe servir **solo por HTTPS**. Para probarlo localmente:

```bash
bash herramientas/https-cert.sh                  # una vez: certificado autofirmado en herramientas/.certs/ (ignorado por Git)
cd Proyecto-01-Sanctum && php artisan serve --host=127.0.0.1 --port=8001
node herramientas/https-proxy.js 8443 8001       # otra terminal, desde la raíz del repositorio
curl --cacert herramientas/.certs/localhost.crt https://127.0.0.1:8443/api/me   # verifica el certificado de prueba
```

En Postman: `base_url = https://127.0.0.1:8443/api`, agregar `herramientas/.certs/localhost.crt` en
*Settings > Certificates > CA Certificates* y conservar activada la verificación TLS. Otras opciones: Herd/Valet/Laragon en modo seguro, o un proxy con certificado real
en producción. Detalles en [`../herramientas/README.md`](../herramientas/README.md). Evidencias:
[`../Comparacion/Evidencias/01-Sanctum-https/`](../Comparacion/Evidencias/01-Sanctum-https/) y
[`../Comparacion/Evidencias/HTTPS-curl.txt`](../Comparacion/Evidencias/HTTPS-curl.txt).

## 8. Decisiones técnicas

- **Mismo mensaje** para usuario inexistente y contraseña incorrecta: no revela qué correos existen.
- **Rate limiting** en `/login` (`throttle:10,1`) contra fuerza bruta.
- La respuesta de login/`me` usa `only(['id','name','email'])`: nunca se devuelve el hash de la contraseña.
- La lógica de autenticación (`AuthController`) está separada de la lógica académica (controladores académicos no saben qué mecanismo los protege).
- **HTTPS:** el token viaja en un encabezado; quien lo intercepte puede usarlo hasta que expire o se revoque. En producción el servidor debe atender solo por HTTPS.
