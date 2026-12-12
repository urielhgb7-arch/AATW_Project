import { describe, expect, it } from 'vitest';
import { paths } from '@/routes/paths';
import { homeForRole } from './roleHome';

describe('homeForRole', () => {
  it.each([
    ['admin', paths.dashboard],
    ['accountant', paths.dashboard],
    ['secretary', paths.newEnrollment],
    ['guardian', paths.parent],
  ] as const)('envoie le rôle %s vers %s', (role, expected) => {
    expect(homeForRole(role)).toBe(expected);
  });

  it('renvoie vers l’accueil quand le rôle est inconnu', () => {
    expect(homeForRole(undefined)).toBe(paths.home);
  });
});
