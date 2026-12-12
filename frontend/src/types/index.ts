import type { components } from './api';

/** Types du contrat (docs/openapi.yaml). Régénérer avec `npm run types:api`. */
export type Schemas = components['schemas'];
export type User = Schemas['User'];
export type Role = Schemas['Role'];
export type ValidationErrors = Record<string, string[]>;
