import { useState } from 'react';
import { KIND_LABELS, useList, type FeeKind, type FeeType, type FeeTypeInput } from '../api';
import { compact, FormModal, required } from '../components/FormModal';
import { ResourceList } from '../components/ResourceList';
import { Field, SelectField } from '../components/ui';

export function FeeTypesPage() {
  const types = useList<FeeType>('fee-types');
  const [editing, setEditing] = useState<FeeType | 'new' | null>(null);

  return (
    <>
      <ResourceList
        resource="fee-types"
        title="Types de frais"
        addLabel="Ajouter un type de frais"
        rows={types.data}
        isLoading={types.isPending}
        isError={types.isError}
        describe={(type) => type.label}
        onAdd={() => setEditing('new')}
        onEdit={setEditing}
        columns={[
          { header: 'Code', render: (type) => type.code },
          { header: 'Libellé', render: (type) => type.label },
          { header: 'Nature', render: (type) => KIND_LABELS[type.kind] },
          { header: 'Caractère', render: (type) => (type.is_mandatory ? 'Obligatoire' : 'Facultatif') },
        ]}
      />
      {editing && <FeeTypeForm type={editing === 'new' ? undefined : editing} onClose={() => setEditing(null)} />}
    </>
  );
}

function FeeTypeForm({ type, onClose }: { type?: FeeType; onClose: () => void }) {
  const [code, setCode] = useState(type?.code ?? '');
  const [label, setLabel] = useState(type?.label ?? '');
  const [kind, setKind] = useState<FeeKind | ''>(type?.kind ?? '');
  const [mandatory, setMandatory] = useState(type?.is_mandatory ?? true);

  const build = () => {
    const errors = compact({ code: required(code), label: required(label), kind: required(kind) });
    if (Object.keys(errors).length || kind === '') return { errors };
    return { body: { code: code.trim().toUpperCase(), label: label.trim(), kind, is_mandatory: mandatory } satisfies FeeTypeInput };
  };

  return (
    <FormModal<FeeTypeInput> resource="fee-types" title={type ? 'Modifier le type de frais' : 'Ajouter un type de frais'} id={type?.id} onClose={onClose} build={build}>
      {({ errors }) => (
        <>
          <Field label="Code" value={code} onChange={(e) => setCode(e.target.value)} error={errors.code} placeholder="CANTINE" />
          <Field label="Libellé" value={label} onChange={(e) => setLabel(e.target.value)} error={errors.label} placeholder="Cantine" />
          <SelectField
            label="Nature"
            value={kind}
            onChange={(e) => setKind(e.target.value as FeeKind)}
            error={errors.kind}
            placeholder="Choisir une nature"
            options={Object.entries(KIND_LABELS).map(([value, text]) => ({ value, label: text }))}
          />
          <label>
            <input type="checkbox" checked={mandatory} onChange={(e) => setMandatory(e.target.checked)} /> Obligatoire
          </label>
          {errors.is_mandatory && <p style={{ margin: 0, color: '#b42318' }}>{errors.is_mandatory}</p>}
        </>
      )}
    </FormModal>
  );
}
