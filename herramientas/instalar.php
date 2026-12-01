<?php

/**
 * Instalación automática de un proyecto del taller (la usan los archivos iniciar.bat).
 *
 * Uso, desde la carpeta del proyecto:
 *   php ../herramientas/instalar.php <sanctum|jwt|passport|apikey|basic> <puerto_http> <puerto_https> [requisitos]
 *
 * Con "requisitos" al final solo comprueba la versión de PHP y las extensiones (antes de composer install).
 *
 * Es idempotente: se puede ejecutar varias veces. Solo la primera vez crea la base SQLite,
 * siembra los datos y genera las credenciales de prueba. Todo lo que genera (.env, base de datos,
 * claves y CREDENCIALES-LOCALES.txt) queda fuera de Git.
 */

const TIPOS = ['sanctum', 'jwt', 'passport', 'apikey', 'basic'];

[$tipo, $puertoHttp, $puertoHttps, $modo] = array_pad(array_slice($argv, 1), 4, null);
if (! in_array($tipo, TIPOS, true) || ! ctype_digit((string) $puertoHttp) || ! ctype_digit((string) $puertoHttps)) {
    fwrite(STDERR, "Uso: php instalar.php <".implode('|', TIPOS)."> <puerto_http> <puerto_https>\n");
    exit(2);
}

$raiz = dirname(__DIR__);
$proyecto = getcwd();
$archivoCredenciales = $proyecto.DIRECTORY_SEPARATOR.'CREDENCIALES-LOCALES.txt';

function paso(string $texto): void
{
    echo PHP_EOL.'==> '.$texto.PHP_EOL;
}

function fallar(string $texto): never
{
    fwrite(STDERR, PHP_EOL.'ERROR: '.$texto.PHP_EOL);
    exit(1);
}

/** Ejecuta un comando de Artisan, lo muestra en pantalla y devuelve su salida. */
function artisan(string $argumentos, bool $obligatorio = true): string
{
    $comando = escapeshellarg(PHP_BINARY).' artisan '.$argumentos.' 2>&1';
    $salida = [];
    exec($comando, $salida, $codigo);
    $texto = implode(PHP_EOL, $salida);
    echo $texto.PHP_EOL;
    if ($codigo !== 0 && $obligatorio) {
        fallar("Falló: php artisan {$argumentos}");
    }

    return $texto;
}

function leerEnv(string $clave): ?string
{
    $contenido = @file_get_contents('.env');
    if ($contenido === false || ! preg_match('/^'.preg_quote($clave, '/').'=(.*)$/m', $contenido, $m)) {
        return null;
    }

    return trim($m[1], " \t\r\"'");
}

function escribirEnv(string $clave, string $valor): void
{
    $contenido = file_get_contents('.env');
    $linea = $clave.'='.$valor;
    $patron = '/^'.preg_quote($clave, '/').'=.*$/m';
    $contenido = preg_match($patron, $contenido)
        ? preg_replace($patron, str_replace(['\\', '$'], ['\\\\', '\\$'], $linea), $contenido)
        : rtrim($contenido).PHP_EOL.$linea.PHP_EOL;
    file_put_contents('.env', $contenido);
}

// ---------------------------------------------------------------------------
// 1. Requisitos
// ---------------------------------------------------------------------------
paso('Comprobando PHP '.PHP_VERSION);
$phpMinimo = $tipo === 'passport' ? '8.4.1' : '8.3.0';
if (version_compare(PHP_VERSION, $phpMinimo, '<')) {
    fallar("Este proyecto necesita PHP {$phpMinimo} o superior (tiene ".PHP_VERSION.').');
}
$extensiones = ['pdo_sqlite', 'mbstring', 'openssl'];
if ($tipo === 'passport') {
    $extensiones[] = 'sodium';
}
$faltan = array_filter($extensiones, fn ($e) => ! extension_loaded($e));
if ($faltan) {
    fallar('Faltan extensiones de PHP: '.implode(', ', $faltan).'. Actívelas en php.ini (línea extension=...).');
}
if ($modo === 'requisitos') {
    echo 'PHP y extensiones correctos.'.PHP_EOL;
    exit(0);
}
if (! is_file('vendor/autoload.php')) {
    fallar('No existe vendor/. Ejecute primero "composer install".');
}

