# Taller: cinco mecanismos de autenticación en APIs REST con Laravel 13

**Curso:** Tecnologías y Sistemas Web III (ITI-621) · **Unidad V:** Seguridad y control en los servicios web

API de gestión académica (usuarios, estudiantes, materias y matrículas) implementada cinco veces,
una por cada mecanismo de autenticación. Cada carpeta es un proyecto Laravel **independiente**
(su propio `composer.json`, `.env`, base de datos y rutas).

| Carpeta | Proyecto | Mecanismo | Estado |
|---|---|---|---|
| [`Proyecto-01-Sanctum`](Proyecto-01-Sanctum/) | `api-academica-sanctum` | Token personal (Laravel Sanctum) | ✅ Implementado |
| [`Proyecto-02-JWT`](Proyecto-02-JWT/) | `api-academica-jwt` | JSON Web Token (`firebase/php-jwt`) | ✅ Implementado |
| [`Proyecto-03-Passport`](Proyecto-03-Passport/) | `api-academica-passport` | OAuth 2.0 (Laravel Passport) | ✅ Implementado |
| [`Proyecto-04-API-Key`](Proyecto-04-API-Key/) | `api-academica-apikey` | API Key + middleware propio | ✅ Implementado |
| [`Proyecto-05-Basic-Auth`](Proyecto-05-Basic-Auth/) | `api-academica-basic` | HTTP Basic Authentication (solo HTTPS) | ✅ Implementado |

El reparto del trabajo entre integrantes está en [`partes.md`](partes.md).

## Inicio rápido en Windows (doble clic)

1. Tener instalados **PHP 8.3+** (8.4.1+ con `sodium` para Passport), **Composer 2** y **Node.js 18+**
   (Node solo levanta el proxy HTTPS).
2. Abrir **`INICIAR.bat`** (menú para elegir el proyecto) o el **`iniciar.bat`** dentro de cada carpeta.

El script hace todo automáticamente y se puede abrir las veces que se quiera:

| Paso | Qué hace |
|---|---|
| 1 | Verifica PHP, extensiones y Composer; ejecuta `composer install` la primera vez |
| 2 | Crea `.env`, `APP_KEY`, la base SQLite con datos de prueba y lo propio del mecanismo: `JWT_SECRET` (JWT), claves RSA y cliente OAuth "Sistema de Biblioteca" (Passport), tres API Keys —una desactivada— (API Key) |
| 3 | Crea el certificado HTTPS de desarrollo `herramientas/.certs/localhost.crt` (con PHP, sin Git Bash) |
| 4 | Ejecuta `php artisan test` |
| 5 | Abre dos ventanas: Laravel (HTTP interno) y el proxy HTTPS en **`https://127.0.0.1:8443/api`** |
| 6 | Muestra y guarda en `CREDENCIALES-LOCALES.txt` (fuera de Git) el usuario, la contraseña y las claves generadas para pegarlas en el entorno de Postman |

Abra **un proyecto a la vez** (todos usan el puerto 8443); para detenerlo cierre las dos ventanas
"NO CERRAR". En macOS/Linux se usan los mismos pasos desde la terminal:

```bash
cd Proyecto-01-Sanctum
composer install
php ../herramientas/instalar.php sanctum 8001 8443   # tipos: sanctum jwt passport apikey basic
php artisan test
php artisan serve --host=127.0.0.1 --port=8001 &
node ../herramientas/https-proxy.js 8443 8001
```

## Estructura

```text
.
├── Proyecto-01-Sanctum/       # proyecto Laravel 13 completo
├── Proyecto-02-JWT/           # proyecto Laravel 13 completo (JWT)
├── Proyecto-03-Passport/      # proyecto Laravel 13 completo (OAuth 2.0)
├── Proyecto-04-API-Key/       # proyecto Laravel 13 completo (API Key)
├── Proyecto-05-Basic-Auth/    # proyecto Laravel 13 completo (HTTP Basic)
├── Postman/                   # una colección por proyecto + entorno de ejemplo
├── INICIAR.bat               # menú de inicio rápido en Windows
├── herramientas/              # genera capturas de evidencia con Newman
├── Comparacion/
│   ├── Comparacion-mecanismos.md
│   └── Evidencias/
└── partes.md                  # división del trabajo
```

## Base común (presente en los cinco proyectos)

Todo lo académico es idéntico en los cinco proyectos; lo único que cambia es la autenticación.

| Elemento | Archivo |
|---|---|
| Migraciones `estudiantes`, `materias`, `matriculas` (FK + únicos) | `database/migrations/2026_01_01_0001**_*.php` |
| Modelos y relaciones (`hasMany` / `belongsTo`) | `app/Models/Estudiante.php`, `Materia.php`, `Matricula.php` |
| Factories | `database/factories/*Factory.php` |
| Seeders (2 usuarios ficticios, 5 materias, 10 estudiantes, 20 matrículas) | `database/seeders/DatabaseSeeder.php`, `AcademicoSeeder.php` |
| Controladores académicos (sin lógica de autenticación) | `app/Http/Controllers/Api/EstudianteController.php`, `MateriaController.php`, `MatriculaController.php` |
| Validación de `POST /estudiantes` (422) | `app/Http/Requests/StoreEstudianteRequest.php` |
| Respuestas JSON uniformes para 401 y 404 | `bootstrap/app.php` |

