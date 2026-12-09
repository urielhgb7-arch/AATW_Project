// La porte du portail : l'ouverture, puis la connexion.
//
// GOD2:monogramme · le nom monte lettre par lettre, tout repart sauf les deux
// initiales, qui se rejoignent au centre en sigle ; la fleur s'ouvre en
// exposant à la place du nombre de la pièce ; le sigle se tranche en deux,
// une fente s'ouvre au milieu de l'écran et les deux moitiés s'écartent sur la
// page de connexion. Même courbe que la pièce, `.8, 0, .3, 1`.
//
// Tout est une fonction pure du temps `t` : ?t=3.2 fige l'instant voulu,
// ?t=0 rejoue depuis le début. L'ouverture ne se joue qu'une fois par séance.
import { useLayoutEffect, useMemo, useRef, useState, type CSSProperties, type FormEvent } from 'react'
import { Flower, Brand } from '../../../components/ui/Flower'
import { Icon, type IconName } from '../../../components/ui/Icon'
import { SCHOOL, PEOPLE, type Role } from '../../../mocks/school'
import { navigate } from '../../../lib/store'
import { EASE_JUMP, prefersReducedMotion, queryParam, track, useClock } from '../../../lib/timing'
import './LoginPage.css'

const NAME = 'Les Flamboyants'
const KEPT_LETTERS = [0, 4] // le L et le F
const END_TIME = 6.4
const ENTRY_TIME = 5.1 // l'instant où la page commence à se montrer

const TAGLINES = ['Portail de gestion scolaire', 'Cotonou, Bénin', `Année ${SCHOOL.year}`]

const SPACES: { role: Role; label: string; icon: IconName; path: string }[] = [
  { role: 'guardian', label: 'Parent', icon: 'students', path: '/parent' },
  { role: 'secretary', label: 'Secrétariat', icon: 'cash', path: '/secretariat' },
  { role: 'accountant', label: 'Comptabilité', icon: 'chart', path: '/comptabilite' },
  { role: 'admin', label: 'Direction', icon: 'shield', path: '/administration' },
]

type Measures = { dxL: number; dxF: number; flowerX: number; flowerY: number; fontSize: number }

function startedAt(): number | null {
  const request = queryParam('t')
  if (request !== null) return Number(request)
  try {
    if (sessionStorage.getItem('flamboyants-ouverture') === 'vue') return END_TIME
  } catch {
    /* pas de stockage : on joue */
  }
  return prefersReducedMotion() ? END_TIME : null
}

export default function LoginPage() {
  const frozenAt = useMemo(startedAt, [])
  const [past, setPast] = useState(frozenAt !== null && frozenAt >= END_TIME)
  const [measures, setMeasures] = useState<Measures | null>(null)
  const scene = useRef<HTMLDivElement>(null)
  const frozen = frozenAt !== null && queryParam('t') !== null ? frozenAt : null
  const t0 = useClock(END_TIME, measures !== null && !past, frozen)
  const t = past ? END_TIME : t0

  // Les positions d'arrivée dépendent de la chasse réelle des lettres : on
  // mesure une fois la police chargée, jamais avant.
  useLayoutEffect(() => {
    if (past) return
    let alive = true
    document.fonts.ready.then(() => {
      if (!alive || !scene.current) return
      // Les masques ne bougent pas en hauteur : eux seuls donnent la place au repos.
      const letters = scene.current.querySelectorAll<HTMLElement>('.ouv-calque.haut .ouv-nom > span')
      const L = letters[KEPT_LETTERS[0]].getBoundingClientRect()
      const F = letters[KEPT_LETTERS[1]].getBoundingClientRect()
      const fontSize = parseFloat(getComputedStyle(letters[0]).fontSize)
      const gap = fontSize * 0.02
      const total = L.width + gap + F.width
      const left = window.innerWidth / 2 - total / 2 - fontSize * 0.12
      setMeasures({
        dxL: left - L.left,
        dxF: left + L.width + gap - F.left,
        flowerX: left + total + fontSize * 0.06,
        flowerY: L.top + L.height * 0.12,
        fontSize,
      })
    })
    return () => {
      alive = false
    }
  }, [past])

  useLayoutEffect(() => {
    if (t >= END_TIME && !past) {
      setPast(true)
      try {
        sessionStorage.setItem('flamboyants-ouverture', 'vue')
      } catch {
        /* rien */
      }
    }
  }, [t, past])

  const entered = t >= ENTRY_TIME
  // La fente : d'abord en largeur, puis en hauteur.
  const h = track(t, 4.3, 0.9, EASE_JUMP)
  const v = track(t, 4.95, 1.05, EASE_JUMP)
  const slot: CSSProperties | undefined = past
    ? undefined
    : {
        clipPath: `polygon(0 ${48 * (1 - v)}%, ${h * 100}% ${48 * (1 - v)}%, ${h * 100}% ${52 + 48 * v}%, 0 ${52 + 48 * v}%)`,
      }

  return (
    <div className="connexion-racine">
      {!past && <Opening t={t} measures={measures} sceneRef={scene} skip={() => setPast(true)} />}
      <div className="connexion" style={slot}>
        <LoginForm entered={entered} t={t} />
      </div>
    </div>
  )
}

