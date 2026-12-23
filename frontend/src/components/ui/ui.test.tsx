import { fireEvent, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { MemoryRouter } from 'react-router';
import { describe, expect, it } from 'vitest';

import { FilterPanel } from './FilterPanel';
import { PageHeader } from './layout';
import { ScrollFade } from './ScrollFade';

describe('FilterPanel', () => {
  it('en móvil pliega los filtros tras un botón con el número de filtros aplicados', async () => {
    render(
      <FilterPanel gridClassName="sm:grid-cols-2" activeCount={2} primary={<input aria-label="Buscar" />}>
        <select aria-label="Estado" />
      </FilterPanel>,
    );
    const toggle = screen.getByRole('button', { name: /Filtros/ });
    const panel = document.getElementById(toggle.getAttribute('aria-controls') ?? '');

    expect(screen.getByLabelText('Buscar')).toBeInTheDocument();
    expect(toggle).toHaveAttribute('aria-expanded', 'false');
    expect(toggle).toHaveTextContent('2 filtros aplicados');
    // Plegado en móvil; en md o más, «md:contents» lo muestra en la rejilla común.
    expect(panel).toHaveClass('hidden', 'md:contents');

    await userEvent.setup().click(toggle);
    expect(toggle).toHaveAttribute('aria-expanded', 'true');
    expect(panel).toHaveClass('grid');
    expect(panel).not.toHaveClass('hidden');
  });

  it('sin filtros aplicados no muestra contador', () => {
    render(
      <FilterPanel gridClassName="" activeCount={0}>
        <select aria-label="Estado" />
      </FilterPanel>,
    );
    expect(screen.getByRole('button', { name: 'Filtros' })).toBeInTheDocument();
  });
});

describe('ScrollFade', () => {
  it('indica que hay más pestañas a la derecha hasta llegar al final', () => {
    const { container } = render(
      <ScrollFade label="Vistas" className="flex">
        <button type="button">Todos</button>
      </ScrollFade>,
    );
    const nav = screen.getByRole('navigation', { name: 'Vistas' });
    // jsdom no calcula el diseño: se simula una fila más ancha que su contenedor.
    Object.defineProperties(nav, { scrollWidth: { value: 600 }, clientWidth: { value: 300 }, scrollLeft: { value: 0, writable: true } });
    fireEvent.scroll(nav);
    expect(container.querySelector('.bg-gradient-to-l')).not.toBeNull();
    expect(container.querySelector('.bg-gradient-to-r')).toBeNull();
  });
});

describe('Título de la pestaña', () => {
  it('la cabecera de página fija «Página · LEVIAIR»', () => {
    render(
      <MemoryRouter>
        <PageHeader title="Inventario" />
      </MemoryRouter>,
    );
    expect(document.title).toBe('Inventario · LEVIAIR');
  });
});
