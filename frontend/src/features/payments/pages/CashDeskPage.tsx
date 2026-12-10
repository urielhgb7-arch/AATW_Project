import { useState, type FormEvent } from 'react';
import { useMe } from '@/features/auth/api';
import { api, validationErrors } from '@/lib/api';
import { formatAmount, formatDate } from '@/lib/format';
import type { Payment } from '../api';
import {
  extractCeilingProposal,
  getApiErrorMessage,
  printOrDownloadReceipt,
  useRecordCashPayment,
  useStudentStatement,
  type CeilingProposal,
  type Student,
  type StudentDetail,
} from '../cashApi';
import { Field } from '../components/ui';

export function CashDeskPage() {
  const { data: me } = useMe();
  const [searchQuery, setSearchQuery] = useState('');
  const [students, setStudents] = useState<Student[]>([]);
  const [selectedStudent, setSelectedStudent] = useState<StudentDetail | null>(null);
  const [enrollmentId, setEnrollmentId] = useState('');
  const [studentFeeId, setStudentFeeId] = useState('');
  const [amount, setAmount] = useState('');
  const [note, setNote] = useState('');
  const [ceilingProposal, setCeilingProposal] = useState<CeilingProposal | null>(null);
  const [createdPayment, setCreatedPayment] = useState<Payment | null>(null);
  const [errorMsg, setErrorMsg] = useState<string | null>(null);

  const parsedEnrollmentId = Number(enrollmentId);
  const statementQuery = useStudentStatement(
    Number.isFinite(parsedEnrollmentId) && parsedEnrollmentId > 0 ? parsedEnrollmentId : undefined,
  );
  const recordCash = useRecordCashPayment();
  const fieldErrors = validationErrors(recordCash.error);

  const canRecordCash = me?.role === 'admin' || me?.role === 'accountant' || me?.role === 'secretary';

  async function handleSearchStudent(e: FormEvent) {
    e.preventDefault();
    setErrorMsg(null);
    try {
      const { data } = await api.get<{ data?: Student[] } | Student[]>('/students', {
        params: { search: searchQuery.trim() || undefined },
      });
      setStudents(Array.isArray(data) ? data : (data.data ?? []));
    } catch (err) {
      setErrorMsg(getApiErrorMessage(err, 'Impossible de rechercher l’élève.'));
    }
  }

  async function handleSelectStudent(student: Student) {
    if (!student.id) return;
    setErrorMsg(null);
    try {
      const { data } = await api.get<StudentDetail>(`/students/${student.id}`);
      setSelectedStudent(data);
      const firstEnrollment = data.enrollments?.[0];
      if (firstEnrollment?.id) {
        setEnrollmentId(String(firstEnrollment.id));
      }
    } catch (err) {
      setErrorMsg(getApiErrorMessage(err, 'Impossible de charger la fiche de l’élève.'));
    }
  }

  async function submitCashPayment(amountToSend: number) {
    setErrorMsg(null);
    setCeilingProposal(null);
    if (!Number.isFinite(parsedEnrollmentId) || parsedEnrollmentId <= 0) {
      setErrorMsg('Veuillez sélectionner un élève ou saisir un identifiant d’inscription valide.');
      return;
    }
    try {
      const payment = await recordCash.mutateAsync({
        body: {
          enrollment_id: parsedEnrollmentId,
          amount: amountToSend,
          ...(studentFeeId ? { student_fee_id: Number(studentFeeId) } : {}),
          ...(note.trim() ? { note: note.trim() } : {}),
        },
        idempotencyKey: `cash-${parsedEnrollmentId}-${amountToSend}-${Date.now()}`,
      });
      setCreatedPayment(payment);
      setAmount('');
    } catch (err) {
      const ceiling = extractCeilingProposal(err);
      if (ceiling) {
        setCeilingProposal(ceiling);
        return;
      }
      setErrorMsg(getApiErrorMessage(err, 'Échec de l’enregistrement du paiement en espèces.'));
    }
  }

  async function handleSubmit(e: FormEvent) {
    e.preventDefault();
    await submitCashPayment(Number(amount));
  }

  async function handleAcceptCeiling() {
    if (!ceilingProposal) return;
    setAmount(String(ceilingProposal.ceilingAmount));
    await submitCashPayment(ceilingProposal.ceilingAmount);
  }

  const statement = statementQuery.data;

  return (
    <section aria-label="Encaissement en espèces">
      <h1>Encaissement en espèces</h1>

      <form onSubmit={handleSearchStudent} style={{ display: 'flex', gap: 8, alignItems: 'flex-end', marginBottom: 16 }}>
        <Field
          label="Rechercher un élève"
          value={searchQuery}
          onChange={(e) => setSearchQuery(e.target.value)}
        />
        <button type="submit">Rechercher</button>
      </form>

      {students.length > 0 && (
        <ul aria-label="Résultats de recherche élèves">
          {students.map((st) => {
            const name = `${st.first_name} ${st.last_name}`.trim();
            return (
              <li key={st.id}>
                <button type="button" onClick={() => void handleSelectStudent(st)}>
                  {name} {st.matricule ? `(${st.matricule})` : ''}{' '}
                  {st.current_class ? `— ${st.current_class}` : ''}
                </button>
              </li>
            );
          })}
        </ul>
      )}

      {selectedStudent && (
        <p>
          Élève sélectionné :{' '}
          <strong>
            {`${selectedStudent.first_name} ${selectedStudent.last_name}`.trim()}
          </strong>
        </p>
      )}
      {statement && (
        <div aria-label="Relevé de l'élève" style={{ marginBottom: 16 }}>
          <h2>Relevé des frais</h2>
          <p>
            Dû : <strong>{formatAmount(statement.totals?.due)}</strong> · Payé :{' '}
            <strong>{formatAmount(statement.totals?.paid)}</strong> · Reste :{' '}
            <strong>{formatAmount(statement.totals?.remaining)}</strong> · En retard :{' '}
            <strong>{formatAmount(statement.totals?.overdue)}</strong>
          </p>
          {statement.lines && statement.lines.length > 0 && (
            <table>
              <thead>
                <tr>
                  <th>Frais</th>
                  <th>Échéance</th>
                  <th>Dû</th>
                  <th>Payé</th>
                  <th>Reste</th>
                  <th>Statut</th>
                </tr>
              </thead>
              <tbody>
                {statement.lines.map((line) => (
                  <tr key={line.id}>
                    <td>{line.label}</td>
                    <td>{formatDate(line.due_date)}</td>
                    <td>{formatAmount(line.amount_due)}</td>
                    <td>{formatAmount(line.amount_paid)}</td>
                    <td>{formatAmount(line.remaining)}</td>
                    <td>{line.status}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </div>
      )}

      {ceilingProposal && (
        <div role="alert" style={{ border: '1px solid #d97706', padding: 12, marginBottom: 12 }}>
          <p>{ceilingProposal.message}</p>
          <p>
            Plafond proposé : <strong>{formatAmount(ceilingProposal.ceilingAmount)}</strong>
          </p>
          <button type="button" onClick={() => void handleAcceptCeiling()}>
            Valider au plafond ({formatAmount(ceilingProposal.ceilingAmount)})
          </button>
          <button type="button" onClick={() => setCeilingProposal(null)}>
            Annuler
          </button>
        </div>
      )}

      {errorMsg && <p role="alert">{errorMsg}</p>}

      {canRecordCash ? (
        <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: 12, maxWidth: 420 }}>
          <Field
            label="ID inscription"
            type="number"
            value={enrollmentId}
            onChange={(e) => setEnrollmentId(e.target.value)}
            error={fieldErrors?.enrollment_id?.[0]}
            required
          />
          <Field
            label="ID ligne de frais (optionnel)"
            type="number"
            value={studentFeeId}
            onChange={(e) => setStudentFeeId(e.target.value)}
            error={fieldErrors?.student_fee_id?.[0]}
          />
          <Field
            label="Montant encaissé (FCFA)"
            type="number"
            min={1}
            value={amount}
            onChange={(e) => setAmount(e.target.value)}
            error={fieldErrors?.amount?.[0]}
            hint={amount ? `Aperçu : ${formatAmount(Number(amount))}` : undefined}
            required
          />
          <Field
            label="Note (optionnel)"
            value={note}
            onChange={(e) => setNote(e.target.value)}
            error={fieldErrors?.note?.[0]}
          />
          <button type="submit" disabled={recordCash.isPending}>
            {recordCash.isPending ? 'Enregistrement...' : 'Encaisser en espèces'}
          </button>
        </form>
      ) : (
        <p role="alert">Votre rôle ne permet pas d’enregistrer un encaissement au guichet.</p>
      )}

      {createdPayment && (
        <div aria-label="Reçu d'encaissement" style={{ marginTop: 16, border: '1px solid #16a34a', padding: 12 }}>
          <h2>Encaissement enregistré</h2>
          <p>
            Reçu : <strong>{createdPayment.receipt_number ?? createdPayment.uuid}</strong> · Montant :{' '}
            <strong>{formatAmount(createdPayment.amount)}</strong>
          </p>
          <button type="button" onClick={() => void printOrDownloadReceipt(createdPayment)}>
            Imprimer / Télécharger le reçu
          </button>
        </div>
      )}
    </section>
  );
}