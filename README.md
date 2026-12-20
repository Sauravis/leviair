# LEVIAIR

Plataforma ITSM (IT Service Management) para la gestión de incidencias, activos informáticos y soporte técnico.

> **Estado:** fase 2 (tickets y portal de autoservicio) en revisión. La asignación con SLA y el inventario llegarán en las fases siguientes.
> Consulta el [plan por fases](docs/fases/README.md).

## Tecnologías

| Capa | Tecnología |
|---|---|
| Frontend | React 19, TypeScript, Vite, Tailwind CSS v4, React Router, TanStack Query, React Hook Form, Zod |
| Backend | PHP 8.4, Slim 4, PHP-DI, Monolog, Phinx (migraciones), Symfony Mailer y Console |
| Base de datos | MySQL 8.4 |
| Infraestructura | Docker Compose: Nginx, PHP-FPM, MySQL, Node (Vite), Mailpit |
| Calidad | PHPUnit, PHPStan (nivel 8), PHP-CS-Fixer, Vitest, Testing Library, MSW, Playwright, ESLint |
| CI | GitHub Actions y Dependabot |

## Puesta en marcha rápida

Requisitos: Docker Desktop (o Docker Engine con Compose v2) y Git.

```bash
git clone https://github.com/Sauravis/leviair.git
cd leviair
cp .env.example .env        # y cambia las contraseñas
docker compose up -d --build --wait
docker compose exec php composer migrate
docker compose exec -T php php bin/console app:demo-reset --force   # datos de demostración
```

| Servicio | URL |
|---|---|
| Aplicación web | http://localhost:8080 |
| API (salud) | http://localhost:8080/api/v1/health |
| Mailpit (correo de desarrollo) | http://localhost:8025 |
| MySQL (clientes locales) | `127.0.0.1:3307` |

La primera vez tarda unos minutos, porque se instalan las dependencias de Composer y npm dentro de los contenedores.

Cuentas de demostración (contraseña `Leviair.Demo.2026`): `admin@leviair.local`, `supervisor@leviair.local`, `tecnico@leviair.local` y `usuario@leviair.local`. Más detalles en la [guía de desarrollo](docs/desarrollo.md#usuarios-y-datos-de-demostración).

## Comandos habituales

```bash
make qa             # control de calidad completo (igual que la CI)
make test           # pruebas de backend y frontend
make e2e            # pruebas extremo a extremo (Playwright) con datos de demostración
make migrate        # migraciones de base de datos
make logs           # logs en tiempo real
```

Sin `make` (por ejemplo, en Windows), consulta los equivalentes en [docs/desarrollo.md](docs/desarrollo.md).

## Documentación

- [Guía de desarrollo](docs/desarrollo.md)
- [Plan y estado por fases](docs/fases/README.md)
- [Decisiones de arquitectura (ADR)](docs/adr/)
- [Especificación de la API (OpenAPI)](docs/api/openapi.yaml)
- [Registro de cambios](CHANGELOG.md)

## Estructura

```
leviair/
├── backend/     API REST (Slim 4): config/, src/, tests/, database/
├── frontend/    SPA (React): src/app, src/features, src/components, src/api
├── docker/      Configuración de Nginx, PHP, MySQL y Node
├── docs/        ADR, OpenAPI, fases y guía de desarrollo
└── .github/     CI y Dependabot
```
