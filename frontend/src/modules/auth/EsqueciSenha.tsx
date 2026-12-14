import { useState, type FormEvent } from 'react'
import { Link } from 'react-router-dom'
import { mensagemErro, post } from '../../api'
import TelaAcesso from './TelaAcesso'

export default function EsqueciSenha() {
  const [email, setEmail] = useState('')
  const [erro, setErro] = useState('')
  const [enviado, setEnviado] = useState(false)
  const [enviando, setEnviando] = useState(false)

  async function enviar(e: FormEvent) {
    e.preventDefault()
    setErro('')
    setEnviando(true)
    try {
      await post('/auth/esqueci-senha', { email })
      setEnviado(true)
    } catch (err) {
      setErro(mensagemErro(err))
    } finally {
      setEnviando(false)
    }
  }

  return (
    <TelaAcesso subtitulo="Informe o e-mail cadastrado para receber um link de nova senha">
      {enviado ? (
        <div className="alerta-sucesso" role="status">
          Se o e-mail estiver cadastrado, você vai receber um link para criar uma nova senha. Confira também a caixa
          de spam.
        </div>
      ) : (
        <form onSubmit={enviar}>
          <label className="campo">
            E-mail
            <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoComplete="email" autoFocus required />
          </label>

          {erro && (
            <div className="alerta-erro" role="alert">
              {erro}
            </div>
          )}

          <button type="submit" className="btn-primario" disabled={enviando}>
            {enviando ? 'Enviando…' : 'Enviar link'}
          </button>
        </form>
      )}

      <p className="login-rodape">
        <Link to="/login" className="link">
          Voltar para o login
        </Link>
      </p>
    </TelaAcesso>
  )
}
