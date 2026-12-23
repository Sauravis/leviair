// Genera las imágenes de presentación del README a partir de las capturas reales (docs/capturas).
// Las capturas se toman con los datos de app:demo-reset; este script solo las enmarca y compone (cabecera, portada,
// galería y diagrama de arquitectura). Se ejecuta con la imagen de Playwright y los node_modules del contenedor node:
//
//   docker run --rm -v "$PWD/docs:/docs" -v leviair_node_modules:/node_modules:ro -w /docs \
//     mcr.microsoft.com/playwright:v1.66.1-noble node presentacion/generar.mjs /docs/capturas /docs/presentacion
//
// En Git Bash, antepón MSYS_NO_PATHCONV=1.
import { readFileSync } from 'node:fs';
import { chromium } from '@playwright/test';

const [SRC, OUT] = process.argv.slice(2);
const img = (name) => `data:image/png;base64,${readFileSync(`${SRC}/${name}.png`).toString('base64')}`;

const BLUE = '#1d4ed8';
const FONT = `'Segoe UI', 'Liberation Sans', 'DejaVu Sans', Arial, sans-serif`;
const LOGO = (size, bg = BLUE, fg = '#fff') =>
  `<svg width="${size}" height="${size}" viewBox="0 0 32 32"><rect width="32" height="32" rx="7" fill="${bg}"/><path d="M10 8v16h12" fill="none" stroke="${fg}" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/></svg>`;

const BASE_CSS = `*{box-sizing:border-box;margin:0;padding:0}html,body{background:transparent;font-family:${FONT}}`;

// Ventana de navegador con la captura recortada a 16:10.
const browserFrame = (name, url, { width = 1120, position = 'top', shadow = true } = {}) => `
  <div style="width:${width}px;border-radius:14px;overflow:hidden;background:#fff;border:1px solid #cbd5e1;
    ${shadow ? 'box-shadow:0 24px 60px -12px rgba(15,23,42,.35),0 8px 20px -8px rgba(15,23,42,.2);' : ''}">
    <div style="height:42px;background:#f1f5f9;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;gap:8px;padding:0 16px">
      <span style="width:12px;height:12px;border-radius:50%;background:#f87171"></span>
      <span style="width:12px;height:12px;border-radius:50%;background:#fbbf24"></span>
      <span style="width:12px;height:12px;border-radius:50%;background:#34d399"></span>
      <span style="margin-left:18px;flex:1;max-width:520px;height:26px;border-radius:13px;background:#fff;border:1px solid #e2e8f0;
        font-size:13px;color:#64748b;display:flex;align-items:center;padding:0 14px">localhost:8080${url}</span>
    </div>
    <div style="width:100%;aspect-ratio:16/10;background:url(${img(name)}) ${position} center/100% auto no-repeat;background-position:center ${position}"></div>
  </div>`;

// Teléfono con la captura móvil (390×844 a 2x).
const phoneFrame = (name, { scale = 1, shadow = true } = {}) => `
  <div style="width:${414 * scale}px;padding:${12 * scale}px;border-radius:${56 * scale}px;background:#0f172a;
    ${shadow ? 'box-shadow:0 30px 60px -15px rgba(15,23,42,.55);' : ''}">
    <div style="width:100%;aspect-ratio:390/844;border-radius:${44 * scale}px;background:url(${img(name)}) top center/100% auto no-repeat"></div>
  </div>`;

const browser = await chromium.launch({ args: ['--lang=es-ES'] });

async function render(file, html, { width, height, scale = 1 }) {
  const page = await browser.newPage({ viewport: { width, height }, deviceScaleFactor: scale });
  await page.setContent(`<!doctype html><html lang="es"><head><meta charset="utf-8"><style>${BASE_CSS}</style></head><body>${html}</body></html>`);
  await page.evaluate(() => document.fonts.ready);
  await page.screenshot({ path: `${OUT}/${file}.png`, omitBackground: true, clip: { x: 0, y: 0, width, height } });
  await page.close();
  console.log('ok', file);
}

// --- Cabecera -------------------------------------------------------------------------------------------------------
const chip = (text) =>
  `<span style="font-size:19px;color:#dbeafe;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.18);
    border-radius:999px;padding:8px 18px;white-space:nowrap">${text}</span>`;
const sla = (label, dot, bg, color, value) => `
  <div style="display:flex;align-items:center;justify-content:space-between;background:#fff;border-radius:12px;padding:14px 18px">
    <span style="font-size:18px;color:#0f172a">${value}</span>
    <span style="font-size:15px;color:${color};background:${bg};border-radius:999px;padding:4px 12px;display:flex;align-items:center;gap:6px">
      <span style="width:7px;height:7px;border-radius:50%;background:${dot}"></span>${label}</span>
  </div>`;

