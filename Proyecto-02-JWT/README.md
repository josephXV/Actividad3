# Proyecto 2 – `api-academica-jwt`: JSON Web Token (JWT)

**Responsable:** Diana Pamela Ramírez García

## 1. ¿Qué hace?

El usuario envía correo y contraseña a `POST /api/login`. Si son correctos, la API **emite un JWT
firmado con HS256** que contiene la identidad del usuario (`sub`) y sus tiempos de validez
(`iat`, `nbf`, `exp`). El cliente lo envía en cada petición como `Authorization: Bearer <jwt>`.
El middleware propio `AutenticarJwt` **verifica la firma y los claims sin buscar el token en la base
de datos** (el servidor no guarda los tokens emitidos); solo consulta una pequeña lista de
revocación para los tokens cerrados con `logout` antes de expirar.

```
Cliente ──POST /api/login {email,password}──► AuthController@login
        ◄── 200 {access_token: "eyJhbGciOi..."} ── Hash::check + JwtService::emitir()
Cliente ──GET /api/estudiantes  Authorization: Bearer eyJ...──► AutenticarJwt ──► EstudianteController
                                                               (firma, exp, nbf, iss, jti revocado, sub)
```

Un JWT tiene tres partes en Base64URL separadas por puntos: `header.payload.firma`.

```json
// header
{ "typ": "JWT", "alg": "HS256" }
// payload (claims) – es legible por cualquiera, por eso no lleva datos sensibles
{ "iss": "api-academica-jwt", "sub": "1", "iat": 1796086380, "nbf": 1796086380,
  "exp": 1796089980, "jti": "e3cffe05-51f5-4dac-8caa-23e997a0883f" }
// firma = HMAC-SHA256(base64url(header) + "." + base64url(payload), JWT_SECRET)
```

## 2. Paquete seleccionado: `firebase/php-jwt`

| | `firebase/php-jwt` (elegido) | `php-open-source-saver/jwt-auth` (descartado) |
|---|---|---|
| Qué es | Biblioteca que solo codifica, firma, decodifica y verifica JWT | Paquete de autenticación completo para Laravel (guard, middleware, blacklist) |
| Compatibilidad | Solo pide PHP `^8.0`; no depende de Laravel, así que funciona con Laravel 13 y PHP 8.3 sin esperar actualizaciones | Depende de los componentes `illuminate/*`; hay que confirmar que cada versión soporte Laravel 13 |
| Mantenimiento | Mantenida por Google (`googleapis/php-jwt`); versión instalada **v7.2.2** | Bifurcación comunitaria de `tymon/jwt-auth` |
| Aprendizaje | Obliga a escribir el servicio y el **middleware propio** que pide el taller (requisito 8) | Oculta el proceso detrás de un guard ya hecho |

**Justificación:** el taller pide implementar el middleware que extrae y valida el token y entender
cada paso; `firebase/php-jwt` resuelve solo la parte criptográfica (firma y verificación) y deja a la
vista toda la lógica de autenticación. Además, al no depender de Laravel, no hay riesgo de
incompatibilidad con Laravel 13.

```bash
composer require firebase/php-jwt
```

## 3. Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate
php -r "echo 'JWT_SECRET='.base64_encode(random_bytes(64)).PHP_EOL;"   # copiar la salida al .env
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Usuarios de prueba creados por el seeder (contraseña = valor de `DEMO_USER_PASSWORD`, o `password` si se deja vacío):

| Nombre | Correo |
|---|---|
| Administrador Académico | `admin@academica.test` |
| Docente de Prueba | `docente@academica.test` |

## 4. Configuración de claves

Algoritmo **HS256** (HMAC con SHA-256, clave simétrica): la misma API emite y verifica los tokens,
por lo que no hace falta un par de claves pública/privada. (RS256 conviene cuando **otros**
servicios deben verificar tokens sin poder emitirlos; ver sección 9.)

| Variable `.env` | Uso |
|---|---|
| `JWT_SECRET` | Clave de firma. Mínimo 32 caracteres (se generan 64 bytes aleatorios en Base64). **Nunca** se sube a Git; `.env.example` la deja vacía |
| `JWT_TTL` | Vigencia del token en minutos (por defecto 60) |
| `JWT_ISSUER` | Emisor (`iss`) que se escribe en el token y se exige al validarlo |
| `JWT_LEEWAY` | Segundos de tolerancia por diferencias de reloj (por defecto 0) |
| `DEMO_USER_PASSWORD` | Contraseña ficticia para los usuarios del seeder |

Las variables se leen en [`config/jwt.php`](config/jwt.php). Si `JWT_SECRET` falta o es corta, la
API responde **500** (error de configuración del servidor) en lugar de firmar con una clave débil.

