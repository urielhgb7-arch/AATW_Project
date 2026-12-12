import type { FieldErrors } from '@/features/settings/api';
import { formatAmount } from '@/lib/format';
import type { AcademicYear, FeeSchedule, SchoolClass } from '../api';
import { optionalSchedules } from '../summary';
import { SelectField } from './ui';

interface ClassStepProps {
  years: AcademicYear[] | undefined;
  classes: SchoolClass[] | undefined;
  schedules: FeeSchedule[] | undefined;
  loading: boolean;
  failed: boolean;
  academicYearId: number | undefined;
  classId: number | undefined;
  optionalFeeTypeIds: number[];
  onYear: (id: number | undefined) => void;
  onClass: (id: number | undefined) => void;
  onToggleFee: (feeTypeId: number) => void;
  errors: FieldErrors;
}

const toId = (value: string) => (value === '' ? undefined : Number(value));

/** Étape 2 : année, classe, puis les frais généraux facultatifs du niveau de la classe. */
export function ClassStep({ years, classes, schedules, loading, failed, academicYearId, classId, optionalFeeTypeIds, onYear, onClass, onToggleFee, errors }: ClassStepProps) {
  const optional = schedules ? optionalSchedules(schedules) : [];

  return (
    <>
      {failed && <p role="alert">Impossible de charger les années, les classes ou les barèmes. Réessayez.</p>}
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12 }}>
        <SelectField
          label="Année scolaire"
          value={academicYearId ?? ''}
          onChange={(e) => onYear(toId(e.target.value))}
          error={errors.academic_year_id}
          placeholder="Sélectionner"
          options={(years ?? []).map((year) => ({ value: year.id, label: year.label }))}
        />
        <SelectField
          label="Classe"
          value={classId ?? ''}
          onChange={(e) => onClass(toId(e.target.value))}
          error={errors.class_id}
          placeholder="Sélectionner une classe"
          options={(classes ?? []).map((schoolClass) => ({ value: schoolClass.id, label: `${schoolClass.name} (${schoolClass.level})` }))}
        />
      </div>
      {errors.optional_fee_type_ids && <p role="alert">{errors.optional_fee_type_ids}</p>}

      {classId !== undefined && (
        <fieldset style={{ display: 'flex', flexDirection: 'column', gap: 8 }}>
          <legend>Frais généraux facultatifs</legend>
          {loading && !schedules && <p role="status">Chargement des frais…</p>}
          {schedules && optional.length === 0 && <p>Aucun frais facultatif pour ce niveau.</p>}
          {optional.map((schedule) => (
            <label key={schedule.fee_type_id} style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
              <input type="checkbox" checked={optionalFeeTypeIds.includes(schedule.fee_type_id)} onChange={() => onToggleFee(schedule.fee_type_id)} />
              {schedule.fee_type?.label} — {formatAmount(schedule.amount)}
            </label>
          ))}
        </fieldset>
      )}
    </>
  );
}
