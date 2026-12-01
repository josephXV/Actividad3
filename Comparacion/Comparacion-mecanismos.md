# Comparación de los cinco mecanismos de autenticación

> Documento colaborativo. Cada responsable completa la columna de su proyecto con base en
> **su implementación** (no solo en la teoría). Ver el reparto en [`../partes.md`](../partes.md).

## 1. Tabla comparativa

| Criterio | Sanctum | JWT | Passport | API Key | Basic Auth |
|---|---|---|---|---|---|
| ¿Qué identidad verifica? | Una **persona** (registro de `users`) dueña del token | _Pendiente – Diana_ | _Pendiente – Emesis_ | _Pendiente – Franklin_ | _Pendiente – Jairo_ |
| ¿Cómo se presenta la credencial? | `Authorization: Bearer <id>\|<token>` obtenido en `POST /api/login` | | | | |
| ¿Dónde se valida? | Middleware `auth:sanctum`: busca el token por id en `personal_access_tokens` y compara el hash SHA-256 | | | | |
| ¿Cómo se controla la expiración? | `expires_at` por token + `SANCTUM_EXPIRATION` (1440 min). Vencido → 401 | | | | |
| ¿Cómo se revoca o desactiva? | Borrando el registro: `POST /api/logout` (token actual) o `/api/logout-all` (todos). Efecto inmediato | | | | |
| ¿Requiere almacenamiento de credenciales? | Sí: tabla `personal_access_tokens` (solo el hash). Es *stateful* | | | | |
| ¿Qué tipo de consumidor lo utiliza? | Apps móviles, SPA y clientes propios de la institución | | | | |
| Ventajas | Nativo de Laravel, simple, revocación inmediata, varios tokens por usuario (uno por dispositivo), token opaco sin datos | | | | |
| Limitaciones | Consulta a BD en cada petición; no sirve para delegar acceso a terceros; el token es "portador" (quien lo roba lo usa) | | | | |
| Escenario recomendado | API propia consumida por una app móvil o SPA de la misma institución | | | | |

## 2. Evidencias

| Proyecto | Evidencias |
|---|---|
| Sanctum | Capturas de la colección de Postman: [`Evidencias/01-Sanctum/`](Evidencias/01-Sanctum/) (resumen, autenticación, recursos, credenciales inválidas, revocación) · pruebas automatizadas: [`01-Sanctum-tests.txt`](Evidencias/01-Sanctum-tests.txt) · curl: [`01-Sanctum-curl.txt`](Evidencias/01-Sanctum-curl.txt) |
| JWT | _Pendiente_ |
| Passport | _Pendiente_ |
| API Key | _Pendiente_ |
| Basic Auth | _Pendiente_ |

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

_Las demás preguntas están pendientes (ver asignación en `partes.md`)._

## 4. Conclusión general

_Pendiente._