Para **rotar la clave** basta con cambiar `JWT_SECRET`: todos los tokens emitidos con la clave
anterior dejan de ser válidos de inmediato (sirve como "cerrar todas las sesiones" de emergencia).

## 5. Archivos principales

| Archivo | Función |
|---|---|
| `config/jwt.php` | Lee clave, algoritmo, TTL, emisor y tolerancia desde `.env` |
| `app/Services/JwtService.php` | `emitir(User $user): string` y `validar(string $token): object` |
| `app/Http/Middleware/AutenticarJwt.php` | Middleware propio: extrae el `Bearer`, valida, revisa revocación y carga el usuario |
| `app/Http/Controllers/Api/AuthController.php` | `login`, `me`, `refresh`, `logout` |
| `app/Http/Requests/Auth/LoginRequest.php` | Validación del login (422) |
| `app/Models/JwtRevocado.php` + migración `create_jwt_revocados_table` | Lista de revocación por `jti` |
| `app/Console/Commands/LimpiarJwtRevocados.php` | `php artisan jwt:limpiar-revocados` (programado a diario en `routes/console.php`) |

### Emisión (`JwtService::emitir`)

```php
$payload = [
    'iss' => config('jwt.issuer'),
    'sub' => (string) $user->getKey(),   // identidad
    'iat' => $ahora,                     // emitido en
    'nbf' => $ahora,                     // no válido antes de
    'exp' => $ahora + $this->ttlSegundos(),
    'jti' => (string) Str::uuid(),       // id único -> permite revocarlo
];
return JWT::encode($payload, $this->clave(), 'HS256');
```

### Validación (`JwtService::validar` + `AutenticarJwt`)

1. `$request->bearerToken()`; si no hay encabezado → **401** `token_ausente`.
2. `JWT::decode($token, new Key($clave, 'HS256'))`: el algoritmo lo fija el **servidor**, no el
   `alg` del encabezado del token (un token con `alg: none` o con otro algoritmo se rechaza).
   La biblioteca verifica la firma y los tiempos `exp`, `nbf` e `iat`.
3. Se exige `iss = JWT_ISSUER` y la presencia de `sub`, `iat`, `exp` y `jti`.
4. Si el `jti` está en `jwt_revocados` → **401** `token_revocado`.
5. Se busca el usuario por `sub`; si ya no existe → **401**.
6. `Auth::setUser($user)` y el payload queda en `$request->attributes['jwt']` para `/me`.

Cada rechazo devuelve **401** con el encabezado `WWW-Authenticate: Bearer realm="api-academica-jwt", error="invalid_token"`
(RFC 6750) y un JSON con el mismo `message` que el Proyecto 1 más un código `error`:

| Excepción de la biblioteca / caso | `error` |
|---|---|
| Sin `Authorization` | `token_ausente` |
| `ExpiredException` | `token_expirado` |
| `SignatureInvalidException` (firma alterada u otra clave) | `firma_invalida` |
| `BeforeValidException` (`nbf`/`iat` futuros) | `token_no_vigente` |
| Token mal formado, payload alterado, otro `alg`, otro `iss`, claims faltantes | `token_invalido` |
| `jti` en la lista de revocación | `token_revocado` |
| El usuario del `sub` fue eliminado | `usuario_inexistente` |

## 6. Rutas (`routes/api.php`)

| Método | Ruta | Middleware | Descripción |
|---|---|---|---|
| POST | `/api/login` | `throttle:10,1` | Emite un JWT (máx. 10 intentos por minuto) |
| POST | `/api/refresh` | `AutenticarJwt` | Emite un JWT nuevo y revoca el actual |
| POST | `/api/logout` | `AutenticarJwt` | Revoca el JWT actual antes de que expire |
| GET | `/api/me` | `AutenticarJwt` | Usuario autenticado + claims del token |
| GET | `/api/estudiantes` | `AutenticarJwt` | Listar estudiantes |
| GET | `/api/estudiantes/{id}` | `AutenticarJwt` | Consultar estudiante (con matrículas) |
| POST | `/api/estudiantes` | `AutenticarJwt` | Registrar estudiante (201 / 422) |
| GET | `/api/materias` | `AutenticarJwt` | Listar materias |
| GET | `/api/matriculas` | `AutenticarJwt` | Listar matrículas |

## 7. Ciclo de vida de la credencial