await render(
  'cabecera',
  `<div style="width:1280px;height:340px;border-radius:24px;overflow:hidden;position:relative;
      background:radial-gradient(circle at 85% 20%,rgba(96,165,250,.35),transparent 45%),linear-gradient(120deg,#0b1437 0%,#13286e 55%,${BLUE} 100%)">
    
    <div style="position:absolute;left:64px;top:58px;right:440px">
      <div style="display:flex;align-items:center;gap:22px">
        ${LOGO(84, '#fff', BLUE)}
        <div>
          <div style="font-size:66px;font-weight:700;color:#fff;letter-spacing:2px;line-height:1">LEVIAIR</div>
          <div style="font-size:20px;color:#93c5fd;letter-spacing:5px;margin-top:8px">IT SERVICE MANAGEMENT</div>
        </div>
      </div>
      <div style="font-size:25px;color:#e2e8f0;margin-top:30px;line-height:1.35">Incidencias, SLA, inventario y auditoría<br>en una sola plataforma web</div>
      <div style="display:flex;gap:10px;margin-top:24px;flex-wrap:wrap">${chip('Autoservicio')}${chip('Bandejas con SLA')}${chip('Inventario')}${chip('Auditoría protegida')}</div>
    </div>
    <div style="position:absolute;right:64px;top:62px;width:350px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);
        border-radius:18px;padding:18px;display:flex;flex-direction:column;gap:10px">
      <div style="font-size:15px;color:#bfdbfe;letter-spacing:2px;margin:2px 4px 4px">ESTADO DEL SLA</div>
      ${sla('En plazo', '#22c55e', '#dcfce7', '#15803d', 'INC-000037')}
      ${sla('En riesgo', '#f59e0b', '#fef3c7', '#b45309', 'INC-000035')}
      ${sla('Incumplido', '#ef4444', '#fee2e2', '#b91c1c', 'SOL-000032')}
    </div>
  </div>`,
  { width: 1280, height: 340, scale: 1.5 },
);

// --- Portada: escritorio + móvil -------------------------------------------------------------------------------------
await render(
  'portada',
  `<div style="width:1600px;height:900px;border-radius:28px;overflow:hidden;position:relative;
      background:radial-gradient(circle at 15% 10%,#dbeafe,transparent 55%),linear-gradient(160deg,#eff6ff 0%,#e0e7ff 100%)">
    <div style="position:absolute;left:70px;top:70px">${browserFrame('inicio-supervisor-escritorio', '/', { width: 1200 })}</div>
    <div style="position:absolute;right:70px;top:118px">${phoneFrame('bandejas-movil', { scale: 0.8 })}</div>
  </div>`,
  { width: 1600, height: 900 },
);

// --- Galería ----------------------------------------------------------------------------------------------------------
const DESKTOP = [
  ['bandejas-escritorio', '/tickets', 'top'],
  ['ficha-sla-escritorio', '/tickets/32', 'top'],
  ['alta-ticket-escritorio', '/tickets/nuevo', 'bottom'],
  ['politicas-sla-escritorio', '/sla', 'top'],
  ['inventario-escritorio', '/activos', 'top'],
  ['auditoria-escritorio', '/auditoria?modulo=ticket', 'top'],
  ['notificaciones-escritorio', '/notificaciones', 'top'],
  ['inicio-supervisor-escritorio', '/', 'top'],
];
for (const [name, url, position] of DESKTOP) {
  await render(`galeria-${name}`, `<div style="padding:24px 28px 40px">${browserFrame(name, url, { width: 1120, position })}</div>`, {
    width: 1176,
    height: 24 + 44 + 700 + 40 + 2,
  });
}
for (const name of ['bandejas-movil', 'ficha-usuario-movil']) {
  await render(`galeria-${name}`, `<div style="padding:20px 24px 40px">${phoneFrame(name, { scale: 0.9 })}</div>`, {
    width: Math.round(414 * 0.9) + 48,
    height: Math.round((414 * 0.9 - 24 * 0.9) * (844 / 390) + 24 * 0.9) + 60,
    scale: 2,
  });
}

// --- Arquitectura -----------------------------------------------------------------------------------------------------
const box = (title, lines, { bg = '#fff', border = '#cbd5e1', accent = BLUE, w = 300 } = {}) => `
  <div style="width:${w}px;background:${bg};border:2px solid ${border};border-radius:16px;padding:18px 20px">
    <div style="font-size:24px;font-weight:700;color:${accent}">${title}</div>
    ${lines.map((l) => `<div style="font-size:18px;color:#334155;margin-top:6px;line-height:1.3">${l}</div>`).join('')}
  </div>`;
