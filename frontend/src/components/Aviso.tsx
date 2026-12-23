import { useEffect, useState } from 'react'

/**
 * Mensagem rápida no canto da tela ("Usuário salvo."), que some sozinha.
 * Em qualquer tela: avisar(mensagem) ou avisar(mensagem, 'erro'). O <Avisos /> fica no Layout.
 */
type Tipo = 'sucesso' | 'erro'
type Item = { id: number; mensagem: string; tipo: Tipo }

const EVENTO = 'aviso'
const DURACAO = 4000 // ms

export function avisar(mensagem: string, tipo: Tipo = 'sucesso') {
  if (mensagem) window.dispatchEvent(new CustomEvent<Omit<Item, 'id'>>(EVENTO, { detail: { mensagem, tipo } }))
}

export default function Avisos() {
  const [itens, setItens] = useState<Item[]>([])

  useEffect(() => {
    let proximo = 0
    const ouvir = (e: Event) => {
      const item = { id: ++proximo, ...(e as CustomEvent<Omit<Item, 'id'>>).detail }
      setItens((atuais) => [...atuais, item])
      setTimeout(() => setItens((atuais) => atuais.filter((i) => i.id !== item.id)), DURACAO)
    }
    window.addEventListener(EVENTO, ouvir)
    return () => window.removeEventListener(EVENTO, ouvir)
  }, [])

  return (
    <div className="avisos" role="status" aria-live="polite">
      {itens.map((i) => (
        <div key={i.id} className={i.tipo === 'erro' ? 'alerta-erro' : 'alerta-sucesso'}>
          {i.mensagem}
        </div>
      ))}
    </div>
  )
}
