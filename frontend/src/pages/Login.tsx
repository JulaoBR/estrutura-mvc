import { useState, type FormEvent } from 'react'
import { mensagemErro } from '../api'
import { useAuth } from '../auth/AuthContext'

export default function Login() {
  const { entrar } = useAuth()
  const [login, setLogin] = useState('')
  const [senha, setSenha] = useState('')
  const [erro, setErro] = useState('')
  const [enviando, setEnviando] = useState(false)

  async function enviar(e: FormEvent) {
    e.preventDefault()
    setErro('')
    setEnviando(true)
    try {
      await entrar(login, senha)
    } catch (err) {
      setErro(mensagemErro(err))
      setEnviando(false)
    }
  }

  return (
    <div className="tela-login">
      <form className="card card-login" onSubmit={enviar}>
        <h1>{import.meta.env.VITE_APP_NAME}</h1>
        <p className="texto-suave">Entre com seu login e senha</p>

        <label className="campo">
          Login
          <input value={login} onChange={(e) => setLogin(e.target.value)} autoComplete="username" autoFocus required />
        </label>

        <label className="campo">
          Senha
          <input
            type="password"
            value={senha}
            onChange={(e) => setSenha(e.target.value)}
            autoComplete="current-password"
            required
          />
        </label>

        {erro && (
          <div className="alerta-erro" role="alert">
            {erro}
          </div>
        )}

        <button type="submit" className="btn-primario" disabled={enviando}>
          {enviando ? 'Entrando…' : 'Entrar'}
        </button>
      </form>
    </div>
  )
}
