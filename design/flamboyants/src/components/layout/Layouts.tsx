// Les deux coquilles du portail.
// Gestion : une colonne nuit à gauche, un indicateur rouge qui glisse d'un
// lien à l'autre. Parent : une barre en haut, un trait qui suit l'onglet,
// et sur téléphone une barre d'onglets en bas, à portée du pouce.
import { useLayoutEffect, useRef, useState, type ReactNode } from 'react'
import { Brand } from '../ui/Flower'
import { Icon, type IconName } from '../ui/Icon'
import { Announcements, Avatar, DemoMode } from '../ui/primitives'
import { SCHOOL, PEOPLE, type Role } from '../../mocks/school'
import { shortDate, formatFcfa, fullName } from '../../lib/finance'
import { useStore } from '../../lib/store'
import Curtain from '../motion/Curtain'
import { useRevealedRows } from '../motion/useRevealedRows'

export type NavLink = { path: string; label: string; icon: IconName; count?: number }

const ROLE_NAMES: Record<Role, string> = {
  guardian: 'Espace parent',
  secretary: 'Secrétariat',
  accountant: 'Comptabilité',
  admin: 'Direction',
}

/** Un indicateur qui se place sous l'élément actif, mesuré, jamais estimé. */
function useIndicator(active: string, axis: 'x' | 'y') {
  const container = useRef<HTMLElement>(null)
  const [style, setStyle] = useState<{ start: number; size: number } | null>(null)
  useLayoutEffect(() => {
    const measure = () => {
      const activeLink = container.current?.querySelector<HTMLElement>(`[data-chemin="${active}"]`)
      if (!activeLink) return setStyle(null)
      setStyle(axis === 'y' ? { start: activeLink.offsetTop, size: activeLink.offsetHeight } : { start: activeLink.offsetLeft, size: activeLink.offsetWidth })
    }
    measure()
    document.fonts.ready.then(measure)
    window.addEventListener('resize', measure)
    return () => window.removeEventListener('resize', measure)
  }, [active, axis])
  return { container, style }
}

function NotificationsPanel({ role }: { role: Role }) {
  const { payments, refunds, student } = useStore()
  const [opened, setOpened] = useState(false)
  const recent = payments.slice(0, 3).map((p) => ({
    key: p.reference,
    text: `${formatFcfa(p.amount)} reçus pour ${fullName(student(p.studentId)!)}`,
    detail: `${p.operator} · ${shortDate(p.date)}`,
  }))
  const requests = refunds
    .filter((r) => r.status === 'requested')
    .map((r) => ({ key: r.reference, text: `Demande ${r.reference} à décider`, detail: `${formatFcfa(r.amount)} · ${r.guardian}` }))
  const list = role === 'admin' ? [...requests, ...recent] : role === 'guardian' ? recent.slice(0, 2) : recent

  return (
    <div className="notif">
      <button
        type="button"
        className="bouton contour icone"
        aria-label={`Notifications, ${list.length} nouvelles`}
        aria-expanded={opened}
        onClick={() => setOpened((v) => !v)}
      >
        <Icon name="bell" />
        {list.length > 0 && <i className="notif-point" />}
      </button>
      {opened && (
        <>
          <div className="notif-fond" onClick={() => setOpened(false)} />
          <div className="notif-panneau carte" role="menu">
            <p className="notif-titre">Notifications</p>
            {list.map((n) => (
              <div key={n.key} className="notif-ligne" role="menuitem">
                <b>{n.text}</b>
                <small>{n.detail}</small>
              </div>
            ))}
          </div>
        </>
      )}
    </div>
  )
}

function ThemeButton() {
  const { dark, toggleTheme } = useStore()
  return (
    <button
      type="button"
      className="bouton contour icone"
      aria-label={dark ? 'Passer en thème clair' : 'Passer en thème sombre'}
      onClick={toggleTheme}
    >
      <Icon name={dark ? 'sun' : 'moon'} />
    </button>
  )
}

