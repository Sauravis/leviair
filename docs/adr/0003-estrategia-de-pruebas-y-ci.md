# ADR 0003 · Estrategia de pruebas y CI desde la fase 0

- **Estado:** aceptada
- **Fecha:** 2026-12-20

## Contexto

Cada fase debe quedar funcional, probada y documentada antes de avanzar. Las pruebas no pueden dejarse para el final.

## Decisión

### Niveles

| Nivel | Herramienta | Desde |
|---|---|---|
| Unitarias (backend) | PHPUnit 12 | Fase 0 |
| Integración con MySQL real | PHPUnit, sobre `leviair_test` | Fase 0 |
| API en proceso (PSR-7, sin servidor) | PHPUnit con `Kernel::create()` | Fase 0 |
| Componentes (frontend) | Vitest, Testing Library y MSW | Fase 0 |
| End-to-end | Playwright | **Fase 1** |
| Estático | PHPStan 8, PHP-CS-Fixer, `tsc` estricto, ESLint | Fase 0 |

### Playwright (a partir de la fase 1): configuración sencilla y estable

- Paquete `@playwright/test` en `frontend/`, con las pruebas en `frontend/e2e/`.
- **Solo Chromium** al principio; Firefox y WebKit se valorarán en la fase 7.
- Se ejecuta contra el **entorno Docker real** (`http://localhost:8080`), con Nginx, la API y MySQL de verdad.
- `workers: 1` y `fullyParallel: false`, para evitar interferencias en la base de datos compartida.
- `retries: 2` en la CI y `0` en local. `trace: 'on-first-retry'` y capturas solo en los fallos.
- Antes de la batería, un `globalSetup` reinicia los datos con semillas deterministas (comando de consola en el contenedor PHP).
- Sin esperas fijas (`waitForTimeout`): solo localizadores accesibles (`getByRole`, `getByLabel`) y aserciones con reintento automático.
- Primeros flujos: inicio de sesión correcto e incorrecto, cierre de sesión y acceso denegado según el rol.

### CI (GitHub Actions)

- **backend:** `composer validate`, `audit`, estilo, PHPStan y PHPUnit con cobertura sobre un servicio MySQL 8.4, más las migraciones.
- **frontend:** `npm ci`, `audit` (nivel alto), tipos, lint, Vitest y build.
- **docker:** levanta el entorno completo y comprueba la API y la SPA a través de Nginx; ejecuta además las pruebas dentro del contenedor.
- Las pruebas end-to-end con Playwright se añadirán como un paso del job `docker` en la fase 1.

### Cobertura

- Mínimo del 80 % de líneas en `Service/` y `Domain/` a partir de la fase 1.
- No se exige cobertura global, para no incentivar pruebas vacías.

## Consecuencias

- Las pruebas de integración y de API necesitan MySQL. En local, el contenedor `mysql`; en la CI, un servicio.
- `APP_ENV=testing` fuerza el uso de `DB_TEST_DATABASE`, lo que impide borrar datos de desarrollo por error.