| Etapa | Cómo |
|---|---|
| **Generar** | `POST /api/login` → `JwtService::emitir()`. El servidor **no guarda** el token. |
| **Usar** | Encabezado `Authorization: Bearer <jwt>` |
| **Validar** | `AutenticarJwt`: firma HMAC + `exp`/`nbf`/`iat` + `iss` + `jti` no revocado + usuario existente |
| **Expirar** | Automática al pasar `JWT_TTL` minutos (claim `exp`) → 401 `token_expirado`. Es la defensa principal: un token robado solo sirve hasta su `exp`. |
| **Renovar** | `POST /api/refresh` con un token **todavía válido**: devuelve uno nuevo con otra hora de expiración y revoca el anterior. Si el token ya expiró, el cliente debe **reautenticarse** con `/login`. |
| **Revocar** | `POST /api/logout` guarda el `jti` y su `exp` en `jwt_revocados`; desde ese momento el middleware rechaza ese token aunque la firma siga siendo válida. Revocar un token no afecta a los demás tokens del mismo usuario. |
| **Limpieza** | `php artisan jwt:limpiar-revocados` borra los `jti` cuyo `exp` ya pasó (ya no hacen falta: el token sería rechazado por expirado). Se ejecuta a diario con el *scheduler*. |

### ¿La solución es stateless?

**No completamente.** La validación de un token normal **no** consulta tokens guardados: basta la
firma y los claims (esa parte sí es *stateless*). Pero para poder revocar antes de `exp` se agregó la
tabla `jwt_revocados`, que el middleware consulta en cada petición; con eso la solución pasa a ser
**parcialmente stateful**. La tabla es pequeña: solo contiene tokens cerrados con `logout`/`refresh`
que aún no han expirado, y se depura sola.

Alternativas si se quisiera 100 % stateless:

- **Tokens de vida corta** (5–15 min) + **reautenticación**: no hay revocación; el riesgo se limita a
  la ventana de `exp`.
- **Access token corto + refresh token largo** guardado en el servidor: el access token es stateless
  y solo el refresh token (que se usa poco) se revisa y se puede revocar.
- **Rotar `JWT_SECRET`**: invalida todos los tokens a la vez (medida de emergencia).

Cerrar la aplicación cliente o borrar el token del navegador/celular **no** lo revoca: el JWT sigue
siendo válido hasta `exp` para quien tenga una copia. Por eso existe `logout`.

## 8. Ejemplos

**Login correcto – 200**
```http
POST /api/login
Content-Type: application/json
Accept: application/json

{ "email": "admin@academica.test", "password": "{{password}}" }
```
```json
{
  "message": "Autenticación exitosa",
  "user": { "id": 1, "name": "Administrador Académico", "email": "admin@academica.test" },
  "token_type": "Bearer",
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOi...",
  "expires_in": 3600,
  "expires_at": "2026-12-01T01:53:09+00:00"
}
```

**`/me` – 200**
```json
{
  "user": { "id": 1, "name": "Administrador Académico", "email": "admin@academica.test" },
  "token": {
    "jti": "e3cffe05-51f5-4dac-8caa-23e997a0883f", "iss": "api-academica-jwt", "sub": "1",
    "issued_at": "2026-12-01T00:53:00+00:00", "expires_at": "2026-12-01T01:53:00+00:00", "expires_in": 3599
  }
}
```

**Token alterado, firmado con otra clave, expirado o revocado – 401**
```json
{
  "message": "No autenticado: credenciales ausentes, inválidas o expiradas.",
  "error": "token_expirado",
  "detalle": "El token expiró. Inicie sesión nuevamente."
}
```

## 9. Pruebas

### Automatizadas (`tests/Feature/JwtAuthTest.php`)

```bash
php artisan test
```

`phpunit.xml` define una `JWT_SECRET` ficticia solo para las pruebas.

