# Aporte de Jairo para `Comparacion-mecanismos.md` (borrador, se integra al cierre)

> Este archivo existe solo mientras Emesis y Franklin terminan sus partes, para no editar el
> documento compartido al mismo tiempo. Al cierre se copia cada parte a su lugar en
> [`Comparacion-mecanismos.md`](Comparacion-mecanismos.md) y este archivo se borra.

## Columna "Basic Auth" de la tabla

| Criterio | Basic Auth |
|---|---|
| ¿Qué identidad verifica? | Una **persona** (`users`): el correo y la contraseña de un usuario registrado, en cada solicitud |
| ¿Cómo se presenta la credencial? | `Authorization: Basic base64(correo:contraseña)` en **todas** las solicitudes; no hay login ni token |
| ¿Dónde se valida? | Middleware propio `AutenticacionBasica`: decodifica el Base64 (estricto), separa por el primer `:`, busca el usuario y compara con `Hash::check` (bcrypt) |
| ¿Cómo se controla la expiración? | **No expira**: la credencial vale mientras no se cambie la contraseña |
| ¿Cómo se revoca o desactiva? | Solo cambiando la contraseña (o eliminando el usuario). No hay logout ni revocación por dispositivo |
| ¿Requiere almacenamiento de credenciales? | Solo el hash de la contraseña en `users` (no guarda tokens ni sesiones). En cada solicitud consulta la BD y ejecuta bcrypt. El **cliente** debe guardar la contraseña real |
| ¿Qué tipo de consumidor lo utiliza? | Scripts, herramientas internas, pruebas, integraciones simples o heredadas, siempre por HTTPS |
| Ventajas | Estándar universal (RFC 7617), lo soporta cualquier cliente HTTP sin código extra, sin estado en el servidor, sin infraestructura de tokens, muy fácil de probar |
| Limitaciones | Base64 no es cifrado (exige HTTPS); la contraseña viaja en cada solicitud; sin expiración ni revocación granular; sin scopes; bcrypt en cada solicitud; expuesto a fuerza bruta (se mitigó con límite 429 por IP) |
| Escenario recomendado | Herramientas internas o integraciones de bajo riesgo por HTTPS, o como paso de prueba; no para apps públicas |

## Fila "Basic Auth" de Evidencias

| Basic Auth | Capturas de la colección de Postman, **solo por HTTPS** con certificado verificado: [`Evidencias/05-Basic-Auth-https/`](Evidencias/05-Basic-Auth-https/) (resumen, autenticación, recursos, credenciales ausentes o inválidas, credenciales mal formadas) · pruebas automatizadas: [`05-Basic-Auth-tests.txt`](Evidencias/05-Basic-Auth-tests.txt) · curl (HTTP rechazado con 403 sin enviar credenciales, HTTPS verificado, hash en la BD): [`05-Basic-Auth-curl.txt`](Evidencias/05-Basic-Auth-curl.txt) |

## Preguntas de análisis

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

## Borrador de la conclusión general (se completa al cierre, cuando estén los cinco proyectos)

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
