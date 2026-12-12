import { describe, expect, it } from 'vitest';
import { api } from '@/lib/api';
import { setToken } from '@/lib/token';
import type { User } from '@/types';
import { contractDoc, handlers } from './handlers';
import { Contract } from './openapi';

const operations = new Contract(contractDoc).operations();

describe('MSW branché sur docs/openapi.yaml', () => {
  it('a un handler par opération du contrat', () => {
    expect(operations.length).toBeGreaterThan(40);
    expect(handlers).toHaveLength(operations.length);
  });

  it.each(operations.map((op) => [op.method.toUpperCase(), op.path, op] as const))(
    '%s %s renvoie le code 2xx du contrat',
    async (_method, path, op) => {
      setToken('jeton');
      const response = await api.request({
        method: op.method,
        url: path.replace(/\{\w+\}/g, '1'),
        data: op.requiredFields.length
          ? Object.fromEntries(op.requiredFields.map((key) => [key, 'x']))
          : undefined,
      });
      expect(response.status).toBe(op.status);
    },
  );

  it.each(operations.filter((op) => !op.isPublic).map((op) => [op.method.toUpperCase(), op.path, op] as const))(
    '%s %s renvoie 401 sans jeton',
    async (_method, path, op) => {
      const request = api.request({ method: op.method, url: path.replace(/\{\w+\}/g, '1') });
      await expect(request).rejects.toMatchObject({ response: { status: 401 } });
    },
  );

  it('produit les noms de champs et les valeurs du contrat', async () => {
    setToken('jeton');
    const { data } = await api.get<User>('/auth/me');
    expect(data).toMatchObject({ id: expect.any(Number), email: expect.stringContaining('@') });
    expect(['admin', 'accountant', 'secretary', 'guardian']).toContain(data.role);

    const statement = (await api.get('/enrollments/1/statement')).data;
    expect(statement.lines[0]).toEqual(
      expect.objectContaining({ amount_due: expect.any(Number), amount_paid: expect.any(Number) }),
    );
    expect(Number.isInteger(statement.totals.remaining)).toBe(true);
  });

  it('n’a qu’une liste connue d’opérations publiques', () => {
    expect(operations.filter((op) => op.isPublic).map((op) => op.path)).toEqual([
      '/auth/login',
      '/auth/guardian-activation',
      '/webhooks/momo',
    ]);
  });
});