function Opening({
  t,
  measures,
  sceneRef,
  skip,
}: {
  t: number
  measures: Measures | null
  sceneRef: React.RefObject<HTMLDivElement>
  skip: () => void
}) {
  const letters = Array.from(NAME)
  const spread = track(t, 4.95, 1.05, EASE_JUMP)

  function layer(half: 'haut' | 'bas') {
    return (
      <div
        className={`ouv-calque ${half}`}
        style={{ transform: `translateY(${(half === 'haut' ? -50 : 50) * spread}%)` }}
      >
        <div className="ouv-nom" aria-hidden={half === 'bas'}>
          {letters.map((letter, index) => {
            const kept = KEPT_LETTERS.includes(index)
            const rise = track(t, 0.4 + index * 0.045, 0.75, EASE_JUMP)
            const drop = kept ? 0 : track(t, 2.0 + index * 0.035, 0.75, EASE_JUMP)
            const y = -100 + 100 * rise + 135 * drop
            const slide = track(t, 2.7, 1, EASE_JUMP)
            let x = 0
            if (measures && index === KEPT_LETTERS[0]) x = measures.dxL * slide
            if (measures && index === KEPT_LETTERS[1]) x = measures.dxF * slide
            if (letter === ' ') return <span key={index} className="ouv-espace" />
            return (
              <span key={index} className="ouv-masque" style={{ transform: `translateX(${x}px)` }}>
                <span className="ouv-lettre" style={{ transform: `translateY(${y}%)` }}>
                  {letter}
                </span>
              </span>
            )
          })}
        </div>
        {measures && t > 3.4 && (
          <div
            className="ouv-fleur"
            style={{
              left: measures.flowerX,
              top: measures.flowerY,
              width: measures.fontSize * 0.42,
              height: measures.fontSize * 0.42,
            }}
          >
            <Flower size={measures.fontSize * 0.42} openness={track(t, 3.45, 1.1)} />
          </div>
        )}
      </div>
    )
  }

  return (
    <div className="ouverture" ref={sceneRef} role="presentation">
      {layer('haut')}
      {layer('bas')}
      <div className="ouv-etiquettes" aria-hidden="true">
        {TAGLINES.map((text, index) => {
          const entre = track(t, 0.3 + index * 0.1, 0.75, EASE_JUMP)
          const sort = track(t, 4.5 + index * 0.1, 0.75, EASE_JUMP)
          return (
            <p key={text} className="ouv-etiquette">
              <span style={{ transform: `translateY(${-100 + 100 * entre + 100 * sort}%)` }}>{text}</span>
            </p>
          )
        })}
      </div>
      <button type="button" className="ouv-passer" onClick={skip}>
        Passer l'ouverture
      </button>
      <span className="vh">Les Flamboyants, portail de gestion scolaire</span>
    </div>
  )
}

