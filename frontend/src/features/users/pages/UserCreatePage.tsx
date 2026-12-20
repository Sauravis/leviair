import { useQueryClient } from '@tanstack/react-query';
import { Link, useNavigate } from 'react-router';

import { Card, PageHeader } from '@/components/ui/layout';
import { es } from '@/i18n/es';

import { usersApi, usersKeys } from '../api';
import { UserForm } from '../components/UserForm';

export function UserCreatePage() {
  const navigate = useNavigate();
  const queryClient = useQueryClient();

  return (
    <div className="mx-auto max-w-3xl space-y-6">
      <Link to="/usuarios" className="text-sm font-medium text-blue-700 hover:underline">
        ← {es.common.back}
      </Link>
      <PageHeader title={es.users.newTitle} />
      <Card>
        <UserForm
          submitLabel={es.common.create}
          onSubmit={async (input) => {
            const user = await usersApi.create(input);
            await queryClient.invalidateQueries({ queryKey: usersKeys.all });
            void navigate(`/usuarios/${user.id}`, { state: { flash: es.users.created } });
          }}
        />
      </Card>
    </div>
  );
}
