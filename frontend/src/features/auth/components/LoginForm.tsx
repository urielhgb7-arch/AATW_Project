import { useId, useRef, useState, type FormEvent } from 'react';
import { useNavigate } from 'react-router-dom';
import { useLogin } from '../api';
import { describeLoginError } from '../loginErrors';
import { homeForRole } from '../roleHome';
import { loginSchema, toFieldErrors, type FieldErrors } from '../schemas';

export function LoginForm() {
  const navigate = useNavigate();
  const login = useLogin();
  const id = useId();
  const emailRef = useRef<HTMLInputElement>(null);
  const passwordRef = useRef<HTMLInputElement>(null);
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [errors, setErrors] = useState<FieldErrors>({});
  const [formError, setFormError] = useState<string>();

  const focusFirstError = (fields: FieldErrors) => {
    if (fields.email) emailRef.current?.focus();
    else if (fields.password) passwordRef.current?.focus();
  };

  const onSubmit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    setFormError(undefined);

    const parsed = loginSchema.safeParse({ email, password });
    if (!parsed.success) {
      const fields = toFieldErrors(parsed.error);
      setErrors(fields);
      focusFirstError(fields);
      return;
    }

    setErrors({});
    login.mutate(parsed.data, {
      onSuccess: ({ user }) => navigate(homeForRole(user.role), { replace: true }),
      onError: (error) => {
        const failure = describeLoginError(error);
        setErrors(failure.fields);
        setFormError(failure.form);
        focusFirstError(failure.fields);
      },
    });
  };

  return (
    <form className="login-form" onSubmit={onSubmit} noValidate>
      <div className="login-field">
        <label htmlFor={`${id}-email`}>Adresse e-mail</label>
        <input
          id={`${id}-email`}
          ref={emailRef}
          type="email"
          autoComplete="username"
          value={email}
          onChange={(event) => setEmail(event.target.value)}
          aria-invalid={Boolean(errors.email)}
          aria-describedby={errors.email ? `${id}-email-error` : undefined}
        />
        {errors.email && (
          <p id={`${id}-email-error`} className="login-error">
            {errors.email}
          </p>
        )}
      </div>

      <div className="login-field">
        <label htmlFor={`${id}-password`}>Mot de passe</label>
        <input
          id={`${id}-password`}
          ref={passwordRef}
          type="password"
          autoComplete="current-password"
          value={password}
          onChange={(event) => setPassword(event.target.value)}
          aria-invalid={Boolean(errors.password)}
          aria-describedby={errors.password ? `${id}-password-error` : undefined}
        />
        {errors.password && (
          <p id={`${id}-password-error`} className="login-error">
            {errors.password}
          </p>
        )}
      </div>

      {formError && (
        <p role="alert" className="login-alert">
          {formError}
        </p>
      )}

      <button type="submit" className="login-submit" disabled={login.isPending}>
        {login.isPending ? (
          'Connexion…'
        ) : (
          <>
            Se connecter <span aria-hidden="true">→</span>
          </>
        )}
      </button>
    </form>
  );
}
