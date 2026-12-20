import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { z } from 'zod';

import { Button } from '@/components/ui/Button';
import { Checkbox, SelectField, TextField } from '@/components/ui/fields';
import { Alert, Spinner } from '@/components/ui/layout';
import { es } from '@/i18n/es';
import { applyServerErrors, emailSchema, newPasswordSchema } from '@/lib/forms';
import { ROLE_CODES } from '@/lib/permissions';

import { useDepartments, useSupportGroups, type Department, type SupportGroup, type User, type UserInput } from '../api';

const baseSchema = z.object({
  name: z.string().trim().min(1, es.validation.required).max(120, es.validation.maxLength(120)),
  email: emailSchema,
  role: z.enum(['user', 'technician', 'supervisor', 'admin'], { error: es.validation.required }),
  departmentId: z.string(),
  phone: z.string().trim().max(30, es.validation.maxLength(30)),
  isActive: z.boolean(),
  groupIds: z.array(z.string()),
  password: z.string(),
});

const createSchema = baseSchema.extend({ password: newPasswordSchema });

type FormValues = z.infer<typeof baseSchema>;

const FIELDS = ['name', 'email', 'role', 'departmentId', 'phone', 'isActive', 'groupIds', 'password'] as const;

interface UserFormProps {
  /** Usuario a editar; sin él, el formulario es de alta. */
  user?: User;
  /** Si es la cuenta del propio administrador (no puede cambiarse rol ni estado). */
  isSelf?: boolean;
  onSubmit: (input: UserInput) => Promise<unknown>;
  submitLabel: string;
}

/**
 * Carga antes los catálogos: un <select> no puede mostrar un valor por defecto cuya opción
 * aún no existe, así que el formulario se monta cuando ya están departamentos y grupos.
 */
export function UserForm(props: UserFormProps) {
  const departments = useDepartments();
  const groups = useSupportGroups();

  if (departments.isError || groups.isError) return <Alert tone="error">{es.common.loadError}</Alert>;
  if (!departments.data || !groups.data) return <Spinner label={es.common.loading} />;

  return <UserFormFields {...props} departments={departments.data} groups={groups.data} />;
}

interface UserFormFieldsProps extends UserFormProps {
  departments: Department[];
  groups: SupportGroup[];
}

function UserFormFields({ user, isSelf = false, onSubmit, submitLabel, departments, groups }: UserFormFieldsProps) {
  const [error, setError] = useState<string | null>(null);
  const isCreate = !user;

  const {
    register,
    handleSubmit,
    control,
    setError: setFieldError,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({
    resolver: zodResolver(isCreate ? createSchema : baseSchema),
    defaultValues: {
      name: user?.name ?? '',
      email: user?.email ?? '',
      role: user?.role.code ?? 'user',
      departmentId: user?.department ? String(user.department.id) : '',
      phone: user?.phone ?? '',
      isActive: user?.isActive ?? true,
      groupIds: user?.groups.map((group) => String(group.id)) ?? [],
      password: '',
    },
  });

  const role = useWatch({ control, name: 'role' });
  const canJoinGroups = role !== 'user';

  const submit = handleSubmit(async (values) => {
    setError(null);
    const input: UserInput = {
      name: values.name,
      email: values.email,
      role: values.role,
      departmentId: values.departmentId ? Number(values.departmentId) : null,
      phone: values.phone || null,
      isActive: values.isActive,
      groupIds: canJoinGroups ? values.groupIds.map(Number) : [],
      ...(isCreate ? { password: values.password } : {}),
    };
    try {
      await onSubmit(input);
    } catch (e) {
      setError(applyServerErrors(e, setFieldError, FIELDS));
    }
  });

  return (
    <form noValidate onSubmit={(event) => void submit(event)} className="space-y-5">
      {error && <Alert tone="error">{error}</Alert>}

      <div className="grid gap-5 sm:grid-cols-2">
        <TextField label={es.users.name} autoComplete="off" error={errors.name?.message} {...register('name')} />
        <TextField label={es.users.email} type="email" autoComplete="off" error={errors.email?.message} {...register('email')} />
        <SelectField label={es.users.role} disabled={isSelf} error={errors.role?.message} {...register('role')}>
          {ROLE_CODES.map((code) => (
            <option key={code} value={code}>
              {es.roles[code]}
            </option>
          ))}
        </SelectField>
        <SelectField label={es.users.department} optional error={errors.departmentId?.message} {...register('departmentId')}>
          <option value="">{es.users.noDepartment}</option>
          {departments.map((department) => (
            <option key={department.id} value={department.id}>
              {department.name}
            </option>
          ))}
        </SelectField>
        <TextField label={es.users.phone} type="tel" optional autoComplete="off" error={errors.phone?.message} {...register('phone')} />
        {isCreate && (
          <TextField
            label={es.users.initialPassword}
            type="password"
            autoComplete="new-password"
            hint={es.users.initialPasswordHint}
            error={errors.password?.message}
            {...register('password')}
          />
        )}
      </div>

      {canJoinGroups && (
        <fieldset>
          <legend className="text-sm font-medium text-slate-800">{es.users.groups}</legend>
          <p className="mt-1 text-sm text-slate-500">{es.users.groupsHelp}</p>
          <div className="mt-3 grid gap-2 sm:grid-cols-2">
            {groups.length === 0 && <p className="text-sm text-slate-500">{es.users.noGroups}</p>}
            {groups.map((group) => (
              <Checkbox key={group.id} label={group.name} value={String(group.id)} {...register('groupIds')} />
            ))}
          </div>
          {errors.groupIds?.message && <p className="mt-1.5 text-sm text-red-700">{errors.groupIds.message}</p>}
        </fieldset>
      )}

      {!isCreate && <Checkbox label={es.users.isActive} disabled={isSelf} {...register('isActive')} />}

      <Button type="submit" disabled={isSubmitting}>
        {isSubmitting ? es.common.saving : submitLabel}
      </Button>
    </form>
  );
}
