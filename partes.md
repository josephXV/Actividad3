# Partes del trabajo

Orden de trabajo: cada integrante empieza cuando la parte anterior ya está en el repositorio.

```
Joseph (base + Proyecto 1) ──► Diana (Proyecto 2) ──► Emesis (Proyecto 3) ──► Franklin (Proyecto 4) ──► Jairo (Proyecto 5 + cierre)
          ✅ listo                    ✅ listo               ✅ completo                ✅ listo                   ✅ listo (cierre en curso)
```

| # | Integrante | Parte | Peso en la nota | Preguntas de análisis |
|---|---|---|---|---|
| 0 | **Joseph** | Base común + Proyecto 1 – Sanctum | 15 % + organización | 1 y 8 |
| 1 | **Diana** | Proyecto 2 – JWT | 15 % | 3 y 4 |
| 2 | **Emesis** | Proyecto 3 – Passport / OAuth 2.0 | 20 % | 5 y 6 |
| 3 | **Franklin** | Proyecto 4 – API Key | 15 % | 2, 9 y 12 |
| 4 | **Jairo** | Proyecto 5 – HTTP Basic + cierre de la entrega | 15 % + 10 % | 7, 10 y 11 + conclusión |

Cada integrante además llena **su columna** de la tabla en
[`Comparacion/Comparacion-mecanismos.md`](Comparacion/Comparacion-mecanismos.md) y responde **sus
preguntas** en la sección 3 de ese mismo archivo.

---

## Reglas para todos

1. **No tocar la base común** (modelos, migraciones, seeders y controladores académicos). Si hace
   falta un cambio, se hace igual en los cinco proyectos y se avisa al grupo.
2. Trabajar **solo dentro de la carpeta de su proyecto** (más su colección de Postman y sus evidencias).
3. Al terminar, **borrar** `app/Http/Middleware/AutenticacionPendiente.php` y quitarlo de `routes/api.php`.
4. Nunca subir `.env`, `vendor/`, `*.sqlite`, claves privadas ni contraseñas reales (ya están en `.gitignore`).
   Toda clave nueva va en `.env` y su nombre (sin valor) en `.env.example`.
5. Usar **Proyecto 1 como modelo**: misma forma de respuestas JSON, mismo estilo de README,
   misma estructura de colección de Postman y pruebas en `tests/Feature/`.
6. Cómo empezar y cómo entregar:
   ```bash
   git pull
   cd Proyecto-0X-...
   composer install
   cp .env.example .env
   php artisan key:generate
   touch database/database.sqlite
   php artisan migrate --seed
   # ... implementar ...
   php artisan test
   git add . && git commit -m "Proyecto 0X: ..." && git push
   ```
7. Rutas que **todos** deben tener (prefijo `/api`): login o equivalente, logout o equivalente
   (si aplica), `GET /me`, `GET /estudiantes`, `GET /estudiantes/{id}`, `POST /estudiantes`,
   `GET /materias`, `GET /matriculas`.
8. Códigos esperados: 200, 201, 401 (credencial ausente/inválida/expirada), 403 (autenticado sin
   permiso), 404, 422.
9. **Evidencias (capturas):** al terminar su colección de Postman, generarlas con el script común
   (instrucciones en [`herramientas/README.md`](herramientas/README.md)):
   ```bash
   bash herramientas/evidencias.sh 0X-Nombre Postman/Nombre.postman_collection.json http://localhost:8001/api --env-var password=password
   ```
   Esto crea `Comparacion/Evidencias/0X-Nombre/` con un PNG por carpeta de la colección y el reporte
   HTML. Ver `Comparacion/Evidencias/01-Sanctum/` como ejemplo.

---

## 0. Joseph – Base común + Proyecto 1 (Sanctum) ✅

**Hecho:**

- Estructura del repositorio y cinco proyectos Laravel 13 independientes.
- Dominio académico común en los cinco proyectos: migraciones (`estudiantes`, `materias`,
  `matriculas`), modelos con relaciones, factories, seeders, controladores académicos,
  validación de `POST /estudiantes`, respuestas JSON uniformes para 401/404.
- Middleware temporal `AutenticacionPendiente` en los proyectos 2–5 (niega todo con 401).
- Proyecto 1 completo: `install:api`, trait `HasApiTokens`, `AuthController` (login, me, logout,
  logout-all), `auth:sanctum`, expiración configurable, `throttle` en login, 16 pruebas automatizadas (12 funcionales + 4 unitarias).
