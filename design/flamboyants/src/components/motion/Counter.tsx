// Un nombre qui monte jusqu'à sa valeur quand il entre dans l'écran.
// La valeur affichée est une fonction pure de la progression, et la valeur
// finale est toujours celle des données : le compteur ne fait que l'atteindre.
import { useEffect, useRef, useState } from 'react'
import { prefersReducedMotion } from '../../lib/timing'

type Props = {
  value: number
  format: (n: number) => string
  duration?: number
  className?: string
}

const exit = (t: number) => (t >= 1 ? 1 : 1 - Math.pow(2, -10 * t))

export default function Counter({ value, format, duration = 1400, className }: Props) {
  const ref = useRef<HTMLSpanElement>(null)
  const [progress, setProgress] = useState(() => (prefersReducedMotion() ? 1 : 0))
  const startTime = useRef(0)

  useEffect(() => {
    if (prefersReducedMotion()) return
    const element = ref.current
    if (!element) return
    let frameId = 0
    const tick = (now: number) => {
      if (!startTime.current) startTime.current = now
      const t = Math.min(1, (now - startTime.current) / duration)
      setProgress(t)
      if (t < 1) frameId = requestAnimationFrame(tick)
    }
    const observer = new IntersectionObserver(([entered]) => {
      if (entered.isIntersecting) {
        observer.disconnect()
        startTime.current = 0
        frameId = requestAnimationFrame(tick)
      }
    })
    observer.observe(element)
    return () => {
      observer.disconnect()
      cancelAnimationFrame(frameId)
    }
  }, [duration])

  return (
    <span ref={ref} className={className} aria-label={format(value)}>
      <span aria-hidden="true">{format(value * exit(progress))}</span>
    </span>
  )
}
