import { describe, expect, it } from 'vitest';
import {
  emptyGuardian,
  emptyStudent,
  normalizePhone,
  validateClassStep,
  validateGuardian,
  validateIdentity,
  validateStudent,
} from './validation';

describe('US-20 — numéros de téléphone', () => {
  it.each([
    ['01 97 00 00 00', '+2290197000000'],
    ['+229 01 97 00 00 00', '+2290197000000'],
    ['0197000000', '+2290197000000'],
    ['+22997000000', '+22997000000'],
  ])('« %s » devient %s', (input, expected) => {
    expect(normalizePhone(input)).toBe(expected);
  });

  it.each(['', '123', 'abc', '+1234567890123456'])('refuse « %s »', (input) => {
    expect(normalizePhone(input)).toBeNull();
  });
});

describe('US-20 — élève', () => {
  it('exige nom, prénoms, date et sexe', () => {
    const result = validateStudent(emptyStudent.values);
    expect(result).toEqual({
      errors: {
        last_name: 'Ce champ est obligatoire.',
        first_name: 'Ce champ est obligatoire.',
        birth_date: 'Ce champ est obligatoire.',
        gender: 'Choisissez le sexe.',
      },
    });
  });

  it('refuse une date de naissance future', () => {
    const result = validateStudent({ last_name: 'A', first_name: 'B', birth_date: '2999-01-01', gender: 'F' });
    expect(result).toEqual({ errors: { birth_date: 'La date de naissance ne peut pas être dans le futur.' } });
  });

  it('accepte une saisie valide et retire les espaces autour', () => {
    const result = validateStudent({ last_name: ' Lokossou ', first_name: 'Nadège', birth_date: '2012-05-04', gender: 'F' });
    expect(result).toEqual({ value: { last_name: 'Lokossou', first_name: 'Nadège', birth_date: '2012-05-04', gender: 'F' } });
  });
});

describe('US-20 — parent', () => {
  it('contrôle le téléphone et l’e-mail', () => {
    const result = validateGuardian({ full_name: 'Barnabé', phone_momo: '12', email: 'pas-un-mail' });
    expect(result).toEqual({ errors: { phone_momo: 'Numéro invalide, par exemple 01 97 00 00 00.', email: 'Adresse e-mail invalide.' } });
  });

  it('envoie le numéro au format du contrat, sans e-mail vide', () => {
    expect(validateGuardian({ full_name: 'Barnabé', phone_momo: '01 97 00 00 00', email: '' })).toEqual({
      value: { full_name: 'Barnabé', phone_momo: '+2290197000000', email_notifications: true },
    });
  });
});

describe('US-20 — étape 1', () => {
  const student = { id: 21, first_name: 'Sènami', last_name: 'Houénou', birth_date: '2013-01-01', gender: 'F' as const };
  const guardian = { id: 9, full_name: 'Mawuli Houénou', phone_momo: '+22996104522', email_notifications: true };

  it('demande de sélectionner un élève et un parent', () => {
    expect(validateIdentity(emptyStudent, emptyGuardian)).toEqual({
      errors: { student_id: 'Recherchez et sélectionnez un élève.', guardian_id: 'Recherchez et sélectionnez le parent payeur.' },
    });
  });

  it('accepte un élève existant dont le parent est déjà rattaché', () => {
    const result = validateIdentity({ ...emptyStudent, existing: student }, { ...emptyGuardian, mode: 'skip' });
    expect(result).toEqual({ value: { student: { existing: student }, guardian: undefined, relationship: 'father' } });
  });

  it('impose un parent à un nouvel élève, même si « déjà rattaché » était choisi', () => {
    const result = validateIdentity({ ...emptyStudent, mode: 'create', values: { last_name: 'A', first_name: 'B', birth_date: '2012-05-04', gender: 'M' } }, { ...emptyGuardian, mode: 'skip' });
    expect(result).toEqual({ errors: { guardian_id: 'Recherchez et sélectionnez le parent payeur.' } });
  });

  it('transmet l’élève et le parent choisis avec leur lien', () => {
    const result = validateIdentity({ ...emptyStudent, existing: student }, { ...emptyGuardian, existing: guardian, relationship: 'mother' });
    expect(result).toEqual({ value: { student: { existing: student }, guardian: { existing: guardian }, relationship: 'mother' } });
  });
});

describe('US-20 — étape 2', () => {
  it('exige une année et une classe', () => {
    expect(validateClassStep(undefined, undefined)).toEqual({ academic_year_id: 'Choisissez l’année scolaire.', class_id: 'Choisissez la classe.' });
    expect(validateClassStep(1, 7)).toEqual({});
  });
});
