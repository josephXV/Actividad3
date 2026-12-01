# Comparación de los cinco mecanismos de autenticación

> Documento colaborativo. Cada responsable completa la columna de su proyecto con base en
> **su implementación** (no solo en la teoría). Ver el reparto en [`../partes.md`](../partes.md).

## 1. Tabla comparativa

| Criterio | Sanctum | JWT | Passport | API Key | Basic Auth |
|---|---|---|---|---|---|
| ¿Qué identidad verifica? | Una **persona** (registro de `users`) dueña del token | Una **persona** (`users`): el claim `sub` lleva su id y se carga el usuario de la BD en cada petición | Un **cliente OAuth** para comunicación servidor a servidor: el token lleva `oauth_client_id` y el cliente se busca en `oauth_clients` | La **aplicación** registrada en `api_clients`. `/api/me` muestra su ID y nombre. | Una **persona** (`users`): el correo y la contraseña de un usuario registrado, en cada solicitud |
| ¿Cómo se presenta la credencial? | `Authorization: Bearer <id>\|<token>` obtenido en `POST /api/login` | `Authorization: Bearer <header.payload.firma>` obtenido en `POST /api/login` | `POST /oauth/token` obtiene un Bearer con `client_id`, `client_secret` y scope; luego `Authorization: Bearer <token>` | Encabezado `X-API-Key` en cada petición protegida por HTTPS. | `Authorization: Basic base64(correo:contraseña)` en **todas** las solicitudes; no hay login ni token |
| ¿Dónde se valida? | Middleware `auth:sanctum`: busca el token por id en `personal_access_tokens` y compara el hash SHA-256 | Middleware propio `AutenticarJwt` + `JwtService`: verifica la firma HS256 con `JWT_SECRET` y los claims `exp`, `nbf`, `iss`, `jti`; **no** busca el token en la BD | Middleware `AutenticacionPassport`: Passport valida firma, cliente, vigencia y revocación; el mismo middleware comprueba el scope requerido | En `ValidarApiKey` y `ApiKeyService`, por prefijo indexado, comparación del hash y estado activo. | Middleware propio `AutenticacionBasica`: decodifica el Base64 (estricto), separa por el primer `:`, busca el usuario y compara con `Hash::check` (bcrypt) |
| ¿Cómo se controla la expiración? | `expires_at` por token + `SANCTUM_EXPIRATION` (1440 min). Vencido → 401 | Claim `exp` dentro del token (`JWT_TTL` = 60 min), lo comprueba `firebase/php-jwt`. Vencido → 401 `token_expirado`. Renovación con `POST /api/refresh` mientras siga vigente | `Passport::tokensExpireIn(now()->addHour())`, es decir 3600 segundos. Vencido → 401 | Vigencia hasta desactivación administrativa. La rotación se hace creando un consumidor con clave nueva y desactivando la anterior. | **No expira**: la credencial vale mientras no se cambie la contraseña |
| ¿Cómo se revoca o desactiva? | Borrando el registro: `POST /api/logout` (token actual) o `/api/logout-all` (todos). Efecto inmediato | Por sí solo no se puede. Se agregó lista de revocación: `POST /api/logout` guarda el `jti` en `jwt_revocados`. Rotar `JWT_SECRET` invalida todos | `POST /api/logout` llama a `$token->revoke()` sobre el access token actual. El siguiente uso devuelve 401 | `apikey:desactivar ID` cambia `activo` a falso. Las peticiones posteriores reciben `401`. | Solo cambiando la contraseña (o eliminando el usuario). No hay logout ni revocación por dispositivo |
| ¿Requiere almacenamiento de credenciales? | Sí: tabla `personal_access_tokens` (solo el hash). Es *stateful* | No guarda los tokens emitidos (validación *stateless*); sí guarda los `jti` revocados hasta su `exp` → parcialmente *stateful* | Sí: Passport guarda clientes, tokens de acceso y estado de revocación en tablas OAuth | Sí. `api_clients` almacena hash SHA-256, prefijo y metadatos. El consumidor protege la clave completa. | Solo el hash de la contraseña en `users` (no guarda tokens ni sesiones). En cada solicitud consulta la BD y ejecuta bcrypt. El **cliente** debe guardar la contraseña real |
| ¿Qué tipo de consumidor lo utiliza? | Apps móviles, SPA y clientes propios de la institución | Apps móviles/SPA y, sobre todo, varios servicios que necesitan verificar la identidad sin consultar al emisor | Aplicaciones externas, microservicios y sistemas servidor a servidor | Aplicaciones integradoras servidor a servidor, como Biblioteca y Registro. | Scripts, herramientas internas, pruebas, integraciones simples o heredadas, siempre por HTTPS |
| Ventajas | Nativo de Laravel, simple, revocación inmediata, varios tokens por usuario (uno por dispositivo), token opaco sin datos | Autocontenido (identidad y vigencia en el token), verificación sin BD de tokens, estándar (RFC 7519) e independiente del lenguaje, escala horizontalmente | Estándar OAuth 2.0 completo, delegación de permisos, scopes explícitos, revocación nativa y ciclo completo cliente-servidor | Alta sencilla por CLI, identificación y trazabilidad por aplicación, desactivación inmediata y cuota por consumidor. | Estándar universal (RFC 7617), lo soporta cualquier cliente HTTP sin código extra, sin estado en el servidor, sin infraestructura de tokens, muy fácil de probar |
| Limitaciones | Consulta a BD en cada petición; no sirve para delegar acceso a terceros; el token es "portador" (quien lo roba lo usa) | Revocación inmediata no nativa; payload legible (firma, no cifra); token "portador" válido hasta `exp`; hay que cuidar la clave y fijar el algoritmo | Más configuración y tablas que Sanctum/JWT; requiere proteger `client_secret` y claves RSA; sin HTTPS el flujo es vulnerable | La clave es una credencial de portador, requiere HTTPS y dura hasta que se desactive. El proyecto concede el mismo acceso académico a las aplicaciones activas. | Base64 no es cifrado (exige HTTPS); la contraseña viaja en cada solicitud; sin expiración ni revocación granular; sin scopes; bcrypt en cada solicitud; expuesto a fuerza bruta (se mitigó con límite 429 por IP) |
| Escenario recomendado | API propia consumida por una app móvil o SPA de la misma institución | API distribuida o microservicios que comparten la verificación del usuario sin consultar al emisor | Integración OAuth de terceros o sistemas institucionales externos que necesitan permisos limitados | Integración controlada de pocos servicios de confianza con alta y rotación administradas. | Herramientas internas o integraciones de bajo riesgo por HTTPS, o como paso de prueba; no para apps públicas |

