import { useEffect, type ReactNode } from 'react'
import Lenis from 'lenis'

type SmoothScrollProps = {
  children: ReactNode
}

// Défilement fluide (Lenis), opt-in : enveloppe ton contenu avec
// <SmoothScroll> pour l'activer. Installé par défaut dans le socle, mais
// jamais monté nulle part tant que tu ne l'ajoutes pas toi-même.
// Ne s'active pas si l'utilisateur préfère moins d'animation : le défilement
// natif reste alors utilisé, sans dégradation d'expérience.
function SmoothScroll({ children }: SmoothScrollProps) {
  useEffect(() => {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) return

    const lenis = new Lenis()
    let frameId: number

    function raf(time: number) {
      lenis.raf(time)
      frameId = requestAnimationFrame(raf)
    }

    frameId = requestAnimationFrame(raf)

    return () => {
      cancelAnimationFrame(frameId)
      lenis.destroy()
    }
  }, [])

  return <>{children}</>
}

export default SmoothScroll
