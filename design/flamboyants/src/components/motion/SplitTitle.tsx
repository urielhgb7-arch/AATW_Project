// GOD2:lignes · chaque mot remonte de sous son propre masque, en cascade.
// La mécanique de SplitText du démo (observateur, décalage par fragment,
// texte entier lu par les lecteurs d'écran), avec le masque de la pièce
// « lignes » : le fragment ne fond pas, il sort d'une fente.
import { useEffect, useRef, useState } from 'react'

type Props = {
  text: string
  /** Écart entre deux mots, en ms. */
  stagger?: number
  delay?: number
  className?: string
}

export default function SplitTitle({ text, stagger = 55, delay = 0, className }: Props) {
  const ref = useRef<HTMLSpanElement>(null)
  const [seen, setSeen] = useState(false)
  const words = text.split(' ')

  useEffect(() => {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setSeen(true)
      return
    }
    const element = ref.current
    if (!element) return
    const observer = new IntersectionObserver(
      ([entered]) => {
        if (entered.isIntersecting) {
          setSeen(true)
          observer.disconnect()
        }
      },
      { threshold: 0.3 }
    )
    observer.observe(element)
    return () => observer.disconnect()
  }, [])

  return (
    <span ref={ref} aria-label={text} className={className}>
      {words.map((word, index) => (
        <span key={`${word}-${index}`} aria-hidden="true" className={`masque${seen ? ' vu' : ''}`}>
          <span style={{ transitionDelay: `${delay + index * stagger}ms` }}>{word}</span>
          {index < words.length - 1 ? ' ' : ''}
        </span>
      ))}
    </span>
  )
}
