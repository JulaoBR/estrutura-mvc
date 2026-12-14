import Avatar from '../../components/Avatar'
import { useAuth } from '../auth/AuthContext'

export default function Perfil() {
  const { usuario } = useAuth()
  if (!usuario) return null

  return (
    <>
      <h1>Meu perfil</h1>
      <p className="texto-suave">Seus dados de acesso ao sistema</p>

      <div className="card perfil">
        <Avatar nome={usuario.nome} grande />
        <dl className="perfil-dados">
          <dt>Nome</dt>
          <dd>{usuario.nome}</dd>
          <dt>Login</dt>
          <dd>{usuario.login}</dd>
          <dt>E-mail</dt>
          <dd>{usuario.email || '—'}</dd>
        </dl>
      </div>
    </>
  )
}
