// Les lignes des tableaux et des listes entrent une à une quand on les
// atteint en défilant. Même mécanique que Reveal (un observateur, dénoué après
// la première apparition), posée d'un coup sur tout l'écran plutôt que ligne
// par ligne dans chaque composant.
import { useEffect } from 'react'
import { prefersReducedMotion } from '../../lib/timing'

const TARGETS = '.tableau tbody tr, .frais-lignes li, .ligne-reglage, .preference'

export function useRevealedRows(key: string) {
  useEffect(() => {
    if (prefersReducedMotion()) return
    let observer: IntersectionObserver | null = null
    const timer = window.setTimeout(() => {
      const rows = Array.from(document.querySelectorAll<HTMLElement>(TARGETS)).filter((l) => !l.dataset.vue)
      let batch = 0
      observer = new IntersectionObserver(
        (entries) => {
          batch = 0
          for (const entered of entries) {
            if (!entered.isIntersecting) continue
            const line = entered.target as HTMLElement
            line.style.transitionDelay = `${batch * 55}ms`
            line.classList.add('ligne-vue')
            batch += 1
            observer?.unobserve(line)
          }
        },
        { threshold: 0.4, rootMargin: '0px 0px -40px 0px' }
      )
      for (const line of rows) {
        line.dataset.vue = '1'
        line.classList.add('ligne-a-voir')
        observer.observe(line)
      }
    }, 60)
    return () => {
      window.clearTimeout(timer)
      observer?.disconnect()
    }
  }, [key])
}
