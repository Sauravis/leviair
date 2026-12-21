import { useDeferredValue } from 'react';
import { Link, useSearchParams } from 'react-router';

import { FilterPanel } from '@/components/ui/FilterPanel';
import { Pagination } from '@/components/ui/Pagination';
import { SelectField, TextField } from '@/components/ui/fields';
import { Alert, PageHeader, Spinner } from '@/components/ui/layout';
import { useAuth } from '@/features/auth/api';
import { es } from '@/i18n/es';
import { Permission } from '@/lib/permissions';

import { ASSET_STATUSES, ASSET_TYPES, formatDate, useAssetCatalog, useAssets, type AssetFilters } from '../api';
import { AssetStatusBadge } from '../components/badges';

const SORTS: AssetFilters['sort'][] = ['', 'updated', 'warranty'];

/** Los filtros viven en la URL: se conservan al volver desde la ficha y se pueden compartir. */
function readFilters(params: URLSearchParams): AssetFilters {
  const status = params.get('estado') ?? '';
  const type = params.get('tipo') ?? '';
  const sort = params.get('orden') ?? '';
  const page = Number(params.get('pagina') ?? '1');
  const id = (name: string) => (/^\d+$/.test(params.get(name) ?? '') ? (params.get(name) ?? '') : '');

  return {
    search: params.get('buscar') ?? '',
    status: [...ASSET_STATUSES, 'in_service'].includes(status) ? (status as AssetFilters['status']) : '',
    type: (ASSET_TYPES as readonly string[]).includes(type) ? (type as AssetFilters['type']) : '',
    categoryId: id('categoria'),
    locationId: id('ubicacion'),
    assigneeId: id('responsable'),
    sort: SORTS.includes(sort as AssetFilters['sort']) ? (sort as AssetFilters['sort']) : '',
    page: Number.isInteger(page) && page > 0 ? page : 1,
  };
}

const PARAM_NAMES: Record<keyof AssetFilters, string> = {
  search: 'buscar',
  status: 'estado',
  type: 'tipo',
  categoryId: 'categoria',
  locationId: 'ubicacion',
  assigneeId: 'responsable',
  sort: 'orden',
  page: 'pagina',
};

const today = () => new Date().toISOString().slice(0, 10);

