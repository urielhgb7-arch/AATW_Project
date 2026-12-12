import { QueryClientProvider, type QueryClient } from '@tanstack/react-query';
import { useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { setUnauthorizedHandler } from '@/lib/api';
import { AppRoutes } from '@/routes/AppRoutes';
import { AppHeader } from './AppHeader';
import { paths } from '@/routes/paths';

interface AppProps {
  queryClient: QueryClient;
}

/** À rendre dans un routeur (BrowserRouter en production, MemoryRouter dans les tests). */
export function App({ queryClient }: AppProps) {
  const navigate = useNavigate();

  useEffect(() => {
    setUnauthorizedHandler(() => {
      queryClient.clear();
      navigate(paths.login, { replace: true });
    });
    return () => setUnauthorizedHandler(() => {});
  }, [navigate, queryClient]);

  return (
    <QueryClientProvider client={queryClient}>
      <AppHeader />
      <AppRoutes />
    </QueryClientProvider>
  );
}