// ---------------------------------------------------------------------------
// 2. Archivo .env
// ---------------------------------------------------------------------------
paso('Configurando .env');
if (! is_file('.env')) {
    copy('.env.example', '.env');
    echo 'Se creó .env a partir de .env.example'.PHP_EOL;
}
if ((string) leerEnv('APP_KEY') === '') {
    artisan('key:generate --force --no-interaction');
}
if ((string) leerEnv('DEMO_USER_PASSWORD') === '') {
    escribirEnv('DEMO_USER_PASSWORD', 'password');
}
if ($tipo === 'jwt' && (string) leerEnv('JWT_SECRET') === '') {
    escribirEnv('JWT_SECRET', base64_encode(random_bytes(64)));
    echo 'Se generó JWT_SECRET (clave de firma HS256) solo para este equipo.'.PHP_EOL;
}
$password = leerEnv('DEMO_USER_PASSWORD');

// ---------------------------------------------------------------------------
// 3. Base de datos (solo la primera vez se crea y se siembra)
// ---------------------------------------------------------------------------
paso('Preparando la base de datos SQLite');
$baseNueva = ! is_file('database/database.sqlite') || filesize('database/database.sqlite') === 0;
if ($baseNueva) {
    touch('database/database.sqlite');
    $salidaSemilla = artisan('migrate --seed --force --no-interaction');
} else {
    echo 'La base ya existe: solo se aplican migraciones pendientes.'.PHP_EOL;
    artisan('migrate --force --no-interaction');
    $salidaSemilla = '';
}

// ---------------------------------------------------------------------------
// 4. Pasos propios de cada mecanismo
// ---------------------------------------------------------------------------
$extra = [];
if ($tipo === 'passport') {
    paso('Passport: claves RSA y cliente OAuth "Sistema de Biblioteca"');
    if (! is_file('storage/oauth-private.key')) {
        artisan('passport:keys --no-interaction');
    } else {
        echo 'Las claves RSA ya existen.'.PHP_EOL;
    }
    if ($baseNueva) {
        $salida = artisan('passport:client --client --name="Sistema de Biblioteca" --no-interaction');
        $id = preg_match('/Client ID\W*?([0-9A-Za-z-]{8,})\s*$/mi', $salida, $m) ? $m[1] : null;
        $secreto = preg_match('/Client secret\W*?(\S{20,})\s*$/mi', $salida, $m) ? $m[1] : null;
        $extra[] = 'Cliente OAuth "Sistema de Biblioteca" (grant client_credentials).';
        $extra[] = 'Valores para el entorno Postman/Passport.postman_environment.example.json:';
        if ($id && $secreto) {
            $extra[] = "  client_id     = {$id}";
            $extra[] = "  client_secret = {$secreto}";
        } else {
            $extra[] = trim($salida);
        }
    }
}
if ($tipo === 'apikey' && $baseNueva) {
    paso('API Key: registrando tres aplicaciones consumidoras de prueba');
    $claves = [];
    foreach (['api_key' => 'Sistema de Biblioteca', 'api_key_otra_app' => 'Sistema de Registro', 'api_key_desactivada' => 'Aplicacion temporal'] as $variable => $nombre) {
        $salida = artisan('apikey:crear '.escapeshellarg($nombre));
        preg_match('/ID del cliente:\s*(\d+)/', $salida, $mId);
        preg_match('/API Key:\s*(\S+)/', $salida, $mClave);
        $claves[$variable] = ['nombre' => $nombre, 'id' => $mId[1] ?? '?', 'clave' => $mClave[1] ?? '(ver salida)'];
    }
    artisan('apikey:desactivar '.$claves['api_key_desactivada']['id']);
    $extra[] = 'API Keys de prueba (se muestran una sola vez; en la BD solo se guarda su hash).';
    $extra[] = 'Valores para el entorno Postman/API-Key.postman_environment.example.json:';
    foreach ($claves as $variable => $c) {
        $estado = $variable === 'api_key_desactivada' ? ' - DESACTIVADA' : '';
        $extra[] = sprintf('  %-20s = %s   (%s, ID %s%s)', $variable, $c['clave'], $c['nombre'], $c['id'], $estado);
    }
}
if ($tipo === 'jwt') {
    $extra[] = 'Valor para la variable jwt_secret del entorno de Postman (firma de prueba local):';
    $extra[] = '  jwt_secret = '.leerEnv('JWT_SECRET');
}

