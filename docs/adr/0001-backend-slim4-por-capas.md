# ADR 0001 · Backend con Slim 4 y arquitectura por capas simple

- **Estado:** aceptada
- **Fecha:** 2026-12-20

## Contexto

La API debe ser profesional y mantenible, pero sin complejidad prematura. Las opciones eran PHP sin framework, Slim 4 o Laravel.

## Decisión

- **Slim 4** como microframework (PSR-7/PSR-15), con **PHP-DI** para la inyección de dependencias.
- Organización **por módulos** (`src/Auth`, `src/Tickets`…) y, dentro de cada uno, **por capas**:
  - `Controller/`: fino; traduce entre HTTP y el servicio.
  - `Service/`: reglas de negocio y transacciones.
  - `Repository/`: SQL con PDO y consultas preparadas.
  - `Validation/`: validación de la entrada.
  - `Domain/` (opcional): enumeraciones y objetos de valor.
- `src/Shared/` agrupa la infraestructura común: configuración, HTTP, base de datos y salud.
- **Sin ORM:** PDO con consultas preparadas reales (`ATTR_EMULATE_PREPARES=false`).
- **Phinx** para migraciones y semillas.
- **Monolog** con salida JSON a `stderr` (la recoge Docker).
- La configuración se valida al arrancar (`Settings::fromEnv()`). Una configuración insegura impide arrancar; por ejemplo, `APP_DEBUG=true` en producción.

## Alternativas descartadas

- **PHP sin framework:** habría que reinventar el enrutado, el middleware y la inyección de dependencias.
- **Laravel:** más productivo, pero más pesado y con más «magia», y menos control sobre la arquitectura.
- **CQRS, bus de eventos o capa de casos de uso separada:** complejidad prematura. Se reconsiderarán si un módulo lo necesita.

## Consecuencias

- Las dependencias están claras y son fáciles de probar. `Kernel::create($overrides)` permite sustituir servicios en las pruebas de API.
- Más código explícito, como el SQL a mano. Se acepta a cambio de transparencia y rendimiento.
- Nota técnica: Slim vincula al contenedor el *closure* de `$app->group()`, así que ese *closure* **no puede ser `static`**.
