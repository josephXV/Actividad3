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
| Sanctum | [`Evidencias/01-Sanctum-tests.txt`](Evidencias/01-Sanctum-tests.txt), [`Evidencias/01-Sanctum-curl.txt`](Evidencias/01-Sanctum-curl.txt) |
| JWT | _Pendiente_ |
| Passport | _Pendiente_ |
| API Key | _Pendiente_ |
| Basic Auth | _Pendiente_ |

> Las capturas de Postman se agregan en `Evidencias/` con el prefijo del proyecto
> (por ejemplo `01-Sanctum-login.png`).

## 3. Preguntas de análisis

_Pendientes (ver asignación en `partes.md`)._

## 4. Conclusión general

_Pendiente._
