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
| `node` | node:22-alpine | Servidor de desarrollo Vite con HMR; instala npm si cambia el lockfile | — |
| `mysql` | mysql:8.4 | Bases de datos `leviair` y `leviair_test` | 127.0.0.1:3307 |
| `mailpit` | axllent/mailpit | Captura del correo saliente (se usa a partir de la fase 1) | 8025 |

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
- Cobertura: `docker compose exec -T php composer test:coverage`. Objetivo mínimo: 80 % en `Service/` y `Domain/` (a partir de la fase 1).

### Frontend (`frontend/src/**/*.test.ts(x)`)

- Vitest con jsdom, Testing Library y MSW (simula la API).
- `src/test/render.tsx` → `renderApp('/ruta')` monta la aplicación completa con un router en memoria.
- `src/test/server.ts` → manejadores MSW por defecto; en cada prueba se sustituyen con `server.use(...)`.

### End-to-end

Se incorpora Playwright en la fase 1 (ver [ADR 0003](adr/0003-estrategia-de-pruebas-y-ci.md)).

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
- Error: `{ "error": { "code": "not_found", "message": "Recurso no encontrado." } }`. El campo `details` solo aparece si `APP_DEBUG=true`, que está prohibido en producción.
- Especificación: [docs/api/openapi.yaml](api/openapi.yaml).

## 9. Problemas frecuentes

| Síntoma | Solución |
|---|---|
| `502 Bad Gateway` justo tras arrancar | Vite o PHP aún están instalando dependencias. Espera a que `docker compose ps` muestre `healthy`. |
| No se aplican los cambios del frontend (Windows) | El polling de Vite está activo (`VITE_USE_POLLING=true`). Comprueba los logs con `docker compose logs node`. |
| Error de acceso a `leviair_test` | El volumen de MySQL se creó con otras credenciales. Ejecuta `docker compose down -v` y vuelve a levantar. |
| Puerto 8080 o 3307 ocupado | Cambia `HTTP_PORT` o `DB_FORWARD_PORT` en `.env`. |
