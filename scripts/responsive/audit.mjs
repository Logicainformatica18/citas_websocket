// Auditoría responsive y capturas. Uso:
//   node scripts/responsive/audit.mjs [--out=carpeta] [--widths=390,768,1280,1920] [--only=nombre,nombre] [--main-shots=docs/responsive/capturas/antes]
// Verificación (sale con código 1 si alguna página tiene scroll horizontal o errores de consola):
//   node scripts/responsive/audit.mjs --check [--widths=360,390,430,768,1024,1280,1440,1920,2560] --shots=no
//   Errores ignorados por defecto: WebSocket a localhost:8080 (Reverb apagado en local). Otro patrón: RESP_IGNORE=regex.
// Variables: RESP_BASE (por defecto http://citas_websocket.test), RESP_CHANNEL (chrome | msedge | vacío = chromium de Playwright).
// Solo local: la sesión la crea scripts/responsive/session-cookie.php (APP_ENV=local).
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { chromium } from '@playwright/test';
import { measure } from './measure.mjs';
import { AUDIT_WIDTHS, PAGES } from './pages.mjs';

const args = Object.fromEntries(process.argv.slice(2).map((a) => a.replace(/^--/, '').split('=')));
const BASE = process.env.RESP_BASE || 'http://citas_websocket.test';
const OUT = args.out || 'storage/app/responsive/audit';
const widths = args.widths ? args.widths.split(',').map(Number) : AUDIT_WIDTHS;
const only = args.only ? args.only.split(',') : null;
const mainShots = args['main-shots'] || null;
const SHOT = args.shots !== 'no';
const CHECK = 'check' in args;
const IGNORE = new RegExp(process.env.RESP_IGNORE || 'WebSocket connection to .ws://localhost:8080');
fs.mkdirSync(OUT, { recursive: true });

export function authState(file) {
    // shell: en Windows, php de Herd es un .bat
    execFileSync(process.env.RESP_PHP || 'php', ['scripts/responsive/session-cookie.php', `"${file}"`], { stdio: ['ignore', 'ignore', 'inherit'], shell: true });
    const st = JSON.parse(fs.readFileSync(file, 'utf8'));
    const u = new URL(BASE);
    st.cookies = st.cookies.map((c) => ({ ...c, domain: u.hostname, secure: u.protocol === 'https:' }));
    fs.writeFileSync(file, JSON.stringify(st));
    return file;
}

async function settle(page) {
    await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
    await page.waitForTimeout(1200);
}

const browser = await chromium.launch({ channel: process.env.RESP_CHANNEL ?? 'chrome' });
const state = authState(path.join(OUT, 'auth.json'));
const results = [];
for (const p of PAGES.filter((x) => !only || only.includes(x.name))) {
    for (const w of widths) {
        const ctx = await browser.newContext({
            viewport: { width: w, height: w < 768 ? 844 : w < 1280 ? 1024 : 1000 },
            storageState: p.guest ? undefined : state,
            hasTouch: w < 1280, isMobile: w < 768, deviceScaleFactor: 1,
        });
        const page = await ctx.newPage();
        const errors = [];
        page.on('console', (m) => m.type() === 'error' && errors.push(m.text().slice(0, 200)));
        page.on('pageerror', (e) => errors.push('pageerror: ' + e.message.slice(0, 200)));
        let status = 0;
        try {
            const res = await page.goto(BASE + p.path, { waitUntil: 'load', timeout: 60000 });
            status = res ? res.status() : 0;
            await settle(page);
            const finalPath = new URL(page.url()).pathname;
            const m = await page.evaluate(measure, { checkTargets: w < 1280, width: w });
            if (SHOT) await page.screenshot({ path: path.join(OUT, `${p.name}-${w}.jpg`), fullPage: true, type: 'jpeg', quality: 60 });
            results.push({ ...p, w, status, finalPath, errors, ...m });
            console.log(`${p.name} @${w}: ${status} ${finalPath} overflow=${m.overflowPage} offenders=${m.offenders.length} small=${m.smallCount} errores=${errors.length}`);
        } catch (e) {
            results.push({ ...p, w, status, errors: [...errors, 'fallo: ' + e.message.slice(0, 200)] });
            console.log(`${p.name} @${w}: FALLO ${e.message.slice(0, 120)}`);
        }
        await ctx.close();
    }
}

// Capturas de las 5 páginas principales (390, 768 y 1440), PNG para docs/responsive/capturas/
if (mainShots) {
    fs.mkdirSync(mainShots, { recursive: true });
    for (const p of PAGES.filter((x) => x.main)) {
        for (const [w, h] of [[390, 844], [768, 1024], [1440, 900]]) {
            const ctx = await browser.newContext({ viewport: { width: w, height: h }, storageState: state, hasTouch: w < 1280, isMobile: w < 768 });
            const page = await ctx.newPage();
            await page.goto(BASE + p.path, { waitUntil: 'load', timeout: 60000 });
            await settle(page);
            await page.screenshot({ path: path.join(mainShots, `${p.name}-${w}.jpg`), fullPage: true, type: 'jpeg', quality: 70 });
            await ctx.close();
            console.log(`captura ${p.name}-${w}`);
        }
    }
}
await browser.close();
fs.writeFileSync(path.join(OUT, 'results.json'), JSON.stringify(results, null, 1));
console.log('Resultados en', path.join(OUT, 'results.json'));

if (CHECK) {
    const fails = [];
    for (const r of results) {
        if (r.overflowPage > 0) fails.push(`${r.path} @${r.w}: scroll horizontal de página (+${r.overflowPage} px; ${r.offenders?.[0]?.el ?? ''})`);
        for (const e of (r.errors || []).filter((e) => !IGNORE.test(e))) fails.push(`${r.path} @${r.w}: consola: ${e}`);
    }
    if (fails.length) {
        console.error(`\nVERIFICACIÓN FALLIDA (${fails.length}):\n- ` + fails.join('\n- '));
        process.exit(1);
    }
    console.log(`\nVerificación correcta: ${results.length} combinaciones página × ancho sin scroll horizontal ni errores de consola.`);
}
