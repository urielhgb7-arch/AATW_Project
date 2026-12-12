import { useState } from 'react';
import { formatDate } from '@/lib/format';
import { percentToCents, useList, type AcademicYear, type InstallmentPlan, type InstallmentPlanInput } from '../api';
import { compact, FormModal, required } from '../components/FormModal';
import { ResourceList } from '../components/ResourceList';
import { Field, SelectField } from '../components/ui';

const planKey = (row: { academic_year_id?: number; level?: string }) => `${row.academic_year_id}|${row.level}`;
const formatPercent = (cents: number) => `${(cents / 100).toLocaleString('fr-FR', { maximumFractionDigits: 2 })} %`;

export function InstallmentPlansPage() {
  const tranches = useList<InstallmentPlan>('installment-plans');
  const years = useList<AcademicYear>('academic-years');
  const [editing, setEditing] = useState<InstallmentPlan[] | 'new' | null>(null);
  const yearLabel = (id?: number) => years.data?.find((year) => year.id === id)?.label ?? '—';
  const rows = [...(tranches.data ?? [])].sort((a, b) => planKey(a).localeCompare(planKey(b)) || (a.rank ?? 0) - (b.rank ?? 0));
  const planOf = (row: InstallmentPlan) => rows.filter((other) => planKey(other) === planKey(row));
  const totalOf = (row: InstallmentPlan) => planOf(row).reduce((sum, other) => sum + Math.round((other.percentage ?? 0) * 100), 0);

  return (
    <>
      <ResourceList
        resource="installment-plans"
        title="Plans de tranches"
        addLabel="Définir un plan"
        rows={tranches.isPending ? undefined : rows}
        isLoading={tranches.isPending}
        isError={tranches.isError}
        describe={(row) => `la tranche ${row.rank} ${row.level} ${yearLabel(row.academic_year_id)}`}
        onAdd={() => setEditing('new')}
        onEdit={(row) => setEditing(planOf(row))}
        columns={[
          { header: 'Année', render: (row) => yearLabel(row.academic_year_id) },
          { header: 'Niveau', render: (row) => row.level },
          { header: 'Tranche', render: (row) => row.rank },
          { header: 'Pourcentage', render: (row) => formatPercent(Math.round((row.percentage ?? 0) * 100)) },
          { header: 'Date limite', render: (row) => formatDate(row.due_date) },
          { header: 'Total du plan', render: (row) => formatPercent(totalOf(row)) },
        ]}
      />
      <p>Enregistrer un plan remplace toutes les tranches du niveau pour l’année. Une suppression qui laisserait un plan incomplet est refusée.</p>
      {editing && <PlanForm plan={editing === 'new' ? undefined : editing} years={years.data ?? []} onClose={() => setEditing(null)} />}
    </>
  );
}

interface Row {
  percentage: string;
  due_date: string;
}

function PlanForm({ plan, years, onClose }: { plan?: InstallmentPlan[]; years: AcademicYear[]; onClose: () => void }) {
  const first = plan?.[0];
  const [yearId, setYearId] = useState(first?.academic_year_id?.toString() ?? '');
  const [level, setLevel] = useState(first?.level ?? '');
  const [rows, setRows] = useState<Row[]>(
    plan?.length
      ? plan.map((tranche) => ({ percentage: String(tranche.percentage ?? '').replace('.', ','), due_date: tranche.due_date ?? '' }))
      : [{ percentage: '', due_date: '' }],
  );
  const cents = rows.map((row) => percentToCents(row.percentage));
  const total = cents.reduce<number>((sum, value) => sum + (value ?? 0), 0);
  const complete = total === 10000;

  const update = (index: number, patch: Partial<Row>) => setRows(rows.map((row, i) => (i === index ? { ...row, ...patch } : row)));

  const build = () => {
    const errors = compact({
      academic_year_id: required(yearId),
      level: required(level),
      ...Object.fromEntries(
        rows.flatMap((row, i) => [
          [`installments.${i}.percentage`, required(row.percentage) ?? (cents[i] === null || cents[i] === 0 ? 'Pourcentage supérieur à 0, au centième près.' : undefined)],
          [
            `installments.${i}.due_date`,
            required(row.due_date) ?? (i > 0 && rows[i - 1].due_date && row.due_date <= rows[i - 1].due_date ? 'Doit suivre la tranche précédente.' : undefined),
          ],
        ]),
      ),
    });
    if (Object.keys(errors).length || !complete) return { errors };
    const installments = rows.map((row, i) => ({ rank: i + 1, percentage: (cents[i] ?? 0) / 100, due_date: row.due_date }));
    return { body: { academic_year_id: Number(yearId), level: level.trim(), installments } satisfies InstallmentPlanInput };
  };

  return (
    <FormModal<InstallmentPlanInput> resource="installment-plans" title={plan ? 'Modifier le plan' : 'Définir un plan'} onClose={onClose} build={build} blocked={!complete}>
      {({ errors }) => (
        <>
          <SelectField
            label="Année scolaire"
            value={yearId}
            onChange={(e) => setYearId(e.target.value)}
            error={errors.academic_year_id}
            placeholder="Choisir une année"
            options={years.map((year) => ({ value: year.id, label: year.label }))}
          />
          <Field label="Niveau" value={level} onChange={(e) => setLevel(e.target.value)} error={errors.level} placeholder="6e" />
          {errors.installments && <p style={{ margin: 0, color: '#b42318' }}>{errors.installments}</p>}
          {rows.map((row, i) => (
            <fieldset key={i} style={{ display: 'flex', gap: 8, alignItems: 'flex-end', border: 0, padding: 0 }}>
              <legend>Tranche {i + 1}</legend>
              <Field label={`Pourcentage tranche ${i + 1}`} inputMode="decimal" value={row.percentage} onChange={(e) => update(i, { percentage: e.target.value })} error={errors[`installments.${i}.percentage`]} />
              <Field label={`Date limite tranche ${i + 1}`} type="date" value={row.due_date} onChange={(e) => update(i, { due_date: e.target.value })} error={errors[`installments.${i}.due_date`]} />
              {rows.length > 1 && (
                <button type="button" onClick={() => setRows(rows.filter((_, j) => j !== i))} aria-label={`Retirer la tranche ${i + 1}`}>
                  Retirer
                </button>
              )}
            </fieldset>
          ))}
          <button type="button" onClick={() => setRows([...rows, { percentage: '', due_date: '' }])}>
            Ajouter une tranche
          </button>
          <p role="status" aria-live="polite" style={{ margin: 0, fontWeight: 600, color: complete ? '#177245' : '#b42318' }}>
            Total : {formatPercent(total)}
            {complete ? '' : ' — le total doit faire 100 % pour enregistrer.'}
          </p>
        </>
      )}
    </FormModal>
  );
}
