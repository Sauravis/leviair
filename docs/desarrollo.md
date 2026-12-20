# Guía de desarrollo

## 1. Requisitos

- Docker Desktop 4.x (Windows/macOS) o Docker Engine con Compose v2 (Linux).
- Git.
- No hace falta tener PHP, Composer ni Node instalados en local: todo se ejecuta en contenedores.

## 2. Configuración inicial

```bash
cp .env.example .env
```

Cambia como mínimo `DB_PASSWORD` y `DB_ROOT_PASSWORD`. El archivo `.env` está en `.gitignore` y **nunca** debe subirse al repositorio.

> El script de MySQL que crea la base de datos de pruebas solo se ejecuta la primera vez que se inicializa el volumen. Si cambias las credenciales después, ejecuta `docker compose down -v` (borra los datos locales) y vuelve a levantar el entorno.

## 3. Servicios

| Servicio | Imagen | Función | Puerto local |
|---|---|---|---|
| `nginx` | nginx:1.28-alpine | Punto de entrada único: `/` → Vite, `/api/` → PHP-FPM | 8080 |
| `php` | PHP 8.4 FPM (propia) | API Slim 4; instala Composer al arrancar si falta `vendor/` | — |
| `worker` | PHP 8.4 (la misma imagen) | `app:worker`: cola de correo y tareas periódicas (SLA, cierre automático y limpieza). Salud por latido | — |
| `node` | node:22-alpine | Servidor de desarrollo Vite con HMR; instala npm si cambia el lockfile | — |
| `mysql` | mysql:8.4 | Bases de datos `leviair` y `leviair_test` | 127.0.0.1:3307 |
| `mailpit` | axllent/mailpit | Captura del correo saliente (recuperación de contraseña y notificaciones) | 8025 |

Volúmenes persistentes: `mysql_data` (datos), `php_sessions` (sesiones PHP), `node_modules` y `composer_cache`.

Todos los puertos se publican solo en `127.0.0.1`.

## 4. Comandos

