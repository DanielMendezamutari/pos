// QA navegador · Spec 002 paso 1: modal liviano + conteo por sesión de caja (turno noche).
// Requiere: Apache XAMPP en 127.0.0.1:8088 (DocumentRoot htdocs), MySQL local con pos_joker, cuenta QACAJERO/QA2026.
// Uso: node qa002-paso1.js [carpeta-capturas]   (PW_CHROME=<ruta chrome-headless-shell> si hace falta)
// Datos: inserta 1 conteo de prueba y borra al final SOLO los conteos creados durante la corrida.
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');

const B = 'http://127.0.0.1:8088/pos';
const CAP = process.argv[2] || __dirname;
const MYSQL = '/Applications/XAMPP/xamppfiles/bin/mysql';
const SUC = 6, CAJA_NOCHE = 14, TURNO = 'ELITE NOCHE';
const sql = (q) => execFileSync(MYSQL, ['-uroot', 'pos_joker', '-N', '-B', '-e', q]).toString().trim();
const res = [];
const ok = (c, n) => res.push(`${c ? 'OK   ' : 'FALLA'} ${n}`);
const hoyBo = new Intl.DateTimeFormat('en-CA', { timeZone: 'America/La_Paz' }).format(new Date()); // AAAA-MM-DD

(async () => {
  const maxAntes = Number(sql('SELECT COALESCE(MAX(idconteo),0) FROM conteo_inicial_diario'));
  const [A1, A2] = sql(`SELECT a.codarqueo FROM arqueocaja a LEFT JOIN conteo_inicial_diario c ON c.codarqueo=a.codarqueo
    WHERE a.codcaja=${CAJA_NOCHE} AND c.idconteo IS NULL ORDER BY a.codarqueo DESC LIMIT 2`).split('\n').map(Number);
  // Turno de la noche anterior que contó pasada la medianoche (como ULTRA el 17/12 a las 00:10).
  sql(`INSERT INTO conteo_inicial_diario (codsucursal,codusuario,codarqueo,codcaja,turno,fechaconteo,total_productos,observaciones)
    VALUES (${SUC},18,${A1},${CAJA_NOCHE},'${TURNO}','${hoyBo} 00:10:00',0,'QA002 noche anterior')`);
  const productosSuc = Number(sql(`SELECT COUNT(*) FROM productos WHERE codsucursal=${SUC}`));

  const browser = await chromium.launch(process.env.PW_CHROME ? { executablePath: process.env.PW_CHROME } : {});
  const p = await (await browser.newContext({ viewport: { width: 1366, height: 800 } })).newPage();
  const abrir = async (args) => {
    const t0 = Date.now();
    const r = p.waitForResponse((x) => x.url().includes('CargaModalConteoInicial'), { timeout: 120000 });
    await p.evaluate((a) => AbrirModalConteoInicial(...a), args);
    await r;
    await p.waitForSelector('#contenido_modal_conteo form, #contenido_modal_conteo .alert', { timeout: 120000 });
    const seg = (Date.now() - t0) / 1000;
    const txt = await p.locator('#contenido_modal_conteo').innerText();
    return { seg, txt, filas: await p.locator('#tabla_captura_conteo tbody tr.fila-producto-conteo').count() };
  };
  const cerrar = async () => { await p.evaluate(() => $('#myModalConteoInicial').modal('hide')); await p.waitForTimeout(700); };

  try {
    await p.goto(B + '/');
    await p.fill('#usuario', 'QACAJERO');
    await p.fill('#txtPassword', 'QA2026');
    await p.click('#btn-login');
    await p.waitForTimeout(3000);
    await p.goto(B + '/pos', { waitUntil: 'domcontentloaded' });
    await p.waitForTimeout(2000);

    // H1 + E4: sin arqueo ni turno -> formulario rápido (antes: el conteo de "hoy" de la sucursal lo bloqueaba).
    let m = await abrir(['', String(SUC), '', '', '']);
    ok(m.filas === productosSuc && !/Ya Registrado/i.test(m.txt), `H1/E4 Modal sin caja muestra formulario: ${m.filas}/${productosSuc} productos`);
    ok(m.seg < 1, `H1 Modal abre en < 1 s (${m.seg.toFixed(2)} s)`);
    ok(!/Fatal error|SQLSTATE|Warning/.test(m.txt), 'H1 Sin errores técnicos en el modal');
    await p.screenshot({ path: CAP + '/qa002-01-modal-rapido.png' });
    await cerrar();

    // E1: turno noche con caja nueva (A2) y conteo del mismo turno a las 00:10 de hoy -> puede contar.
    m = await abrir(['', String(SUC), String(A2), String(CAJA_NOCHE), TURNO]);
    ok(m.filas === productosSuc && !/Ya Registrado/i.test(m.txt), `E1 Turno noche con caja nueva puede contar (antes: "ya registrado")`);
    await p.screenshot({ path: CAP + '/qa002-02-noche-puede-contar.png' });

    // E5: guardar por el botón real; el guardado aplica la misma regla.
    await p.locator('#tabla_captura_conteo input.input-conteo-cajero').first().fill('5');
    const guardado = p.waitForResponse((x) => x.url().includes('GuardarConteoInicialCajero'), { timeout: 60000 });
    await p.click('#btn_guardar_conteo_cajero');
    // SweetAlert v1 anima la entrada: un clic antes de que termine no dispara el guardado.
    await p.locator('.sweet-alert button.confirm').waitFor({ state: 'visible' });
    await p.waitForTimeout(800);
    await p.click('.sweet-alert button.confirm');
    const json = await (await guardado).json();
    ok(json.status === 1 && /registrado exitosamente/i.test(json.msg || ''), `E5 Guardado acepta el conteo nuevo: "${json.msg}"`);
    await p.waitForTimeout(1200);
    await p.screenshot({ path: CAP + '/qa002-03-guardado.png' });
    await p.evaluate(() => { try { swal.close(); } catch (e) {} });

    const fila = sql(`SELECT codarqueo, codcaja, turno FROM conteo_inicial_diario WHERE idconteo > ${maxAntes} AND observaciones <> 'QA002 noche anterior' ORDER BY idconteo DESC LIMIT 1`).split('\t');
    ok(Number(fila[0]) === A2 && Number(fila[1]) === CAJA_NOCHE && fila[2] === TURNO, `E5 Conteo guardado con arqueo ${fila[0]}, caja ${fila[1]}, ${fila[2]}`);

    // E2: el mismo arqueo no cuenta dos veces.
    m = await abrir(['', String(SUC), String(A2), String(CAJA_NOCHE), TURNO]);
    ok(/Ya Registrado/i.test(m.txt), 'E2 Mismo arqueo: muestra "Ya Registrado"');
    await p.screenshot({ path: CAP + '/qa002-04-mismo-arqueo.png' });
    await cerrar();

    // E2: el arqueo de la noche anterior sigue mostrando su propio conteo.
    m = await abrir(['', String(SUC), String(A1), String(CAJA_NOCHE), TURNO]);
    ok(/Ya Registrado/i.test(m.txt), 'E2 Arqueo de la noche anterior: muestra su conteo');
    await cerrar();
  } catch (e) {
    ok(false, 'Excepción del script: ' + e.message.split('\n')[0]);
    await p.screenshot({ path: CAP + '/qa002-99-error.png' }).catch(() => {});
  } finally {
    await browser.close();
    const ids = sql(`SELECT GROUP_CONCAT(idconteo) FROM conteo_inicial_diario WHERE idconteo > ${maxAntes}`);
    if (ids && ids !== 'NULL') {
      sql(`DELETE FROM detalle_conteo_inicial WHERE idconteo IN (${ids}); DELETE FROM conteo_inicial_diario WHERE idconteo IN (${ids});`);
    }
    console.log(res.join('\n'));
    console.log(`\n${res.filter((x) => x.startsWith('OK')).length}/${res.length} OK · datos de prueba borrados: ${ids || 'ninguno'}`);
  }
})();
