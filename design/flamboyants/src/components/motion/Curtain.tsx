// GOD2:rideau · le passage d'un écran à l'autre. La page qui s'en va recule
// et s'estompe sans disparaître, la neuve monte par le bas comme un rideau,
// sur la courbe de la pièce (.87, 0, .13, 1).
//
// Ce qu'on en change, et pourquoi : la pièce dure 1,5 s et recule d'un tiers.
// Un portail de gestion s'ouvre cent fois par jour ; à 1,5 s on attend. Le
// passage tient ici en 0,75 s et la page sortante ne recule que de 6 %, assez
// pour qu'on voie l'une glisser sous l'autre, pas assez pour que ça tangue.
import { useEffect, useLayoutEffect, useRef, useState, type ReactNode } from 'react'
import { EASE_CURTAIN, prefersReducedMotion } from '../../lib/timing'

const DURATION = 750

type Props = { key: string; children: ReactNode }

export default function Curtain({ key, children }: Props) {
  const [scenes, setScenes] = useState<{ key: string; content: ReactNode }[]>([{ key, content: children }])
  const outgoing = useRef<HTMLDivElement>(null)
  const incoming = useRef<HTMLDivElement>(null)

  // Une nouvelle adresse : on garde l'ancienne page le temps du passage.
  useLayoutEffect(() => {
    setScenes((previous) => {
      const current = previous[previous.length - 1]
      if (current.key === key) return [...previous.slice(0, -1), { key, content: children }]
      if (prefersReducedMotion()) return [{ key, content: children }]
      return [{ key: current.key, content: current.content }, { key, content: children }]
    })
  }, [key, children])

  useEffect(() => {
    if (scenes.length < 2) return
    window.scrollTo(0, 0)
    let frameId = 0
    let startTime = 0
    const tick = (now: number) => {
      if (!startTime) startTime = now
      const t = Math.min(1, (now - startTime) / DURATION)
      const a = EASE_CURTAIN(t)
      if (outgoing.current) {
        outgoing.current.style.transform = `translateY(${a * -6}%)`
        outgoing.current.style.opacity = String(1 - a * 0.6)
      }
      if (incoming.current) {
        const top = (1 - a) * 100
        incoming.current.style.clipPath = `polygon(0% 100%, 100% 100%, 100% ${top}%, 0% ${top}%)`
      }
      if (t < 1) frameId = requestAnimationFrame(tick)
      else {
        if (incoming.current) incoming.current.style.clipPath = ''
        setScenes((previous) => previous.slice(-1))
      }
    }
    frameId = requestAnimationFrame(tick)
    return () => cancelAnimationFrame(frameId)
  }, [scenes.length])

  // Les scènes gardent leur clé : la page sortante n'est pas remontée, elle
  // garde son état et ne rejoue pas ses apparitions pendant qu'elle s'en va.
  const double = scenes.length > 1
  return (
    <div className="rideau-cadre">
      {scenes.map((scene, index) => {
        const isOutgoing = double && index === 0
        const isIncoming = double && index === scenes.length - 1
        return (
          <div
            key={scene.key}
            ref={isOutgoing ? outgoing : isIncoming ? incoming : undefined}
            className={`rideau-scene${isOutgoing ? ' sortante' : ''}`}
            aria-hidden={isOutgoing || undefined}
            style={isIncoming ? { clipPath: 'polygon(0 100%, 100% 100%, 100% 100%, 0 100%)' } : undefined}
          >
            {scene.content}
          </div>
        )
      })}
    </div>
  )
}