- `Postman/Sanctum.postman_collection.json` y `Postman/Taller.postman_environment.example.json`.
- Columna Sanctum de la comparación y evidencias en `Comparacion/Evidencias/01-*`.
- Preguntas 1 y 8 respondidas en `Comparacion/Comparacion-mecanismos.md`.

- Capturas de evidencia del Proyecto 1 en `Comparacion/Evidencias/01-Sanctum/` (colección ejecutada con
  Newman: 21 solicitudes, 22 pruebas, 0 fallidas) y el generador reutilizable en `herramientas/`.

---

## 1. Diana – Proyecto 2: JWT (`Proyecto-02-JWT`) ✅

**Hecho:** `firebase/php-jwt` v7.2.2 (HS256), `config/jwt.php`, `JwtService`, middleware
`AutenticarJwt`, `AuthController` (login, me, refresh, logout), lista de revocación `jwt_revocados`
+ comando `jwt:limpiar-revocados`, 21 pruebas automatizadas, `Postman/JWT.postman_collection.json`,
evidencias en `Comparacion/Evidencias/02-JWT/` y `02-JWT-*.txt`, columna JWT y preguntas 3 y 4.

**Empieza después de:** Joseph ✅

### Implementación

1. **Elegir y documentar el paquete.** Recomendado: [`firebase/php-jwt`](https://github.com/firebase/php-jwt)
   (no depende de la versión de Laravel, así que es compatible con Laravel 13, y obliga a escribir el
   middleware propio que pide el taller). Alternativa: `php-open-source-saver/jwt-auth` (verificar
   compatibilidad con Laravel 13 antes de usarla). Justificar la elección en el README.
   ```bash
   composer require firebase/php-jwt
   ```
2. **Clave de firma** en `.env` (nunca en el código):
   - HS256: `JWT_SECRET=` (generar con `php -r "echo base64_encode(random_bytes(64));"`), o
   - RS256: par de claves en `storage/` (ignoradas por Git) y rutas en `.env`.
   - `JWT_TTL=60` (minutos) y `JWT_ISSUER=api-academica-jwt`.
   - Crear `config/jwt.php` que lea esas variables.
3. **Servicio** `app/Services/JwtService.php` con `emitir(User $user): string` y `validar(string $token): object`.
   - Claims mínimos: `sub` (id del usuario), `iat`, `exp`. Recomendado: `iss`, `nbf`, `jti`.
   - **No** poner contraseña ni datos sensibles en el payload.
4. **Controlador** `app/Http/Controllers/Api/AuthController.php`: `login` (valida email/password con
   `Hash::check`, devuelve `access_token`, `token_type: Bearer`, `expires_in`), `me`, `logout`.
5. **Middleware** `app/Http/Middleware/AutenticarJwt.php`:
   - Lee `Authorization: Bearer <jwt>`; si falta → 401.
   - Verifica firma, `exp`, `nbf`, `iss` (las excepciones de la biblioteca → 401).
   - Carga el usuario por `sub` y lo asigna con `Auth::setUser($user)`.
6. **Revocación antes de expirar:** tabla `jwt_revocados` (columna `jti` + `expires_at`); `logout`
   inserta el `jti` y el middleware la consulta. Documentar que así la solución **deja de ser 100 %
   stateless** y explicar la alternativa (tokens cortos + reautenticación / refresh token).
7. `routes/api.php`: `POST /login` público; el resto con el middleware JWT.

### Pruebas mínimas (en `tests/Feature/JwtAuthTest.php` y en Postman)

- Login y obtener JWT · `/me` con JWT válido · modificar un carácter del token → 401 ·
  token expirado → 401 (usar `$this->travel()` o emitir con `exp` en el pasado) · sin `Authorization`
  → 401 · token firmado con otra clave → 401 · solicitud no autenticada no accede a recursos.

### Entregables

- `Proyecto-02-JWT/README.md` (paquete y justificación, configuración de claves, emisión,
  validación, expiración, renovación, revocación, ¿stateless?).
- `Postman/JWT.postman_collection.json` · evidencias en `Comparacion/Evidencias/02-JWT/` (generadas con `herramientas/evidencias.sh`).
- Columna **JWT** de la tabla y respuestas a las preguntas **3 y 4**.

---

## 2. Emesis – Proyecto 3: OAuth 2.0 con Passport (`Proyecto-03-Passport`)

**Empieza después de:** Diana

**Estado:** ✅ Completado.

**Hecho:** Laravel Passport 13 con Client Credentials, scopes
`estudiantes:read`, `estudiantes:write`, `materias:read` y `matriculas:read`, vigencia de una hora,
middleware OAuth personalizado, endpoints `/oauth/token`, `/api/me`, `/api/logout` y recursos
académicos protegidos. Pruebas Feature aisladas, colección Postman corregida, evidencias Newman
completas y documentación técnica.

### Implementación

1. Instalar Passport según la documentación de Laravel 13 (https://laravel.com/docs/13.x/passport):
   ```bash
   php artisan install:api --passport
   ```
   - Trait `HasApiTokens` de **Passport** en `User`, guard `api` con driver `passport` en `config/auth.php`.
   - Las claves `storage/oauth-*.key` **no** se suben a Git (ya ignoradas); documentar `php artisan passport:keys`.
2. **Flujo:** escenario "Sistema de Biblioteca" (sistema externo, servidor a servidor) →
   **Client Credentials**. Si además se quiere que una persona autorice, usar **Authorization Code
   + PKCE**. **No** usar Password Grant (lo prohíbe el taller). Justificar en el README.
3. Crear el cliente de prueba:
   ```bash
   php artisan passport:client --client
   ```
   (el `client_secret` va solo en el entorno de Postman, nunca en el repositorio).
4. **Scopes** en `AppServiceProvider::boot()`:
   ```php
   Passport::tokensCan([
       'estudiantes:read'  => 'Consultar estudiantes',
       'estudiantes:write' => 'Registrar estudiantes',
       'materias:read'     => 'Consultar materias',
   ]);
   Passport::tokensExpireIn(now()->addHour());
   ```
5. Proteger rutas con el middleware de Passport que valida token + scope (revisar el nombre exacto
   en la documentación de la versión instalada), p. ej. `GET /estudiantes` exige `estudiantes:read`,
   `POST /estudiantes` exige `estudiantes:write`. Scope insuficiente → **403**.
6. `GET /me`: con client credentials no hay usuario; devolver el **cliente** OAuth (id, nombre,
   scopes del token). `logout` = revocar el token de acceso.
7. Explicar en el README: propietario del recurso, cliente OAuth, quién emite el token, qué
   representa el token, qué permite cada scope y cómo se protege el recurso.

### Pruebas mínimas

- Configurar cliente · obtener token (`POST /oauth/token`, `grant_type=client_credentials`,
  `scope=estudiantes:read`) · consultar recurso con token · sin token → 401 · token inválido o
  expirado → 401 · scope insuficiente → 403 · scope correcto → 200 · revocación / fin de vigencia.

### Entregables

- `Proyecto-03-Passport/README.md` · `Postman/Passport.postman_collection.json` ·
  evidencias en `Comparacion/Evidencias/03-Passport/` (generadas con `herramientas/evidencias.sh`).
- Columna **Passport** de la tabla y respuestas a las preguntas **5 y 6**.

---

## 3. Franklin – Proyecto 4: API Key (`Proyecto-04-API-Key`)

**Empieza después de:** Emesis

### Implementación

1. Migración `api_clients`: `id`, `nombre`, `key_prefix` (primeros 8 caracteres, para buscar e
   identificar sin exponer la clave), `key_hash` (SHA-256 de la clave), `activo` (bool),
   `last_used_at`, `timestamps`. Modelo `ApiClient`.
2. Generar claves aleatorias: `Str::random(48)` o `bin2hex(random_bytes(32))`, con prefijo legible
   (p. ej. `ak_live_...`). Guardar **solo el hash**.
3. Mecanismo administrativo con comandos Artisan (y un seeder que use el mismo servicio):
   - `php artisan apikey:crear "Sistema de Biblioteca"` → muestra la clave **una sola vez**.
   - `php artisan apikey:desactivar {id}` · `php artisan apikey:listar` (solo prefijo, nunca la clave).
4. Middleware `app/Http/Middleware/ValidarApiKey.php`:
   - Encabezado **`X-API-Key`**; falta → 401.
   - Buscar por prefijo, comparar con `hash_equals(hash('sha256', $clave), $client->key_hash)`.
   - Inexistente o incorrecta → 401; desactivada → 403 (o 401, documentar la decisión).
   - Guardar el cliente en el request (`$request->attributes->set('api_client', $client)`).
   - Registrar uso en log (`api_client_id`, ruta, IP, fecha) **sin la clave**.
5. Rate limiting por consumidor (`RateLimiter::for('api-key', ...)` por id del cliente).
6. Rutas: `/materias` (y demás rutas académicas) con el middleware; una ruta pública
   (p. ej. `GET /estado`) para demostrar que no requiere API Key. `GET /me` devuelve la aplicación
   identificada. Login/logout no aplican: explicarlo en el README.

### Pruebas mínimas

- `/materias` con clave válida · sin encabezado · con clave incorrecta · desactivar clave y
  comprobar que deja de funcionar · clave de **otra** aplicación (dos clientes: `/me` muestra cuál) ·
  ruta pública sin API Key.

### Entregables

- `Proyecto-04-API-Key/README.md` · `Postman/API-Key.postman_collection.json` ·
  evidencias en `Comparacion/Evidencias/04-API-Key/` (generadas con `herramientas/evidencias.sh`).
- Columna **API Key** de la tabla y respuestas a las preguntas **2, 9 y 12**.

---

## 4. Jairo – Proyecto 5: HTTP Basic (`Proyecto-05-Basic-Auth`) + cierre de la entrega

**Empieza después de:** Franklin (es el último: revisa y cierra todo)

### Implementación

1. Middleware propio `app/Http/Middleware/AutenticacionBasica.php`:
   - Leer `Authorization`; debe empezar con `Basic `.
   - `base64_decode($valor, true)`; si falla o no contiene `:` → **400** o 401 (credenciales mal
     formadas; documentar la decisión).
   - Separar en usuario (correo) y contraseña por el **primer** `:`.
   - Buscar el usuario y verificar con `Hash::check`.
   - Fallo o ausencia → **401** con encabezado
     `WWW-Authenticate: Basic realm="api-academica", charset="UTF-8"`.
   - Éxito → `Auth::setUser($user)` (sin crear sesión).
2. (Opcional para comparar) mencionar que Laravel trae `auth.basic.once`, y por qué se usó el
   middleware propio.
3. Rutas: todas las académicas + `GET /me` con el middleware. No hay login/logout: explicar que
   las credenciales viajan **en cada solicitud** y no se genera token.
4. Forzar HTTPS en producción (`URL::forceScheme('https')` / redirección) y **no registrar** el
   encabezado `Authorization` en logs.
5. README: limitaciones (Base64 no es cifrado, credenciales en cada petición, sin expiración ni
   revocación salvo cambiar contraseña, riesgo si se filtra) y por qué exige HTTPS.

### Pruebas mínimas

- `/estudiantes` con usuario y contraseña válidos · contraseña incorrecta · sin `Authorization` ·
  `/me` con credenciales válidas · verificar que la contraseña se guarda con hash y no se devuelve ·
  credenciales mal formadas (Base64 inválido, sin `:`, esquema distinto de `Basic`).

### Cierre de la entrega (Jairo)

1. Columna **Basic Auth** de la tabla y respuestas a las preguntas **7, 10 y 11**.
2. **Conclusión general** en `Comparacion/Comparacion-mecanismos.md`.
3. Revisar que en `Postman/` estén las cinco colecciones y que ninguna tenga contraseñas o secretos.
4. Revisar que cada proyecto se instala con los pasos de su README y que `php artisan test` pasa.
5. Actualizar la tabla de estado del `README.md` principal (todos ✅).
6. Verificar que en `Comparacion/Evidencias/` haya evidencias de los cinco proyectos.

### Entregables

- `Proyecto-05-Basic-Auth/README.md` · `Postman/Basic-Auth.postman_collection.json` ·
  evidencias en `Comparacion/Evidencias/05-Basic-Auth/` (generadas con `herramientas/evidencias.sh`).

---

## Lista final de verificación (la marca Jairo)

- [x] Proyecto 1 – Sanctum (Joseph)
- [x] Proyecto 2 – JWT (Diana)
- [x] Proyecto 3 – Passport (Emesis) · falta evidencia por HTTPS
- [x] Proyecto 4 – API Key (Franklin)
- [x] Proyecto 5 – Basic Auth (Jairo)
- [x] Cinco colecciones de Postman sin secretos (solo valores inválidos a propósito para las pruebas de error)
- [x] Tabla comparativa completa
- [ ] 12 preguntas de análisis respondidas · falta ajustar la 5 a la pregunta del taller (qué aporta OAuth 2.0 frente a una API Key)
- [x] Conclusión general
- [ ] Evidencias de los cinco proyectos · falta la de Passport por HTTPS
- [x] Ningún `.env`, `vendor/`, `.sqlite` ni clave privada en el repositorio

Pruebas automatizadas de los cinco proyectos ejecutadas después de unir todo (`php artisan test` en
cada carpeta): Sanctum 16, JWT 22, Passport 8, API Key 10 y Basic Auth 23 → **79 pruebas, todas correctas**.
Passport necesita PHP 8.4.1 o superior con la extensión `sodium`, y generar sus claves con
`php artisan passport:keys` antes de `php artisan test`.
