import { useState, type FormEvent } from 'react'
import { Link, Navigate, useLocation } from 'react-router-dom'
import { mensagemErro, post } from '../../api'
import { useAuth, type MetodoDoisFatores } from './AuthContext'
import TelaAcesso from './TelaAcesso'

/**
 * 2ª etapa do login (/login/codigo), quando o usuário tem a verificação em 2 etapas ligada.
 * O login com senha guarda a tentativa na sessão; aqui só vai o código (POST /api/auth/codigo).
 */
export default function VerificarCodigo() {
  const { confirmarCodigo } = useAuth()
  const metodo = (useLocation().state as { metodo?: MetodoDoisFatores } | null)?.metodo
  const [codigo, setCodigo] = useState('')
  const [erro, setErro] = useState('')
  const [aviso, setAviso] = useState('')
  const [enviando, setEnviando] = useState(false)

  if (!metodo) return <Navigate to="/login" replace />

  async function enviar(e: FormEvent) {
    e.preventDefault()
    setErro('')
    setAviso('')
    setEnviando(true)
    try {
      await confirmarCodigo(codigo) // logado: o App troca para as telas do sistema
    } catch (err) {
      setErro(mensagemErro(err))
      setCodigo('')
      setEnviando(false)
    }
  }

  async function reenviar() {
    setErro('')
    try {
      setAviso((await post('/auth/codigo/reenviar')).mensagem)
    } catch (err) {
      setErro(mensagemErro(err))
    }
  }

  return (
    <TelaAcesso
      subtitulo={
        metodo === 'email'
          ? 'Enviamos um código de 6 dígitos para o seu e-mail. Ele vale por 10 minutos.'
          : 'Abra o app autenticador (Google ou Microsoft Authenticator) e digite o código de 6 dígitos.'
      }
    >
      <form onSubmit={enviar}>
        {aviso && !erro && (
          <div className="alerta-sucesso" role="status">
            {aviso}
          </div>
        )}

        <label className="campo">
          Código de verificação
          <input
            className="campo-codigo"
            value={codigo}
            onChange={(e) => setCodigo(e.target.value.replace(/\D/g, '').slice(0, 6))}
            inputMode="numeric"
            autoComplete="one-time-code"
            maxLength={6}
            autoFocus
            required
          />
        </label>

        {erro && (
          <div className="alerta-erro" role="alert">
            {erro}
          </div>
        )}

        <button type="submit" className="btn-primario" disabled={enviando || codigo.length !== 6}>
          {enviando ? 'Conferindo…' : 'Entrar'}
        </button>
      </form>

      <p className="login-rodape">
        {metodo === 'email' && (
          <>
            <button type="button" className="link-botao" onClick={reenviar}>
              Reenviar código
            </button>
            {' · '}
          </>
        )}
        <Link to="/login" className="link">
          Voltar para o login
        </Link>
      </p>
    </TelaAcesso>
  )
}
