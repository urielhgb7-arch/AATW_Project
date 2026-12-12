// La fleur du flamboyant (Delonix regia), le signe de l'école.
//
// Ce qui la fait reconnaître, et qui est dessiné ici : cinq pétales en
// cuillère, longuement onglés, au bord froissé ; quatre écarlates et un
// cinquième, l'étendard, plus grand, clair et strié de rouge ; une gerbe de
// dix étamines rouges, longues et recourbées, qui sortent du cœur vers le bas.
//
// `ouverture` va de 0 à 1 : à 0 la fleur est fermée en bouton, à 1 elle est
// épanouie. C'est une fonction pure de ce nombre, rien ne tourne ici.
import { useId } from 'react'
import { EASE_OUT, track } from '../../lib/timing'

const PETAL =
  'M0,0 C-2,-8 -4,-16 -6,-22 C-20,-26 -28,-40 -26,-54 C-25,-62 -22,-66 -18,-70 C-14,-77 -6,-80 0,-78 ' +
  'C6,-81 14,-77 18,-71 C23,-66 26,-60 26,-52 C27,-40 20,-26 6,-22 C4,-16 2,-8 0,0 Z'

/** Les angles relevés sur des photographies : jamais tout à fait réguliers. */
const ANGLES = [-6, 64, 137, 212, 286]

/** Les étamines : angle de départ, longueur, courbure. */
const STAMENS = [
  [158, 70, 14], [166, 78, 18], [173, 82, 20], [180, 84, 22], [186, 80, 16],
  [193, 76, 10], [200, 72, 6], [168, 64, -6], [190, 66, -8], [178, 60, 4],
] as const

type Props = {
  size?: number
  openness?: number
  className?: string
  /** Version réduite, sans étamines ni stries : pour le logo et les puces. */
  simple?: boolean
  title?: string
}

export function Flower({ size = 120, openness = 1, className, simple = false, title }: Props) {
  const id = useId().replace(/:/g, '')
  const view = simple ? '-92 -92 184 184' : '-100 -100 200 200'

  return (
    <svg
      width={size}
      height={size}
      viewBox={view}
      className={className}
      role={title ? 'img' : undefined}
      aria-label={title}
      aria-hidden={title ? undefined : true}
    >
      <defs>
        <linearGradient id={`p${id}`} gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" y2="-80">
          <stop offset="0" stopColor="#9c2412" />
          <stop offset="0.35" stopColor="#d23a20" />
          <stop offset="1" style={{ stopColor: 'var(--flamme-fleur, #ea4f2f)' }} />
        </linearGradient>
        <linearGradient id={`e${id}`} gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="0" y2="-84">
          <stop offset="0" stopColor="#c9461f" />
          <stop offset="0.3" stopColor="#f1c76a" />
          <stop offset="1" stopColor="#fbf1dc" />
        </linearGradient>
      </defs>

      {!simple &&
        STAMENS.map(([angle, length, curve], index) => {
          const a = track(openness, 0.35 + index * 0.03, 0.55)
          const rad = ((angle - 90) * Math.PI) / 180
          const l = length * a
          const x = Math.cos(rad) * l
          const y = Math.sin(rad) * l
          // La pointe se relève : le point de contrôle est tiré vers le haut.
          const cx = Math.cos(rad) * l * 0.55 + curve
          const cy = Math.sin(rad) * l * 0.55 + 10
          return (
            <g key={index} opacity={a}>
              <path d={`M0,0 Q${cx},${cy} ${x},${y - l * 0.12}`} fill="none" stroke="#c0301a" strokeWidth={1.6} strokeLinecap="round" />
              <ellipse cx={x} cy={y - l * 0.12} rx={2.6} ry={1.6} fill="#5a160b" transform={`rotate(${angle} ${x} ${y - l * 0.12})`} />
            </g>
          )
        })}

      {ANGLES.map((angle, index) => {
        const standard = index === 0
        const a = track(openness, index * 0.06, 0.7, EASE_OUT)
        const scale = (standard ? 1.08 : 1) * (0.18 + 0.82 * a)
        // Fermée, chaque pétale est replié vers le cœur.
        const rotation = angle + (1 - a) * (standard ? 0 : (angle > 180 ? 40 : -40))
        return (
          <g key={angle} transform={`rotate(${rotation}) scale(${scale})`}>
            <path d={PETAL} fill={`url(#${standard ? 'e' : 'p'}${id})`} />
            {!simple && (
              <path
                d={
                  standard
                    ? 'M0,-6 L0,-60 M-4,-24 C-10,-34 -12,-44 -12,-56 M4,-24 C10,-34 12,-44 12,-56 M-2,-20 C-6,-28 -7,-36 -6,-46 M2,-20 C6,-28 7,-36 6,-46'
                    : 'M0,-6 L0,-66 M-3,-26 C-10,-38 -14,-48 -14,-60 M3,-26 C10,-38 14,-48 14,-60'
                }
                fill="none"
                stroke={standard ? '#c0301a' : '#a3260f'}
                strokeOpacity={standard ? 0.75 : 0.35}
                strokeWidth={standard ? 1.8 : 0.9}
                strokeLinecap="round"
              />
            )}
          </g>
        )
      })}

      <circle r={simple ? 7 : 6} fill="#7a1c0c" />
    </svg>
  )
}

/** Le logo : la fleur et le nom, tel qu'il se pose dans les barres. */
export function Brand({ subtitle, light = false }: { subtitle?: string; light?: boolean }) {
  return (
    <span className={`marque${light ? ' clair' : ''}`}>
      <span className="marque-signe">
        <Flower size={26} simple />
      </span>
      <span className="marque-texte">
        <b>Les Flamboyants</b>
        {subtitle && <small>{subtitle}</small>}
      </span>
    </span>
  )
}
