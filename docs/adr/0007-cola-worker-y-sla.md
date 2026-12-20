# ADR 0007 · Cola de trabajos en MySQL, worker y modelo de SLA

- **Estado:** aceptada
- **Fecha:** 2026-12-22
- **Relacionada con:**
  - [ADR 0001](0001-backend-slim4-por-capas.md) (capas);
  - [ADR 0004](0004-entorno-docker-mismo-origen.md) (Docker);
  - [ADR 0006](0006-modelo-y-autorizacion-de-tickets.md) (tickets).

## Contexto

La fase 3 necesita trabajo en segundo plano: enviar correos sin bloquear la petición, vigilar los vencimientos SLA, cerrar los tickets resueltos y limpiar datos caducados. También hay que decidir cómo se calcula la prioridad y cómo se miden los plazos.

Restricciones:

- evitar la sobreingeniería;
- no añadir Redis si no es necesario;
- mantener la arquitectura por capas;
- respetar los permisos existentes.

## Decisiones

### 1. Cola en la propia base de datos MySQL

Tabla `jobs` con `type`, `payload` (JSON), `status` (`pending`, `processing`, `failed`), `attempts`, `available_at`, `reserved_at` y `last_error`.

- **Reserva:** `SELECT … FOR UPDATE SKIP LOCKED` dentro de una transacción. Varios workers pueden convivir sin tomar el mismo trabajo (lo comprueba una prueba con dos conexiones reales).
- **Éxito:** el trabajo se borra.
- **Fallo:**
  - se reintenta a los 1, 5, 15 y 60 minutos;
  - al quinto intento queda `failed` con el último error, recortado a 500 caracteres y sin datos sensibles añadidos;
  - la limpieza borra los fallidos de más de 30 días.
- **Trabajos abandonados:** los `processing` con más de 10 minutos (worker caído a mitad) vuelven a `pending`.
- **Encolado transaccional:** los trabajos se encolan **en la misma transacción** que el cambio de negocio (patrón *outbox*). Si la transacción se revierte, no sale ningún correo; si se confirma, el correo acabará saliendo aunque el SMTP esté caído en ese momento.

### 2. Un único worker con tareas periódicas

`php bin/console app:worker` da vueltas cada 2 segundos cuando no hay trabajo. En cada vuelta:

1. recupera los trabajos abandonados;
2. ejecuta las tareas periódicas que toquen: monitor SLA (60 s), cierre automático (300 s) y limpieza (3600 s);
3. procesa hasta 50 trabajos.

Un fallo en un trabajo o en una tarea se registra y no detiene al resto.

En Docker es el servicio `worker`:

- misma imagen que la API;
- `restart: unless-stopped`;
- comprobación de salud por latido;
- `SIGTERM` para parar limpiamente (extensión `pcntl`; la imagen base de php-fpm usa `SIGQUIT`, por eso Compose fija `stop_signal`);
- se reinicia solo cada hora para no acumular memoria.

No se usa cron: las tareas viven en el mismo proceso y no hace falta otro contenedor ni otro planificador.

Las tareas son **idempotentes**:

- el monitor SLA marca cada aviso con una actualización condicional (`… WHERE resolution_warned_at IS NULL`) antes de notificar, así que dos workers no duplican avisos;
- el cierre automático bloquea y vuelve a comprobar cada ticket.

### 3. Prioridad derivada de impacto × urgencia

La matriz ITIL de 3 × 3 está fija en el código (`PriorityMatrix`). La prioridad deja de ser un dato de entrada: la API la calcula y rechaza `priority`. Así no hay dos fuentes de verdad, y el portal no obliga al usuario final a valorar el impacto. Los objetivos de tiempo sí viven en la base de datos (`priorities.response_minutes` y `resolution_minutes`) porque cada organización los ajusta.

### 4. SLA guardado en el ticket y calculado en un único lugar

El ticket guarda:

- sus vencimientos (`response_due_at`, `resolution_due_at`);
- la primera respuesta;
- el inicio de la pausa (`sla_paused_at`);
- las marcas de aviso.

`SlaClock` es una clase de dominio pura (sin base de datos) que calcula:

- los vencimientos iniciales;
- el efecto de cada cambio de estado o de prioridad;
- el estado de cada reloj.

Las consultas de bandejas y filtros traducen las mismas reglas a SQL (`TIMESTAMPDIFF`), lo que permite filtrar y contar sin cargar los tickets.

Guardar los vencimientos en el ticket, en lugar de recalcularlos desde el historial, permite indexarlos, ordenar por ellos y que un cambio posterior de los objetivos no altere los compromisos ya adquiridos.

El tiempo es **natural (24×7)**. Los calendarios laborales y festivos quedan fuera de esta fase.

### 5. Notificaciones: tabla propia y correo a través de la cola

`notifications` guarda los avisos internos (campana y página). Cada aviso encola además un correo. La campana consulta el contador cada minuto: no hay WebSockets ni *push*, que serían más infraestructura para poco beneficio en esta fase.

### 6. Asignación automática por carga

Los grupos con `auto_assign` asignan el ticket al miembro activo con menos tickets abiertos (desempate por id).

La consulta bloquea la fila del grupo (`FOR UPDATE`): dos altas simultáneas para el mismo grupo se ordenan y la segunda ve la carga actualizada.

## Alternativas descartadas

| Alternativa | Por qué no |
|---|---|
| Redis o RabbitMQ como broker | Otro servicio que operar y asegurar, cuando MySQL 8 ya ofrece `SKIP LOCKED` y el volumen es bajo. La interfaz `JobQueue` permitiría cambiarlo más adelante |
| Enviar el correo dentro de la petición | Bloquea la respuesta, pierde el correo si el SMTP falla y revela por tiempos si existe una cuenta (limitación documentada en la fase 1) |
| Cron en el contenedor o en el host | Otro planificador más, peor visibilidad en Docker y tareas que podrían solaparse |
| Recalcular el SLA desde el historial en cada consulta | No se puede indexar ni ordenar, y cambiar los objetivos alteraría los vencimientos pasados |
| Matriz de prioridad configurable | Más pantallas y validaciones sin una necesidad real todavía |
| Notificaciones en tiempo real (WebSockets o SSE) | Necesitan otro proceso y otra configuración de Nginx; el sondeo cada minuto basta |

## Consecuencias

- El worker es imprescindible: sin él no salen los correos ni se envían los avisos SLA, aunque la aplicación sigue funcionando. Por eso tiene comprobación de salud y reinicio automático en Compose.
- Las pruebas de API ejecutan el worker en proceso (`runWorker()`) con el reloj fijado; la concurrencia de la cola se prueba con dos conexiones reales.
- Los correos (incluidos los enlaces de restablecimiento, que caducan en 60 minutos) quedan en la tabla `jobs` hasta que se envían.
- En producción (fase 7) habrá que supervisar el worker y, si crece el volumen, ajustar la frecuencia de consulta o pasar a un broker.
