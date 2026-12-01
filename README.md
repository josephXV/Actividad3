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

## Estructura

```text
.
├── Proyecto-01-Sanctum/       # proyecto Laravel 13 completo
├── Proyecto-02-JWT/           # proyecto Laravel 13 completo (JWT)
├── Proyecto-03-Passport/      # proyecto Laravel 13 completo (OAuth 2.0)
├── Proyecto-04-API-Key/       # proyecto Laravel 13 completo (API Key)
├── Proyecto-05-Basic-Auth/    # proyecto Laravel 13 completo (HTTP Basic)
├── Postman/                   # una colección por proyecto + entorno de ejemplo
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

- PHP 8.3 o superior (extensiones `pdo_sqlite`, `mbstring`, `openssl`)
- Composer 2
- Laravel 13 (versión instalada: 13.44)
- SQLite (por defecto) o MySQL/PostgreSQL
- Postman

## Instalación de cualquier proyecto

```bash
cd Proyecto-01-Sanctum
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Pruebas automatizadas:

```bash
php artisan test
```

## Seguridad

- No se versionan `vendor/`, `.env`, bases de datos ni claves privadas (ver `.gitignore`).
- Las contraseñas se guardan con `Hash::make` (bcrypt). La contraseña de los usuarios de prueba se lee de `DEMO_USER_PASSWORD`.
- En cualquier entorno que transmita credenciales o tokens se debe usar **HTTPS** (Laravel Herd/Valet con `secure`, un proxy inverso con TLS, etc.). `php artisan serve` es solo para desarrollo local.
