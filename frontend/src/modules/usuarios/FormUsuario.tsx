import { useEffect, useState } from 'react'
import { get, post, put } from '../../api'
import { Campo, Formulario, useDados, type AcaoFormulario } from '../../components/Formulario'
import { useFalhaNaTela } from '../../components/PaginaErro'
import { useAuth } from '../auth/AuthContext'

type Dados = { nome: string; login: string; email: string; perfil_id: string }
type Perfil = { id: number; nome: string }
type UsuarioApi = {
  nome: string
  login: string
  email: string | null
  perfil_id: number | null
  ativo: number | boolean
  dois_fatores: 'email' | 'app' | null
}
/** Como está gravado no banco: decide os botões de Desativar/Ativar, Enviar link e Desligar 2 etapas. */
type Situacao = { ativo: boolean; email: string; doisFatores: boolean }

const VAZIO: Dados = { nome: '', login: '', email: '', perfil_id: '' }

/**
 * Criar (id null) ou editar usuário. Registrado em src/cadastros.ts; abre como tela ou modal
 * conforme o botão no UsuarioController. Na edição, o rodapé tem Enviar link, Desativar/Ativar e,
 * se estiver ligada, Desativar verificação em 2 etapas (para quem perdeu o celular ou o e-mail).
 */
export default function FormUsuario({ id }: { id: string | null }) {
  const { usuario: logado } = useAuth()
  const { dados, carregar, alterar } = useDados<Dados>(id ? null : VAZIO)
  const [perfis, setPerfis] = useState<Perfil[]>([])
  const falhou = useFalhaNaTela() // registro inexistente, sem permissão, servidor fora: página de erro
  const [situacao, setSituacao] = useState<Situacao | null>(null)
  const proprio = id === String(logado?.id)

  useEffect(() => {
    get<Perfil[]>('/usuarios/perfis').then(setPerfis).catch(falhou)
    if (id) {
      get<UsuarioApi>(`/usuarios/${encodeURIComponent(id)}`)
        .then((u) => {
          carregar({ nome: u.nome, login: u.login, email: u.email ?? '', perfil_id: String(u.perfil_id ?? '') })
          setSituacao({ ativo: Boolean(Number(u.ativo)), email: u.email ?? '', doisFatores: Boolean(u.dois_fatores) })
        })
        .catch(falhou)
    }
  }, [id])

  const url = `/usuarios/${encodeURIComponent(id ?? '')}`
  const acoes: AcaoFormulario[] = []
  if (situacao?.ativo && situacao.email) {
    acoes.push({
      rotulo: 'Enviar link de senha',
      confirmar: `Enviar para ${situacao.email} o link para definir a senha?`,
      executar: () => post(`${url}/enviar-link`),
    })
  }
  if (situacao?.doisFatores) {
    acoes.push({
      rotulo: 'Desativar verificação em 2 etapas',
      confirmar: `Desativar a verificação em 2 etapas de ${dados?.nome}? O login passa a pedir só a senha, até ele ligar de novo.`,
      executar: async () => {
        const resultado = await put(`${url}/desligar-dois-fatores`)
        setSituacao({ ...situacao, doisFatores: false })
        return resultado
      },
    })
  }
  if (situacao && !proprio) {
    // Depois de ativar/desativar, o botão troca sem recarregar o formulário (e sem perder o que foi digitado).
    const ativo = situacao.ativo
    acoes.push({
      rotulo: ativo ? 'Desativar' : 'Ativar',
      confirmar: ativo ? `Desativar ${dados?.nome}? O acesso é bloqueado na hora.` : `Ativar ${dados?.nome}?`,
      executar: async () => {
        const resultado = await put(`${url}/${ativo ? 'desativar' : 'ativar'}`)
        setSituacao({ ...situacao, ativo: !ativo })
        return resultado
      },
    })
  }

  return (
    <Formulario
      carregando={!dados}
      salvar={() => (id ? put(url, dados) : post('/usuarios', dados))}
      acoes={acoes}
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
