import type { ReactNode } from 'react'

const NOME_SISTEMA = import.meta.env.VITE_APP_NAME

// Card centralizado das telas sem login (entrar, esqueci a senha, nova senha).
// O topo do card é a área da logo da empresa; sem logo, mostra as iniciais do sistema.
export default function TelaAcesso({ subtitulo, children }: { subtitulo: string; children: ReactNode }) {
  const iniciais = NOME_SISTEMA.split(/\s+/).map((p: string) => p[0]).join('').slice(0, 2).toUpperCase()

  return (
    <div className="tela-login">
      <div className="card card-login">
        <div className="login-logo" aria-hidden="true">
          {iniciais}
        </div>
        <h1>{NOME_SISTEMA}</h1>
        <p className="texto-suave">{subtitulo}</p>
        {children}
      </div>
    </div>
  )
}
