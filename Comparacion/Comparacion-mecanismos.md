# Comparación de los cinco mecanismos de autenticación

> Documento colaborativo. Cada responsable completa la columna de su proyecto con base en
> **su implementación** (no solo en la teoría). Ver el reparto en [`../partes.md`](../partes.md).

## 1. Tabla comparativa

| Criterio | Sanctum | JWT | Passport | API Key | Basic Auth |
|---|---|---|---|---|---|
| ¿Qué identidad verifica? | Una **persona** (registro de `users`) dueña del token | Una **persona** (`users`): el claim `sub` lleva su id y se carga el usuario de la BD en cada petición | Un **cliente OAuth** para comunicación servidor a servidor: el token lleva `oauth_client_id` y el cliente se busca en `oauth_clients` | La **aplicación** registrada en `api_clients`. `/api/me` muestra su ID y nombre. | _Pendiente – Jairo_ |
| ¿Cómo se presenta la credencial? | `Authorization: Bearer <id>\|<token>` obtenido en `POST /api/login` | `Authorization: Bearer <header.payload.firma>` obtenido en `POST /api/login` | `POST /oauth/token` obtiene un Bearer con `client_id`, `client_secret` y scope; luego `Authorization: Bearer <token>` | Encabezado `X-API-Key` en cada petición protegida por HTTPS. | |
| ¿Dónde se valida? | Middleware `auth:sanctum`: busca el token por id en `personal_access_tokens` y compara el hash SHA-256 | Middleware propio `AutenticarJwt` + `JwtService`: verifica la firma HS256 con `JWT_SECRET` y los claims `exp`, `nbf`, `iss`, `jti`; **no** busca el token en la BD | Middleware `AutenticacionPassport`: Passport valida firma, cliente, vigencia y revocación; el mismo middleware comprueba el scope requerido | En `ValidarApiKey` y `ApiKeyService`, por prefijo indexado, comparación del hash y estado activo. | |
| ¿Cómo se controla la expiración? | `expires_at` por token + `SANCTUM_EXPIRATION` (1440 min). Vencido → 401 | Claim `exp` dentro del token (`JWT_TTL` = 60 min), lo comprueba `firebase/php-jwt`. Vencido → 401 `token_expirado`. Renovación con `POST /api/refresh` mientras siga vigente | `Passport::tokensExpireIn(now()->addHour())`, es decir 3600 segundos. Vencido → 401 | Vigencia hasta desactivación administrativa. La rotación se hace creando un consumidor con clave nueva y desactivando la anterior. | |
| ¿Cómo se revoca o desactiva? | Borrando el registro: `POST /api/logout` (token actual) o `/api/logout-all` (todos). Efecto inmediato | Por sí solo no se puede. Se agregó lista de revocación: `POST /api/logout` guarda el `jti` en `jwt_revocados`. Rotar `JWT_SECRET` invalida todos | `POST /api/logout` llama a `$token->revoke()` sobre el access token actual. El siguiente uso devuelve 401 | `apikey:desactivar ID` cambia `activo` a falso. Las peticiones posteriores reciben `401`. | |
| ¿Requiere almacenamiento de credenciales? | Sí: tabla `personal_access_tokens` (solo el hash). Es *stateful* | No guarda los tokens emitidos (validación *stateless*); sí guarda los `jti` revocados hasta su `exp` → parcialmente *stateful* | Sí: Passport guarda clientes, tokens de acceso y estado de revocación en tablas OAuth | Sí. `api_clients` almacena hash SHA-256, prefijo y metadatos. El consumidor protege la clave completa. | |
| ¿Qué tipo de consumidor lo utiliza? | Apps móviles, SPA y clientes propios de la institución | Apps móviles/SPA y, sobre todo, varios servicios que necesitan verificar la identidad sin consultar al emisor | Aplicaciones externas, microservicios y sistemas servidor a servidor | Aplicaciones integradoras servidor a servidor, como Biblioteca y Registro. | |
| Ventajas | Nativo de Laravel, simple, revocación inmediata, varios tokens por usuario (uno por dispositivo), token opaco sin datos | Autocontenido (identidad y vigencia en el token), verificación sin BD de tokens, estándar (RFC 7519) e independiente del lenguaje, escala horizontalmente | Estándar OAuth 2.0 completo, delegación de permisos, scopes explícitos, revocación nativa y ciclo completo cliente-servidor | Alta sencilla por CLI, identificación y trazabilidad por aplicación, desactivación inmediata y cuota por consumidor. | |
| Limitaciones | Consulta a BD en cada petición; no sirve para delegar acceso a terceros; el token es "portador" (quien lo roba lo usa) | Revocación inmediata no nativa; payload legible (firma, no cifra); token "portador" válido hasta `exp`; hay que cuidar la clave y fijar el algoritmo | Más configuración y tablas que Sanctum/JWT; requiere proteger `client_secret` y claves RSA; sin HTTPS el flujo es vulnerable | La clave es una credencial de portador, requiere HTTPS y dura hasta que se desactive. El proyecto concede el mismo acceso académico a las aplicaciones activas. | |
| Escenario recomendado | API propia consumida por una app móvil o SPA de la misma institución | API distribuida o microservicios que comparten la verificación del usuario sin consultar al emisor | Integración OAuth de terceros o sistemas institucionales externos que necesitan permisos limitados | Integración controlada de pocos servicios de confianza con alta y rotación administradas. | |

