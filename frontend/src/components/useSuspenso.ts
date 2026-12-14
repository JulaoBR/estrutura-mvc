import { useEffect, useRef, useState } from 'react'
import { useLocation } from 'react-router-dom'

// Menu suspenso do topo: fecha ao clicar fora, com Esc (foco volta ao botão) ou ao navegar.
// Use `caixa` no elemento que envolve botão + menu e `botao` no botão que abre.
export function useSuspenso() {
  const [aberto, setAberto] = useState(false)
  const caixa = useRef<HTMLDivElement>(null)
  const botao = useRef<HTMLButtonElement>(null)
  const { pathname } = useLocation()

  useEffect(() => setAberto(false), [pathname])

  useEffect(() => {
    if (!aberto) return
    const clique = (e: MouseEvent) => {
      if (!caixa.current?.contains(e.target as Node)) setAberto(false)
    }
    const tecla = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        setAberto(false)
        botao.current?.focus()
      }
    }
    document.addEventListener('mousedown', clique)
    document.addEventListener('keydown', tecla)
    return () => {
      document.removeEventListener('mousedown', clique)
      document.removeEventListener('keydown', tecla)
    }
  }, [aberto])

  return { aberto, setAberto, caixa, botao }
}
