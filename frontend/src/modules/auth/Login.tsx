import { useState, type FormEvent } from 'react'
import { Link, useLocation, useNavigate } from 'react-router-dom'
import { mensagemErro } from '../../api'
import { useAuth } from './AuthContext'
import CampoSenha from './CampoSenha'
import TelaAcesso from './TelaAcesso'

// "Lembrar meu login" guarda só o login no navegador. A senha nunca é guardada pelo sistema:
// quem quiser salvá-la usa o gerenciador de senhas do navegador.
const CHAVE_LOGIN = 'login-lembrado'

export default function Login() {
  const { entrar, saida } = useAuth()
  const navigate = useNavigate()
  const aviso = (useLocation().state as { aviso?: string } | null)?.aviso
  const [login, setLogin] = useState(() => localStorage.getItem(CHAVE_LOGIN) ?? '')
  const [lembrar, setLembrar] = useState(() => localStorage.getItem(CHAVE_LOGIN) !== null)
  const [senha, setSenha] = useState('')
  const [erro, setErro] = useState('')
  const [enviando, setEnviando] = useState(false)

  async function enviar(e: FormEvent) {
    e.preventDefault()
    setErro('')
    setEnviando(true)
    try {
      const metodo = await entrar(login, senha)
      if (lembrar) localStorage.setItem(CHAVE_LOGIN, login)
      else localStorage.removeItem(CHAVE_LOGIN)
      // Verificação em 2 etapas ligada: o login termina na tela do código.
      if (metodo) navigate('/login/codigo', { state: { metodo } })
    } catch (err) {
      setErro(mensagemErro(err))
      setEnviando(false)
    }
  }

  return (
    <TelaAcesso subtitulo="Entre com seu login e senha">
      <form onSubmit={enviar}>
        {aviso && !erro && (
          <div className="alerta-sucesso" role="status">
            {aviso}
          </div>
        )}
        {/* Sessão encerrada (ex.: a conta entrou em outro dispositivo) */}
        {saida && !aviso && !erro && (
          <div className="alerta-erro" role="alert">
            {saida}
          </div>
        )}

        <label className="campo">
          Login
          <input
            value={login}
            onChange={(e) => setLogin(e.target.value)}
            autoComplete="username"
            autoFocus={!login}
            required
          />
        </label>

        <CampoSenha rotulo="Senha" valor={senha} onChange={setSenha} autoComplete="current-password" />

        <div className="login-opcoes">
          <label className="campo-check">
            <input type="checkbox" checked={lembrar} onChange={(e) => setLembrar(e.target.checked)} />
            Lembrar meu login
          </label>
          <Link to="/esqueci-senha" className="link">
            Esqueci minha senha
          </Link>
        </div>

        {erro && (
          <div className="alerta-erro" role="alert">
            {erro}
          </div>
        )}

        <button type="submit" className="btn-primario" disabled={enviando}>
          {enviando ? 'Entrando…' : 'Entrar'}
        </button>
      </form>
    </TelaAcesso>
  )
}
