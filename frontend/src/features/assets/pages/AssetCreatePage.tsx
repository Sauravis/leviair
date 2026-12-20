import { useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router';

import { Alert, Card, PageHeader, Spinner } from '@/components/ui/layout';
import { es } from '@/i18n/es';

import { assetsApi, assetsKeys, useAssetCatalog } from '../api';
import { AssetForm } from '../components/AssetForm';

export function AssetCreatePage() {
  const catalog = useAssetCatalog();
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  return (
    <div className="mx-auto max-w-3xl space-y-6">
      <PageHeader title={es.assets.newTitle} subtitle={es.assets.newSubtitle} />
      {catalog.isError && <Alert tone="error">{es.common.loadError}</Alert>}
      {catalog.isPending && <Spinner label={es.common.loading} />}
      {catalog.data && (
        <Card>
          <AssetForm
            catalog={catalog.data}
            submitLabel={es.assets.submit}
            onCancel={() => void navigate('/activos')}
            onSubmit={async (input) => {
              const asset = await assetsApi.create(input);
              queryClient.setQueryData(assetsKeys.detail(asset.id), asset);
              await queryClient.invalidateQueries({ queryKey: ['assets', 'list'] });
              void navigate(`/activos/${asset.id}`, { state: { flash: es.assets.created } });
            }}
          />
        </Card>
      )}
    </div>
  );
}
