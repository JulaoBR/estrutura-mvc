import { useEffect, useState } from 'react'
import { get, mensagemErro, post, put } from '../../api'
import { Campo, Formulario, useDados } from '../../components/Formulario'
import { useAuth } from '../auth/AuthContext'

type Dados = { nome: string; login: string; email: string; perfil_id: string }
type Perfil = { id: number; nome: string }
type UsuarioApi = { nome: string; login: string; email: string | null; perfil_id: number | null }

const VAZIO: Dados = { nome: '', login: '', email: '', perfil_id: '' }

/**
 * Criar (id null) ou editar usuário. Registrado em src/cadastros.ts; abre como tela ou modal
 * conforme o botão no UsuarioController. Ativar, desativar e enviar o link ficam nos botões da lista.
 */
export default function FormUsuario({ id }: { id: string | null }) {
  const { usuario: logado } = useAuth()
  const { dados, carregar, alterar } = useDados<Dados>(id ? null : VAZIO)
  const [perfis, setPerfis] = useState<Perfil[]>([])
  const [erro, setErro] = useState('')
  const proprio = id === String(logado?.id)

  useEffect(() => {
    get<Perfil[]>('/usuarios/perfis').then(setPerfis).catch((e) => setErro(mensagemErro(e)))
    if (id) {
      get<UsuarioApi>(`/usuarios/${encodeURIComponent(id)}`)
        .then((u) => carregar({ nome: u.nome, login: u.login, email: u.email ?? '', perfil_id: String(u.perfil_id ?? '') }))
        .catch((e) => setErro(mensagemErro(e)))
    }
  }, [id])

  return (
    <Formulario
      carregando={!dados}
      erro={erro}
      salvar={() => (id ? put(`/usuarios/${encodeURIComponent(id)}`, dados) : post('/usuarios', dados))}
    >
      {dados && (
        <>
          <Campo nome="nome" rotulo="Nome">
            <input value={dados.nome} onChange={(e) => alterar('nome', e.target.value)} maxLength={150} required autoFocus />
          </Campo>
          <Campo nome="login" rotulo="Login">
            <input value={dados.login} onChange={(e) => alterar('login', e.target.value)} maxLength={100} required autoComplete="off" />
          </Campo>
          <Campo nome="email" rotulo="E-mail" dica={id ? undefined : 'O link para definir a senha vai para este e-mail.'}>
            <input type="email" value={dados.email} onChange={(e) => alterar('email', e.target.value)} maxLength={150} required={!id} />
          </Campo>
          <Campo nome="perfil_id" rotulo="Perfil" dica={proprio ? 'Você não pode mudar o seu próprio perfil.' : undefined}>
            <select value={dados.perfil_id} onChange={(e) => alterar('perfil_id', e.target.value)} required disabled={proprio}>
              <option value="">Selecione…</option>
              {perfis.map((p) => (
                <option key={p.id} value={p.id}>
                  {p.nome}
                </option>
              ))}
            </select>
          </Campo>
        </>
      )}
    </Formulario>
  )
}
