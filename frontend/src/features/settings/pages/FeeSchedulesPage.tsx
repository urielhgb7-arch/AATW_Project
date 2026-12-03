import { useState } from 'react';
import { formatAmount } from '@/lib/format';
import { useList, type AcademicYear, type FeeSchedule, type FeeScheduleInput, type FeeType } from '../api';
import { compact, FormModal, required, toInteger } from '../components/FormModal';
import { ResourceList } from '../components/ResourceList';
import { Field, SelectField } from '../components/ui';

export function FeeSchedulesPage() {
  const schedules = useList<FeeSchedule>('fee-schedules');
  const years = useList<AcademicYear>('academic-years');
  const types = useList<FeeType>('fee-types');
  const [editing, setEditing] = useState<FeeSchedule | 'new' | null>(null);
  const yearLabel = (id: number) => years.data?.find((year) => year.id === id)?.label ?? '—';
  const typeLabel = (row: FeeSchedule) => row.fee_type?.label ?? types.data?.find((type) => type.id === row.fee_type_id)?.label ?? '—';

  return (
    <>
      <ResourceList
        resource="fee-schedules"
        title="Barèmes"
        addLabel="Ajouter un barème"
        rows={schedules.data}
        isLoading={schedules.isPending}
        isError={schedules.isError}
        describe={(row) => `${typeLabel(row)} ${row.level}`}
        onAdd={() => setEditing('new')}
        onEdit={setEditing}
        columns={[
          { header: 'Niveau', render: (row) => row.level },
          { header: 'Type de frais', render: typeLabel },
          { header: 'Année', render: (row) => yearLabel(row.academic_year_id) },
          { header: 'Montant', render: (row) => formatAmount(row.amount) },
        ]}
      />
      <p>Une modification n’a pas d’effet sur les inscriptions déjà confirmées.</p>
      {editing && (
        <FeeScheduleForm row={editing === 'new' ? undefined : editing} years={years.data ?? []} types={types.data ?? []} onClose={() => setEditing(null)} />
      )}
    </>
  );
}

interface FormProps {
  row?: FeeSchedule;
  years: AcademicYear[];
  types: FeeType[];
  onClose: () => void;
}

function FeeScheduleForm({ row, years, types, onClose }: FormProps) {
  const [typeId, setTypeId] = useState(row?.fee_type_id?.toString() ?? '');
  const [level, setLevel] = useState(row?.level ?? '');
  const [yearId, setYearId] = useState(row?.academic_year_id?.toString() ?? '');
  const [amount, setAmount] = useState(row?.amount?.toString() ?? '');

  const build = () => {
    const value = toInteger(amount.replace(/\s/g, ''));
    const errors = compact({
      fee_type_id: required(typeId),
      level: required(level),
      academic_year_id: required(yearId),
      amount: required(amount) ?? (value === null ? 'Saisissez un montant entier en FCFA.' : undefined),
    });
    if (Object.keys(errors).length || value === null) return { errors };
    return { body: { fee_type_id: Number(typeId), level: level.trim(), academic_year_id: Number(yearId), amount: value } satisfies FeeScheduleInput };
  };

  return (
    <FormModal<FeeScheduleInput> resource="fee-schedules" title={row ? 'Modifier le barème' : 'Ajouter un barème'} id={row?.id} onClose={onClose} build={build}>
      {({ errors }) => (
        <>
          <SelectField
            label="Type de frais"
            value={typeId}
            onChange={(e) => setTypeId(e.target.value)}
            error={errors.fee_type_id}
            placeholder="Choisir un type"
            options={types.map((type) => ({ value: type.id, label: type.label }))}
          />
          <Field label="Niveau" value={level} onChange={(e) => setLevel(e.target.value)} error={errors.level} placeholder="6e" />
          <SelectField
            label="Année scolaire"
            value={yearId}
            onChange={(e) => setYearId(e.target.value)}
            error={errors.academic_year_id}
            placeholder="Choisir une année"
            options={years.map((year) => ({ value: year.id, label: year.label }))}
          />
          <Field label="Montant (FCFA)" inputMode="numeric" value={amount} onChange={(e) => setAmount(e.target.value)} error={errors.amount} />
        </>
      )}
    </FormModal>
  );
}
