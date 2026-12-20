# Registro de cambios

Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/). El proyecto sigue [SemVer](https://semver.org/lang/es/).

## [0.1.0] - 2026-12-20 · Fase 0 (Base)

### Añadido
- Entorno Docker Compose con Nginx 1.28 (origen único), PHP 8.4 FPM, MySQL 8.4, Node 22 (Vite) y Mailpit.
- API Slim 4 con PHP-DI, Monolog (JSON a `stderr`) y gestor de errores JSON uniforme (404, 405 con `Allow` y 500 sin detalles internos).
- Endpoint `GET /api/v1/health` con comprobación de la base de datos (200 o 503).
- Configuración tipada y validada al arrancar: entorno, base de datos y cookie de sesión (`__Host-` obligatoria en producción, cookie diferenciada en desarrollo).
- Sesiones PHP persistentes en un volumen Docker dedicado, con modo estricto.
- Phinx configurado para las bases de datos de desarrollo y pruebas.
- SPA React 19 con TypeScript estricto, Tailwind CSS v4, React Router 7 y TanStack Query 5: layout responsive, página de inicio con estado del sistema y página 404.
- Cliente HTTP con formato de error estándar (`ApiError`).
- Pruebas: PHPUnit (unitarias, de integración con MySQL y de API en proceso) y Vitest con Testing Library y MSW.
- Calidad: PHPStan nivel 8, PHP-CS-Fixer (PER-CS 2.0), ESLint (`typescript-eslint` estricto).
- CI en GitHub Actions (backend, frontend y smoke test de Docker) y Dependabot.
- Documentación: README, guía de desarrollo, ADR 0001–0004, OpenAPI 3.1 y plan por fases.