const arrow = (label, w = 110, left = false) => `
  <div style="width:${w}px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:4px">
    <div style="font-size:15px;color:#64748b;text-align:center;line-height:1.2">${label}</div>
    <svg width="${w}" height="16" viewBox="0 0 ${w} 16" style="${left ? 'transform:scaleX(-1)' : ''}"><line x1="2" y1="8" x2="${w - 12}" y2="8" stroke="#64748b" stroke-width="2.5"/>
      <path d="M${w - 14} 2 L${w - 2} 8 L${w - 14} 14 z" fill="#64748b"/></svg>
  </div>`;
const down = (label) => `
  <div style="display:flex;align-items:center;gap:10px;height:64px;padding-left:136px">
    <svg width="16" height="60" viewBox="0 0 16 60"><line x1="8" y1="2" x2="8" y2="48" stroke="#64748b" stroke-width="2.5"/><path d="M2 46 L8 58 L14 46 z" fill="#64748b"/></svg>
    <span style="font-size:15px;color:#64748b">${label}</span>
  </div>`;

await render(
  'arquitectura',
  `<div style="width:1600px;height:610px;border-radius:24px;background:#f8fafc;border:1px solid #e2e8f0;padding:44px 48px;position:relative">
    <div style="font-size:15px;letter-spacing:3px;color:#64748b">DOCKER COMPOSE · TODO EN 127.0.0.1</div>
    <div style="display:flex;align-items:stretch;margin-top:22px">
      ${box('Navegador', ['SPA React 19 + TypeScript', 'TanStack Query · Zod', 'Tailwind CSS v4'], { w: 290 })}
      ${arrow('mismo origen<br>cookie + CSRF', 150)}
      ${box('Nginx', ['Punto de entrada único', '<code>/</code> → Vite', '<code>/api/v1</code> → PHP-FPM'], { w: 270 })}
      ${arrow('FastCGI', 110)}
      <div style="width:640px;background:#eff6ff;border:2px solid #93c5fd;border-radius:16px;padding:18px 20px">
        <div style="font-size:24px;font-weight:700;color:${BLUE}">API REST · PHP 8.4 + Slim 4</div>
        <div style="display:flex;gap:8px;margin-top:14px">
          ${['Controller', 'Service', 'Repository', 'Domain']
            .map((c) => `<div style="flex:1;text-align:center;background:#fff;border:1px solid #bfdbfe;border-radius:10px;padding:10px 4px;font-size:18px;color:#1e3a8a">${c}</div>`)
            .join('<div style="align-self:center;color:#64748b;font-size:20px">→</div>')}
        </div>
        <div style="font-size:17px;color:#334155;margin-top:12px">PHP-DI · SQL explícito con PDO · sesiones PHP · autorización por permisos</div>
      </div>
    </div>
    <div style="display:flex;margin-top:30px;gap:0">
      <div style="width:290px"></div><div style="width:150px"></div><div style="width:270px"></div><div style="width:110px"></div>
      <div style="width:640px;display:flex;justify-content:center">
        <svg width="16" height="60" viewBox="0 0 16 60"><line x1="8" y1="2" x2="8" y2="48" stroke="#64748b" stroke-width="2.5"/><path d="M2 46 L8 58 L14 46 z" fill="#64748b"/></svg>
        <span style="font-size:15px;color:#64748b;margin:20px 0 0 10px">cuenta de la aplicación (solo DML)</span>
      </div>
    </div>
    <div style="display:flex;align-items:stretch;margin-top:12px">
      ${box('Mailpit', ['Captura el correo', 'en desarrollo', '<span style="color:#64748b">localhost:8025</span>'], { w: 290, border: '#e2e8f0' })}
      ${arrow('SMTP', 150, true)}
      ${box('Worker', ['<code>app:worker</code>: cola de correo', 'Vigilancia del SLA', 'Cierre automático y retención'], { w: 270, border: '#c4b5fd', accent: '#6d28d9' })}
      ${arrow('cola<br>SKIP LOCKED', 110)}
      ${box('MySQL 8.4', ['Una cuenta por responsabilidad: propietaria, aplicación y retención', '<b style="color:#b91c1c">audit_logs</b> protegida con triggers'], { w: 640, border: '#fcd34d', accent: '#b45309', bg: '#fffbeb' })}
    </div>
  </div>`,
  { width: 1600, height: 610 },
);

await browser.close();
