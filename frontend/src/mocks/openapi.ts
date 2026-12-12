import { http, HttpResponse, type HttpHandler } from 'msw';

type Json = null | boolean | number | string | Json[] | { [key: string]: Json };
type Obj = { [key: string]: Json };

export interface Operation {
  method: 'get' | 'post' | 'put' | 'patch' | 'delete';
  path: string;
  /** Plus petit code 2xx déclaré. */
  status: number;
  isPublic: boolean;
  requiredFields: string[];
  contentType: string | null;
  schema: Obj | null;
  example: Json | undefined;
}

const METHODS = ['get', 'post', 'put', 'patch', 'delete'] as const;
const isObj = (value: Json | undefined): value is Obj =>
  typeof value === 'object' && value !== null && !Array.isArray(value);
const obj = (value: Json | undefined): Obj => (isObj(value) ? value : {});

export class Contract {
  constructor(private readonly doc: Obj) {}

  /** Suit les $ref internes. */
  deref(value: Json | undefined): Obj {
    let current = obj(value);
    while (typeof current.$ref === 'string') {
      current = obj(
        current.$ref
          .replace(/^#\//, '')
          .split('/')
          .reduce<Json | undefined>((node, key) => obj(node)[key], this.doc),
      );
    }
    return current;
  }

  operations(): Operation[] {
    return Object.entries(obj(this.doc.paths)).flatMap(([path, item]) =>
      METHODS.filter((method) => isObj(obj(item)[method])).map((method) =>
        this.operation(method, path, obj(obj(item)[method])),
      ),
    );
  }

  private operation(method: Operation['method'], path: string, op: Obj): Operation {
    const responses = obj(op.responses);
    const code = Object.keys(responses).filter((key) => /^2\d\d$/.test(key)).sort()[0];
    if (!code) throw new Error(`Aucune réponse 2xx pour ${method.toUpperCase()} ${path}`);

    const [contentType, media] = Object.entries(obj(this.deref(responses[code]).content))[0] ?? [];
    const body = obj(obj(this.deref(op.requestBody).content)['application/json']);
    const required = this.merge(this.deref(body.schema)).required;
    const security = op.security ?? this.doc.security;

    return {
      method,
      path,
      status: Number(code),
      isPublic: Array.isArray(security) && security.length === 0,
      requiredFields: Array.isArray(required) ? required.map(String) : [],
      contentType: contentType ?? null,
      schema: isObj(obj(media).schema) ? obj(obj(media).schema) : null,
      example: obj(media).example,
    };
  }

  /** Fusionne allOf en un seul schéma. */
  private merge(schema: Obj): Obj {
    if (!Array.isArray(schema.allOf)) return schema;
    const parts = schema.allOf.map((part) => this.merge(this.deref(part)));
    const own = [...parts, schema];
    return {
      ...Object.assign({}, ...own),
      properties: Object.assign({}, ...own.map((part) => obj(part.properties))),
      required: own.flatMap((part) => (Array.isArray(part.required) ? part.required : [])),
    };
  }

  /** Exemple du contrat, sinon valeur conforme au schéma. */
  sample(value: Json | undefined): Json {
    const raw = this.deref(value);
    const schema = this.merge(raw);
    if (schema.example !== undefined) return schema.example;
    if (Array.isArray(schema.examples) && schema.examples.length > 0) return schema.examples[0];
    if (schema.default !== undefined) return schema.default;
    if (Array.isArray(schema.enum)) return schema.enum[0];

    const variant = [schema.oneOf, schema.anyOf].find(Array.isArray);
    if (variant) return this.sample(variant[0]);

    const type = Array.isArray(schema.type) ? schema.type.find((t) => t !== 'null') : schema.type;
    if (type === 'array') return [this.sample(schema.items)];
    if (type === 'object' || isObj(schema.properties)) {
      return Object.fromEntries(
        Object.entries(obj(schema.properties)).map(([key, prop]) => [key, this.sample(prop)]),
      );
    }
    if (type === 'boolean') return true;
    if (type === 'integer' || type === 'number') {
      return typeof schema.minimum === 'number' ? schema.minimum : 1;
    }
    return sampleString(schema.format);
  }
}

function sampleString(format: Json | undefined): string {
  switch (format) {
    case 'date':
      return '2026-11-24';
    case 'date-time':
      return '2026-11-24T10:15:00Z';
    case 'email':
      return 'compte@exemple.test';
    case 'uuid':
      return '00000000-0000-4000-8000-000000000001';
    default:
      return 'exemple';
  }
}

/** Un handler MSW par opération du contrat : 401 sans jeton, 422 si un champ obligatoire manque. */
export function createHandlers(doc: Obj, baseUrl: string): HttpHandler[] {
  const contract = new Contract(doc);

  return contract.operations().map((op) => {
    const url = baseUrl + op.path.replace(/\{(\w+)\}/g, ':$1');

    return http[op.method](url, async ({ request }) => {
      if (!op.isPublic && !request.headers.get('Authorization')?.startsWith('Bearer ')) {
        return HttpResponse.json({ message: 'Non authentifié.' }, { status: 401 });
      }

      if (op.requiredFields.length > 0) {
        const body = obj((await request.clone().json().catch(() => null)) as Json);
        const missing = op.requiredFields.filter((key) => body[key] === undefined || body[key] === '');
        if (missing.length > 0) {
          const errors = Object.fromEntries(missing.map((key) => [key, ['Ce champ est obligatoire.']]));
          return HttpResponse.json({ message: 'Données invalides.', errors }, { status: 422 });
        }
      }

      if (op.contentType === null) return new HttpResponse(null, { status: op.status });
      if (op.contentType !== 'application/json') {
        return new HttpResponse(new Uint8Array(), {
          status: op.status,
          headers: { 'Content-Type': op.contentType },
        });
      }
      const payload = op.example ?? (op.schema ? contract.sample(op.schema) : null);
      return HttpResponse.json(payload, { status: op.status });
    });
  });
}

export type { Json, Obj };
