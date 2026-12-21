# Plan por fases

Una fase solo se cierra si cumple la **definición de terminado**:

1. **Funcional:** todo el alcance se puede usar de principio a fin en Docker, con datos de semilla.
2. **Probada:** la CI está en verde, se cumple la cobertura mínima y los flujos críticos tienen pruebas end-to-end (desde la fase 1).
3. **Documentada:** OpenAPI, `docs/fases/fase-N.md`, los ADR necesarios y el CHANGELOG están actualizados.
4. **Revisada:** PR revisada, merge a `main` y etiqueta `v0.N.0`.
5. **Sin deuda alta abierta.**

| Fase | Alcance | Estado |
|---|---|---|
| [0 · Base](fase-0.md) | Docker, esqueletos, pruebas, CI y documentación | ✅ Completada (`v0.1.0`) |
| [1 · Autenticación y usuarios](fase-1.md) | Sesiones, CSRF, roles y permisos, usuarios, departamentos, grupos y Playwright | ✅ Completada (`v0.2.0`) |
| [2 · Tickets y portal](fase-2.md) | Portal de autoservicio, tickets, estados, comentarios, adjuntos e historial | ✅ Completada (`v0.3.0`) |
| [3 · SLA y automatizaciones](fase-3.md) | Bandejas, asignación automática, matriz de prioridad, SLA, worker, notificaciones y automatizaciones | ✅ Completada (`v0.4.0`) |
| [4 · Inventario de activos](fase-4.md) | Inventario, estados, asignaciones, ubicaciones, historial y vínculo con tickets | ✅ Completada (`v0.5.0`) |
| [5 · Auditoría y trazabilidad](fase-5.md) | Registro protegido, retención, intentos fallidos y visor para la administración | ✅ Completada (`v0.6.0`) |
| 6 · Dashboard, informes y búsqueda | KPIs, gráficas, búsqueda y exportación | Pendiente |
| 7 · Producción | Compose de producción, HTTPS, CSP estricta, copias de seguridad y endurecimiento | Pendiente |