function LoginForm({ entered, t }: { entered: boolean; t: number }) {
  const [email, setEmail] = useState(PEOPLE.guardian.email)
  const [password, setPassword] = useState('')
  const [show, setShow] = useState(false)
  const [remember, setRemember] = useState(true)
  const [error, setError] = useState<string | null>(null)
  const [busy, setBusy] = useState(false)
  const panelRef = useRef<HTMLElement>(null)

  function signIn(event: FormEvent) {
    event.preventDefault()
    const role = (Object.keys(PEOPLE) as Role[]).find((r) => PEOPLE[r].email === email.trim().toLowerCase())
    if (!/^\S+@\S+\.\S+$/.test(email)) return setError('Cette adresse e-mail est incomplète.')
    if (!role) return setError("Aucun compte n'est ouvert à cette adresse. Le secrétariat peut vous en créer un.")
    if (password.length < 4) return setError('Le mot de passe compte au moins quatre caractères.')
    setError(null)
    setBusy(true)
    setTimeout(() => navigate(SPACES.find((e) => e.role === role)!.path), 650)
  }

  // La fleur suit le pointeur de quelques pixels : le panneau répond au geste.
  function follow(event: React.PointerEvent<HTMLElement>) {
    const frame = panelRef.current
    if (!frame || prefersReducedMotion()) return
    const box = frame.getBoundingClientRect()
    const x = (event.clientX - box.left) / box.width - 0.5
    const y = (event.clientY - box.top) / box.height - 0.5
    frame.style.setProperty('--px', String(x))
    frame.style.setProperty('--py', String(y))
  }

  const openness = track(t, 5.2, 1.4)
  const stagger = (index: number) => ({ transitionDelay: `${120 + index * 70}ms` })

  return (
    <>
      <section className={`cx-formulaire${entered ? ' entre' : ''}`}>
        <header className="cx-tete">
          <Brand subtitle="Complexe scolaire" />
        </header>

        <form className="cx-carte" onSubmit={signIn} noValidate>
          <h1 className="cx-titre">
            <Words text="Accéder à votre espace" seen={entered} />
          </h1>
          <p className="cx-chapo apparait" style={stagger(1)}>
            Connectez-vous avec l'adresse que le secrétariat vous a remise à l'inscription.
          </p>

          <label className="champ apparait" style={stagger(2)}>
            <span>Adresse e-mail</span>
            <input
              className="saisie"
              type="email"
              autoComplete="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              aria-invalid={error?.includes('adresse') || undefined}
            />
          </label>

          <label className="champ apparait" style={stagger(3)}>
            <span>Mot de passe</span>
            <span className="groupe-saisie">
              <input
                className="saisie"
                type={show ? 'text' : 'password'}
                autoComplete="current-password"
                value={password}
                placeholder="Au moins quatre caractères"
                onChange={(e) => setPassword(e.target.value)}
              />
              <button
                type="button"
                className="cx-oeil"
                aria-label={show ? 'Masquer le mot de passe' : 'Afficher le mot de passe'}
                aria-pressed={show}
                onClick={() => setShow((v) => !v)}
              >
                <Icon name="eye" />
              </button>
            </span>
          </label>

          <div className="cx-ligne apparait" style={stagger(4)}>
            <label className="case">
              <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} />
              Rester connecté
            </label>
            <a href="#/" className="cx-lien" onClick={(e) => e.preventDefault()}>
              Mot de passe oublié ?
            </a>
          </div>

          {error && (
            <p className="cx-faute" role="alert">
              <Icon name="alert" size={16} /> {error}
            </p>
          )}

          <div className="apparait" style={stagger(5)}>
            <button className="bouton plein large" type="submit" data-occupe={busy || undefined}>
              {busy ? 'Ouverture de votre espace' : 'Se connecter'}
              {!busy && <Icon name="arrow" className="avance" />}
            </button>
          </div>

          <div className="cx-demo apparait" style={stagger(6)}>
            <p>
              <span>Démonstration : entrer sans mot de passe</span>
            </p>
            <div className="cx-espaces">
              {SPACES.map((space) => (
                <a key={space.role} className="cx-espace" href={`#${space.path}`}>
                  <Icon name={space.icon} />
                  <span>
                    <b>{space.label}</b>
                    <small>{PEOPLE[space.role].name}</small>
                  </span>
                  <Icon name="arrow" size={16} className="cx-espace-fleche" />
                </a>
              ))}
            </div>
          </div>
        </form>

        <footer className="cx-pied">© 2025 {SCHOOL.shortName} · {SCHOOL.city}</footer>
      </section>

      <aside className={`cx-panneau${entered ? ' entre' : ''}`} ref={panelRef} onPointerMove={follow}>
        <p className="cx-annee">
          <Icon name="graduationCap" /> Année scolaire {SCHOOL.year}
        </p>

        <div className="cx-accroche">
          <h2>
            <Words text="Les frais de scolarité, réglés par Mobile Money" seen={entered} delay={150} />{' '}
            <em>
              <Words text="et suivis au franc près." seen={entered} delay={550} />
            </em>
          </h2>
          <p className="apparait" style={stagger(7)}>
            Parents, secrétariat, comptabilité et direction travaillent sur les mêmes dossiers : un
            paiement validé sur MTN MoMo ou Moov Money apparaît partout, reçu compris.
          </p>
          <ul className="cx-faits apparait" style={stagger(8)}>
            <li>
              <b>{SPACES.length}</b> espaces, un par métier
            </li>
            <li>
              <b>2</b> opérateurs mobiles
            </li>
            <li>
              <b>1</b> reçu par paiement
            </li>
          </ul>
        </div>

        <div className="cx-objet" aria-hidden="true">
          <Leaf openness={openness} />
          <div className="cx-grande-fleur">
            <Flower size={520} openness={openness} />
          </div>
          <div className="cx-petite-fleur">
            <Flower size={190} openness={track(t, 5.6, 1.4)} />
          </div>
        </div>
      </aside>
    </>
  )
}

