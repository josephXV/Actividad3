# Proyecto 5 – `api-academica-basic`: HTTP Basic Authentication

**Responsable:** Jairo

## 1. ¿Qué hace?

El cliente envía en **cada solicitud** el encabezado

```
Authorization: Basic base64("correo:contraseña")
```

El middleware propio `AutenticacionBasica` decodifica ese valor, busca al usuario por correo y
compara la contraseña con el **hash bcrypt** guardado en `users`. Si coincide, el usuario queda
autenticado **solo para esa solicitud**: no hay login, ni logout, ni token, ni sesión, ni cookie.

```
Cliente ──GET /api/estudiantes  Authorization: Basic YWRtaW5A...──► AutenticacionBasica ──► EstudianteController
                                                                   (HTTPS, Base64, ":", usuario, Hash::check)
        ◄── 401 + WWW-Authenticate: Basic realm="api-academica", charset="UTF-8"  (si falla)
```

> **Base64 no es cifrado.** `echo 'YWRtaW5AYWNhZGVtaWNhLnRlc3Q6...' | base64 -d` devuelve el correo
> y la contraseña sin necesitar ninguna clave. Por eso este mecanismo **solo** se puede usar sobre
> HTTPS (sección 8).

## 2. Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Usuarios de prueba creados por el seeder (contraseña = valor de `DEMO_USER_PASSWORD`, o `password`
si se deja vacío):

| Nombre | Correo |
|---|---|
| Administrador Académico | `admin@academica.test` |
| Docente de Prueba | `docente@academica.test` |

### Variables de entorno

| Variable `.env` | Uso |
|---|---|
| `BASIC_AUTH_REALM` | Nombre del espacio protegido anunciado en `WWW-Authenticate` (por defecto `api-academica`) |
| `BASIC_AUTH_REQUIRE_HTTPS` | `true` = toda solicitud que no llegue por HTTPS se rechaza con **403** antes de leer las credenciales. Si no se define, vale `true` solo cuando `APP_ENV=production` |
| `BASIC_AUTH_MAX_INTENTOS` | Intentos fallidos por IP permitidos en 60 s antes de responder **429** (por defecto 10) |
| `DEMO_USER_PASSWORD` | Contraseña ficticia de los usuarios del seeder |

Se leen en [`config/basic_auth.php`](config/basic_auth.php). No hay ningún secreto propio del
mecanismo: la "credencial" es la contraseña de cada usuario, guardada con hash.

## 3. Archivos principales

| Archivo | Función |
|---|---|
| `app/Http/Middleware/AutenticacionBasica.php` | Middleware propio: HTTPS, límite de intentos, lectura y decodificación del encabezado, verificación con `Hash::check`, desafío `WWW-Authenticate` |
| `app/Http/Controllers/Api/AuthController.php` | `GET /api/me`: usuario autenticado y datos del mecanismo |
| `config/basic_auth.php` | Realm, HTTPS obligatorio y máximo de intentos |
| `app/Providers/AppServiceProvider.php` | `URL::forceScheme('https')` en producción |
| `bootstrap/app.php` | `trustProxies` para el proxy TLS local (`X-Forwarded-Proto`) |
| `tests/Feature/BasicAuthTest.php` | 22 pruebas del mecanismo |

### Validación (`AutenticacionBasica::handle`)

1. Si `BASIC_AUTH_REQUIRE_HTTPS` está activo y la solicitud no es HTTPS → **403** `https_requerido`.
2. Si la IP superó `BASIC_AUTH_MAX_INTENTOS` fallos en el último minuto → **429** con `Retry-After`.
3. Lee `Authorization`. Si falta → **401** `credenciales_ausentes`; si el esquema no es `Basic`
   (se acepta en mayúsculas o minúsculas, RFC 9110) → **401** `esquema_invalido`.
4. `base64_decode($valor, true)` (modo estricto). Si falla, no contiene `:`, el correo está vacío o
   no es UTF-8 → **400** `credenciales_mal_formadas`.
5. Separa por el **primer** `:` (RFC 7617: el usuario no puede contener `:`, la contraseña sí).
6. Busca el usuario por correo y verifica con `Hash::check`. Si el correo no existe se verifica
   igual contra un hash ficticio, para que el tiempo de respuesta no revele qué correos existen.
   Fallo → **401** `credenciales_invalidas` (mismo mensaje para correo inexistente y contraseña
   incorrecta).
7. Éxito → `Auth::setUser($user)` (sin sesión) y se continúa al controlador.

