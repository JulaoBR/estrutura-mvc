import { useState, type FormEvent } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { mensagemErro, post } from '../../api'
import CampoSenha from './CampoSenha'
import TelaAcesso from './TelaAcesso'

// Aberta pelo link do e-mail: /redefinir-senha?token=...
export default function RedefinirSenha() {
  const token = useSearchParams()[0].get('token') ?? ''
  const navigate = useNavigate()
  const [senha, setSenha] = useState('')
  const [confirmacao, setConfirmacao] = useState('')
  const [erro, setErro] = useState('')
  const [enviando, setEnviando] = useState(false)

  async function enviar(e: FormEvent) {
    e.preventDefault()
    if (senha !== confirmacao) {
      setErro('As senhas não conferem.')
      return
    }
    setErro('')
    setEnviando(true)
    try {
      await post('/auth/redefinir-senha', { token, senha })
      navigate('/login', { replace: true, state: { aviso: 'Senha alterada. Entre com a nova senha.' } })
    } catch (err) {
      setErro(mensagemErro(err))
      setEnviando(false)
    }
  }

  return (
    <TelaAcesso subtitulo="Crie uma nova senha, com pelo menos 8 caracteres">
      {token ? (
        <form onSubmit={enviar}>
          <CampoSenha rotulo="Nova senha" valor={senha} onChange={setSenha} autoComplete="new-password" />
          <CampoSenha rotulo="Repita a nova senha" valor={confirmacao} onChange={setConfirmacao} autoComplete="new-password" />

          {erro && (
            <div className="alerta-erro" role="alert">
              {erro}
            </div>
          )}

          <button type="submit" className="btn-primario" disabled={enviando}>
            {enviando ? 'Salvando…' : 'Salvar nova senha'}
          </button>
        </form>
      ) : (
        <div className="alerta-erro" role="alert">
          Link inválido. Peça um novo em "Esqueci minha senha".
        </div>
      )}

      <p className="login-rodape">
        <Link to="/login" className="link">
          Voltar para o login
        </Link>
      </p>
    </TelaAcesso>
  )
}
