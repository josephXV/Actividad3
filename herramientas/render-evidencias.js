// Convierte el resultado JSON de Newman en páginas HTML legibles (una por carpeta
// de la colección) y las captura en PNG con Playwright/Chromium.
// Todos los datos salen de la ejecución real; los secretos se ocultan.
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

const [coleccionPath, runPath, htmlextraPath, salida, titulo] = process.argv.slice(2);
const coleccion = JSON.parse(fs.readFileSync(coleccionPath, 'utf8'));
const reporte = JSON.parse(fs.readFileSync(runPath, 'utf8'));
const run = reporte.run;

// ---------- Ocultar secretos ----------
const CAMPOS_SECRETOS = /^(token|access_token|refresh_token|plainTextToken|client_secret|jwt_secret|api_key(?:_otra_app|_desactivada)?|apiKey|key|clave|password|password_confirmation|secret)$/i;
const secretosDelEntorno = [...new Set((reporte.environment?.values ?? [])
  .filter(({ key, type, value }) => (CAMPOS_SECRETOS.test(key) || type === 'secret') && typeof value === 'string' && value.length >= 16)
  .flatMap(({ value }) => [value, encodeURIComponent(value)]))].sort((a, b) => b.length - a.length);
function ocultarTexto(t) {
  const saneado = secretosDelEntorno.reduce((texto, valor) => texto.replaceAll(valor, '‹oculto›'), String(t));
  return saneado
    .replace(/\b\d+\|[A-Za-z0-9]{20,}/g, '‹token oculto›')                     // Sanctum
    .replace(/eyJ[\w-]+\.[\w-]+\.[\w-]+/g, '‹jwt oculto›')                      // JWT / Passport
    .replace(/(Bearer|Basic)\s+(?!‹)[^\s"'<]+/g, '$1 ‹oculto›')
    .replace(/("(?:password|client_secret|api_key|secret)"\s*:\s*)"[^"]*"/gi, '$1"••••••"');
}
function ocultarJson(v, clave) {
  if (Array.isArray(v)) return v.map((x) => ocultarJson(x));
  if (v && typeof v === 'object') {
    return Object.fromEntries(Object.entries(v).map(([k, x]) => [k, ocultarJson(x, k)]));
  }
  if (typeof v === 'string' && clave && CAMPOS_SECRETOS.test(clave) && v !== '') return '‹oculto›';
  return typeof v === 'string' ? ocultarTexto(v) : v;
}
function formatearCuerpo(texto) {
  if (!texto) return '';
  try { return JSON.stringify(ocultarJson(JSON.parse(texto)), null, 2); }
  catch { return ocultarTexto(texto); }
}
const ENC_SECRETOS = /^(authorization|x-api-key|cookie|proxy-authorization)$/i;

// ---------- Carpeta de cada solicitud ----------
const carpetaDe = {};
const carpetas = [];
(function recorrer(items, carpeta) {
  for (const it of items) {
    if (it.item) { carpetas.push(it.name); recorrer(it.item, it.name); }
    else carpetaDe[it.name] = carpeta || 'General';
  }
})(coleccion.item, null);
if (Object.values(carpetaDe).includes('General')) carpetas.unshift('General');

const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

const ejecuciones = run.executions.map((e) => {
  const req = e.request || {};
  const res = e.response || {};
  const url = typeof req.url === 'string' ? req.url
    : `${req.url.protocol}://${(req.url.host || []).join('.')}${req.url.port ? ':' + req.url.port : ''}/${(req.url.path || []).join('/')}`;
  const encabezados = (req.header || [])
    .filter((h) => !h.disabled && !/^(user-agent|postman-token|accept-encoding|connection|host|cache-control|content-length)$/i.test(h.key))
    .map((h) => [h.key, ENC_SECRETOS.test(h.key) ? ocultarTexto(h.value).replace(/^(?!Bearer|Basic).+/, '‹oculto›') : h.value]);
  const cuerpoReq = req.body && req.body.mode === 'raw' ? formatearCuerpo(req.body.raw)
    : req.body && req.body.mode === 'urlencoded' ? (req.body.urlencoded || []).map((p) => `${p.key}=${CAMPOS_SECRETOS.test(p.key) ? '‹oculto›' : p.value}`).join('\n')
    : '';
  const cuerpoRes = res.stream ? formatearCuerpo(Buffer.from(res.stream.data || res.stream).toString('utf8')) : '';
  const encRes = (res.header || []).filter((h) => /^(www-authenticate|content-type|x-ratelimit-remaining)$/i.test(h.key)).map((h) => [h.key, h.value]);
  return {
    nombre: e.item.name, carpeta: carpetaDe[e.item.name] || 'General', metodo: req.method, url: ocultarTexto(url),
    encabezados, cuerpoReq, codigo: res.code, estado: res.status, tiempo: res.responseTime, encRes, cuerpoRes,
    pruebas: (e.assertions || []).map((a) => ({ nombre: a.assertion, ok: !a.error })),
  };
});

const CSS = `
:root{--bg:#f6f7f9;--card:#fff;--txt:#1d2433;--mut:#5b6474;--bd:#dde1e7;--ok:#127a3c;--okbg:#e5f5ec;--err:#b42318;--errbg:#fdecea;--warn:#9a5b00;--warnbg:#fff4e0;--code:#f1f3f6}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--txt);font:14px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
.wrap{max-width:980px;margin:0 auto;padding:24px 20px}
h1{font-size:22px;margin:0 0 4px}h2{font-size:17px;margin:0 0 14px}.sub{color:var(--mut);margin:0 0 20px}
.card{background:var(--card);border:1px solid var(--bd);border-radius:10px;padding:16px;margin-bottom:16px}
.top{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-bottom:10px}.top b{font-size:15px}
.m{font:600 12px ui-monospace,monospace;padding:3px 8px;border-radius:6px;background:#e8eefc;color:#1f4bb8}
.url{font:13px ui-monospace,monospace;color:var(--mut);word-break:break-all}
.st{margin-left:auto;font:600 13px ui-monospace,monospace;padding:3px 10px;border-radius:6px}
.s2{background:var(--okbg);color:var(--ok)}.s4,.s5{background:var(--errbg);color:var(--err)}
.grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}@media(max-width:760px){.grid{grid-template-columns:1fr}}
.lbl{font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--mut);margin:6px 0 4px}
pre{margin:0;background:var(--code);border-radius:6px;padding:10px;font:12px/1.4 ui-monospace,monospace;white-space:pre-wrap;word-break:break-word;max-height:330px;overflow:hidden}
.t{display:inline-block;margin:8px 6px 0 0;padding:3px 9px;border-radius:12px;font-size:12px;font-weight:600}
.tok{background:var(--okbg);color:var(--ok)}.terr{background:var(--errbg);color:var(--err)}
table{border-collapse:collapse;width:100%}td,th{border-bottom:1px solid var(--bd);padding:7px 8px;text-align:left;font-size:13px}th{color:var(--mut);font-weight:600}
.kpi{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:16px}.kpi div{background:var(--card);border:1px solid var(--bd);border-radius:10px;padding:12px 16px;min-width:150px}.kpi b{display:block;font-size:22px}
.pie{color:var(--mut);font-size:12px;margin-top:8px}`;

function pagina(titulo2, cuerpo) {
  return `<!doctype html><html lang="es"><head><meta charset="utf-8"><title>${esc(titulo2)}</title><style>${CSS}</style></head><body><div class="wrap">${cuerpo}</div></body></html>`;
}
const fecha = new Date(run.timings.completed || Date.now()).toLocaleString('es-CR', { timeZone: 'America/Costa_Rica' });
const pie = `<p class="pie">Ejecución real de <b>${esc(path.basename(coleccionPath))}</b> con Newman · ${esc(fecha)} · secretos ocultos</p>`;

function tarjeta(x) {
  const enc = x.encabezados.map(([k, v]) => `${k}: ${v}`).join('\n') || '(sin encabezados)';
  const encRes = x.encRes.map(([k, v]) => `${k}: ${v}`).join('\n');
  return `<div class="card"><div class="top"><b>${esc(x.nombre)}</b></div>
  <div class="top"><span class="m">${esc(x.metodo)}</span><span class="url">${esc(x.url)}</span>
  <span class="st s${String(x.codigo)[0]}">${esc(x.codigo)} ${esc(x.estado)} · ${esc(x.tiempo)} ms</span></div>
  <div class="grid"><div><div class="lbl">Solicitud – encabezados</div><pre>${esc(enc)}</pre>
  ${x.cuerpoReq ? `<div class="lbl">Solicitud – cuerpo</div><pre>${esc(x.cuerpoReq)}</pre>` : ''}</div>
  <div>${encRes ? `<div class="lbl">Respuesta – encabezados relevantes</div><pre>${esc(encRes)}</pre>` : ''}
  <div class="lbl">Respuesta – cuerpo</div><pre>${esc(x.cuerpoRes || '(vacío)')}</pre></div></div>
  <div>${x.pruebas.map((p) => `<span class="t ${p.ok ? 'tok' : 'terr'}">${p.ok ? '✓' : '✗'} ${esc(p.nombre)}</span>`).join('')}</div></div>`;
}

(async () => {
  fs.mkdirSync(salida, { recursive: true });
  // Reporte completo de htmlextra, con secretos ocultos.
  if (fs.existsSync(htmlextraPath)) {
    fs.writeFileSync(path.join(salida, 'reporte-newman.html'), ocultarTexto(fs.readFileSync(htmlextraPath, 'utf8')));
  }

  const st = run.stats;
  const total = ejecuciones.reduce((n, x) => n + x.pruebas.length, 0);
  const fallidas = ejecuciones.reduce((n, x) => n + x.pruebas.filter((p) => !p.ok).length, 0);
  const errores = st.requests.failed + st.prerequestScripts.failed + st.testScripts.failed;
  const filas = ejecuciones.map((x) => `<tr><td>${esc(x.carpeta)}</td><td>${esc(x.nombre)}</td><td><span class="m">${esc(x.metodo)}</span></td><td><span class="st s${String(x.codigo)[0]}">${esc(x.codigo)}</span></td><td>${x.codigo && x.pruebas.length && x.pruebas.every((p) => p.ok) ? '✓' : '✗'}</td></tr>`).join('');
  const paginas = [{ archivo: '00-resumen', html: pagina(`${titulo} – resumen`, `<h1>Evidencias ${esc(titulo)}</h1><p class="sub">Resumen de la ejecución de la colección de Postman</p>
    <div class="kpi"><div>Solicitudes<b>${st.requests.total}</b></div><div>Aserciones<b>${total}</b></div><div>Aserciones fallidas<b>${fallidas}</b></div><div>Errores de ejecución<b>${errores}</b></div></div>
    <div class="card"><table><tr><th>Carpeta</th><th>Solicitud</th><th>Método</th><th>Código</th><th>Prueba</th></tr>${filas}</table></div>${pie}`) }];

  carpetas.forEach((c, i) => {
    const xs = ejecuciones.filter((x) => x.carpeta === c);
    if (!xs.length) return;
    const nombre = `${String(i + 1).padStart(2, '0')}-${c.replace(/^\d+\.\s*/, '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')}`;
    paginas.push({ archivo: nombre, html: pagina(`${titulo} – ${c}`, `<h1>${esc(c)}</h1><p class="sub">Evidencias ${esc(titulo)}</p>${xs.map(tarjeta).join('')}${pie}`) });
  });

  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1000, height: 800 }, deviceScaleFactor: 2 });
  for (const p of paginas) {
    await page.setContent(p.html, { waitUntil: 'load' });
    await page.screenshot({ path: path.join(salida, `${p.archivo}.png`), fullPage: true });
    console.log('  ✓', `${p.archivo}.png`);
  }
  await browser.close();
})();