Toda respuesta **401** lleva el desafío:

```
WWW-Authenticate: Basic realm="api-academica", charset="UTF-8"
```

y un JSON con el mismo `message` que los demás proyectos más un código `error`:

| Caso | Código | `error` |
|---|---|---|
| Sin `Authorization` | 401 | `credenciales_ausentes` |
| Esquema distinto de `Basic` (p. ej. `Bearer`) o `Basic` sin valor | 401 | `esquema_invalido` |
| Correo inexistente o contraseña incorrecta | 401 | `credenciales_invalidas` |
| Base64 inválido, sin `:`, correo vacío | 400 | `credenciales_mal_formadas` |
| Solicitud por HTTP con HTTPS obligatorio | 403 | `https_requerido` |
| Demasiados intentos fallidos | 429 | `demasiados_intentos` |

**Decisión 400 vs. 401 para credenciales mal formadas:** si el valor no es Base64 o no tiene `:`, la
solicitud está mal construida (no es un intento de credenciales válido según RFC 7617), así que se
responde **400 Bad Request**, como indica la tabla de códigos del taller. Ausencia de credenciales o
credenciales incorrectas sí son **401** con desafío, para que el cliente sepa que debe autenticarse
con `Basic`.

### ¿Por qué un middleware propio y no `auth.basic`?

Laravel trae `auth.basic` y `auth.basic.once` (`Auth::onceBasic()`), que hacen algo parecido. Se
escribió el middleware propio porque el taller pide leer y decodificar el encabezado a mano, y
porque el de Laravel:

- lanza su propia excepción de 401, sin el código `error` ni el detalle que usa esta API;
- `auth.basic` (sin `once`) usa el guard de sesión y puede crear una cookie de sesión, algo
  innecesario en una API;
- no distingue credenciales mal formadas (400), no exige HTTPS ni limita intentos fallidos.

## 4. Rutas (`routes/api.php`)

| Método | Ruta | Middleware | Descripción |
|---|---|---|---|
| GET | `/api/me` | `AutenticacionBasica` | Usuario autenticado por el encabezado |
| GET | `/api/estudiantes` | `AutenticacionBasica` | Listar estudiantes |
| GET | `/api/estudiantes/{id}` | `AutenticacionBasica` | Consultar estudiante (con matrículas) |
| POST | `/api/estudiantes` | `AutenticacionBasica` | Registrar estudiante (201 / 422) |
| GET | `/api/materias` | `AutenticacionBasica` | Listar materias |
| GET | `/api/matriculas` | `AutenticacionBasica` | Listar matrículas |

**No hay `POST /login` ni `POST /logout`** (responden 404): en HTTP Basic no se obtiene ninguna
credencial derivada. El "login" ocurre en cada solicitud y no hay nada que cerrar en el servidor.

## 5. Ciclo de vida de la credencial

| Etapa | Cómo |
|---|---|
| **Generar** | La credencial es la contraseña del usuario (`users.password`, guardada con `Hash::make`/bcrypt) |
| **Usar** | El cliente envía `Authorization: Basic base64(correo:contraseña)` en **cada** solicitud |
| **Validar** | `AutenticacionBasica` en cada solicitud (consulta a `users` + bcrypt) |
| **Expirar** | **No expira.** Sigue funcionando mientras la contraseña no cambie |
| **Revocar** | Solo cambiando la contraseña del usuario (o eliminándolo). No se puede revocar "una sesión" o un dispositivo concreto |
| **Cerrar sesión** | No existe en el servidor. El cliente solo puede olvidar las credenciales (los navegadores las guardan en caché hasta cerrar la ventana) |

## 6. Limitaciones del mecanismo

- **Base64 no es cifrado:** sin TLS, cualquiera que vea el tráfico obtiene la contraseña real.
- **La contraseña viaja en cada solicitud:** cuantas más solicitudes, más exposición; el cliente
  tiene que guardar la contraseña (no un token de alcance limitado).
- **Sin expiración ni revocación granular:** si se filtra, sirve hasta que se cambie la contraseña,
  y cambiarla afecta a todos los clientes del usuario.
- **Costo por solicitud:** bcrypt es lento a propósito; verificarlo en cada solicitud es más caro que
  comparar un token.
- **Fuerza bruta:** cada solicitud es un intento de contraseña; por eso se limita por IP (429).
- **Sin permisos ni alcance:** la credencial da acceso a todo lo que el usuario puede hacer (no hay
  scopes como en OAuth ni abilities como en Sanctum).
