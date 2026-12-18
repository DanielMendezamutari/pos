const { chromium } = require('playwright');
const fs = require('fs');
const B = 'http://127.0.0.1:8088/pos';
const ENV = '/Applications/XAMPP/xamppfiles/htdocs/pos/.env';
const Q = __dirname;
const res = [];
const ok = (c, n) => res.push(`${c ? 'OK   ' : 'FALLA'} ${n}`);
const original = fs.readFileSync(ENV, 'utf8');
const setEnv = (cambios) => {
  let t = original;
  for (const [k, v] of Object.entries(cambios)) t = t.replace(new RegExp(`^${k}=.*$`, 'm'), `${k}=${v}`);
  fs.writeFileSync(ENV, t);
};

(async () => {
  const browser = await chromium.launch();
  const p = await (await browser.newContext({ viewport: { width: 1366, height: 800 } })).newPage();
  try {
    await p.goto(B + '/');
    await p.fill('#usuario', 'QACAJERO');
    await p.fill('#txtPassword', 'QA2026');
    await p.click('#btn-login');
    await p.waitForTimeout(4000);
    ok(!/index/.test(p.url()) && !p.url().endsWith('/pos/'), `Login cajera local -> ${p.url()}`);

    await p.goto(B + '/pos', { waitUntil: 'domcontentloaded' });
    await p.waitForTimeout(2500);
    await p.screenshot({ path: Q + '/01-pos.png' });

    // Caso 1: modal normal (APP_ENV=local, BD ok)
    const t0 = Date.now();
    await p.evaluate(() => AbrirModalConteoInicial('', '6', '', '', ''));
    await p.waitForSelector('#contenido_modal_conteo form, #contenido_modal_conteo .alert', { timeout: 120000 });
    const seg = ((Date.now() - t0) / 1000).toFixed(1);
    const filas = await p.locator('#tabla_captura_conteo tbody tr').count();
    const txt1 = await p.locator('#contenido_modal_conteo').innerText();
    ok(filas > 0 && !/Fatal error|SQLSTATE/.test(txt1), `RF-03 Modal inventario carga con BD local: ${filas} filas en ${seg}s`);
    await p.screenshot({ path: Q + '/02-modal-ok.png' });
    await p.evaluate(() => $('#myModalConteoInicial').modal('hide'));
    await p.waitForTimeout(800);

    // Caso 2: producción + BD caída -> mensaje amigable con código, en el modal (AJAX 200)
    setEnv({ APP_ENV: 'production', DB_PORT: '3399' });
    let estado = 0;
    p.on('response', (r) => { if (r.url().includes('CargaModalConteoInicial')) estado = r.status(); });
    await p.evaluate(() => AbrirModalConteoInicial('', '6', '', '', ''));
    await p.waitForSelector('#contenido_modal_conteo .alert', { timeout: 60000 });
    const txt2 = await p.locator('#contenido_modal_conteo').innerText();
    await p.screenshot({ path: Q + '/03-modal-error.png' });
    const ref = (txt2.match(/Código: ([A-Z0-9]{8})/) || [])[1];
    ok(estado === 200, `D6 AJAX responde 200 (fue ${estado})`);
    ok(!!ref && /Ocurrió un problema/.test(txt2), `H2.E1 Mensaje amigable con código: "${txt2.trim().slice(0, 110)}"`);
    ok(!/SQLSTATE|\/Applications|\.php|PDOException|Stack/.test(txt2), 'H2.E1 Sin detalles técnicos en pantalla');

    // H2.E3 log con la misma ref y hora de Bolivia
    const logDir = '/Applications/XAMPP/xamppfiles/htdocs/pos/logs';
    const logs = fs.existsSync(logDir) ? fs.readdirSync(logDir).map((f) => fs.readFileSync(logDir + '/' + f, 'utf8')).join('') : '';
    const linea = logs.split('\n').find((l) => ref && l.includes(ref)) || '';
    ok(!!linea && /PDOException/.test(linea), `H2.E3 Log con la ref: ${linea.slice(0, 120)}`);
    const horaLog = (linea.match(/ (\d\d):\d\d:\d\d /) || [])[1];
    const horaBo = new Intl.DateTimeFormat('es', { timeZone: 'America/La_Paz', hour: '2-digit', hour12: false }).format(new Date());
    ok(horaLog === horaBo.padStart(2, '0'), `H2.E3 Hora del log en Bolivia (${horaLog} vs ${horaBo})`);

    // Página completa (no AJAX) con BD caída -> 500 y mensaje amigable
    const r = await p.goto(B + '/pos', { waitUntil: 'domcontentloaded' });
    const body = await p.locator('body').innerText();
    ok(r.status() === 500 && /Código: [A-Z0-9]{8}/.test(body) && !/SQLSTATE/.test(body), `D6 Página normal: ${r.status()} + mensaje amigable`);
    await p.screenshot({ path: Q + '/04-pagina-error.png' });
  } catch (e) {
    ok(false, 'Excepción del script: ' + e.message.split('\n')[0]);
  } finally {
    fs.writeFileSync(ENV, original);
    await browser.close();
    console.log(res.join('\n'));
    console.log(`\n${res.filter((x) => x.startsWith('OK')).length}/${res.length} OK`);
  }
})();