## 2. Evidencias

| Proyecto | Evidencias |
|---|---|
| Sanctum | Capturas de la colección de Postman: [`Evidencias/01-Sanctum/`](Evidencias/01-Sanctum/) (resumen, autenticación, recursos, credenciales inválidas, revocación) · pruebas automatizadas: [`01-Sanctum-tests.txt`](Evidencias/01-Sanctum-tests.txt) · curl: [`01-Sanctum-curl.txt`](Evidencias/01-Sanctum-curl.txt) · **por HTTPS**: [`Evidencias/01-Sanctum-https/`](Evidencias/01-Sanctum-https/) |
| JWT | Capturas de la colección de Postman: [`Evidencias/02-JWT/`](Evidencias/02-JWT/) (resumen, autenticación, recursos, credenciales inválidas, expiración, renovación y revocación) · pruebas automatizadas: [`02-JWT-tests.txt`](Evidencias/02-JWT-tests.txt) · curl: [`02-JWT-curl.txt`](Evidencias/02-JWT-curl.txt) · **por HTTPS**: [`Evidencias/02-JWT-https/`](Evidencias/02-JWT-https/) |
| Passport | [Capturas y reporte de Newman por HTTPS](Evidencias/03-Passport/) · 20 solicitudes y 23 aserciones · [Pruebas automatizadas](Evidencias/03-Passport-tests.txt) |
| API Key | [Capturas y reporte de la colección por HTTPS](Evidencias/04-API-Key/) · [Pruebas automatizadas](Evidencias/04-API-Key-tests.txt) · [Desactivación de la misma clave](Evidencias/04-API-Key-desactivacion.txt) |
| Basic Auth | Capturas de la colección de Postman, **solo por HTTPS** con certificado verificado: [`Evidencias/05-Basic-Auth-https/`](Evidencias/05-Basic-Auth-https/) (resumen, autenticación, recursos, credenciales ausentes o inválidas, credenciales mal formadas) · pruebas automatizadas: [`05-Basic-Auth-tests.txt`](Evidencias/05-Basic-Auth-tests.txt) · curl (HTTP rechazado con 403 sin enviar credenciales, HTTPS verificado, hash en la BD): [`05-Basic-Auth-curl.txt`](Evidencias/05-Basic-Auth-curl.txt) |