- **Sin cierre de sesión real** y el navegador recuerda las credenciales.

Es aceptable para pruebas, herramientas internas o integraciones simples **sobre HTTPS**; para apps
públicas conviene un mecanismo con tokens (Sanctum, JWT u OAuth 2.0).

## 7. Medidas de seguridad aplicadas

| Medida | Dónde |
|---|---|
| Contraseñas con hash bcrypt, nunca en texto plano; `password` oculto en el modelo (`#[Hidden]`) | `User` (cast `hashed`), seeder con `Hash::make` |
| La contraseña ni el hash se devuelven en ninguna respuesta | `AuthController@me` usa `only(['id','name','email'])` (prueba `test_la_contrasena_se_guarda_con_hash_y_no_se_devuelve`) |
| HTTPS obligatorio configurable (403 antes de leer credenciales) + `URL::forceScheme('https')` en producción | middleware + `AppServiceProvider` |
| No se registra el encabezado `Authorization` ni la contraseña: los fallos se registran solo con motivo, IP y ruta | `registrarFallo()` (prueba `test_los_fallos_se_registran_sin_credenciales`) |
| Credenciales nunca en la URL (`https://user:pass@...` no se usa ni se documenta) | — |
| Mismo mensaje y tiempo similar para correo inexistente y contraseña incorrecta | hash ficticio en el middleware |
| Límite de intentos fallidos por IP → 429 | `RateLimiter` en el middleware |
| Sin sesión ni cookie | `Auth::setUser` (prueba `test_no_crea_sesion_ni_cookie`) |

## 8. Ejecutar por HTTPS

`php artisan serve` solo habla HTTP. Para probar localmente por TLS:

1. **Herd / Valet / Laragon** con el sitio en modo seguro: `https://api-academica-basic.test/api`.
2. **Proxy incluido en el repositorio** (Node + openssl; en Windows usar Git Bash):
   ```bash
   bash herramientas/https-cert.sh                       # una vez: crea herramientas/.certs/ (ignorado por Git)
   cd Proyecto-05-Basic-Auth
   echo "BASIC_AUTH_REQUIRE_HTTPS=true" >> .env && php artisan config:clear
   php artisan serve --port=8001
   node herramientas/https-proxy.js 8443 8001            # en otra terminal, desde la raíz del repositorio
   curl -k -u admin@academica.test:password https://localhost:8443/api/me
   ```
   Con `BASIC_AUTH_REQUIRE_HTTPS=true`, `curl http://localhost:8001/api/me` responde **403**
   `https_requerido`. En Postman: `base_url = https://localhost:8443/api` y desactivar
   *Settings > SSL certificate verification* (certificado autofirmado de desarrollo).
