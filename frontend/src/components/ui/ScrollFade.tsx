import { useCallback, useEffect, useRef, useState, type ReactNode } from 'react';

/**
 * Fila con desplazamiento horizontal (p. ej. pestañas en móvil). Un degradado en el
 * borde indica que hay más contenido por ese lado; desaparece al llegar al final.
 */
export function ScrollFade({ label, className, children }: { label: string; className: string; children: ReactNode }) {
  const ref = useRef<HTMLElement>(null);
  const [edges, setEdges] = useState({ start: false, end: false });

  const measure = useCallback(() => {
    const element = ref.current;
    if (!element) return;
    const start = element.scrollLeft > 1;
    const end = element.scrollLeft + element.clientWidth < element.scrollWidth - 1;
    setEdges((current) => (current.start === start && current.end === end ? current : { start, end }));
  }, []);

  // Tras cada render: el contenido cambia de ancho (p. ej. al llegar los contadores).
  useEffect(() => {
    measure();
  });

  useEffect(() => {
    window.addEventListener('resize', measure);
    return () => {
      window.removeEventListener('resize', measure);
    };
  }, [measure]);

  return (
    <div className="relative">
      <nav ref={ref} aria-label={label} onScroll={measure} className={`overflow-x-auto ${className}`}>
        {children}
      </nav>
      {edges.start && <span aria-hidden="true" className="pointer-events-none absolute inset-y-0 left-0 w-8 bg-gradient-to-r from-slate-50" />}
      {edges.end && <span aria-hidden="true" className="pointer-events-none absolute inset-y-0 right-0 w-10 bg-gradient-to-l from-slate-50" />}
    </div>
  );
}
