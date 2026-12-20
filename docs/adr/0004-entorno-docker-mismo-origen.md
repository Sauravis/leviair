# ADR 0004 · Entorno Docker con Nginx como origen único

- **Estado:** aceptada
- **Fecha:** 2026-12-20

## Contexto

Las sesiones con cookie y la protección CSRF funcionan mejor con un único origen. Además, el entorno de desarrollo debe parecerse lo más posible al de producción.

## Decisión

- **Nginx es el único punto de entrada**, también en desarrollo:
  - `/api/` → PHP-FPM (`fastcgi_pass`), siempre hacia `public/index.php`;
  - `/` → servidor de desarrollo de Vite, con el WebSocket de HMR (`Upgrade`). En producción, la fase 7 servirá aquí el build estático.
- Nginx resuelve `php` y `node` en cada petición con el DNS interno de Docker (`resolver 127.0.0.11`), así que sigue funcionando aunque esos contenedores se recreen.
- Cabeceras de seguridad en Nginx (`nosniff`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`), incluidas en cada `location`. La CSP de la API es `default-src 'none'`. La CSP de la SPA en desarrollo permite `unsafe-inline` y WebSocket por necesidad de Vite; la versión estricta se definirá en la fase 7.
- **Imagen PHP propia** (`docker/php/Dockerfile`, multietapa):
  - `base`: PHP 8.4 FPM Alpine con `pdo_mysql`, `intl` y `opcache`;
  - `dev`: añade Composer, pcov (cobertura) y un *entrypoint* que instala `vendor/` si falta.
  - `clear_env = no` en el pool de FPM, para que PHP lea las variables de entorno del contenedor.
- **MySQL 8.4 (LTS)**: la configuración va como argumentos de `command` y no como `my.cnf` montado, porque MySQL ignora los archivos con permisos de escritura global, que es lo que ocurre en los montajes de Windows. Un script de inicialización crea `leviair_test`.
- **Node 22**: `node_modules` vive en un volumen (mejor rendimiento en Windows) y solo se reinstala cuando cambia `package-lock.json`. Vite usa polling cuando `VITE_USE_POLLING=true`.
- Puertos publicados **solo en 127.0.0.1**.
- **Redis y el worker no se incluyen todavía.** El worker entrará en la fase 3 (comprobación de SLA). Redis entrará cuando haya una necesidad concreta (colas, sesiones compartidas o caché), y cada incorporación tendrá su propio ADR.

## Consecuencias

- Las cookies, el CSRF y las rutas se comportan igual en desarrollo y en producción.
- Arrancar por primera vez lleva unos minutos (instalación de dependencias); los arranques siguientes son rápidos.
- La configuración de producción (`docker-compose.prod.yml`, HTTPS, CSP estricta y build estático) queda para la fase 7.
