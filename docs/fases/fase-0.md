# Fase 0 · Base

- **Versión:** 0.1.0
- **Estado:** completada en local. Pendiente de PR, ejecución de la CI en GitHub y etiqueta `v0.1.0`.

## Alcance

| Incluido | Excluido (fases posteriores) |
|---|---|
| Docker Compose: nginx, php, mysql, node y mailpit | Redis y worker |
| Esqueleto de Slim 4: Kernel, contenedor, middleware y errores JSON | Lógica de usuarios, tickets o activos |
| Endpoint `GET /api/v1/health` con comprobación de MySQL | Sesiones, login y CSRF (fase 1) |
| Configuración validada al arrancar, incluida la cookie de sesión | Tablas de negocio y migraciones |
| Phinx configurado (desarrollo y pruebas), sin migraciones | Playwright (fase 1) |
| Esqueleto de React: layout responsive, inicio con estado del sistema y 404 | Navegación por roles |
| PHPUnit, PHPStan, PHP-CS-Fixer, Vitest, Testing Library, MSW y ESLint | |
| CI en GitHub Actions y Dependabot | |
| README, guía de desarrollo, ADR 0001–0004, OpenAPI y CHANGELOG | |

## Cómo comprobarlo a mano

```bash
cp .env.example .env     # cambia las contraseñas
docker compose up -d --build --wait
docker compose ps        # los 5 servicios en estado "healthy"
```

1. Abre http://localhost:8080 → página «Bienvenido a LEVIAIR», con la API y la base de datos «Operativa» y la versión 0.1.0.
2. Reduce la ventana a tamaño móvil → aparece el botón de menú.
3. Abre http://localhost:8080/cualquier-cosa → página 404 de la SPA.
4. `curl http://localhost:8080/api/v1/health` → `200` con `"database":"ok"`.
5. `curl http://localhost:8080/api/v1/no-existe` → `404` en JSON.
6. `docker compose stop mysql` y recarga la página → «Con incidencias» y base de datos «Sin conexión» (la API responde 503). Después, `docker compose start mysql`.
7. http://localhost:8025 → interfaz de Mailpit.

## Pruebas automáticas

| Suite | Pruebas | Resultado |
|---|---|---|
| Backend: Unit, Integration y Api (PHPUnit 12.5) | 39 pruebas, 83 aserciones | ✅ |
| Cobertura de líneas del backend (`src/`) | 93,5 % | ✅ |
| PHPStan nivel 8 | 0 errores | ✅ |
| PHP-CS-Fixer | 0 archivos por corregir | ✅ |
| Frontend: Vitest 5 | 10 pruebas | ✅ |
| TypeScript estricto y ESLint | 0 errores | ✅ |
| Build de producción con Vite | Correcto | ✅ |
| `composer audit` y `npm audit` | 0 vulnerabilidades | ✅ |

Comprobaciones manuales y de integración realizadas:
- los 5 contenedores en estado *healthy*;
- API a través de Nginx (200, 404 y 405 con `Allow`);
- SPA renderizada por un Chromium sin interfaz a través de Nginx, mostrando el estado «Operativa»;
- WebSocket de HMR a través de Nginx (101);
- sesiones PHP persistentes tras recrear el contenedor `php`;
- Nginx sigue enrutando tras recrear `php` y `node`.

## Limitaciones conocidas

- La CSP de desarrollo permite `unsafe-inline` (lo necesita Vite). La versión estricta llegará en la fase 7.
- No hay configuración de producción (`docker-compose.prod.yml`, HTTPS, build estático servido por Nginx); llegará en la fase 7.
- El primer arranque tarda unos minutos porque se instalan las dependencias de Composer y npm.
- En Windows, Vite usa polling para detectar cambios, con algo más de consumo de CPU.
- El job `docker` de la CI no se ha ejecutado todavía en GitHub; se validará con la primera PR.
