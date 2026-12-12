import { NavLink, Outlet } from 'react-router-dom';
import { useMe } from '@/features/auth/api';
import { settingsPaths } from '@/routes/paths';

const TABS = [
  { to: settingsPaths.years, label: 'Années' },
  { to: settingsPaths.classes, label: 'Classes' },
  { to: settingsPaths.feeTypes, label: 'Types de frais' },
  { to: settingsPaths.feeSchedules, label: 'Barèmes' },
  { to: settingsPaths.installmentPlans, label: 'Tranches' },
];

/** Paramétrage (US-19) : écriture pour admin, lecture pour accountant et secretary. */
export function SettingsLayout() {
  const role = useMe().data?.role;

  return (
    <main>
      <h1>Paramètres</h1>
      {role && role !== 'admin' && <p>Consultation seule : seul un administrateur peut modifier ces réglages.</p>}
      <nav aria-label="Sections des paramètres" style={{ display: 'flex', gap: 12 }}>
        {TABS.map((tab) => (
          <NavLink key={tab.to} to={tab.to}>
            {tab.label}
          </NavLink>
        ))}
      </nav>
      <Outlet />
    </main>
  );
}
