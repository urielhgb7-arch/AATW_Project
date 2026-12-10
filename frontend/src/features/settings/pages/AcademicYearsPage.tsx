import { useState } from 'react';
import { formatDate } from '@/lib/format';
import { useList, type AcademicYear, type AcademicYearInput } from '../api';
import { compact, FormModal, required } from '../components/FormModal';
import { ResourceList } from '../components/ResourceList';
import { Field } from '../components/ui';

export function AcademicYearsPage() {
  const years = useList<AcademicYear>('academic-years');
  const [editing, setEditing] = useState<AcademicYear | 'new' | null>(null);

  return (
    <>
      <ResourceList
        resource="academic-years"
        title="Années scolaires"
        addLabel="Ajouter une année"
        rows={years.data}
        isLoading={years.isPending}
        isError={years.isError}
        describe={(year) => year.label}
        onAdd={() => setEditing('new')}
        onEdit={setEditing}
        columns={[
          { header: 'Année', render: (year) => year.label },
          { header: 'Début', render: (year) => formatDate(year.start_date) },
          { header: 'Fin', render: (year) => formatDate(year.end_date) },
          { header: 'En cours', render: (year) => (year.is_current ? 'Oui' : '') },
        ]}
      />
      {editing && <AcademicYearForm year={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
    </>
  );
}

function AcademicYearForm({ year, onClose }: { year?: AcademicYear; onClose: () => void }) {
  const [label, setLabel] = useState(year?.label ?? '');
  const [start, setStart] = useState(year?.start_date ?? '');
  const [end, setEnd] = useState(year?.end_date ?? '');
  const [isCurrent, setIsCurrent] = useState(year?.is_current ?? false);

  const build = () => {
    const errors = compact({
      label: required(label),
      start_date: required(start),
      end_date: required(end) ?? (start && end <= start ? 'La fin doit être postérieure au début.' : undefined),
    });
    if (Object.keys(errors).length) return { errors };
    return { body: { label: label.trim(), start_date: start, end_date: end, is_current: isCurrent } satisfies AcademicYearInput };
  };

  return (
    <FormModal<AcademicYearInput> resource="academic-years" title={year ? 'Modifier l’année' : 'Ajouter une année'} id={year?.id} onClose={onClose} build={build}>
      {({ errors }) => (
        <>
          <Field label="Libellé" value={label} onChange={(e) => setLabel(e.target.value)} error={errors.label} placeholder="2027-2028" />
          <Field label="Début" type="date" value={start} onChange={(e) => setStart(e.target.value)} error={errors.start_date} />
          <Field label="Fin" type="date" value={end} onChange={(e) => setEnd(e.target.value)} error={errors.end_date} />
          <label>
            <input type="checkbox" checked={isCurrent} onChange={(e) => setIsCurrent(e.target.checked)} /> Année en cours
          </label>
          {errors.is_current && <p style={{ margin: 0, color: '#b42318' }}>{errors.is_current}</p>}
        </>
      )}
    </FormModal>
  );
}
