import { QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen } from '@testing-library/react';
import { http, HttpResponse } from 'msw';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createQueryClient } from '@/app/queryClient';
import { formatAmount } from '@/lib/format';
import { setToken } from '@/lib/token';
import { server } from '@/mocks/server';
import { MomoPaymentDialog } from './components/MomoPaymentDialog';

const url = (path: string) => `${import.meta.env.VITE_API_URL}${path}`;
const UUID = '7d1c8c1e-0000-4000-8000-000000000001';
const payment = (status: string, extra: object = {}) => ({ uuid: UUID, amount: 86000, status, payer_phone: '+2290196104522', ...extra });

interface Sent {
  body: unknown;
  key: string | null;
}

function setup({ statuses = ['pending'], initiate }: { statuses?: string[]; initiate?: () => Response } = {}) {
  const sent: Sent[] = [];
  let polls = 0;
  server.use(
    http.post(url('/payments/momo'), async ({ request }) => {
      sent.push({ body: await request.json(), key: request.headers.get('Idempotency-Key') });
      return initiate ? initiate() : HttpResponse.json(payment('pending'), { status: 202 });
    }),
    http.get(url(`/payments/${UUID}`), () => {
      const status = statuses[Math.min(polls, statuses.length - 1)];
      polls += 1;
      return HttpResponse.json(payment(status, status === 'succeeded' ? { receipt_number: '2026-000154' } : status === 'failed' ? { failure_reason: 'Solde insuffisant.' } : {}));
    }),
  );
  const queryClient = createQueryClient();
  const invalidate = vi.spyOn(queryClient, 'invalidateQueries');
  const onClose = vi.fn();
  render(
    <QueryClientProvider client={queryClient}>
      <MomoPaymentDialog enrollmentId={12} remaining={86000} studentFeeId={44} defaultPhone="01 96 10 45 22" onClose={onClose} />
    </QueryClientProvider>,
  );
  return { sent, polls: () => polls, invalidate, onClose };
}

const type = (label: string, value: string) => fireEvent.change(screen.getByLabelText(label), { target: { value } });
const pay = () => fireEvent.click(screen.getByRole('button', { name: 'Payer' }));
const wait = (ms: number) => act(() => vi.advanceTimersByTimeAsync(ms));

beforeEach(() => {
  vi.useFakeTimers({ shouldAdvanceTime: true });
  setToken('jeton');
});
afterEach(() => vi.useRealTimers());

describe('US-30 — saisie', () => {
  it('préremplit le montant avec le reste à payer et le plafonne', async () => {
    const { sent } = setup();
    expect(screen.getByLabelText('Montant (FCFA)')).toHaveValue('86000');
    type('Montant (FCFA)', '90000');
    pay();
    expect(screen.getByLabelText('Montant (FCFA)')).toHaveAccessibleDescription(`Le montant ne peut pas dépasser le reste à payer (${formatAmount(86000)}).`);
    type('Montant (FCFA)', '0');
    pay();
    expect(screen.getByLabelText('Montant (FCFA)')).toHaveAccessibleDescription('Saisissez un montant entier en FCFA.');
    await wait(10);
    expect(sent).toHaveLength(0);
  });

  it('contrôle le numéro béninois et envoie le format du contrat', async () => {
    const { sent } = setup();
    type('Numéro Mobile Money', '96 10 45 22');
    pay();
    expect(screen.getByLabelText('Numéro Mobile Money')).toHaveAccessibleDescription('Numéro béninois à 10 chiffres, par exemple 01 96 10 45 22.');
    type('Numéro Mobile Money', '+229 01 96 10 45 22');
    type('Montant (FCFA)', '50 000');
    pay();
    await wait(10);
    expect(sent[0].body).toEqual({ enrollment_id: 12, amount: 50000, payer_phone: '+2290196104522', student_fee_id: 44 });
  });

  it('envoie une clé d’idempotence et bloque le double clic', async () => {
    const { sent } = setup();
    pay();
    pay();
    await wait(10);
    expect(sent).toHaveLength(1);
    expect(sent[0].key).toMatch(/^[0-9a-f-]{36}$/);
  });

  it('affiche sous les champs les erreurs 422 du serveur', async () => {
    setup({ initiate: () => HttpResponse.json({ message: '', errors: { amount: ['Le montant dépasse le solde restant (45000).'] } }, { status: 422 }) });
    pay();
    await wait(10);
    expect(screen.getByLabelText('Montant (FCFA)')).toHaveAccessibleDescription('Le montant dépasse le solde restant (45000).');
  });

  it('explique un opérateur injoignable (502) et change de clé pour réessayer', async () => {
    const { sent } = setup({ initiate: () => HttpResponse.json({ message: 'Opérateur indisponible.' }, { status: 502 }) });
    pay();
    await wait(10);
    expect(screen.getByRole('alert')).toHaveTextContent('Aucun montant n’a été débité');
    pay();
    await wait(10);
    expect(sent[1].key).not.toBe(sent[0].key);
  });
});