| Tarea | Con make | Sin make |
|---|---|---|
| Levantar | `make up` | `docker compose up -d --build --wait` |
| Parar | `make down` | `docker compose down` |
| Estado | `make ps` | `docker compose ps` |
| Logs | `make logs` | `docker compose logs -f` |
| Shell PHP | `make sh-php` | `docker compose exec php sh` |
| Pruebas backend | `make test-backend` | `docker compose exec -T php composer test` |
| Pruebas frontend | `make test-frontend` | `docker compose exec -T node npm test` |
| QA backend | `make qa-backend` | `docker compose exec -T php composer qa` |
| QA frontend | `make qa-frontend` | `docker compose exec -T node sh -c "npm run typecheck && npm run lint && npm test && npm run build"` |
| Corregir estilo PHP | `make fix` | `docker compose exec -T php composer cs:fix` |
| Migraciones | `make migrate` | `docker compose exec php composer migrate` |
| Migraciones (pruebas) | `make migrate-test` | `docker compose exec php composer migrate:test` |
| Nueva migración | — | `docker compose exec php vendor/bin/phinx create NombreEnCamelCase` |
| Datos de demostración | `make demo` | `docker compose exec -T php php bin/console app:demo-reset --force` |
| Logs del worker | `make worker-logs` | `docker compose logs -f worker` |
| Ejecutar ya las tareas y vaciar la cola | `make worker-once` | `docker compose exec -T worker php bin/console app:worker --once` |
| Pruebas extremo a extremo | `make e2e` | Ver [§ 5](#extremo-a-extremo-playwright) |

### Usuarios y datos de demostración

`app:demo-reset --force` **borra** usuarios, departamentos, grupos, tickets (con sus archivos adjuntos), categorías, activos, ubicaciones, notificaciones, la cola de trabajos, intentos de inicio de sesión, tokens de recuperación y auditoría, y carga datos de ejemplo:

- las cuatro cuentas;
- categorías con su grupo por defecto;
- el grupo «Redes y Comunicaciones» con reparto automático;
- 4 tickets en distintos estados, uno con el SLA en riesgo y otro incumplido;
- un inventario de 8 activos en 4 ubicaciones: el portátil `POR-0001` y el monitor `MON-0001` de Ulises (usuario), el portátil `POR-0002` que pasó de Sergio a Teresa, la impresora `IMP-0001` en reparación y vinculada al ticket de la impresora, equipos disponibles en el almacén y un portátil retirado (`POR-0003`). El ticket del portátil se abrió indicando `POR-0001`.

Se niega a ejecutarse con `APP_ENV=production`.

| Correo | Rol | Contraseña |
|---|---|---|
| `admin@leviair.local` | Administrador | `Leviair.Demo.2026` |
| `supervisor@leviair.local` | Supervisor | `Leviair.Demo.2026` |
| `tecnico@leviair.local` | Técnico | `Leviair.Demo.2026` |
| `usuario@leviair.local` | Usuario | `Leviair.Demo.2026` |

Para crear un administrador sin datos de demostración (pide la contraseña por la terminal, o por `stdin` con `--password-stdin`):

```bash
docker compose exec php php bin/console app:create-admin --name="Nombre Apellido" --email=admin@empresa.com
```

Los correos (recuperación de contraseña y notificaciones) los envía el servicio `worker` y se ven en Mailpit: http://localhost:8025. Si no llegan, revisa `docker compose logs worker`.

Los adjuntos de los tickets se guardan en `backend/storage/uploads` (ignorado por Git, fuera de la raíz web). Se puede cambiar con `UPLOADS_PATH`.

**Añadir dependencias** (siempre dentro del contenedor, para que los lockfiles sean coherentes con Linux):

```bash
docker compose exec php composer require paquete/nombre
docker compose exec node npm install paquete
```

## 5. Pruebas

### Backend (`backend/tests`)

| Suite | Qué prueba | Base de datos |
|---|---|---|
| `Unit` | Clases aisladas (configuración, respuestas JSON…) | No |
| `Integration` | Repositorios y conexión real a MySQL | `leviair_test` |
| `Api` | Endpoints completos ejecutando Slim en proceso (PSR-7), sin servidor HTTP | `leviair_test` |

- `phpunit.xml` fuerza `APP_ENV=testing`. En ese entorno la aplicación usa **siempre** `DB_TEST_DATABASE`, nunca la base de datos de desarrollo.
- Cobertura: `docker compose exec -T php composer test:coverage`. Objetivo mínimo: 80 % en `Service/` y `Domain/`.
- `tests/Support/DatabaseTestCase` envuelve cada prueba en una transacción que se deshace al terminar, y ofrece ayudantes como `createUser('admin')`, `createGroup(...)` o `auditEntries()`.
- `tests/Support/ApiTestCase` simula un navegador con cookies y token CSRF automáticos: `actingAs('supervisor')`, `request('POST', '/users', [...])`, `newBrowser()` para una segunda sesión. El reloj se controla con `FrozenClock`.

### Frontend (`frontend/src/**/*.test.ts(x)`)

- Vitest con jsdom, Testing Library y MSW (simula la API).
- `src/test/render.tsx` → `renderApp('/ruta')` monta la aplicación completa con un router en memoria y devuelve también el `router`.
- `src/test/server.ts` → manejadores MSW por defecto (API sana y **sin sesión**). `mockSession('admin')` abre una sesión con los permisos de ese rol; en cada prueba se añaden manejadores con `server.use(...)`.

### Extremo a extremo (Playwright)

- Los specs están en `frontend/e2e/` y se ejecutan con Chromium contra el entorno Docker completo (Nginx, PHP y MySQL reales).
- Necesitan los datos de demostración recién cargados. `make e2e` los restablece y lanza las pruebas en la imagen oficial `mcr.microsoft.com/playwright`, conectada a la red de Nginx; no hace falta instalar navegadores en local.
- Sin `make` (PowerShell, desde la raíz del repositorio):

  ```powershell
  docker compose exec -T php php bin/console app:demo-reset --force
  docker run --rm --ipc=host --network container:leviair-nginx-1 -e E2E_BASE_URL=http://localhost `
    -v "${PWD}/frontend:/app" -v leviair_node_modules:/app/node_modules -w /app `
    mcr.microsoft.com/playwright:v1.66.1-noble npx playwright test
  ```

- La versión de la imagen debe coincidir con la de `@playwright/test` en `package.json`.
- En la CI, si fallan, el informe HTML y las trazas se suben como artefacto `playwright-report`.

## 6. Calidad de código

- **PHP:** PER-CS 2.0 con `declare(strict_types=1)` obligatorio (PHP-CS-Fixer) y PHPStan nivel 8.
- **TypeScript:** modo estricto (con `noUncheckedIndexedAccess` y `exactOptionalPropertyTypes`) y ESLint con `typescript-eslint` en modo `strictTypeChecked`.
- **Textos de la interfaz:** siempre en `frontend/src/i18n/es.ts`.

## 7. Convenciones de Git

- Rama principal: `main` (protegida; solo se entra por PR con la CI en verde).
- Ramas: `feature/fase-N-descripcion`, `fix/descripcion`, `docs/descripcion`.
- Commits: [Conventional Commits](https://www.conventionalcommits.org/es/) (`feat:`, `fix:`, `docs:`, `test:`, `chore:`, `refactor:`).
- Al cerrar cada fase: PR revisada, merge a `main` y etiqueta `v0.N.0`.

## 8. Formato de la API

- Prefijo: `/api/v1`.
- Éxito: `{ "data": ..., "meta": ... }`.
- Error: `{ "error": { "code": "not_found", "message": "Recurso no encontrado." } }`. Los errores de negocio incluyen `details` (por ejemplo, `details.fields` con un mensaje por campo en los `422`). Los errores internos solo muestran detalles si `APP_DEBUG=true`, que está prohibido en producción.
- Autenticación: cookie de sesión más la cabecera `X-CSRF-Token` en `POST`, `PUT`, `PATCH` y `DELETE`. Los cuerpos van siempre en JSON.
- Autorización: las rutas se protegen con `RequirePermission::anyOf(Permission::...)` en `config/routes.php` y la SPA usa `can(Permission.X)`. **Nunca se comprueba el nombre del rol.**
- Especificación: [docs/api/openapi.yaml](api/openapi.yaml).

## 9. Problemas frecuentes

| Síntoma | Solución |
|---|---|
| `502 Bad Gateway` justo tras arrancar | Vite o PHP aún están instalando dependencias. Espera a que `docker compose ps` muestre `healthy`. |
| No se aplican los cambios del frontend (Windows) | El polling de Vite está activo (`VITE_USE_POLLING=true`). Comprueba los logs con `docker compose logs node`. |
| Error de acceso a `leviair_test` | El volumen de MySQL se creó con otras credenciales. Ejecuta `docker compose down -v` y vuelve a levantar. |
| Puerto 8080 o 3307 ocupado | Cambia `HTTP_PORT` o `DB_FORWARD_PORT` en `.env`. |
| Vite muestra «Failed to resolve import» de un archivo que sí existe (Windows) | El polling perdió un archivo nuevo. Ejecuta `docker compose restart node`. |
| «Demasiados intentos» al iniciar sesión en desarrollo | Espera 15 minutos o ejecuta `make demo` (vacía `login_attempts`). |
| No llegan correos ni avisos SLA | Comprueba que el servicio `worker` está `healthy` (`docker compose ps`) y revisa sus logs. Los trabajos fallidos quedan en la tabla `jobs` con `status = failed` y el último error. |
| Datos raros en la sesión tras `make demo` | Los usuarios se recrean. Cierra la sesión y vuelve a entrar con una cuenta de demostración. |