// ---------------------------------------------------------------------------
// 5. Certificado HTTPS de desarrollo (compartido por los cinco proyectos)
// ---------------------------------------------------------------------------
paso('Certificado HTTPS de desarrollo');
$dirCert = $raiz.'/herramientas/.certs';
$crt = $dirCert.'/localhost.crt';
$key = $dirCert.'/localhost.key';
$vigente = is_file($crt) && is_file($key)
    && (($info = openssl_x509_parse(file_get_contents($crt))) !== false)
    && $info['validTo_time_t'] > time() + 86400;
if ($vigente) {
    echo 'Se reutiliza herramientas/.certs/localhost.crt'.PHP_EOL;
} else {
    @mkdir($dirCert, 0700, true);
    $config = ['config' => $raiz.'/herramientas/openssl-localhost.cnf', 'digest_alg' => 'sha256', 'x509_extensions' => 'v3_localhost'];
    $clavePrivada = openssl_pkey_new($config + ['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $csr = $clavePrivada ? openssl_csr_new(['commonName' => 'localhost'], $clavePrivada, $config) : false;
    $certificado = $csr ? openssl_csr_sign($csr, null, $clavePrivada, 30, $config, random_int(1, PHP_INT_MAX)) : false;
    if (! $certificado) {
        fallar('No se pudo crear el certificado: '.openssl_error_string());
    }
    openssl_x509_export_to_file($certificado, $crt);
    openssl_pkey_export_to_file($clavePrivada, $key, null, $config);
    echo 'Se creó herramientas/.certs/localhost.crt (válido 30 días, ignorado por Git).'.PHP_EOL;
}

// ---------------------------------------------------------------------------
// 6. Resumen de acceso (archivo local, fuera de Git)
// ---------------------------------------------------------------------------
$credencialesPrevias = is_file($archivoCredenciales) ? file_get_contents($archivoCredenciales) : '';
$bloqueExtra = $extra ? implode(PHP_EOL, $extra) : null;
if (! $bloqueExtra && preg_match('/-{5} DATOS GENERADOS -{5}\R(.*?)\R-{5} FIN -{5}/s', $credencialesPrevias, $m)) {
    $bloqueExtra = $m[1]; // conservar las claves de la primera instalación
}

$usuario = 'admin@academica.test';
$lineas = [
    'CREDENCIALES DE PRUEBA - '.strtoupper($tipo).' (archivo local, NO se sube a Git)',
    str_repeat('=', 70),
    "API por HTTPS : https://127.0.0.1:{$puertoHttps}/api",
    "API por HTTP  : http://127.0.0.1:{$puertoHttp}/api   (solo loopback, interno)",
    "Usuario       : {$usuario}   (también docente@academica.test)",
    "Contraseña    : {$password}",
    'Certificado   : '.$crt,
    '',
    'Postman: Settings > Certificates > CA certificates > seleccione el archivo del certificado.',
];
if ($bloqueExtra) {
    array_push($lineas, '', '----- DATOS GENERADOS -----', $bloqueExtra, '----- FIN -----');
}
file_put_contents($archivoCredenciales, implode(PHP_EOL, $lineas).PHP_EOL);

paso('Instalación terminada');
echo implode(PHP_EOL, $lineas).PHP_EOL;
