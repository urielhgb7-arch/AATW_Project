import { parse } from 'yaml';
import spec from '../../../docs/openapi.yaml?raw';
import { createHandlers, type Obj } from './openapi';

export const contractDoc = parse(spec) as Obj;

/** Handlers générés depuis docs/openapi.yaml. Ajouter ici, avant eux, les cas propres à une US. */
export const handlers = [...createHandlers(contractDoc, import.meta.env.VITE_API_URL)];
