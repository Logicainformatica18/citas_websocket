// Mediciones responsive dentro de la página (se ejecuta con page.evaluate). Devuelve datos crudos; el reporte decide.
export function measure({ checkTargets, width }) {
    // Ancho configurado: con isMobile el navegador ensancha innerWidth hasta el contenido (zoom de alejamiento en el celular)
    const vw = width || window.innerWidth;
    const visible = (el) => {
        const r = el.getBoundingClientRect();
        if (r.width === 0 || r.height === 0) return false;
        const s = getComputedStyle(el);
        return s.visibility !== 'hidden' && s.display !== 'none' && Number(s.opacity) > 0.05;
    };
    const label = (el) => {
        const cls = (typeof el.className === 'string' ? el.className : el.getAttribute('class') || '')
            .split(/\s+/).filter(Boolean).slice(0, 4).join('.');
        const txt = (el.innerText || el.getAttribute('aria-label') || el.getAttribute('title') || el.getAttribute('placeholder') || '')
            .replace(/\s+/g, ' ').trim().slice(0, 50);
        return `${el.tagName.toLowerCase()}${cls ? '.' + cls : ''}${txt ? ` «${txt}»` : ''}`;
    };
    // ¿Lo recorta un ancestro con overflow distinto de visible que sí cabe en la pantalla?
    const clipped = (el) => {
        for (let p = el.parentElement; p && p !== document.body; p = p.parentElement) {
            const ox = getComputedStyle(p).overflowX;
            if (ox !== 'visible') {
                const r = p.getBoundingClientRect();
                return r.right <= vw + 1;
            }
        }
        return false;
    };

    const overflowPage = Math.max(document.documentElement.scrollWidth, document.body.scrollWidth) - vw;

    const offenders = [];
    const all = document.querySelectorAll('body *');
    const offSet = new Set();
    for (const el of all) {
        if (['SCRIPT', 'STYLE', 'NOSCRIPT'].includes(el.tagName) || (el.closest('svg') && el.tagName.toLowerCase() !== 'svg')) continue;
        if (el.closest('.sr-only, [aria-hidden=true]')) continue;
        const r = el.getBoundingClientRect();
        if (r.right <= vw + 1 || r.width === 0) continue;
        if (getComputedStyle(el).position === 'fixed' && r.left >= vw) continue; // paneles ocultos fuera de pantalla
        if (!visible(el) || clipped(el)) continue;
        offSet.add(el);
    }
    for (const el of offSet) {
        if (el.parentElement && offSet.has(el.parentElement)) continue;
        offenders.push({ el: label(el), right: Math.round(el.getBoundingClientRect().right), w: Math.round(el.getBoundingClientRect().width) });
    }

    // Tablas más anchas que su contenedor visible
    const tables = [];
    for (const t of document.querySelectorAll('table')) {
        if (!visible(t)) continue;
        const r = t.getBoundingClientRect();
        let scroller = null;
        for (let p = t.parentElement; p && p !== document.body; p = p.parentElement) {
            const ox = getComputedStyle(p).overflowX;
            if (ox === 'auto' || ox === 'scroll') { scroller = p; break; }
        }
        const cols = t.querySelectorAll('thead th').length || (t.rows[0] ? t.rows[0].cells.length : 0);
        tables.push({
            cols, w: Math.round(r.width), scroll: !!scroller, overflowsViewport: r.right > vw + 1 && !clipped(t),
            head: [...t.querySelectorAll('thead th')].slice(0, 3).map((th) => th.innerText.trim().slice(0, 20)).join(' | '),
        });
    }

    // Gráficos (canvas / svg grandes) más anchos que la pantalla o su contenedor
    const charts = [];
    for (const c of document.querySelectorAll('canvas, svg.recharts-surface, .leaflet-container')) {
        if (!visible(c)) continue;
        const r = c.getBoundingClientRect();
        const pr = c.parentElement.getBoundingClientRect();
        if (r.right > vw + 1 || r.width > pr.width + 2) charts.push({ el: label(c), w: Math.round(r.width), parent: Math.round(pr.width) });
    }

    // Texto recortado sin "…" (overflow oculto con contenido más ancho)
    const cut = [];
    for (const el of all) {
        if (el.closest('.sr-only, svg') || !el.childNodes.length || ![...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim())) continue;
        const s = getComputedStyle(el);
        if (s.overflowX === 'visible' && s.overflow === 'visible') continue;
        if (el.scrollWidth > el.clientWidth + 2 && s.textOverflow !== 'ellipsis' && visible(el)) cut.push(label(el));
        if (cut.length > 30) break;
    }

    // Objetivos táctiles menores de 44 × 44
    let small = [];
    if (checkTargets) {
        const seen = new Set();
        for (const el of document.querySelectorAll('a[href], button, [role=button], [role=tab], [role=checkbox], [role=switch], input:not([type=hidden]), select')) {
            // inputs ocultos (sr-only) de interruptores: el objetivo real es su label
            if (el.closest('.sr-only')) continue;
            if (!visible(el)) continue;
            const r = el.getBoundingClientRect();
            if (r.right < 0 || r.left > vw) continue;
            if (r.width >= 44 && r.height >= 44) continue;
            // área de toque ampliada con ::after (posición absoluta e inset negativo) en el propio elemento o en su label
            const hit = (node) => {
                const box = node.getBoundingClientRect();
                const a = getComputedStyle(node, '::after');
                if (a.content === 'none' || a.position !== 'absolute') return [box.width, box.height];
                const n = (v) => Math.min(0, parseFloat(v) || 0);
                return [box.width - n(a.left) - n(a.right), box.height - n(a.top) - n(a.bottom)];
            };
            const holder = el.closest('label') || el;
            const [hw, hh] = hit(holder);
            if (hw >= 44 && hh >= 44) continue;
            // inputs de texto: solo cuenta la altura
            if (['INPUT', 'SELECT'].includes(el.tagName) && !['checkbox', 'radio'].includes(el.type) && r.height >= 40) continue;
            const key = label(el);
            if (seen.has(key)) continue;
            seen.add(key);
            small.push(`${key} (${Math.round(r.width)}×${Math.round(r.height)})`);
        }
    }

    // Menú lateral visible ocupando la pantalla en celular
    const sidebar = document.querySelector('[data-slot=sidebar], [data-sidebar=sidebar]');
    const sidebarW = sidebar && visible(sidebar) ? Math.round(sidebar.getBoundingClientRect().width) : 0;

    return { vw, overflowPage, offenders: offenders.slice(0, 15), tables, charts, cut: cut.slice(0, 15), small, smallCount: small.length, sidebarW, title: document.title };
}