3. **Producción:** Nginx/Apache o balanceador con certificado de una autoridad (p. ej. Let's Encrypt),
   redirección HTTP→HTTPS, cabecera HSTS, `APP_ENV=production` (activa `BASIC_AUTH_REQUIRE_HTTPS` y
   `URL::forceScheme('https')`) y `trustProxies` con la IP del proxy.

## 9. Pruebas

### Automatizadas (`tests/Feature/BasicAuthTest.php`)

```bash
php artisan test
```

| Prueba mínima del taller | Test | Resultado esperado |
|---|---|---|
| `/estudiantes` con usuario y contraseña válidos | `test_estudiantes_con_credenciales_validas` | 200 |
| `/estudiantes` con contraseña incorrecta | `test_contrasena_incorrecta_devuelve_401_con_desafio` | 401 + `WWW-Authenticate` |
| `/estudiantes` sin `Authorization` | `test_sin_encabezado_authorization_devuelve_401_en_todas_las_rutas` | 401 en todas las rutas |
| `/me` con credenciales válidas | `test_me_con_credenciales_validas_devuelve_el_usuario` | 200 |
| La contraseña no se almacena ni devuelve en texto plano | `test_la_contrasena_se_guarda_con_hash_y_no_se_devuelve` | hash bcrypt, ausente en la respuesta |
| Credenciales mal formadas | `test_base64_invalido_devuelve_400`, `test_credenciales_sin_dos_puntos_devuelven_400`, `test_correo_vacio_devuelve_400`, `test_esquema_distinto_de_basic_devuelve_401`, `test_esquema_sin_credenciales_devuelve_401` | 400 / 401 |
| Extra: correo inexistente, `:` en la contraseña, esquema en minúsculas, sin cookie | `test_usuario_inexistente_devuelve_el_mismo_401`, `test_contrasena_con_dos_puntos_se_separa_por_el_primero`, `test_esquema_basic_no_distingue_mayusculas`, `test_no_crea_sesion_ni_cookie` | — |
| Extra: HTTPS, fuerza bruta, logs | `test_https_obligatorio_rechaza_http_y_acepta_https`, `test_demasiados_intentos_fallidos_devuelven_429`, `test_los_fallos_se_registran_sin_credenciales` | 403 / 429 / log sin credenciales |
| Extra: base académica | `test_registrar_estudiante_valida_y_crea`, `test_estudiante_inexistente_devuelve_404`, `test_recursos_academicos_con_credenciales_validas`, `test_sin_credenciales_no_se_registra_un_estudiante`, `test_no_existen_rutas_de_login_ni_logout` | 201/422/404/200 |

Resultado: **23 pruebas, 78 aserciones, todas correctas.** Salida:
[`../Comparacion/Evidencias/05-Basic-Auth-tests.txt`](../Comparacion/Evidencias/05-Basic-Auth-tests.txt).
Ejecución real con `curl` (HTTP rechazado, HTTPS aceptado, casos de error, hash en la BD):
[`../Comparacion/Evidencias/05-Basic-Auth-curl.txt`](../Comparacion/Evidencias/05-Basic-Auth-curl.txt).

### Postman

Colección: [`../Postman/Basic-Auth.postman_collection.json`](../Postman/Basic-Auth.postman_collection.json)
(usar con `../Postman/Taller.postman_environment.example.json`, cambiando `base_url` a
`https://api-academica-basic.test/api` o `http://127.0.0.1:8000/api`, y llenando `password`). La
colección tiene autorización **Basic Auth** con `{{email}}` y `{{password}}`, así que Postman arma
el encabezado en cada solicitud. Carpetas:

1. **Autenticación** – `/me` con credenciales válidas (sin token ni cookie) y `POST /login` (404: no existe).
2. **Recursos académicos** – estudiantes, estudiante 1, inexistente (404), registrar (422/201), materias, matrículas.
3. **Credenciales ausentes o inválidas** – sin `Authorization`, contraseña incorrecta, usuario
   inexistente, `POST` sin credenciales (todas 401 con `WWW-Authenticate`).
4. **Credenciales mal formadas** – Base64 inválido (400), sin `:` (400), esquema `Bearer` (401).

**Capturas de evidencia** generadas con Newman (16 solicitudes, 33 pruebas, 0 fallidas):
[`../Comparacion/Evidencias/05-Basic-Auth/`](../Comparacion/Evidencias/05-Basic-Auth/) y por HTTPS
[`../Comparacion/Evidencias/05-Basic-Auth-https/`](../Comparacion/Evidencias/05-Basic-Auth-https/).
Para regenerarlas (proyecto corriendo en el puerto 8001 con la base recién sembrada):

```bash
bash herramientas/evidencias.sh 05-Basic-Auth Postman/Basic-Auth.postman_collection.json http://localhost:8001/api \
     --env-var password=password
# por HTTPS (proxy en el puerto 8443):
bash herramientas/evidencias.sh 05-Basic-Auth-https Postman/Basic-Auth.postman_collection.json https://localhost:8443/api \
     --env-var password=password --insecure
```

El generador oculta el valor de `Authorization: Basic ...` en las imágenes y el reporte. Si se
ejecuta la colección muchas veces seguidas, las solicitudes con credenciales incorrectas cuentan para
el límite de 10 fallos por minuto: esperar un minuto si aparece 429.

## 10. Decisiones técnicas

- **Middleware propio** en lugar de `auth.basic`, para controlar el JSON, el 400 y las medidas extra.
- **Separar por el primer `:`** según RFC 7617.
- **`base64_decode` estricto**: no acepta caracteres fuera del alfabeto Base64.
- **400 para credenciales mal formadas**, 401 + desafío para ausentes o incorrectas.
- **Hash ficticio** cuando el correo no existe, para no revelar usuarios por tiempo de respuesta.
- **HTTPS obligatorio configurable** (activo por defecto en producción) y rechazo **antes** de leer
  las credenciales, en lugar de redirigir: una redirección llegaría tarde, porque la contraseña ya
  viajó en claro en la primera solicitud.
- **Límite por IP de intentos fallidos** porque cada solicitud es un intento de contraseña.
- La lógica de autenticación (middleware, `AuthController`) está separada de la lógica académica
  (los controladores académicos no cambiaron).