export function AssetsListPage() {
  const { can } = useAuth();
  const [params, setParams] = useSearchParams();
  const filters = readFilters(params);
  const deferredFilters = useDeferredValue(filters);
  const { data, isPending, isError, refetch } = useAssets(deferredFilters);
  const catalog = useAssetCatalog();
  // Filtros del panel plegable aplicados (la búsqueda está siempre a la vista).
  const activeFilters = (['status', 'type', 'categoryId', 'locationId', 'assigneeId', 'sort'] as const).filter((key) => filters[key] !== '').length;

  const update = (changes: Partial<AssetFilters>) => {
    setParams(
      (current) => {
        const next = new URLSearchParams(current);
        for (const [key, value] of Object.entries({ page: 1, ...changes })) {
          const name = PARAM_NAMES[key as keyof AssetFilters];
          if (value === '' || (key === 'page' && value === 1)) next.delete(name);
          else next.set(name, String(value));
        }
        return next;
      },
      { replace: true },
    );
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title={es.assets.title}
        subtitle={es.assets.subtitle}
        actions={
          can(Permission.AssetsManage) && (
            <Link
              to="/activos/nuevo"
              className="rounded-md bg-blue-700 px-3.5 py-2 text-sm font-medium text-white hover:bg-blue-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600"
            >
              {es.assets.new}
            </Link>
          )
        }
      />

      <FilterPanel
        gridClassName="sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6"
        activeCount={activeFilters}
        primary={
          <TextField
            label={es.common.search}
            type="search"
            placeholder={es.assets.searchPlaceholder}
            value={filters.search}
            onChange={(event) => {
              update({ search: event.target.value });
            }}
          />
        }
      >
        <SelectField
          label={es.assets.status}
          value={filters.status}
          onChange={(event) => {
            update({ status: event.target.value as AssetFilters['status'] });
          }}
        >
          <option value="">{es.assets.allStatuses}</option>
          <option value="in_service">{es.assets.inService}</option>
          {ASSET_STATUSES.map((status) => (
            <option key={status} value={status}>
              {es.assets.statuses[status]}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={es.assets.type}
          value={filters.type}
          onChange={(event) => {
            update({ type: event.target.value as AssetFilters['type'] });
          }}
        >
          <option value="">{es.assets.allTypes}</option>
          {ASSET_TYPES.map((type) => (
            <option key={type} value={type}>
              {es.assets.types[type]}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={es.assets.category}
          value={filters.categoryId}
          onChange={(event) => {
            update({ categoryId: event.target.value });
          }}
        >
          <option value="">{es.assets.allCategories}</option>
          {catalog.data?.categories.map((category) => (
            <option key={category.id} value={category.id}>
              {category.name}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={es.assets.location}
          value={filters.locationId}
          onChange={(event) => {
            update({ locationId: event.target.value });
          }}
        >
          <option value="">{es.assets.allLocations}</option>
          {catalog.data?.locations.map((location) => (
            <option key={location.id} value={location.id}>
              {location.name}
            </option>
          ))}
        </SelectField>
        <SelectField
          label={es.assets.sort}
          value={filters.sort}
          onChange={(event) => {
            update({ sort: event.target.value as AssetFilters['sort'] });
          }}
        >
          <option value="">{es.assets.sorts.code}</option>
          <option value="updated">{es.assets.sorts.updated}</option>
          <option value="warranty">{es.assets.sorts.warranty}</option>
        </SelectField>
      </FilterPanel>

      {isPending && <Spinner label={es.common.loading} />}
      {isError && (
        <Alert tone="error">
          {es.common.loadError}{' '}
          <button type="button" className="font-medium underline" onClick={() => void refetch()}>
            {es.common.retry}
          </button>
        </Alert>
      )}

      {data && (
        <>
          <div className="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table className="min-w-full divide-y divide-slate-200 text-sm">
              <thead className="bg-slate-50 text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
                <tr>
                  <th scope="col" className="px-4 py-3">{es.assets.equipment}</th>
                  <th scope="col" className="px-4 py-3">{es.assets.status}</th>
                  <th scope="col" className="hidden px-4 py-3 md:table-cell">{es.assets.assignee}</th>
                  <th scope="col" className="hidden px-4 py-3 lg:table-cell">{es.assets.location}</th>
                  <th scope="col" className="hidden px-4 py-3 xl:table-cell">{es.assets.warrantyEnd}</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.data.map((asset) => (
                  <tr key={asset.id} className="align-top hover:bg-slate-50">
                    <td className="px-4 py-3">
                      <Link to={`/activos/${asset.id}`} className="font-medium text-blue-700 hover:underline">
                        {asset.manufacturer} {asset.model}
                      </Link>
                      <p className="text-slate-500">
                        <span className="font-mono text-xs">{asset.code}</span> · {es.assets.types[asset.type]} · {asset.category.name}
                      </p>
                    </td>
                    <td className="px-4 py-3">
                      <AssetStatusBadge status={asset.status} />
                    </td>
                    <td className="hidden px-4 py-3 text-slate-700 md:table-cell">
                      {asset.assignee?.name ?? <span className="text-slate-500">{es.assets.noAssignee}</span>}
                    </td>
                    <td className="hidden px-4 py-3 text-slate-700 lg:table-cell">{asset.location?.name ?? '—'}</td>
                    <td className="hidden px-4 py-3 whitespace-nowrap text-slate-600 xl:table-cell">
                      {formatDate(asset.warrantyEnd) ?? '—'}
                      {asset.warrantyEnd && asset.warrantyEnd < today() && asset.status !== 'retired' && (
                        <span className="block text-xs text-amber-800">{es.assets.warrantyExpired}</span>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
            {data.data.length === 0 && <p className="px-4 py-8 text-center text-sm text-slate-500">{es.assets.empty}</p>}
          </div>

          <Pagination
            page={data.meta.page}
            totalPages={data.meta.totalPages}
            total={data.meta.total}
            onChange={(page) => {
              update({ page });
            }}
          />
        </>
      )}
    </div>
  );
}
