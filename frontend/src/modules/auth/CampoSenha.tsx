import { useState } from 'react'

type Props = {
  rotulo: string
  valor: string
  onChange: (valor: string) => void
  autoComplete: 'current-password' | 'new-password'
  erro?: string // erro do campo (ex.: 422 do backend), logo abaixo
}

// Campo de senha com botão para mostrar/ocultar o que foi digitado.
export default function CampoSenha({ rotulo, valor, onChange, autoComplete, erro }: Props) {
  const [visivel, setVisivel] = useState(false)

  return (
    <label className="campo">
      {rotulo}
      <span className="campo-senha">
        <input
          type={visivel ? 'text' : 'password'}
          value={valor}
          onChange={(e) => onChange(e.target.value)}
          autoComplete={autoComplete}
          minLength={autoComplete === 'new-password' ? 8 : undefined}
          required
        />
        <button
          type="button"
          className="btn-ver-senha"
          aria-label={visivel ? 'Ocultar senha' : 'Mostrar senha'}
          title={visivel ? 'Ocultar senha' : 'Mostrar senha'}
          aria-pressed={visivel}
          onClick={() => setVisivel((v) => !v)}
        >
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z" />
            <circle cx="12" cy="12" r="3" />
            {visivel && <path d="M3 3l18 18" />}
          </svg>
        </button>
      </span>
      {erro && <small className="campo-erro">{erro}</small>}
    </label>
  )
}
