// Les pièces communes à tous les écrans : modale, en-tête de page, pastilles,
// annonces, mode démo.
import { useEffect, useRef, useState, type ReactNode } from 'react'
import { useStore } from '../../lib/store'
import ParallaxLayer from '../motion/ParallaxLayer'
import SplitTitle from '../motion/SplitTitle'
import { Icon, type IconName } from './Icon'
import { STATUS_LABELS, type Status } from '../../lib/labels'

// ─── Modale ──────────────────────────────────────────────────────────────

type ModalProps = {
  open: boolean
  close: () => void
  children: ReactNode
  wide?: boolean
  drawer?: boolean
  ariaLabel: string
  extraClass?: string
}

/**
 * Une modale qui sait sortir : à la fermeture elle joue son départ avant de
 * se démonter. Échap ferme, le focus entre dedans et revient où il était.
 */
export function Modal({ open, close, children, wide, drawer, ariaLabel, extraClass }: ModalProps) {
  const [mounted, setMounted] = useState(open)
  const [sort, setSort] = useState(false)
  const frame = useRef<HTMLDivElement>(null)
  const previous = useRef<HTMLElement | null>(null)
  // La fonction de fermeture change à chaque rendu chez l'appelant : on la
  // garde dans une référence, sinon l'effet ci-dessous se rejouerait à chaque
  // frappe et renverrait le focus au premier champ.
  const closeRef = useRef(close)
  closeRef.current = close

  useEffect(() => {
    if (open) {
      previous.current = document.activeElement as HTMLElement
      setMounted(true)
      setSort(false)
    } else if (mounted) {
      setSort(true)
      const timer = setTimeout(() => {
        setMounted(false)
        setSort(false)
        previous.current?.focus?.()
      }, 230)
      return () => clearTimeout(timer)
    }
  }, [open]) // eslint-disable-line react-hooks/exhaustive-deps

  useEffect(() => {
    if (!mounted) return
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') closeRef.current()
    }
    document.addEventListener('keydown', onKey)
    document.documentElement.style.overflow = 'hidden'
    // Le focus va au premier champ à remplir ; sans champ, à la fenêtre
    // elle-même, pour ne pas allumer un bouton que personne n'a visé.
    const firstField = frame.current?.querySelector<HTMLElement>('input:not(.vh), select, textarea') ?? frame.current
    firstField?.focus({ preventScroll: true })
    return () => {
      document.removeEventListener('keydown', onKey)
      document.documentElement.style.overflow = ''
    }
  }, [mounted])

  if (!mounted) return null
  return (
    <div
      className={`voile-fond${drawer ? ' tiroir-fond' : ''}`}
      data-sort={sort || undefined}
      data-lenis-prevent
      onMouseDown={(e) => {
        if (e.target === e.currentTarget) close()
      }}
    >
      <div
        ref={frame}
        role="dialog"
        tabIndex={-1}
        aria-modal="true"
        aria-label={ariaLabel}
        className={`${drawer ? 'tiroir' : 'modale'}${wide ? ' large' : ''} ${extraClass ?? ''}`}
      >
        {children}
      </div>
    </div>
  )
}

export function CloseButton({ close }: { close: () => void }) {
  return (
    <button type="button" className="bouton contour icone petit fermer" aria-label="Fermer" onClick={close}>
      <Icon name="cross" size={16} />
    </button>
  )
}

// ─── En-tête de page ─────────────────────────────────────────────────────

export function PageHeader({
  title,
  context,
  text,
  actions,
}: {
  title: string
  context?: string
  text: string
  actions?: ReactNode
}) {
  return (
    <header className="page-tete">
      <ParallaxLayer speed={-0.15}>
        <h1>
          <SplitTitle text={title} />
        </h1>
        <p>
          {context && <span className="contexte">{context} · </span>}
          {text}
        </p>
      </ParallaxLayer>
      {actions && <div className="actions">{actions}</div>}
    </header>
  )
}

// ─── Pastilles ───────────────────────────────────────────────────────────

const TONES: Record<Status, { cssClass: string; icon: IconName }> = {
  paid: { cssClass: 'ok', icon: 'circle_check' },
  succeeded: { cssClass: 'ok', icon: 'circle_check' },
  approved: { cssClass: 'ok', icon: 'circle_check' },
  up_to_date: { cssClass: 'ok', icon: 'circle_check' },
  overdue: { cssClass: 'retard', icon: 'circle_cross' },
  rejected: { cssClass: 'retard', icon: 'circle_cross' },
  failed: { cssClass: 'retard', icon: 'circle_cross' },
  requested: { cssClass: 'attente', icon: 'alert' },
  partial: { cssClass: 'attente', icon: 'clock' },
  pending: { cssClass: 'attente', icon: 'clock' },
  pending_enrollment: { cssClass: 'neutre', icon: 'clock' },
  processed: { cssClass: 'neutre', icon: 'clock' },
  upcoming: { cssClass: 'neutre', icon: 'clock' },
}

export function StatusBadge({ status, text }: { status: Status; text?: string }) {
  const tone = TONES[status]
  return (
    <span className={`pastille ${tone.cssClass}`}>
      <Icon name={tone.icon} size={14} />
      {text ?? STATUS_LABELS[status]}
    </span>
  )
}

export function Avatar({ name, size = 36 }: { name: string; size?: number }) {
  const letters = name
    .split(/\s+/)
    .map((m) => m[0])
    .join('')
    .slice(0, 2)
    .toUpperCase()
  return (
    <span className="avatar" style={{ ['--taille' as string]: `${size}px` }} aria-hidden="true">
      {letters}
    </span>
  )
}

// ─── Annonces et mode démo ───────────────────────────────────────────────

export function Announcements() {
  const { announcements } = useStore()
  return (
    <div className="annonces" role="status" aria-live="polite">
      {announcements.map((announcement) => (
        <div key={announcement.id} className="annonce">
          <Icon name="circle_check" /> {announcement.text}
        </div>
      ))}
    </div>
  )
}

export function DemoMode() {
  const { demoError, setDemoError } = useStore()
  return (
    <label className="demo case">
      <b>Mode démo</b>
      <input type="checkbox" checked={demoError} onChange={(e) => setDemoError(e.target.checked)} />
      <span>Simuler une erreur de chargement</span>
    </label>
  )
}

/** Ce qu'un écran montre quand ses données n'arrivent pas. */
export function LoadingError() {
  const { setDemoError } = useStore()
  const [busy, setBusy] = useState(false)
  return (
    <div className="carte erreur-chargement" role="alert">
      <span className="medaillon flamme">
        <Icon name="alert" size={22} />
      </span>
      <strong>Les données ne sont pas arrivées.</strong>
      <p style={{ color: 'var(--gris)', maxWidth: '52ch' }}>
        Le serveur de l'école n'a pas répondu à temps. Rien n'est perdu : les paiements déjà validés restent
        enregistrés chez l'opérateur et réapparaîtront au prochain chargement.
      </p>
      <button
        type="button"
        className="bouton plein"
        data-occupe={busy || undefined}
        onClick={() => {
          setBusy(true)
          setTimeout(() => {
            setBusy(false)
            setDemoError(false)
          }, 900)
        }}
      >
        {busy ? 'Nouvelle tentative' : 'Réessayer'}
      </button>
    </div>
  )
}