// ─── Gestion ─────────────────────────────────────────────────────────────

export function BackOfficeLayout({
  role,
  links,
  active,
  title,
  children,
}: {
  role: Exclude<Role, 'guardian'>
  links: NavLink[]
  active: string
  title: string
  children: ReactNode
}) {
  const { container, style } = useIndicator(active, 'y')
  const [menu, setMenu] = useState(false)
  useRevealedRows(active)
  const person = PEOPLE[role]

  return (
    <div className={`gestion${menu ? ' menu-ouvert' : ''}`}>
      <aside className="colonne">
        <a className="colonne-tete" href={`#${links[0].path}`}>
          <Brand subtitle={ROLE_NAMES[role]} light />
        </a>
        <nav className="colonne-nav" ref={container as React.RefObject<HTMLElement>} aria-label="Navigation">
          <p>Gestion</p>
          {style && <span className="colonne-indic" style={{ transform: `translateY(${style.start}px)`, height: style.size }} />}
          {links.map((link) => (
            <a
              key={link.path}
              href={`#${link.path}`}
              data-chemin={link.path}
              className="colonne-lien"
              aria-current={link.path === active ? 'page' : undefined}
              onClick={() => setMenu(false)}
            >
              <Icon name={link.icon} />
              <span>{link.label}</span>
              {!!link.count && <b className="colonne-compte">{link.count}</b>}
            </a>
          ))}
        </nav>
        <div className="colonne-pied">
          <Avatar name={person.name} />
          <span>
            <b>{person.name}</b>
            <small>{person.jobTitle}</small>
          </span>
          <a className="colonne-sortie" href="#/" aria-label="Se déconnecter">
            <Icon name="exit" />
          </a>
        </div>
      </aside>
      <div className="colonne-voile" onClick={() => setMenu(false)} />

      <div className="gestion-corps">
        <header className="barre">
          <button type="button" className="bouton contour icone barre-menu" aria-label="Ouvrir le menu" onClick={() => setMenu(true)}>
            <span className="burger" />
          </button>
          <div className="barre-titre">
            <b>{title}</b>
            <small>Année scolaire {SCHOOL.year} · situation au {shortDate(SCHOOL.today)}</small>
          </div>
          <div className="barre-actions">
            <ThemeButton />
            <NotificationsPanel role={role} />
          </div>
        </header>
        <main className="gestion-page">
          <Curtain key={active}>{children}</Curtain>
        </main>
      </div>
      <DemoMode />
      <Announcements />
    </div>
  )
}

// ─── Parent ──────────────────────────────────────────────────────────────

export function GuardianLayout({ links, active, children }: { links: NavLink[]; active: string; children: ReactNode }) {
  const { container, style } = useIndicator(active, 'x')
  useRevealedRows(active)
  return (
    <div className="parent">
      <header className="parent-barre">
        <a href="#/parent" className="parent-marque">
          <Brand subtitle="Espace parent" />
        </a>
        <nav className="parent-onglets" ref={container as React.RefObject<HTMLElement>} aria-label="Navigation">
          {links.map((link) => (
            <a
              key={link.path}
              href={`#${link.path}`}
              data-chemin={link.path}
              aria-current={link.path === active ? 'page' : undefined}
            >
              <Icon name={link.icon} className="parent-onglet-icone" />
              {link.label}
            </a>
          ))}
          {style && <span className="parent-trait" style={{ transform: `translateX(${style.start}px)`, width: style.size }} />}
        </nav>
        <div className="barre-actions">
          <ThemeButton />
          <NotificationsPanel role="guardian" />
          <a className="bouton contour icone" href="#/" aria-label="Se déconnecter">
            <Icon name="exit" />
          </a>
        </div>
      </header>
      <main className="parent-page">
        <Curtain key={active}>{children}</Curtain>
      </main>
      <Announcements />
    </div>
  )
}
