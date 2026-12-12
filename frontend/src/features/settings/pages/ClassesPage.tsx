import { useState } from 'react';
import { useList, type AcademicYear, type SchoolClass, type SchoolClassInput } from '../api';
import { compact, FormModal, required, toInteger } from '../components/FormModal';
import { ResourceList } from '../components/ResourceList';
import { Field, SelectField } from '../components/ui';

export function ClassesPage() {
  const classes = useList<SchoolClass>('classes');
  const years = useList<AcademicYear>('academic-years');
  const [editing, setEditing] = useState<SchoolClass | 'new' | null>(null);
  const yearLabel = (id: number) => years.data?.find((year) => year.id === id)?.label ?? '—';

  return (
    <>
      <ResourceList
        resource="classes"
        title="Classes"
        addLabel="Ajouter une classe"
        rows={classes.data}
        isLoading={classes.isPending}
        isError={classes.isError}
        describe={(item) => item.name}
        onAdd={() => setEditing('new')}
        onEdit={setEditing}
        columns={[
          { header: 'Classe', render: (item) => item.name },
          { header: 'Niveau', render: (item) => item.level },
          { header: 'Année', render: (item) => yearLabel(item.academic_year_id) },
          { header: 'Inscrits', render: (item) => item.enrolled_count ?? 0 },
          { header: 'Capacité', render: (item) => item.capacity ?? '—' },
        ]}
      />
      {editing && <ClassForm item={editing === 'new' ? undefined : editing} years={years.data ?? []} onClose={() => setEditing(null)} />}
    </>
  );
}

function ClassForm({ item, years, onClose }: { item?: SchoolClass; years: AcademicYear[]; onClose: () => void }) {
  const [name, setName] = useState(item?.name ?? '');
  const [level, setLevel] = useState(item?.level ?? '');
  const [capacity, setCapacity] = useState(item?.capacity?.toString() ?? '');
  const [yearId, setYearId] = useState(item?.academic_year_id?.toString() ?? '');

  const build = () => {
    const cap = capacity.trim() === '' ? undefined : toInteger(capacity);
    const errors = compact({
      name: required(name),
      level: required(level),
      academic_year_id: required(yearId),
      capacity: cap === null || cap === 0 ? 'Saisissez un nombre entier supérieur ou égal à 1.' : undefined,
    });
    if (Object.keys(errors).length) return { errors };
    const body: SchoolClassInput = { name: name.trim(), level: level.trim(), academic_year_id: Number(yearId) };
    if (cap) body.capacity = cap;
    return { body };
  };

  return (
    <FormModal<SchoolClassInput> resource="classes" title={item ? 'Modifier la classe' : 'Ajouter une classe'} id={item?.id} onClose={onClose} build={build}>
      {({ errors }) => (
        <>
          <Field label="Nom" value={name} onChange={(e) => setName(e.target.value)} error={errors.name} placeholder="6e A" />
          <Field label="Niveau" value={level} onChange={(e) => setLevel(e.target.value)} error={errors.level} placeholder="6e" />
          <Field label="Capacité" inputMode="numeric" value={capacity} onChange={(e) => setCapacity(e.target.value)} error={errors.capacity} hint="Facultatif" />
          <SelectField
            label="Année scolaire"
            value={yearId}
            onChange={(e) => setYearId(e.target.value)}
            error={errors.academic_year_id}
            placeholder="Choisir une année"
            options={years.map((year) => ({ value: year.id, label: year.label }))}
          />
        </>
      )}
    </FormModal>
  );
}