describe('US-30 — suivi', () => {
  it('interroge le statut toutes les 3 s puis affiche le succès et rafraîchit le relevé', async () => {
    const { polls, invalidate } = setup({ statuses: ['pending', 'pending', 'succeeded'] });
    pay();
    await wait(10);
    expect(screen.getByText(/Validez-la sur votre téléphone/)).toBeInTheDocument();
    expect(polls()).toBe(1);
    await wait(3000);
    expect(polls()).toBe(2);
    await wait(3000);
    expect(polls()).toBe(3);
    expect(screen.getByText('Paiement réussi.')).toBeInTheDocument();
    expect(screen.getByText('Reçu n° 2026-000154')).toBeInTheDocument();
    expect(invalidate).toHaveBeenCalledWith({ queryKey: ['enrollments', 12] });
    await wait(9000);
    expect(polls()).toBe(3);
  });

  it('affiche l’échec et permet de réessayer avec une nouvelle clé', async () => {
    const { sent } = setup({ statuses: ['failed'] });
    pay();
    expect(await screen.findByRole('alert')).toHaveTextContent('Paiement échoué. Solde insuffisant.');
    expect(screen.getByRole('alert')).toHaveTextContent('Aucun montant n’a été débité.');
    fireEvent.click(screen.getByRole('button', { name: 'Réessayer' }));
    pay();
    await wait(10);
    expect(sent[1].key).not.toBe(sent[0].key);
  });

  it('au bout de 2 minutes sans réponse, affiche « toujours en attente » et non un échec', async () => {
    const { polls } = setup({ statuses: ['pending'] });
    pay();
    await wait(10);
    await wait(117_000);
    expect(screen.queryByText(/toujours en attente/)).not.toBeInTheDocument();
    await wait(3_000);
    expect(screen.getByText('Paiement toujours en attente.')).toBeInTheDocument();
    expect(screen.queryByText(/échoué/)).not.toBeInTheDocument();
    const count = polls();
    expect(count).toBeGreaterThanOrEqual(40);
    expect(count).toBeLessThanOrEqual(41);
    await wait(30_000);
    expect(polls()).toBe(count);
  });

  it('télécharge le reçu du paiement réussi', async () => {
    let downloaded = false;
    server.use(http.get(url(`/payments/${UUID}/receipt`), () => ((downloaded = true), new HttpResponse(new Blob(['%PDF']), { headers: { 'Content-Type': 'application/pdf' } }))));
    URL.createObjectURL = vi.fn(() => 'blob:recu');
    URL.revokeObjectURL = vi.fn();
    const click = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    setup({ statuses: ['succeeded'] });
    pay();
    fireEvent.click(await screen.findByRole('button', { name: 'Télécharger le reçu' }));
    await wait(10);
    expect(downloaded).toBe(true);
    expect(click).toHaveBeenCalled();
  });
});