| Prueba mínima del taller | Test | Resultado esperado |
|---|---|---|
| Iniciar sesión y obtener un JWT | `test_login_devuelve_jwt_firmado_con_claims_minimos` | 200 + JWT con `sub`, `iat`, `exp`, sin contraseña |
| `/me` con un JWT válido | `test_me_con_jwt_valido` | 200 |
| Modificar un carácter del token | `test_modificar_un_caracter_del_payload_es_rechazado`, `test_modificar_un_caracter_de_la_firma_es_rechazado` | 401 |
| Token expirado | `test_token_expirado_es_rechazado` (avanza el reloj con `travel`), `test_token_emitido_con_exp_en_el_pasado_es_rechazado` | 401 `token_expirado` |
| Omitir `Authorization` | `test_sin_encabezado_authorization_devuelve_401` | 401 en todas las rutas |
| Firma inválida (otra clave) | `test_token_firmado_con_otra_clave_es_rechazado` | 401 `firma_invalida` |
| Solicitud no autenticada no accede | `test_sin_encabezado_authorization_devuelve_401` (además verifica que `POST /estudiantes` no crea nada) | 401 |
| Extra: `alg: none`, otro emisor, texto que no es JWT | `test_token_con_alg_none_es_rechazado`, `test_token_de_otro_emisor_es_rechazado`, `test_texto_que_no_es_un_jwt_es_rechazado` | 401 |
| Extra: revocación | `test_logout_revoca_el_token_antes_de_expirar`, `test_revocar_un_token_no_afecta_a_otro_del_mismo_usuario` | 401 / 200 |
| Extra: renovación | `test_refresh_emite_token_nuevo_y_revoca_el_anterior` | nuevo 200, viejo 401 |
| Extra: usuario eliminado, limpieza, 422/404/201 | `test_token_de_usuario_eliminado_es_rechazado`, `test_comando_limpia_revocados_vencidos`, `test_login_sin_datos_devuelve_422`, `test_estudiante_inexistente_devuelve_404`, `test_registrar_estudiante_valida_y_crea`, `test_recursos_academicos_con_jwt_valido` | — |

Resultado: **21 pruebas, 101 aserciones, todas correctas.** Salida:
[`../Comparacion/Evidencias/02-JWT-tests.txt`](../Comparacion/Evidencias/02-JWT-tests.txt).
Ejecución real con `curl` contra `php artisan serve`:
[`../Comparacion/Evidencias/02-JWT-curl.txt`](../Comparacion/Evidencias/02-JWT-curl.txt).

### Postman

Colección: [`../Postman/JWT.postman_collection.json`](../Postman/JWT.postman_collection.json)
(usar con `../Postman/Taller.postman_environment.example.json`, cambiando `base_url` a
`https://api-academica-jwt.test/api` o `http://127.0.0.1:8000/api`). El login guarda el JWT en la
variable `token`. Carpetas:

1. **Autenticación** – login correcto, contraseña incorrecta, sin datos (422), `/me`.
2. **Recursos académicos** – estudiantes, estudiante 1, inexistente (404), registrar (201/422), materias, matrículas.
3. **Credenciales ausentes o inválidas** – sin `Authorization`, texto que no es JWT, carácter
   modificado (un *pre-request script* altera el token guardado), token firmado con otra clave.
4. **Expiración** – token con `exp` en el pasado (ver "Cómo repetir la prueba de expiración").
5. **Renovación y revocación** – login A y B, logout A, `/me` con A (401), `/me` con B (200), refresh
   con B, `/me` con B viejo (401) y con el nuevo (200).

### Cómo repetir la prueba de expiración

Un JWT expirado no se puede obtener con el login normal (dura `JWT_TTL` = 60 min), así que hay tres
formas de probarlo. La colección usa la **A**; la **B** no necesita ninguna clave en Postman.

| | Forma | Pasos | Resultado esperado |
|---|---|---|---|
| **A** | Postman (carpeta "4. Expiración") | 1. Importar la colección y `Postman/Taller.postman_environment.example.json`.<br>2. En el entorno, llenar `password` (`password` si `DEMO_USER_PASSWORD` está vacío) y **`jwt_secret` con el mismo valor de `JWT_SECRET` del `.env` local** (la variable es *secret*; no se sube al repositorio).<br>3. Ejecutar "Me - token expirado". Un *pre-request script* firma, con esa clave, un token con `exp` de hace una hora. | 401 y `error = token_expirado` |
| **B** | Token real que expira | 1. En `.env` poner `JWT_TTL=1` y ejecutar `php artisan config:clear`.<br>2. `POST /api/login` y copiar el `access_token`.<br>3. Esperar más de 60 segundos.<br>4. `GET /api/me` con ese token. 5. Volver `JWT_TTL=60`. | 401 y `error = token_expirado` |
| **C** | Prueba automatizada | `php artisan test --filter="expirado\|exp_en_el_pasado"` (una avanza el reloj con `$this->travel()`; la otra firma un token con `exp` pasado) | 2 pruebas correctas |

Si `jwt_secret` queda vacío en la forma A, esa única solicitud falla (`token_invalido` en lugar de
`token_expirado`); use entonces la forma B o C. Con `newman`:
`--env-var "jwt_secret=<JWT_SECRET del .env>"` (ver `herramientas/README.md`).

### Ejecutar por HTTPS

El JWT es una credencial "portador": **cualquiera que lo intercepte lo puede usar** hasta `exp`, por lo
que en cualquier entorno real se debe servir solo por HTTPS. `php artisan serve` solo habla HTTP;
para probar localmente por TLS hay tres opciones:

