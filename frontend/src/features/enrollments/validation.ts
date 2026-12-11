import type { FieldErrors } from '@/features/settings/api';
import type { Guardian, GuardianInput, EnrollmentDraft, Relationship, Student, StudentInput } from './api';

export const RELATIONSHIP_LABELS: Record<Relationship, string> = {
  father: 'Père',
  mother: 'Mère',
  tutor: 'Tuteur',
  other: 'Autre',
};

export interface StudentValues {
  last_name: string;
  first_name: string;
  birth_date: string;
  gender: '' | 'F' | 'M';
}

export interface GuardianValues {
  full_name: string;
  phone_momo: string;
  email: string;
}

export type Mode = 'search' | 'create';

export interface StudentChoice {
  mode: Mode;
  existing: Student | null;
  values: StudentValues;
}

export interface GuardianChoice {
  /** « skip » : le parent payeur est déjà rattaché à l'élève (élève existant seulement). */
  mode: Mode | 'skip';
  existing: Guardian | null;
  values: GuardianValues;
  relationship: Relationship;
}

export const emptyStudent: StudentChoice = {
  mode: 'search',
  existing: null,
  values: { last_name: '', first_name: '', birth_date: '', gender: '' },
};

export const emptyGuardian: GuardianChoice = {
  mode: 'search',
  existing: null,
  values: { full_name: '', phone_momo: '', email: '' },
  relationship: 'father',
};

/** Numéro saisi (« 01 97 00 00 00 », « +229 … ») vers le format du contrat (+?, 8 à 15 chiffres), ou null. */
export function normalizePhone(input: string): string | null {
  const text = input.replace(/[\s.-]/g, '');
  if (/^01\d{8}$/.test(text)) return `+229${text}`;
  return /^\+?\d{8,15}$/.test(text) ? text : null;
}

const REQUIRED = 'Ce champ est obligatoire.';
const isEmail = (value: string) => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
const today = () => new Date().toISOString().slice(0, 10);

function compact(errors: Record<string, string | undefined>): FieldErrors {
  return Object.fromEntries(Object.entries(errors).filter((entry): entry is [string, string] => Boolean(entry[1])));
}

export function validateStudent(values: StudentValues): { errors: FieldErrors } | { value: StudentInput } {
  const birth = values.birth_date.trim();
  const errors = compact({
    last_name: values.last_name.trim() ? undefined : REQUIRED,
    first_name: values.first_name.trim() ? undefined : REQUIRED,
    birth_date: !birth ? REQUIRED : !/^\d{4}-\d{2}-\d{2}$/.test(birth) ? 'Date invalide.' : birth > today() ? 'La date de naissance ne peut pas être dans le futur.' : undefined,
    gender: values.gender ? undefined : 'Choisissez le sexe.',
  });
  if (Object.keys(errors).length > 0 || values.gender === '') return { errors };
  return { value: { last_name: values.last_name.trim(), first_name: values.first_name.trim(), birth_date: birth, gender: values.gender } };
}

export function validateGuardian(values: GuardianValues): { errors: FieldErrors } | { value: GuardianInput } {
  const phone = normalizePhone(values.phone_momo);
  const email = values.email.trim();
  const errors = compact({
    full_name: values.full_name.trim() ? undefined : REQUIRED,
    phone_momo: !values.phone_momo.trim() ? REQUIRED : phone ? undefined : 'Numéro invalide, par exemple 01 97 00 00 00.',
    email: email && !isEmail(email) ? 'Adresse e-mail invalide.' : undefined,
  });
  if (Object.keys(errors).length > 0 || !phone) return { errors };
  return { value: { full_name: values.full_name.trim(), phone_momo: phone, email_notifications: true, ...(email ? { email } : {}) } };
}

export interface Identity {
  student: EnrollmentDraft['student'];
  guardian?: EnrollmentDraft['guardian'];
  relationship: Relationship;
}

/** Étape 1 : l'élève et le parent payeur sont choisis ou saisis correctement. */
export function validateIdentity(student: StudentChoice, guardian: GuardianChoice): { errors: FieldErrors } | { value: Identity } {
  const errors: FieldErrors = {};
  let studentPart: Identity['student'] | undefined;
  let guardianPart: Identity['guardian'];

  if (student.mode === 'search') {
    if (student.existing) studentPart = { existing: student.existing };
    else errors.student_id = 'Recherchez et sélectionnez un élève.';
  } else {
    const result = validateStudent(student.values);
    if ('errors' in result) Object.assign(errors, result.errors);
    else studentPart = { create: result.value };
  }

  // Un nouvel élève n'a encore aucun parent : le parent payeur est obligatoire.
  const mode = student.mode === 'create' && guardian.mode === 'skip' ? 'search' : guardian.mode;
  if (mode === 'search') {
    if (guardian.existing) guardianPart = { existing: guardian.existing };
    else errors.guardian_id = 'Recherchez et sélectionnez le parent payeur.';
  } else if (mode === 'create') {
    const result = validateGuardian(guardian.values);
    if ('errors' in result) Object.assign(errors, result.errors);
    else guardianPart = { create: result.value };
  }

  if (!studentPart || Object.keys(errors).length > 0) return { errors };
  return { value: { student: studentPart, guardian: guardianPart, relationship: guardian.relationship } };
}

/** Étape 2 : une année et une classe sont choisies. */
export function validateClassStep(academicYearId: number | undefined, classId: number | undefined): FieldErrors {
  return compact({
    academic_year_id: academicYearId === undefined ? 'Choisissez l’année scolaire.' : undefined,
    class_id: classId === undefined ? 'Choisissez la classe.' : undefined,
  });
}
