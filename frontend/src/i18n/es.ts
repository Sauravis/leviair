/**
 * Textos de la interfaz en español. Todos los textos visibles se centralizan aquí.
 */
export const es = {
  app: {
    name: 'LEVIAIR',
    tagline: 'Gestión de incidencias, activos y soporte técnico',
  },
  nav: {
    home: 'Inicio',
    openMenu: 'Abrir menú',
    closeMenu: 'Cerrar menú',
  },
  home: {
    title: 'Bienvenido a LEVIAIR',
    intro:
      'La plataforma está en construcción. Esta página comprueba que la aplicación web, la API y la base de datos funcionan correctamente.',
    systemStatus: 'Estado del sistema',
  },
  health: {
    api: 'API',
    database: 'Base de datos',
    version: 'Versión',
    checking: 'Comprobando…',
    ok: 'Operativa',
    error: 'Sin conexión',
    degraded: 'Con incidencias',
    unreachable: 'No se ha podido contactar con la API.',
    retry: 'Reintentar',
    lastCheck: 'Última comprobación',
  },
  notFound: {
    title: 'Página no encontrada',
    description: 'La dirección que buscas no existe o se ha movido.',
    backHome: 'Volver al inicio',
  },
  errors: {
    network: 'Error de red. Comprueba tu conexión.',
    unexpected: 'Se ha producido un error inesperado.',
  },
} as const;
