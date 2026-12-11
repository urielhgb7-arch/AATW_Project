import { z } from 'zod';

/** Schéma du formulaire de connexion (contrat : POST /auth/login). */
export const loginSchema = z.object({
  email: z.string().trim().min(1, "L'adresse e-mail est requise.").email('Saisissez une adresse e-mail valide.'),
  password: z.string().min(1, 'Le mot de passe est requis.'),
});

export type LoginValues = z.infer<typeof loginSchema>;
export type LoginField = keyof LoginValues;
export type FieldErrors = Partial<Record<LoginField, string>>;

/** Une seule erreur par champ : la première. */
export function toFieldErrors(error: z.ZodError): FieldErrors {
  const fields: FieldErrors = {};
  for (const issue of error.issues) {
    const key = issue.path[0];
    if ((key === 'email' || key === 'password') && !fields[key]) fields[key] = issue.message;
  }
  return fields;
}
