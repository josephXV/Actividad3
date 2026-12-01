// Proxy HTTPS local para probar las APIs por TLS durante el desarrollo.
//
// "php artisan serve" solo habla HTTP. Este script escucha en HTTPS y reenvía cada
// solicitud al servidor HTTP de Laravel, agregando X-Forwarded-Proto: https.
// Usa únicamente módulos incluidos en Node (sin dependencias nuevas).
//
// Requiere un certificado autofirmado (se crea con `bash herramientas/https-cert.sh`).
//
// Uso:
//   node herramientas/https-proxy.js [puerto_https=8443] [puerto_http=8001]
//
// El certificado es de desarrollo: Postman/Newman/curl deben desactivar la verificación
// del certificado (Postman: Settings > SSL certificate verification = OFF; Newman: --insecure;
// curl: -k). En producción se usa un certificado real emitido por una autoridad (p. ej. Let's Encrypt).
const https = require('https');
const http = require('http');
const fs = require('fs');
const path = require('path');

const puertoHttps = Number(process.argv[2] || 8443);
const puertoHttp = Number(process.argv[3] || 8001);
const dir = path.join(__dirname, '.certs');

let opciones;
try {
  opciones = { key: fs.readFileSync(path.join(dir, 'localhost.key')), cert: fs.readFileSync(path.join(dir, 'localhost.crt')) };
} catch {
  console.error('Falta el certificado. Ejecute primero: bash herramientas/https-cert.sh');
  process.exit(1);
}

https.createServer(opciones, (req, res) => {
  const destino = http.request({
    host: '127.0.0.1', port: puertoHttp, method: req.method, path: req.url,
    headers: { ...req.headers, 'x-forwarded-proto': 'https', 'x-forwarded-port': String(puertoHttps) },
  }, (r) => { res.writeHead(r.statusCode, r.headers); r.pipe(res); });
  destino.on('error', (e) => { res.writeHead(502, { 'Content-Type': 'application/json' }); res.end(JSON.stringify({ message: 'Laravel no responde en el puerto ' + puertoHttp, detalle: e.message })); });
  req.pipe(destino);
}).listen(puertoHttps, () => {
  console.log(`HTTPS  https://localhost:${puertoHttps}  ->  http://127.0.0.1:${puertoHttp}  (Ctrl+C para detener)`);
});