> Ejecución por HTTPS (Sanctum y JWT): [`Evidencias/HTTPS-curl.txt`](Evidencias/HTTPS-curl.txt); cómo reproducirla en [`../herramientas/README.md`](../herramientas/README.md#ejecutar-y-generar-evidencias-por-https).
>
> Las capturas se generan con `bash herramientas/evidencias.sh` (ver [`../herramientas/README.md`](../herramientas/README.md)).

## 3. Preguntas de análisis

### 1. ¿Cuál es la diferencia entre autenticación y autorización? — *Joseph*

**Autenticación** responde *¿quién eres?*: verifica la identidad de quien hace la solicitud.
**Autorización** responde *¿qué puedes hacer?*: decide si esa identidad, ya verificada, puede
ejecutar una operación concreta.

En el Proyecto 1, `POST /api/login` + `auth:sanctum` es autenticación: si el token falta, es
inválido, está revocado o expiró, la API responde **401** y ni siquiera llega al controlador. La
autorización es el paso siguiente: por ejemplo, permitir `POST /estudiantes` solo a usuarios con
cierta *ability* del token (`$user->createToken('app', ['estudiantes:write'])` y
`$request->user()->tokenCan('estudiantes:write')`), respondiendo **403** si el usuario está
autenticado pero no tiene el permiso. El Proyecto 3 (scopes de OAuth) muestra esta separación de
forma explícita.

### 2. ¿Por qué una API Key no necesariamente permite identificar a la persona que utiliza una aplicación? — *Franklin*

En el Proyecto 4 se emite una clave para cada registro de `api_clients`. El Sistema de Biblioteca puede usar su clave para consultar `/api/materias` aunque la consulta represente el trabajo de distintas personas. El middleware reconoce al consumidor registrado y `/api/me` devuelve únicamente su ID y su nombre. Para atribuir una operación a una persona, la integración tendría que transmitir además una identidad de usuario que la API pueda verificar.

### 3. ¿Qué diferencia existe entre un token personal de Sanctum y un JWT? — *Diana*

La diferencia de fondo es **dónde vive la información** del token:

| | Token personal de Sanctum (Proyecto 1) | JWT (Proyecto 2) |
|---|---|---|
| Contenido | **Opaco**: `id\|cadena-aleatoria`, no significa nada por sí mismo | **Autocontenido**: `header.payload.firma`; el payload trae `sub`, `iat`, `exp`, `jti`, `iss` |
| Validación | *Stateful*: `auth:sanctum` busca el registro en `personal_access_tokens` y compara el hash SHA-256 | Criptográfica: `AutenticarJwt` recalcula la firma HMAC-SHA256 con `JWT_SECRET` y revisa `exp`; no necesita buscar el token |
| Almacenamiento | Cada token emitido se guarda (hasheado) en la BD | Los tokens emitidos **no** se guardan; solo los `jti` revocados |
| Expiración | Columna `expires_at` en la BD | Claim `exp` dentro del token |
| Revocación | Inmediata y nativa: borrar el registro (`/logout`, `/logout-all`) | No nativa: hizo falta la tabla `jwt_revocados` |
| ¿Quién lo puede verificar? | Solo la aplicación que tiene la tabla | Cualquier servicio que tenga la clave (o la clave pública con RS256) |
| ¿Se puede leer? | No | Sí: el payload es Base64URL; se lee pegándolo en jwt.io (firma, **no cifra**) |
| Estándar | Formato propio de Laravel | RFC 7519, independiente de lenguaje |

Ejemplo de los proyectos: si en el Proyecto 1 se modifica un carácter del token, el hash no coincide
con ninguno de la tabla → 401. En el Proyecto 2 se modifica un carácter del payload y la firma deja de
coincidir → 401 (`test_modificar_un_caracter_del_payload_es_rechazado`), sin haber consultado ninguna
tabla. En cambio, si se borra el registro de Sanctum el token muere al instante, mientras que un JWT
firmado correctamente seguiría funcionando hasta `exp` si no existiera la lista de revocación.

En resumen: Sanctum es una **referencia** a un estado guardado en el servidor; un JWT es una
**afirmación firmada** que se verifica sin estado. Sanctum conviene para una API propia con un solo
servidor de identidad; JWT conviene cuando varios servicios deben verificar al usuario sin consultar
a quien emitió el token.

### 4. ¿Por qué JWT no garantiza por sí solo que un token pueda revocarse inmediatamente? — *Diana*

Porque la validez de un JWT se decide **solo con el propio token**: si la firma es correcta y la
fecha actual es menor que `exp`, el token es válido. El servidor no guarda una lista de tokens
emitidos, así que no hay ningún registro que "borrar" para invalidarlo. Una vez emitido, el token
seguirá siendo aceptado hasta que expire, aunque el usuario cierre sesión, cambie la contraseña o
borre el token de su aplicación (cualquiera que tenga una copia puede seguir usándolo).

En el Proyecto 2 se comprobó esto y se resolvió así:

- **Lista de revocación (denylist)**: `POST /api/logout` guarda el `jti` del token en
  `jwt_revocados` y `AutenticarJwt` la consulta en cada petición. La prueba
  `test_logout_revoca_el_token_antes_de_expirar` muestra que el mismo token pasa de 200 a 401
  (`token_revocado`), y `test_revocar_un_token_no_afecta_a_otro_del_mismo_usuario` que solo cae ese
  token. El costo es que la solución **deja de ser 100 % stateless**: hay que consultar
  almacenamiento en cada petición, que es justo lo que JWT promete evitar.
- **Vida corta** (`JWT_TTL` = 60 min) para limitar el daño de un token robado; los registros de la
  lista se borran al pasar su `exp` (`jwt:limpiar-revocados`).
- **Renovación** (`POST /api/refresh`) que revoca el token anterior al emitir el nuevo.
- **Rotar `JWT_SECRET`**: invalida todos los tokens a la vez (medida de emergencia, cierra la sesión
  de todos los usuarios).

Otras alternativas comunes: access tokens muy cortos (5–15 min) con refresh tokens guardados en el
servidor (solo estos se revocan), o un campo "tokens válidos desde" por usuario comparado con `iat`.
Todas agregan estado: la revocación inmediata y el JWT totalmente stateless son objetivos opuestos.

### 5. ¿Qué aporta OAuth 2.0 que no ofrece una autenticación sencilla mediante API Key?

Passport separa la credencial de la aplicación del token que se presenta al consumir el recurso. En este proyecto, el Sistema de Biblioteca presenta su `client_id` y `client_secret` a `/oauth/token`. Passport emite un token de una hora con scopes explícitos. La colección comprueba que un token con `estudiantes:read` puede consultar estudiantes (`200`) y recibe `403` al intentar registrarlos. Revocar ese token en `/api/logout` hace que su siguiente uso reciba `401` y permite que otro token del mismo cliente siga vigente.

En el Proyecto 4, la aplicación presenta la misma `X-API-Key` en cada solicitud. La clave identifica al consumidor activo y habilita el acceso académico que el proyecto definió para él. El administrador desactiva la clave para terminar ese acceso. En el escenario OAuth se puede otorgar alcance y vigencia a cada token y revocarlo individualmente mientras se conserva el registro del cliente. OAuth 2.0 también admite flujos de delegación de usuario en otros escenarios. En este taller se usa Client Credentials, con identidad de aplicación.

#### Roles en el escenario de Biblioteca — *Emesis*

En el Proyecto 3, estos cuatro roles aparecen así:

| Rol | Implementación |
|---|---|
| **Resource Owner** | En este escenario no hay una persona autorizando la petición. Los datos pertenecen a la institución académica y el Sistema de Biblioteca recibe autorización por un cliente registrado |
| **OAuth Client** | **Sistema de Biblioteca**. Se identifica con `client_id` y prueba su identidad con `client_secret` |
| **Authorization Server** | Laravel Passport. Valida el cliente y el grant `client_credentials`, aplica los scopes solicitados y emite el access token |
| **Resource Server** | Esta API Laravel. Recibe el Bearer token, lo valida y decide si el scope permite el endpoint |

El flujo usa Client Credentials: el cliente solicita el token directamente al Authorization Server y
luego presenta ese token al Resource Server. No interviene un usuario ni se utiliza Password Grant.
El token representa permisos otorgados al cliente, no una sesión de un usuario.

### 6. ¿Qué son los scopes y cómo limitan el acceso en una API OAuth 2.0? — *Emesis*

Los scopes son permisos declarativos que forman parte de la autorización del access token. En el
Proyecto 3:

- `estudiantes:read`: permite listar y consultar estudiantes.
- `estudiantes:write`: permite registrar estudiantes.
- `materias:read`: permite listar materias.
- `matriculas:read`: permite listar matrículas.

Los scopes se registran en `AppServiceProvider::boot()` con `Passport::tokensCan(...)`. El middleware
de ruta exige el scope exacto, por ejemplo `estudiantes:write` para `POST /api/estudiantes`. Un
token con solo `estudiantes:read` está autenticado, pero recibe **403** al intentar escribir o leer
materias. Sin token, token inválido, expirado o revocado, la respuesta es **401**. Esto separa
correctamente autenticación y autorización.

### 7. ¿Por qué HTTP Basic requiere HTTPS? — *Jairo*

Porque HTTP Basic **no protege la contraseña**: solo la codifica en Base64, que es una
representación reversible sin clave, no un cifrado. En el Proyecto 5, el encabezado que envía Postman
para el usuario de prueba es `Authorization: Basic YWRtaW5AYWNhZGVtaWNhLnRlc3Q6...`, y basta
`echo '<valor>' | base64 -d` para obtener `admin@academica.test:<contraseña>` en texto plano
(evidencia `05-Basic-Auth-curl.txt`, paso 0).

Además, a diferencia de Sanctum o JWT, lo que viaja **no es un token de vida limitada sino la
contraseña real**, y viaja **en cada solicitud**. Quien intercepte una sola solicitud por HTTP
(Wi-Fi público, proxy, red compartida) obtiene una credencial que no expira y que probablemente sirve
en otros sistemas si el usuario reutiliza la contraseña.

HTTPS (TLS) cifra el canal completo, incluidos los encabezados, y autentica al servidor con su
certificado, así que el encabezado `Authorization` no se puede leer ni alterar en tránsito. Por eso el
Proyecto 5:

- rechaza con **403** `https_requerido` cualquier solicitud que no llegue por HTTPS cuando
  `BASIC_AUTH_REQUIRE_HTTPS=true` (valor por defecto), **antes** de leer las
  credenciales (`test_https_es_obligatorio_por_defecto`). No se redirige a HTTPS porque
  la redirección llega tarde: la contraseña ya viajó en claro en la primera solicitud;
- fuerza `https` en las URL generadas en producción (`URL::forceScheme('https')`);
- nunca registra el encabezado `Authorization` en los logs;
- toda su evidencia se generó por HTTPS verificando el certificado (`--cacert` /
  `NODE_EXTRA_CA_CERTS`), sin desactivar la validación TLS.

HTTPS protege el transporte, pero no resuelve las demás limitaciones (sin expiración, sin
revocación, fuerza bruta), por eso se agregó también el límite de intentos fallidos.

### 8. ¿Qué mecanismo seleccionaría para una aplicación móvil que consume una API propia? — *Joseph*

**Laravel Sanctum (tokens personales).** Motivos, comprobados en el Proyecto 1:

- La app y la API son de la misma institución: no hay un tercero al que delegar acceso, así que
  OAuth 2.0 (Passport) agrega complejidad innecesaria.
- Cada dispositivo recibe su propio token (`device_name`), y se puede **revocar uno solo**
  (`/logout`) o todos (`/logout-all`) con efecto inmediato — la prueba
  `test_dos_tokens_revocar_solo_el_actual` lo demuestra. Con un JWT puro eso no es inmediato.
- El token es opaco (no expone datos), se guarda hasheado y tiene expiración configurable.
- En la app el token se guarda en almacenamiento seguro (Keychain / Android Keystore), nunca la
  contraseña. API Key no sirve porque identifica a la aplicación, no a la persona, y Basic obligaría
  a guardar y enviar la contraseña en cada petición.

### 9. ¿Cuál mecanismo seleccionaría para integrar dos sistemas institucionales? — *Franklin*

Si dos sistemas de confianza intercambian datos con permisos sencillos, elegiría **API Key** con alta separada, HTTPS y rotación administrada. En el Proyecto 4, Biblioteca y Registro pueden consultar `/api/materias` con claves distintas. El servicio identifica qué aplicación hace la petición y permite desactivar una clave de forma independiente. Si la integración requiere permisos diferenciados para cada operación y credenciales de corta duración, elegiría OAuth 2.0 con Client Credentials y scopes explícitos.

### 10. ¿Es recomendable habilitar los cinco mecanismos para todas las rutas de una misma API? — *Jairo*

**No.** Aceptar los cinco mecanismos en todas las rutas suma las debilidades de todos sin sumar
seguridad, porque un atacante solo necesita pasar por **el más débil**.

Riesgos:

- **Superficie de ataque mayor:** si `/estudiantes` acepta Basic, el límite de seguridad de esa ruta es
  el de Basic (contraseña en cada solicitud, sin expiración), aunque también acepte OAuth con scopes.
- **Se anulan los controles de autorización:** en el Proyecto 3 un cliente con solo
  `estudiantes:read` recibe 403 en `POST /estudiantes`. Si esa ruta aceptara también una API Key
  (Proyecto 4) o Basic (Proyecto 5), que no tienen scopes, el límite de mínimo privilegio se
  saltaría con otra credencial.
- **Identidades mezcladas:** API Key y Client Credentials identifican **aplicaciones**; Sanctum, JWT
  y Basic identifican **personas**. `/me` y la auditoría tendrían que distinguir "quién" es en cada
  caso, y es fácil tratar un token de aplicación como si fuera un usuario.
- **Revocación inconsistente:** revocar el token Sanctum de un usuario no sirve si ese mismo usuario
  puede seguir entrando por Basic o con un JWT aún vigente.
- **Configuración y errores:** varios guards y middleware en la misma ruta aumentan la probabilidad
  de un orden incorrecto o de una ruta que queda sin proteger; las respuestas 401
  (`WWW-Authenticate: Basic` vs. `Bearer`) se vuelven ambiguas.
- **Más mantenimiento:** más secretos que rotar (`JWT_SECRET`, claves OAuth, API Keys), más pruebas y
  más documentación.

Criterios de diseño:

1. **Un mecanismo por tipo de consumidor y por grupo de rutas**, según quién consume:
   app propia → Sanctum; terceros con permisos delegados → OAuth 2.0; integración entre sistemas →
   Client Credentials o API Key; script interno → Basic sobre HTTPS, idealmente solo en una red interna.
2. **Separar por prefijo o subdominio** (`/api/app/...`, `/api/integraciones/...`) con su propio
   middleware, en vez de apilar guards en la misma ruta.
3. **Autorización explícita** (scopes, abilities, políticas) en cada ruta que modifica datos, y que todo
   mecanismo aceptado en esa ruta pueda expresarla.
4. **Igual nivel mínimo de seguridad** en todas las alternativas de una ruta (HTTPS, expiración,
   límite de intentos); si un mecanismo no lo cumple, no se habilita ahí.
5. **Desactivar lo que no se usa** y documentar qué mecanismo corresponde a cada ruta.

Por eso el taller los implementa como cinco proyectos **separados**.

### 11. ¿Qué controles adicionales implementaría para proteger una API expuesta públicamente? — *Jairo*

La autenticación es solo la primera capa. Controles adicionales, varios ya presentes en los proyectos:

| Control | Para qué | En los proyectos |
|---|---|---|
| **HTTPS obligatorio + HSTS** | Cifrar credenciales y datos en tránsito | Proxy TLS en `herramientas/`, 403 por HTTP en el Proyecto 5 |
| **Rate limiting** por IP, usuario o cliente | Frenar fuerza bruta, abuso y DoS de aplicación | `throttle:10,1` en login (1 y 2), 429 por fallos en Basic (5), por consumidor en API Key (4) |
| **Autorización granular** (scopes, abilities, políticas, mínimo privilegio) | Que autenticado no signifique "puede todo" | Scopes de Passport (3); abilities posibles en Sanctum |
| **Validación estricta de entrada** | Evitar datos inválidos e inyecciones | `StoreEstudianteRequest` (422) |
| **Credenciales cortas y revocables** | Limitar el daño de una filtración | Expiración en Sanctum/JWT/Passport, revocación por `jti`, desactivar API Keys |
| **Secretos fuera del código** y rotación | Evitar fugas en Git | `.env` / `.env.example` vacío, `.gitignore` |
| **Respuestas sin información sensible** | No filtrar hashes, trazas ni existencia de usuarios | `#[Hidden]`, mismo mensaje para correo inexistente o contraseña incorrecta, `APP_DEBUG=false` en producción |
| **Registro y monitoreo** sin secretos | Detectar ataques y auditar | Fallos de Basic registrados con IP y ruta, sin `Authorization` |
| **CORS restrictivo** | Que solo orígenes autorizados usen la API desde el navegador | `config/cors.php` con orígenes concretos en producción |
| **Encabezados de seguridad** | Mitigar ataques del navegador | `X-Content-Type-Options`, `Content-Security-Policy`, `Strict-Transport-Security` |
| **Límites de tamaño y paginación** | Evitar respuestas o cuerpos enormes | Paginar `/estudiantes` y `/matriculas` en lugar de devolver todo |
| **WAF / API gateway** | Filtrar tráfico malicioso antes de Laravel | Cloudflare, AWS WAF, Kong, Nginx |
| **Dependencias actualizadas** | Corregir vulnerabilidades conocidas | `composer audit`, actualizaciones de Laravel y paquetes |
| **Pruebas automatizadas de seguridad** | Que una regresión no abra una ruta | Pruebas de 401/403 en cada proyecto |

### 12. ¿Qué relación existe entre autenticación, autorización y limitación de solicitudes? — *Franklin*

La autenticación identifica al consumidor. En el Proyecto 4, el middleware acepta la clave asociada a un cliente activo. La autorización determina las operaciones que esa identidad puede realizar. Las aplicaciones activas de este proyecto tienen acceso a las mismas rutas académicas. La limitación controla la frecuencia incluso cuando una operación está permitida. Después de identificar al cliente, Laravel aplica 60 solicitudes por minuto por ID. La prueba automatizada verifica que Biblioteca recibe `429` al consumir su cuota y que Registro puede seguir consultando materias.


## 4. Conclusión general

Ningún mecanismo es "el mejor" en general: cada uno responde a un tipo de consumidor distinto. Los
cinco proyectos mostraron que la decisión depende de **quién** se autentica (una persona o una
aplicación), de **si hay terceros** a los que delegar acceso, de **cómo se revoca** la credencial y
de **cuánto estado** se quiere guardar en el servidor.

- **Sanctum** es la opción más simple y segura para una API propia consumida por una app móvil o SPA
  de la misma institución: tokens opacos, guardados con hash, con expiración y revocación inmediata.
- **JWT** conviene cuando varios servicios deben verificar la identidad sin consultar al emisor, a
  cambio de que la revocación inmediata requiera estado adicional (lista de revocación).
- **OAuth 2.0 con Passport** es el estándar cuando un sistema externo necesita acceso **delegado y
  limitado** (scopes), como el Sistema de Biblioteca; es el más completo y también el más complejo.
- **API Key** identifica aplicaciones, no personas; sirve para integraciones simples entre sistemas,
  con claves guardadas con hash, desactivables y con límite por consumidor.
- **HTTP Basic** es el más sencillo de implementar y consumir, pero envía la contraseña real en cada
  solicitud, no expira ni se revoca por dispositivo y depende por completo de HTTPS; queda para
  herramientas internas o pruebas.

En todos los casos se repitieron las mismas reglas: HTTPS siempre, secretos solo en variables de
entorno, credenciales guardadas con hash, respuestas que no filtran información, límite de intentos y
pruebas automatizadas de los casos de error. Una API pública debe elegir **un mecanismo adecuado por
tipo de consumidor**, combinarlo con autorización explícita y no habilitar varios mecanismos sobre las
mismas rutas.