function Words({ text, seen, delay = 0 }: { text: string; seen: boolean; delay?: number }) {
  const words = text.split(' ')
  return (
    <span aria-label={text}>
      {words.map((word, index) => (
        <span key={index} aria-hidden="true" className={`masque${seen ? ' vu' : ''}`}>
          <span style={{ transitionDelay: `${delay + index * 60}ms` }}>{word}</span>
          {index < words.length - 1 ? ' ' : ''}
        </span>
      ))}
    </span>
  )
}

/**
 * La feuille du flamboyant, bipennée : un axe, quatorze paires de pennes, et
 * sur chaque penne une vingtaine de folioles minuscules. C'est elle, plus que
 * la fleur, qui donne à l'arbre son feuillage de fougère.
 */
function Leaf({ openness }: { openness: number }) {
  const pinnae = useMemo(() => {
    const list: { x: number; y: number; angle: number; length: number; index: number }[] = []
    for (let index = 0; index < 14; index += 1) {
      const s = index / 13
      // L'axe est une courbe douce qui part en bas à droite.
      const x = 470 - s * 380 + Math.sin(s * 2.4) * 30
      const y = 560 - s * 470 + Math.sin(s * 3.1) * 18
      const length = 120 - Math.abs(s - 0.45) * 110
      list.push({ x, y, angle: -38 + s * 14, length, index })
    }
    return list
  }, [])

  return (
    <svg className="cx-feuille" viewBox="0 0 560 620" preserveAspectRatio="xMidYMid meet">
      <path
        d={`M${pinnae.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' L')}`}
        pathLength={1}
        strokeDasharray="1"
        strokeDashoffset={1 - openness}
        fill="none"
        stroke="currentColor"
        strokeWidth={2}
      />
      {pinnae.map((pinna) => {
        const a = track(openness, 0.05 + pinna.index * 0.04, 0.5)
        return [-1, 1].map((side) => {
          const angle = ((pinna.angle + side * 62) * Math.PI) / 180
          const fx = Math.cos(angle) * pinna.length * a
          const fy = Math.sin(angle) * pinna.length * a
          const leaflets = []
          for (let i = 1; i <= 16; i += 1) {
            const u = i / 17
            const px = pinna.x + fx * u
            const py = pinna.y + fy * u
            for (const edge of [-1, 1]) {
              const leafletAngle = angle + edge * 1.15
              leaflets.push(
                <ellipse
                  key={`${i}${edge}`}
                  cx={px + Math.cos(leafletAngle) * 5}
                  cy={py + Math.sin(leafletAngle) * 5}
                  rx={4.6 * a}
                  ry={1.7 * a}
                  transform={`rotate(${(leafletAngle * 180) / Math.PI} ${px + Math.cos(leafletAngle) * 5} ${py + Math.sin(leafletAngle) * 5})`}
                />
              )
            }
          }
          return (
            <g key={`${pinna.index}${side}`} opacity={a}>
              <line x1={pinna.x} y1={pinna.y} x2={pinna.x + fx} y2={pinna.y + fy} stroke="currentColor" strokeWidth={1} />
              <g fill="currentColor">{leaflets}</g>
            </g>
          )
        })
      })}
    </svg>
  )
}
