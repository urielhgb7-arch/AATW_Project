// Le mouvement du portail s'écrit en fonctions pures de la progression : un
// instant donné rend toujours la même image. C'est ce qui permet de figer
// n'importe quel moment par l'adresse (?t=3.2) et de le vérifier en capture.
import { useEffect, useState } from 'react'

/** Une courbe de Bézier cubique, résolue par Newton puis dichotomie. */
export function bezier(x1: number, y1: number, x2: number, y2: number) {
  const ax = 3 * x1 - 3 * x2 + 1
  const bx = 3 * x2 - 6 * x1
  const cx = 3 * x1
  const ay = 3 * y1 - 3 * y2 + 1
  const by = 3 * y2 - 6 * y1
  const cy = 3 * y1
  const x = (t: number) => ((ax * t + bx) * t + cx) * t
  const y = (t: number) => ((ay * t + by) * t + cy) * t
  const slope = (t: number) => (3 * ax * t + 2 * bx) * t + cx
  return (elapsed: number) => {
    if (elapsed <= 0) return 0
    if (elapsed >= 1) return 1
    let t = elapsed
    for (let i = 0; i < 6; i += 1) {
      const gap = x(t) - elapsed
      const d = slope(t)
      if (Math.abs(gap) < 1e-5) return y(t)
      if (Math.abs(d) < 1e-6) break
      t -= gap / d
    }
    let bottom = 0
    let top = 1
    t = elapsed
    for (let i = 0; i < 20; i += 1) {
      if (x(t) < elapsed) bottom = t
      else top = t
      t = (bottom + top) / 2
    }
    return y(t)
  }
}

/** La courbe unique du projet, celle de FINITION. */
export const EASE_OUT = bezier(0.16, 1, 0.3, 1)
/** La courbe de la pièce monogramme, `CustomEase .8,0,.3,1`. */
export const EASE_JUMP = bezier(0.8, 0, 0.3, 1)
/** La courbe du rideau, `cubic-bezier(.87,0,.13,1)`. */
export const EASE_CURTAIN = bezier(0.87, 0, 0.13, 1)

/** Où en est une piste qui démarre à `debut` et dure `duree`, adoucie. */
export function track(t: number, start: number, duration: number, curve = EASE_OUT) {
  return curve(Math.min(1, Math.max(0, (t - start) / duration)))
}

export function prefersReducedMotion() {
  return typeof window !== 'undefined' && window.matchMedia('(prefers-reduced-motion: reduce)').matches
}

export function queryParam(name: string) {
  return new URLSearchParams(window.location.search).get(name)
}

/**
 * L'horloge d'une animation : rend le temps écoulé en secondes, de 0 à `fin`.
 * `fige` la pose à un instant et ne fait plus rien tourner.
 */
export function useClock(end: number, active = true, frozen?: number | null) {
  const [t, setT] = useState(() => (frozen != null ? frozen : prefersReducedMotion() ? end : 0))
  useEffect(() => {
    if (frozen != null || !active || prefersReducedMotion()) return
    let startTime: number | null = null
    let frameId = 0
    const tick = (now: number) => {
      if (startTime === null) startTime = now
      const elapsed = (now - startTime) / 1000
      setT(Math.min(end, elapsed))
      if (elapsed < end) frameId = requestAnimationFrame(tick)
    }
    frameId = requestAnimationFrame(tick)
    return () => cancelAnimationFrame(frameId)
  }, [end, active, frozen])
  return t
}
