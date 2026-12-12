import axios from 'axios';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Link } from 'react-router-dom';
import { useMe } from '@/features/auth/api';
import { describeError, type FieldErrors } from '@/features/settings/api';
import { formatAmount } from '@/lib/format';
import { paths } from '@/routes/paths';
import {
  describeStageError,
  useAcademicYears,
  useClasses,
  useConfirmEnrollment,
  useCreateEnrollment,
  useFeeSchedules,
  type Enrollment,
} from '../api';
import { ClassStep } from '../components/ClassStep';
import { guardianLabel, IdentityStep, studentLabel } from '../components/IdentityStep';
import { Stepper } from '../components/Stepper';
import { SummaryStep } from '../components/SummaryStep';
import { Alert } from '../components/ui';
import { buildSummary } from '../summary';
import {
  emptyGuardian,
  emptyStudent,
  RELATIONSHIP_LABELS,
  validateClassStep,
  validateIdentity,
  type GuardianChoice,
  type StudentChoice,
} from '../validation';

const STEPS = ['Élève et parent', 'Classe et frais', 'Récapitulatif'];
const ROLES = ['admin', 'secretary'];

/** US-20 : assistant d'inscription en trois étapes, réservé à admin et secretary. */
export function EnrollmentWizardPage() {
  const { data: user, isPending } = useMe();
  // Attendre le rôle : aucune donnée n'est demandée pour un rôle non autorisé.
  if (isPending) return <p role="status">Chargement…</p>;
  if (!user?.role || !ROLES.includes(user.role)) {
    return (
      <main>
        <h1>Inscrire un élève</h1>
        <p role="alert">L’inscription est réservée au secrétariat et à l’administration.</p>
      </main>
    );
  }
  return <Wizard />;
}

function Wizard() {
  const [run, setRun] = useState(0);
  // Une nouvelle inscription repart d'un assistant vierge.
  return <WizardRun key={run} onRestart={() => setRun((value) => value + 1)} />;
}

