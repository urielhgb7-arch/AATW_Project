import type { ReactNode } from 'react';
import type { FieldErrors } from '@/features/settings/api';
import { useGuardianSearch, useStudentSearch, type Guardian, type Relationship, type Student } from '../api';
import { RELATIONSHIP_LABELS, type GuardianChoice, type StudentChoice } from '../validation';
import { SearchPicker } from './SearchPicker';
import { Field, SelectField } from './ui';

export const studentLabel = (student: Student) => `${student.last_name} ${student.first_name}${student.matricule ? ` · ${student.matricule}` : ''}`;
export const guardianLabel = (guardian: Guardian) => `${guardian.full_name} · ${guardian.phone_momo}`;

const grid = { display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(220px, 1fr))', gap: 12 } as const;

function Choice({ name, checked, onChange, children }: { name: string; checked: boolean; onChange: () => void; children: ReactNode }) {
  return (
    <label style={{ display: 'inline-flex', gap: 6, alignItems: 'center', marginRight: 16 }}>
      <input type="radio" name={name} checked={checked} onChange={onChange} />
      {children}
    </label>
  );
}

function Selected({ text, onChange }: { text: string; onChange: () => void }) {
  return (
    <p style={{ display: 'flex', gap: 12, alignItems: 'center', margin: 0 }}>
      <strong>{text}</strong>
      <button type="button" onClick={onChange}>
        Changer
      </button>
    </p>
  );
}

interface IdentityStepProps {
  student: StudentChoice;
  guardian: GuardianChoice;
  onStudent: (next: StudentChoice) => void;
  onGuardian: (next: GuardianChoice) => void;
  errors: FieldErrors;
}

/** Étape 1 : l'élève (recherché ou nouveau) et son parent payeur. */
export function IdentityStep({ student, guardian, onStudent, onGuardian, errors }: IdentityStepProps) {
  const setStudentField = (field: keyof StudentChoice['values'], value: string) =>
    onStudent({ ...student, values: { ...student.values, [field]: value } });
  const setGuardianField = (field: keyof GuardianChoice['values'], value: string) =>
    onGuardian({ ...guardian, values: { ...guardian.values, [field]: value } });
  const canSkipGuardian = student.mode === 'search';

  return (
    <>
      <fieldset style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
        <legend>Élève</legend>
        <div>
          <Choice name="student-mode" checked={student.mode === 'search'} onChange={() => onStudent({ ...student, mode: 'search' })}>
            Élève déjà enregistré
          </Choice>
          <Choice name="student-mode" checked={student.mode === 'create'} onChange={() => onStudent({ ...student, mode: 'create' })}>
            Nouvel élève
          </Choice>
        </div>

        {student.mode === 'search' &&
          (student.existing ? (
            <Selected text={studentLabel(student.existing)} onChange={() => onStudent({ ...student, existing: null })} />
          ) : (
            <SearchPicker label="Rechercher un élève (nom ou matricule)" search={useStudentSearch} describe={studentLabel} onPick={(existing) => onStudent({ ...student, existing })} error={errors.student_id} />
          ))}

        {student.mode === 'create' && (
          <div style={grid}>
            <Field label="Nom" value={student.values.last_name} onChange={(e) => setStudentField('last_name', e.target.value)} error={errors.last_name} placeholder="Ex. Lokossou" />
            <Field label="Prénoms" value={student.values.first_name} onChange={(e) => setStudentField('first_name', e.target.value)} error={errors.first_name} placeholder="Ex. Nadège Afiavi" />
            <Field label="Date de naissance" type="date" value={student.values.birth_date} onChange={(e) => setStudentField('birth_date', e.target.value)} error={errors.birth_date} />
            <SelectField
              label="Sexe"
              value={student.values.gender}
              onChange={(e) => setStudentField('gender', e.target.value)}
              error={errors.gender}
              placeholder="Sélectionner"
              options={[
                { value: 'F', label: 'Féminin' },
                { value: 'M', label: 'Masculin' },
              ]}
            />
          </div>
        )}
      </fieldset>

      <fieldset style={{ display: 'flex', flexDirection: 'column', gap: 12 }}>
        <legend>Parent payeur</legend>
        <div>
          <Choice name="guardian-mode" checked={guardian.mode === 'search'} onChange={() => onGuardian({ ...guardian, mode: 'search' })}>
            Parent déjà enregistré
          </Choice>
          <Choice name="guardian-mode" checked={guardian.mode === 'create'} onChange={() => onGuardian({ ...guardian, mode: 'create' })}>
            Nouveau parent
          </Choice>
          {canSkipGuardian && (
            <Choice name="guardian-mode" checked={guardian.mode === 'skip'} onChange={() => onGuardian({ ...guardian, mode: 'skip' })}>
              Déjà rattaché à l’élève
            </Choice>
          )}
        </div>

        {guardian.mode === 'search' &&
          (guardian.existing ? (
            <Selected text={guardianLabel(guardian.existing)} onChange={() => onGuardian({ ...guardian, existing: null })} />
          ) : (
            <SearchPicker label="Rechercher un parent (nom ou téléphone)" search={useGuardianSearch} describe={guardianLabel} onPick={(existing) => onGuardian({ ...guardian, existing })} error={errors.guardian_id} />
          ))}

        {guardian.mode === 'create' && (
          <div style={grid}>
            <Field label="Nom du parent / tuteur" value={guardian.values.full_name} onChange={(e) => setGuardianField('full_name', e.target.value)} error={errors.full_name} placeholder="Ex. Barnabé Lokossou" />
            <Field label="Téléphone Mobile Money" type="tel" inputMode="tel" value={guardian.values.phone_momo} onChange={(e) => setGuardianField('phone_momo', e.target.value)} error={errors.phone_momo} placeholder="01 97 00 00 00" />
            <Field label="Adresse e-mail (facultative)" type="email" value={guardian.values.email} onChange={(e) => setGuardianField('email', e.target.value)} error={errors.email} placeholder="nom@exemple.bj" hint="Le lien d’activation du compte parent y sera envoyé." />
          </div>
        )}

        {guardian.mode !== 'skip' && (
          <SelectField
            label="Lien avec l’élève"
            value={guardian.relationship}
            onChange={(e) => onGuardian({ ...guardian, relationship: e.target.value as Relationship })}
            error={errors.relationship}
            options={Object.entries(RELATIONSHIP_LABELS).map(([value, label]) => ({ value, label }))}
          />
        )}
      </fieldset>
    </>
  );
}
