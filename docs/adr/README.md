# Registro de decisiones de arquitectura (ADR)

Cada decisión relevante se documenta en un archivo numerado con: contexto, decisión, alternativas y consecuencias.

| Nº | Decisión | Estado |
|---|---|---|
| [0001](0001-backend-slim4-por-capas.md) | Backend con Slim 4 y arquitectura por capas simple | Aceptada |
| [0002](0002-autenticacion-con-sesiones-php.md) | Autenticación con sesiones PHP en lugar de JWT | Aceptada |
| [0003](0003-estrategia-de-pruebas-y-ci.md) | Estrategia de pruebas y CI desde la fase 0 | Aceptada |
| [0004](0004-entorno-docker-mismo-origen.md) | Entorno Docker con Nginx como origen único | Aceptada |
| [0005](0005-seguridad-de-autenticacion-y-autorizacion.md) | Implementación de la autenticación y la autorización (sesiones, CSRF, límite de intentos, permisos) | Aceptada |
| [0006](0006-modelo-y-autorizacion-de-tickets.md) | Modelo de tickets, visibilidad, estados y adjuntos | Aceptada |
| [0007](0007-cola-worker-y-sla.md) | Cola de trabajos en MySQL, worker, prioridad derivada y modelo de SLA | Aceptada |
| [0008](0008-inventario-de-activos.md) | Modelo del inventario, ciclo de vida, bloqueos y visibilidad cruzada con los tickets | Aceptada |
| [0009](0009-auditoria-protegida.md) | Auditoría protegida: cuentas de MySQL por responsabilidad, triggers, retención y consulta | Aceptada |

Plantilla para nuevas decisiones: copia un ADR existente y conserva las secciones.
