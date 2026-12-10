import { describe, expect, it } from 'vitest';
import { loginSchema, toFieldErrors } from './schemas';

const errorsFor = (values: unknown) => {
  const result = loginSchema.safeParse(values);
  return result.success ? {} : toFieldErrors(result.error);
};

describe('loginSchema', () => {
  it('accepte une saisie valide et retire les espaces autour de l’e-mail', () => {
    const result = loginSchema.safeParse({ email: '  parent@lesflamboyants.bj ', password: 'secret' });
    expect(result.success).toBe(true);
    if (result.success) expect(result.data.email).toBe('parent@lesflamboyants.bj');
  });

  it('demande l’e-mail et le mot de passe quand ils sont vides', () => {
    expect(errorsFor({ email: '', password: '' })).toEqual({
      email: "L'adresse e-mail est requise.",
      password: 'Le mot de passe est requis.',
    });
  });

  it('refuse une adresse e-mail mal formée', () => {
    expect(errorsFor({ email: 'parent@', password: 'secret' })).toEqual({
      email: 'Saisissez une adresse e-mail valide.',
    });
  });

  it('ne signale que le mot de passe quand l’e-mail est correct', () => {
    expect(errorsFor({ email: 'admin@lesflamboyants.bj', password: '' })).toEqual({
      password: 'Le mot de passe est requis.',
    });
  });
});