function WizardRun({ onRestart }: { onRestart: () => void }) {
  const [step, setStep] = useState(0);
  const [student, setStudent] = useState<StudentChoice>(emptyStudent);
  const [guardian, setGuardian] = useState<GuardianChoice>(emptyGuardian);
  const [yearId, setYearId] = useState<number>();
  const [classId, setClassId] = useState<number>();
  const [optionalIds, setOptionalIds] = useState<number[]>([]);
  const [errors, setErrors] = useState<FieldErrors>({});
  const [message, setMessage] = useState<string | null>(null);
  const [created, setCreated] = useState<Enrollment | null>(null);
  const [confirmed, setConfirmed] = useState(false);
  const [confirmMessage, setConfirmMessage] = useState<string | null>(null);
  const heading = useRef<HTMLHeadingElement>(null);

  const years = useAcademicYears();
  const selectedYear = yearId ?? years.data?.find((year) => year.is_current)?.id;
  const classes = useClasses(selectedYear);
  const selectedClass = classes.data?.find((schoolClass) => schoolClass.id === classId);
  const schedules = useFeeSchedules(selectedYear, selectedClass?.level);
  const create = useCreateEnrollment();
  const confirm = useConfirmEnrollment();

  // Le titre de l'étape reçoit le focus à chaque changement d'étape.
  useEffect(() => heading.current?.focus(), [step, created]);

  const studentText = student.mode === 'search' ? (student.existing ? studentLabel(student.existing) : '—') : `${student.values.last_name} ${student.values.first_name}`;

  const summary = buildSummary(schedules.data ?? [], optionalIds);
  const registration = summary.lines.find((line) => line.kind === 'registration')?.amount;

  // Changer l'élève ou le parent après un échec partiel : on repart de zéro côté serveur.
  const changeStudent = (next: StudentChoice) => {
    create.resetProgress();
    setStudent(next);
    // Un nouvel élève n'a pas encore de parent rattaché : « déjà rattaché » n'a plus de sens.
    if (next.mode === 'create' && guardian.mode === 'skip') setGuardian({ ...guardian, mode: 'search' });
  };
  const changeGuardian = (next: GuardianChoice) => {
    create.resetProgress();
    setGuardian(next);
  };

  const changeYear = (id: number | undefined) => {
    setYearId(id);
    setClassId(undefined);
    setOptionalIds([]);
  };
  const changeClass = (id: number | undefined) => {
    setClassId(id);
    setOptionalIds([]);
  };
  const toggleFee = (feeTypeId: number) =>
    setOptionalIds((ids) => (ids.includes(feeTypeId) ? ids.filter((id) => id !== feeTypeId) : [...ids, feeTypeId]));

  const goTo = (next: number) => {
    setErrors({});
    setMessage(null);
    setStep(next);
  };

  const submit = (event: FormEvent) => {
    event.preventDefault();
    if (step === 0) {
      const result = validateIdentity(student, guardian);
      if ('errors' in result) return setErrors(result.errors);
      return goTo(1);
    }
    if (step === 1) {
      const found = validateClassStep(selectedYear, classId);
      if (Object.keys(found).length > 0) return setErrors(found);
      return goTo(2);
    }

    const identity = validateIdentity(student, guardian);
    if ('errors' in identity || selectedYear === undefined || classId === undefined) return goTo(0);
    setMessage(null);
    create.mutate(
      {
        ...identity.value,
        academicYearId: selectedYear,
        classId,
        optionalFeeTypeIds: optionalIds.filter((id) => schedules.data?.some((schedule) => schedule.fee_type_id === id)),
      },
      {
        onSuccess: setCreated,
        onError: (error) => {
          const described = describeStageError(error);
          setErrors(described.fields);
          setMessage(described.message);
          if (described.step !== undefined) setStep(described.step);
        },
      },
    );
  };

  const confirmEnrollment = () => {
    if (created?.id === undefined) return;
    setConfirmMessage(null);
    confirm.mutate(created.id, {
      onSuccess: () => setConfirmed(true),
      onError: (error) => {
        setConfirmMessage(
          axios.isAxiosError(error) && error.response?.status === 409
            ? 'L’inscription ne peut pas être confirmée pour le moment : les frais d’inscription doivent d’abord être réglés en totalité.'
            : (describeError(error).message ?? 'La confirmation a échoué.'),
        );
      },
    });
  };

  if (created) {
    return (
      <main style={{ maxWidth: 720, margin: '0 auto', padding: 16 }}>
        <h1 ref={heading} tabIndex={-1}>Inscription créée</h1>
        <p role="status">
          {studentText} est inscrit(e) en {selectedClass?.name ?? 'classe choisie'} (inscription n° {created.id}), en attente du règlement
          {registration !== undefined && <> des frais d’inscription ({formatAmount(registration)})</>}.
        </p>
        {confirmed && <p role="status"><strong>Inscription confirmée.</strong> Les frais de scolarité ont été générés.</p>}
        {confirmMessage && <Alert>{confirmMessage}</Alert>}
        <div style={{ display: 'flex', gap: 8, flexWrap: 'wrap' }}>
          {!confirmed && (
            <button type="button" onClick={confirmEnrollment} disabled={confirm.isPending}>
              Confirmer l’inscription
            </button>
          )}
          <button type="button" onClick={onRestart}>
            Inscrire un autre élève
          </button>
          <Link to={paths.home}>Retour à l’accueil</Link>
        </div>
      </main>
    );
  }

  const failed = years.isError || classes.isError || schedules.isError;
  const guardianText =
    guardian.mode === 'skip'
      ? 'Déjà rattaché à l’élève'
      : `${guardian.mode === 'search' ? (guardian.existing ? guardianLabel(guardian.existing) : '—') : guardian.values.full_name} (${RELATIONSHIP_LABELS[guardian.relationship]})`;

  return (
    <main style={{ maxWidth: 720, margin: '0 auto', padding: 16 }}>
      <h1>Inscrire un élève</h1>
      <Stepper steps={STEPS} current={step} />
      <form onSubmit={submit} noValidate style={{ display: 'flex', flexDirection: 'column', gap: 16 }}>
        <h2 ref={heading} tabIndex={-1} style={{ margin: 0, fontSize: '1.1rem' }}>
          Étape {step + 1} sur 3 : {STEPS[step]}
        </h2>
        {message && <Alert>{message}</Alert>}

        {step === 0 && <IdentityStep student={student} guardian={guardian} onStudent={changeStudent} onGuardian={changeGuardian} errors={errors} />}
        {step === 1 && (
          <ClassStep
            years={years.data}
            classes={classes.data}
            schedules={schedules.data}
            loading={schedules.isFetching}
            failed={failed}
            academicYearId={selectedYear}
            classId={classId}
            optionalFeeTypeIds={optionalIds}
            onYear={changeYear}
            onClass={changeClass}
            onToggleFee={toggleFee}
            errors={errors}
          />
        )}
        {step === 2 && (
          <SummaryStep
            student={studentText}
            guardian={guardianText}
            className={selectedClass ? `${selectedClass.name} (${selectedClass.level})` : '—'}
            yearLabel={years.data?.find((year) => year.id === selectedYear)?.label ?? '—'}
            lines={summary.lines}
            total={summary.total}
            incomplete={schedules.isError || !schedules.data}
          />
        )}

        <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
          {step > 0 ? (
            <button type="button" onClick={() => goTo(step - 1)}>
              Précédent
            </button>
          ) : (
            <Link to={paths.home}>Annuler</Link>
          )}
          <button type="submit" disabled={create.isPending}>
            {step === 2 ? 'Valider l’inscription' : 'Continuer'}
          </button>
        </div>
      </form>
    </main>
  );
}