1. **Herd / Valet / Laragon** con el sitio en modo seguro (`herd secure`, o "SSL" en Laragon):
   `https://api-academica-jwt.test/api`. Usan un certificado local de confianza.
2. **Proxy incluido en el repositorio** (solo Node y openssl; funciona igual en Windows con Git Bash):
   ```bash
   bash herramientas/https-cert.sh                   # una vez: crea herramientas/.certs/ (ignorado por Git)
   cd Proyecto-02-JWT && php artisan serve --host=127.0.0.1 --port=8001
   node herramientas/https-proxy.js 8443 8001        # en otra terminal, desde la raíz del repositorio
   curl --cacert herramientas/.certs/localhost.crt https://127.0.0.1:8443/api/me   # verifica el certificado de prueba
   ```
   Postman: `base_url = https://127.0.0.1:8443/api`, importar `herramientas/.certs/localhost.crt` en
   *Settings > Certificates > CA Certificates* y conservar activada la verificación TLS.
3. **Producción:** Nginx/Apache o un balanceador con certificado de una autoridad (p. ej. Let's Encrypt),
   redirección de HTTP a HTTPS y cabecera HSTS. En Laravel, `URL::forceScheme('https')` y
   `trustProxies` si hay un proxy delante.

Con el certificado autofirmado, `curl` **sin** `--cacert` rechaza la conexión (`SSL certificate problem:
self-signed certificate`): es el comportamiento correcto, el cliente no confía en un emisor
desconocido. Evidencias de la ejecución por HTTPS (25 solicitudes, 36 pruebas, 0 fallidas):
[`../Comparacion/Evidencias/02-JWT-https/`](../Comparacion/Evidencias/02-JWT-https/) y
[`../Comparacion/Evidencias/HTTPS-curl.txt`](../Comparacion/Evidencias/HTTPS-curl.txt).

**Capturas de evidencia** generadas ejecutando la colección con Newman (25 solicitudes, 36 pruebas,
0 fallidas): [`../Comparacion/Evidencias/02-JWT-https/`](../Comparacion/Evidencias/02-JWT-https/) (por HTTPS) y
[`../Comparacion/Evidencias/02-JWT/`](../Comparacion/Evidencias/02-JWT/). Para regenerarlas por HTTPS,
con el proyecto y el proxy corriendo como en la opción 2 y la base recién sembrada, desde la raíz:

```bash
NODE_EXTRA_CA_CERTS="$PWD/herramientas/.certs/localhost.crt" \
  bash herramientas/evidencias.sh 02-JWT-https Postman/JWT.postman_collection.json https://127.0.0.1:8443/api \
  --env-var password=password --env-var "jwt_secret=$(grep '^JWT_SECRET=' Proyecto-02-JWT/.env | cut -d= -f2-)"
```

El último argumento lee `JWT_SECRET` del `.env` local solo para esa ejecución; no se escribe en la colección.

Para ver el contenido de un token se puede pegar en <https://jwt.io>: el payload se lee sin conocer
la clave, lo que demuestra que **JWT firma pero no cifra**.

## 10. Decisiones técnicas

- **Algoritmo fijado en el servidor** (`new Key($clave, 'HS256')`): evita ataques de confusión de
  algoritmo y `alg: none`.
- **Payload mínimo**: solo `iss`, `sub`, `iat`, `nbf`, `exp`, `jti`. Ni contraseña ni correo, porque el
  payload es legible por cualquiera.
- **Se carga el usuario desde la BD** con `sub` en cada petición: si se elimina el usuario, sus tokens
  dejan de funcionar; los datos de `/me` siempre están actualizados (no se confía en datos copiados
  al token).
- **Mismo mensaje** para usuario inexistente y contraseña incorrecta en el login; `throttle:10,1`
  contra fuerza bruta.
- **Reloj sincronizado** con Laravel (`JWT::$timestamp = now()`), lo que permite probar la expiración
  con `$this->travel()`.
- **Revocación por `jti`** en lugar de guardar el token completo; los registros se borran cuando
  expiran.
- La lógica de autenticación (servicio, middleware, `AuthController`) está separada de la lógica
  académica (los controladores académicos no cambiaron).
- **HTTPS:** el JWT es una credencial "portador"; quien lo intercepte puede usarlo hasta `exp`. En
  producción la API debe servirse solo por HTTPS y el cliente debe guardar el token en almacenamiento
  seguro.
- **Mejoras posibles:** RS256/ES256 si otros servicios deben verificar tokens sin poder emitirlos
  (publicando la clave pública, p. ej. como JWKS); refresh tokens guardados en el servidor; claim
  `aud` si varias APIs comparten emisor.