La base se publicó con un middleware temporal que **negaba todo con 401** (denegar por defecto)
mientras cada integrante implementaba su mecanismo. Ya fue reemplazado en los cinco proyectos:

| Proyecto | Middleware de autenticación |
|---|---|
| 1 – Sanctum | `auth:sanctum` |
| 2 – JWT | `App\Http\Middleware\AutenticarJwt` |
| 3 – Passport | `App\Http\Middleware\AutenticacionPassport` |
| 4 – API Key | `App\Http\Middleware\ValidarApiKey` |
| 5 – Basic Auth | `App\Http\Middleware\AutenticacionBasica` |

### Rutas comunes (prefijo `/api`)

| Método | Ruta | Acceso |
|---|---|---|
| POST | `/login` o equivalente | Público |
| POST | `/logout` o equivalente | Protegido |
| GET | `/me` | Protegido |
| GET | `/estudiantes` | Protegido |
| GET | `/estudiantes/{id}` | Protegido |
| POST | `/estudiantes` | Protegido |
| GET | `/materias` | Protegido |
| GET | `/matriculas` | Protegido |

## Requisitos

- PHP 8.3 o superior para Sanctum, JWT, API Key y Basic. Passport requiere PHP **8.4.1 o superior** y `sodium` por las dependencias fijadas.
- Extensiones `pdo_sqlite`, `mbstring` y `openssl`. Compruebe todo el entorno con `composer check-platform-reqs --lock` desde la carpeta del proyecto.
- Composer 2
- Laravel 13 (versión instalada: 13.44)
- SQLite (por defecto) o MySQL/PostgreSQL
- Postman

## Entregables y pruebas

### Cómo revisar la entrega

```bash
git clone https://github.com/josephXV/Actividad3.git
cd Actividad3
```

1. Abra el README del proyecto que desea evaluar. Prepare su `.env` local, instale las dependencias y migre una base SQLite independiente con datos de prueba. El README indica cómo generar cada credencial ficticia.
2. Ejecute `php artisan test` desde la carpeta de ese proyecto. Para probar las solicitudes, inicie su backend y el proxy de la [guía HTTPS](herramientas/README.md#ejecutar-y-generar-evidencias-por-https). Use un solo proyecto a la vez en el puerto HTTPS `8443`.
3. Importe la colección y el entorno Postman correspondientes. Configure los valores locales de prueba y ejecute la colección completa con el certificado de desarrollo agregado como CA de confianza. Las capturas, el reporte Newman y las pruebas automatizadas están enlazados abajo.

### Proyectos y evidencias

- [Sanctum](Proyecto-01-Sanctum/) · [colección](Postman/Sanctum.postman_collection.json) · [evidencias HTTPS](Comparacion/Evidencias/01-Sanctum-https/)
- [JWT](Proyecto-02-JWT/) · [colección](Postman/JWT.postman_collection.json) · [evidencias HTTPS](Comparacion/Evidencias/02-JWT-https/)
- [Passport](Proyecto-03-Passport/) · [colección](Postman/Passport.postman_collection.json) · [entorno](Postman/Passport.postman_environment.example.json) · [evidencias HTTPS](Comparacion/Evidencias/03-Passport/)
- [API Key](Proyecto-04-API-Key/) · [colección](Postman/API-Key.postman_collection.json) · [entorno](Postman/API-Key.postman_environment.example.json) · [evidencias HTTPS](Comparacion/Evidencias/04-API-Key/)
- [HTTP Basic](Proyecto-05-Basic-Auth/) · [colección](Postman/Basic-Auth.postman_collection.json) · [evidencias HTTPS](Comparacion/Evidencias/05-Basic-Auth-https/)
- [Tabla comparativa, doce respuestas y conclusión](Comparacion/Comparacion-mecanismos.md)

Las colecciones de Sanctum, JWT y Basic usan el [entorno común de ejemplo](Postman/Taller.postman_environment.example.json). Las instrucciones de [Newman](herramientas/README.md#ejecutar-y-generar-evidencias-por-https) permiten repetir las mismas solicitudes y generar las evidencias desde la terminal.

## Seguridad

- No se versionan `vendor/`, `.env`, bases de datos ni claves privadas (ver `.gitignore`).
- Las contraseñas se guardan con `Hash::make` (bcrypt). La contraseña de los usuarios de prueba se lee de `DEMO_USER_PASSWORD`.
- En cualquier entorno que transmita credenciales o tokens se debe usar **HTTPS** (Laravel Herd/Valet con `secure`, un proxy inverso con TLS, etc.). `php artisan serve` es solo para desarrollo local.
