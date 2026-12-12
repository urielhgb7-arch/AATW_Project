import { useMutation, useQuery } from '@tanstack/react-query';
import { useRef } from 'react';
import { describeError, type FieldErrors } from '@/features/settings/api';
import { api } from '@/lib/api';
import type { Schemas } from '@/types';

export type Student = Schemas['Student'];
export type StudentInput = Schemas['StudentInput'];
export type Guardian = Schemas['Guardian'];
export type GuardianInput = Schemas['GuardianInput'];
export type Enrollment = Schemas['Enrollment'];
export type Statement = Schemas['Statement'];
export type AcademicYear = Schemas['AcademicYear'];
export type SchoolClass = Schemas['SchoolClass'];
export type FeeSchedule = Schemas['FeeSchedule'];
export type Relationship = 'father' | 'mother' | 'tutor' | 'other';

interface Page<T> {
  data: T[];
}

const PER_PAGE = 100;
const SEARCH_LIMIT = 8;
export const MIN_SEARCH_LENGTH = 2;
const formKey = ['enrollment-form'] as const;

async function list<T>(path: string, params: Record<string, string | number>): Promise<T[]> {
  return (await api.get<Page<T>>(path, { params })).data.data;
}

export function useAcademicYears() {
  return useQuery({
    queryKey: [...formKey, 'academic-years'],
    queryFn: () => list<AcademicYear>('/academic-years', { per_page: PER_PAGE }),
  });
}

export function useClasses(academicYearId: number | undefined) {
  return useQuery({
    queryKey: [...formKey, 'classes', academicYearId],
    queryFn: () => list<SchoolClass>('/classes', { academic_year_id: academicYearId ?? 0, per_page: PER_PAGE }),
    enabled: academicYearId !== undefined,
  });
}

/** Barèmes d'un niveau pour une année : frais d'inscription, scolarité et frais généraux. */
export function useFeeSchedules(academicYearId: number | undefined, level: string | undefined) {
  return useQuery({
    queryKey: [...formKey, 'fee-schedules', academicYearId, level],
    queryFn: () => list<FeeSchedule>('/fee-schedules', { academic_year_id: academicYearId ?? 0, level: level ?? '', per_page: PER_PAGE }),
    enabled: academicYearId !== undefined && Boolean(level),
  });
}

export function useStudentSearch(term: string) {
  const q = term.trim();
  return useQuery({
    queryKey: [...formKey, 'students', q],
    queryFn: () => list<Student>('/students', { q, per_page: SEARCH_LIMIT }),
    enabled: q.length >= MIN_SEARCH_LENGTH,
  });
}

export function useGuardianSearch(term: string) {
  const q = term.trim();
  return useQuery({
    queryKey: [...formKey, 'guardians', q],
    queryFn: () => list<Guardian>('/guardians', { q, per_page: SEARCH_LIMIT }),
    enabled: q.length >= MIN_SEARCH_LENGTH,
  });
}

/** Ce que l'assistant a décidé, prêt à être envoyé : un élève et un parent existants ou à créer. */
export interface EnrollmentDraft {
  student: { existing: Student } | { create: StudentInput };
  guardian?: { existing: Guardian } | { create: GuardianInput };
  relationship: Relationship;
  academicYearId: number;
  classId: number;
  optionalFeeTypeIds: number[];
}

export type Stage = 'student' | 'guardian' | 'enrollment';

/** Une erreur d'API, avec l'appel de la suite d'inscription qui l'a provoquée. */
export class StageError extends Error {
  constructor(
    readonly stage: Stage,
    readonly original: unknown,
  ) {
    super(`Échec à l'appel « ${stage} »`);
  }
}

/** Ce qui est déjà créé côté serveur : une nouvelle tentative ne recrée pas l'élève ni le parent. */
interface Progress {
  studentId?: number;
  guardianId?: number;
  attached?: boolean;
}

async function at<T>(stage: Stage, run: () => Promise<T>): Promise<T> {
  try {
    return await run();
  } catch (error) {
    throw new StageError(stage, error);
  }
}

function requireId(id: number | undefined): number {
  if (id === undefined) throw new Error('Réponse sans identifiant.');
  return id;
}

/**
 * Crée l'élève et le parent si besoin, rattache le parent payeur, puis crée l'inscription (statut pending).
 * Les appels s'enchaînent : en cas d'échec au milieu, les ressources déjà créées sont conservées pour la nouvelle tentative.
 */
export function useCreateEnrollment() {
  const progress = useRef<Progress>({});

  const mutation = useMutation({
    mutationFn: async (draft: EnrollmentDraft): Promise<Enrollment> => {
      const done = progress.current;

      if (done.studentId === undefined) {
        const { student } = draft;
        done.studentId =
          'existing' in student
            ? requireId(student.existing.id)
            : await at('student', async () => requireId((await api.post<Student>('/students', student.create)).data.id));
      }
      const studentId = done.studentId;

      if (draft.guardian && !done.attached) {
        const { guardian } = draft;
        if (done.guardianId === undefined) {
          done.guardianId =
            'existing' in guardian
              ? requireId(guardian.existing.id)
              : await at('guardian', async () => requireId((await api.post<Guardian>('/guardians', guardian.create)).data.id));
        }
        const guardianId = done.guardianId;
        await at('guardian', () =>
          api.post(`/students/${studentId}/guardians`, { guardian_id: guardianId, relationship: draft.relationship, is_payer: true }),
        );
        done.attached = true;
      }

      return at('enrollment', async () =>
        (
          await api.post<Enrollment>('/enrollments', {
            student_id: studentId,
            academic_year_id: draft.academicYearId,
            class_id: draft.classId,
            optional_fee_type_ids: draft.optionalFeeTypeIds,
          })
        ).data,
      );
    },
  });

  /** À appeler quand l'utilisateur change l'élève ou le parent après un échec partiel. */
  const resetProgress = () => {
    progress.current = {};
  };

  return { ...mutation, resetProgress };
}

/** POST /enrollments/{id}/confirm : exige que les frais d'inscription soient réglés. */
export function useConfirmEnrollment() {
  return useMutation({
    mutationFn: async (enrollmentId: number) => (await api.post<Statement>(`/enrollments/${enrollmentId}/confirm`)).data,
  });
}

/** Étape de l'assistant concernée par une erreur : 0 élève et parent, 1 classe et frais. */
export function stepOf(stage: Stage): 0 | 1 {
  return stage === 'enrollment' ? 1 : 0;
}

export interface DescribedError {
  /** Étape à rouvrir pour corriger, ou undefined pour rester sur place. */
  step?: 0 | 1;
  fields: FieldErrors;
  message: string | null;
}

/** Traduit l'échec de la suite d'appels en erreurs par champ ou en message, avec l'étape à rouvrir. */
export function describeStageError(error: unknown): DescribedError {
  if (!(error instanceof StageError)) return { ...describeError(error) };
  const described = describeError(error.original);
  return { step: stepOf(error.stage), ...described };
}
