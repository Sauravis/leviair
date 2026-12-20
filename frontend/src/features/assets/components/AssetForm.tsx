import { zodResolver } from '@hookform/resolvers/zod';
import { useState } from 'react';
import { useForm } from 'react-hook-form';
import { z } from 'zod';

import { Button } from '@/components/ui/Button';
import { SelectField, TextareaField, TextField } from '@/components/ui/fields';
import { Alert } from '@/components/ui/layout';
import { es } from '@/i18n/es';
import { applyServerErrors } from '@/lib/forms';

import { ASSET_TYPES, type Asset, type AssetCatalog, type AssetInput, type AssetType } from '../api';

const CODE_PATTERN = /^[A-Za-z0-9][A-Za-z0-9._/-]*$/;
const DATE_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

const optionalText = (max: number) => z.string().trim().max(max, es.validation.maxLength(max));
const optionalDate = z.string().refine((value) => value === '' || DATE_PATTERN.test(value), es.validation.required);

/** Mismas reglas que AssetService (el backend vuelve a validarlo todo). */
const schema = z
  .object({
    code: z
      .string()
      .trim()
      .min(1, es.validation.required)
      .max(40, es.validation.maxLength(40))
      .regex(CODE_PATTERN, 'Usa letras, números, guiones, puntos o barras, sin espacios.'),
    serialNumber: optionalText(100),
    type: z.enum(ASSET_TYPES as [AssetType, ...AssetType[]], { error: es.validation.required }),
    categoryId: z.string().min(1, es.validation.required),
    manufacturer: z.string().trim().min(1, es.validation.required).max(100, es.validation.maxLength(100)),
    model: z.string().trim().min(1, es.validation.required).max(120, es.validation.maxLength(120)),
    description: optionalText(2000),
    locationId: z.string(),
    purchaseDate: optionalDate,
    supplier: optionalText(120),
    cost: z
      .string()
      .trim()
      .refine((value) => value === '' || /^\d{1,8}([.,]\d{1,2})?$/.test(value), 'Importe no válido (máximo dos decimales).'),
    warrantyEnd: optionalDate,
    notes: optionalText(2000),
  })
  .refine((values) => values.purchaseDate === '' || values.warrantyEnd === '' || values.warrantyEnd >= values.purchaseDate, {
    path: ['warrantyEnd'],
    error: 'El fin de la garantía no puede ser anterior a la adquisición.',
  });

type FormValues = z.infer<typeof schema>;

const FIELDS = [
  'code',
  'serialNumber',
  'type',
  'categoryId',
  'manufacturer',
  'model',
  'description',
  'locationId',
  'purchaseDate',
  'supplier',
  'cost',
  'warrantyEnd',
  'notes',
] as const;

function defaults(asset?: Asset): FormValues {
  return {
    code: asset?.code ?? '',
    serialNumber: asset?.serialNumber ?? '',
    type: asset?.type ?? 'laptop',
    categoryId: asset ? String(asset.category.id) : '',
    manufacturer: asset?.manufacturer ?? '',
    model: asset?.model ?? '',
    description: asset?.description ?? '',
    locationId: asset?.location ? String(asset.location.id) : '',
    purchaseDate: asset?.purchaseDate ?? '',
    supplier: asset?.supplier ?? '',
    cost: asset?.cost != null ? String(asset.cost).replace('.', ',') : '',
    warrantyEnd: asset?.warrantyEnd ?? '',
    notes: asset?.notes ?? '',
  };
}

const nullable = (value: string) => (value.trim() === '' ? null : value.trim());

function toInput(values: FormValues): AssetInput {
  return {
    code: values.code.trim().toUpperCase(),
    serialNumber: nullable(values.serialNumber),
    type: values.type,
    categoryId: Number(values.categoryId),
    manufacturer: values.manufacturer.trim(),
    model: values.model.trim(),
    description: nullable(values.description),
    locationId: values.locationId === '' ? null : Number(values.locationId),
    purchaseDate: nullable(values.purchaseDate),
    supplier: nullable(values.supplier),
    cost: values.cost.trim() === '' ? null : Number(values.cost.trim().replace(',', '.')),
    warrantyEnd: nullable(values.warrantyEnd),
    notes: nullable(values.notes),
  };
}

/**
 * Las opciones inactivas no se ofrecen, salvo la que ya tiene el activo (la conserva).
 */
