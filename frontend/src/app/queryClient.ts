import { QueryClient } from '@tanstack/react-query';
import axios from 'axios';

/** Une erreur 4xx ne se corrige pas en réessayant. */
function isClientError(error: unknown): boolean {
  const status = axios.isAxiosError(error) ? error.response?.status : undefined;
  return status !== undefined && status >= 400 && status < 500;
}

export const createQueryClient = (): QueryClient =>
  new QueryClient({
    defaultOptions: {
      queries: {
        staleTime: 30_000,
        retry: (count, error) => !isClientError(error) && count < 2,
      },
    },
  });
