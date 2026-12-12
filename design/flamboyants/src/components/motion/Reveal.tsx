// Reveal du site démo GOD2, repris tel quel. Seul le véhicule des styles
// change : les classes Tailwind deviennent `.revele` / `.vu` dans index.css,
// avec les mêmes valeurs (700 ms, 24 px, seuil 0,15).
import { useEffect, useRef, useState, type ReactNode } from 'react'

type RevealProps = {
  children: ReactNode
  /** Décalage avant apparition, en ms, pour cascader plusieurs blocs. */
  delay?: number
  className?: string
  as?: 'div' | 'section'
}

function Reveal({ children, delay = 0, className, as = 'div' }: RevealProps) {
  const elementRef = useRef<HTMLDivElement>(null)
  const [visible, setVisible] = useState(false)

  useEffect(() => {
    if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
      setVisible(true)
      return
    }
    const element = elementRef.current
    if (!element) return
    const observe = new IntersectionObserver(
      ([entry]) => {
        if (entry.isIntersecting) {
          setVisible(true)
          observe.disconnect()
        }
      },
      { threshold: 0.15 }
    )
    observe.observe(element)
    return () => observe.disconnect()
  }, [])

  const Tag = as
  return (
    <Tag
      ref={elementRef}
      className={`revele${visible ? ' vu' : ''} ${className ?? ''}`}
      style={{ transitionDelay: `${delay}ms` }}
    >
      {children}
    </Tag>
  )
}

export default Reveal
