# Proyecto 04 – `api-academica-apikey`: API Key con middleware propio

**Responsable:** Franklin · **Estado:** 🕒 base común lista, mecanismo pendiente (ver [`../partes.md`](../partes.md)).

## Lo que ya trae la base

- Laravel 13 con `routes/api.php` habilitado.
- Migraciones, modelos, factories y seeders de `estudiantes`, `materias` y `matriculas`.
- Controladores académicos: `EstudianteController`, `MateriaController`, `MatriculaController`.
- Validación de `POST /api/estudiantes` (`StoreEstudianteRequest`).
- Respuestas JSON para 401 y 404 en `bootstrap/app.php`.
- Middleware temporal `AutenticacionPendiente`: **todas** las rutas académicas responden 401
  hasta que se reemplace por el mecanismo real.

## Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

## Pendiente

Ver la sección de **Franklin** en [`../partes.md`](../partes.md). Al terminar, reemplazar este README
siguiendo el formato de [`../Proyecto-01-Sanctum/README.md`](../Proyecto-01-Sanctum/README.md).