function withCurrent(options: { id: number; name: string }[], current: { id: number; name: string } | null | undefined) {
  return current && !options.some((option) => option.id === current.id) ? [...options, current] : options;
}

interface AssetFormProps {
  catalog: AssetCatalog;
  asset?: Asset;
  submitLabel: string;
  onSubmit: (input: AssetInput) => Promise<unknown>;
  onCancel?: () => void;
}

export function AssetForm({ catalog, asset, submitLabel, onSubmit, onCancel }: AssetFormProps) {
  const [error, setError] = useState<string | null>(null);
  const {
    register,
    handleSubmit,
    setError: setFieldError,
    formState: { errors, isSubmitting },
  } = useForm<FormValues>({ resolver: zodResolver(schema), defaultValues: defaults(asset) });

  const submit = handleSubmit(async (values) => {
    setError(null);
    try {
      await onSubmit(toInput(values));
    } catch (e) {
      setError(applyServerErrors(e, setFieldError, FIELDS));
    }
  });

  const categories = withCurrent(catalog.categories, asset?.category);
  const locations = withCurrent(catalog.locations, asset?.location);

  return (
    <form noValidate onSubmit={(event) => void submit(event)} className="space-y-6">
      {error && <Alert tone="error">{error}</Alert>}

      <fieldset className="space-y-5">
        <legend className="text-base font-semibold text-slate-900">{es.assets.dataTitle}</legend>
        <div className="grid gap-5 sm:grid-cols-2">
          <TextField label={es.assets.code} hint={es.assets.codeHint} maxLength={40} autoComplete="off" error={errors.code?.message} {...register('code')} />
          <TextField label={es.assets.serialNumber} optional maxLength={100} autoComplete="off" error={errors.serialNumber?.message} {...register('serialNumber')} />
          <SelectField label={es.assets.type} error={errors.type?.message} {...register('type')}>
            {ASSET_TYPES.map((type) => (
              <option key={type} value={type}>
                {es.assets.types[type]}
              </option>
            ))}
          </SelectField>
          <SelectField label={es.assets.category} error={errors.categoryId?.message} {...register('categoryId')}>
            <option value="">{es.assets.chooseCategory}</option>
            {categories.map((category) => (
              <option key={category.id} value={category.id}>
                {category.name}
              </option>
            ))}
          </SelectField>
          <TextField label={es.assets.manufacturer} maxLength={100} error={errors.manufacturer?.message} {...register('manufacturer')} />
          <TextField label={es.assets.model} maxLength={120} error={errors.model?.message} {...register('model')} />
          <SelectField label={es.assets.location} optional error={errors.locationId?.message} {...register('locationId')}>
            <option value="">{es.assets.noLocation}</option>
            {locations.map((location) => (
              <option key={location.id} value={location.id}>
                {location.name}
              </option>
            ))}
          </SelectField>
        </div>
        <TextareaField label={es.assets.description} optional rows={3} maxLength={2000} error={errors.description?.message} {...register('description')} />
      </fieldset>

      <fieldset className="space-y-5">
        <legend className="text-base font-semibold text-slate-900">{es.assets.purchaseTitle}</legend>
        <div className="grid gap-5 sm:grid-cols-2">
          <TextField label={es.assets.purchaseDate} optional type="date" error={errors.purchaseDate?.message} {...register('purchaseDate')} />
          <TextField label={es.assets.warrantyEnd} optional type="date" error={errors.warrantyEnd?.message} {...register('warrantyEnd')} />
          <TextField label={es.assets.supplier} optional maxLength={120} error={errors.supplier?.message} {...register('supplier')} />
          <TextField label={es.assets.cost} optional inputMode="decimal" placeholder="0,00" error={errors.cost?.message} {...register('cost')} />
        </div>
        <TextareaField label={es.assets.notes} optional hint={es.assets.notesHint} rows={3} maxLength={2000} error={errors.notes?.message} {...register('notes')} />
      </fieldset>

      <div className="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
        {onCancel && (
          <Button variant="secondary" onClick={onCancel}>
            {es.common.cancel}
          </Button>
        )}
        <Button type="submit" disabled={isSubmitting}>
          {isSubmitting ? es.assets.submitting : submitLabel}
        </Button>
      </div>
    </form>
  );
}