## 2. Evidencias

| Proyecto | Evidencias |
|---|---|
| Sanctum | Capturas de la colección de Postman: [`Evidencias/01-Sanctum/`](Evidencias/01-Sanctum/) (resumen, autenticación, recursos, credenciales inválidas, revocación) · pruebas automatizadas: [`01-Sanctum-tests.txt`](Evidencias/01-Sanctum-tests.txt) · curl: [`01-Sanctum-curl.txt`](Evidencias/01-Sanctum-curl.txt) · **por HTTPS**: [`Evidencias/01-Sanctum-https/`](Evidencias/01-Sanctum-https/) |
| JWT | Capturas de la colección de Postman: [`Evidencias/02-JWT/`](Evidencias/02-JWT/) (resumen, autenticación, recursos, credenciales inválidas, expiración, renovación y revocación) · pruebas automatizadas: [`02-JWT-tests.txt`](Evidencias/02-JWT-tests.txt) · curl: [`02-JWT-curl.txt`](Evidencias/02-JWT-curl.txt) · **por HTTPS**: [`Evidencias/02-JWT-https/`](Evidencias/02-JWT-https/) |
| Passport | [Capturas y reporte de Newman por HTTPS](Evidencias/03-Passport/) · 20 solicitudes y 23 aserciones · [Pruebas automatizadas](Evidencias/03-Passport-tests.txt) |
| API Key | [Capturas y reporte de la colección por HTTPS](Evidencias/04-API-Key/) · [Pruebas automatizadas](Evidencias/04-API-Key-tests.txt) · [Desactivación de la misma clave](Evidencias/04-API-Key-desactivacion.txt) |
| Basic Auth | _Pendiente_ |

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

### 12. ¿Qué relación existe entre autenticación, autorización y limitación de solicitudes? — *Franklin*

La autenticación identifica al consumidor. En el Proyecto 4, el middleware acepta la clave asociada a un cliente activo. La autorización determina las operaciones que esa identidad puede realizar. Las aplicaciones activas de este proyecto tienen acceso a las mismas rutas académicas. La limitación controla la frecuencia incluso cuando una operación está permitida. Después de identificar al cliente, Laravel aplica 60 solicitudes por minuto por ID. La prueba automatizada verifica que Biblioteca recibe `429` al consumir su cuota y que Registro puede seguir consultando materias.

_Las demás preguntas están pendientes (ver asignación en `partes.md`)._

## 4. Conclusión general

Passport es el mecanismo más adecuado cuando una institución debe delegar acceso limitado a
otra aplicación sin compartir contraseñas de usuarios. Un sistema externo puede autenticarse con
su propio cliente y solicitar solo los scopes necesarios; el servidor valida el token y revoca
accesos antes de que expire. Sanctum resulta más simple para una app propia de la institución,
mientras que JWT sirve cuando se busca verificar afirmaciones firmadas sin consultar una tabla de
tokens. API Key y Basic Auth completarán los mecanismos restantes bajo sus propias limitaciones.
