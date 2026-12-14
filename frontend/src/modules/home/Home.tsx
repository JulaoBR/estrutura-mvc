import { useEffect, useState } from 'react'
import { get, mensagemErro } from '../../api'

type Resumo = {
  saudacao: string
  data: string
  totalUsuarios: number
}

export default function Home() {
  const [resumo, setResumo] = useState<Resumo | null>(null)
  const [erro, setErro] = useState('')

  useEffect(() => {
    get<Resumo>('/home')
      .then(setResumo)
      .catch((e) => setErro(mensagemErro(e)))
  }, [])

  if (erro) return <div className="alerta-erro">{erro}</div>
  if (!resumo) return <p className="texto-suave">Carregando…</p>

  return (
    <>
      <h1>{resumo.saudacao}</h1>
      <p className="texto-suave">{resumo.data}</p>

      <div className="grade-cards">
        <div className="card">
          <span className="texto-suave">Usuários cadastrados</span>
          <strong className="numero">{resumo.totalUsuarios}</strong>
        </div>
      </div>
    </>
  )
}
