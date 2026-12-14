import { useEffect, useState } from 'react'
import { get, mensagemErro } from '../../api'
import Grade, { type Opcao } from '../../components/Grade'

type Usuario = {
  id: number
  nome: string
  login: string
  email: string | null
  perfil_id: number | null
  ativo: number | boolean
  criado_em: string
}

export default function Usuarios() {
  const [perfis, setPerfis] = useState<Opcao[] | null>(null)
  const [erro, setErro] = useState('')

  useEffect(() => {
    get<{ id: number; nome: string }[]>('/usuarios/perfis')
      .then((lista) => setPerfis(lista.map((p) => ({ valor: String(p.id), rotulo: p.nome }))))
      .catch((e) => setErro(mensagemErro(e)))
  }, [])

  return (
    <>
      <h1>Usuários</h1>
      <p className="texto-suave">Quem tem acesso ao sistema</p>

      {erro && <div className="alerta-erro">{erro}</div>}
      {perfis && (
        <Grade<Usuario>
          url="/usuarios"
          ordemPadrao="nome"
          colunas={[
            { campo: 'nome', titulo: 'Nome', tipo: 'texto' },
            { campo: 'login', titulo: 'Login', tipo: 'texto' },
            { campo: 'email', titulo: 'E-mail', tipo: 'texto' },
            { campo: 'perfil_id', titulo: 'Perfil', tipo: 'lista', opcoes: perfis, ordenavel: false },
            { campo: 'ativo', titulo: 'Situação', tipo: 'booleano', render: (u) => (Number(u.ativo) ? 'Ativo' : 'Inativo') },
            { campo: 'criado_em', titulo: 'Criado em', tipo: 'data' },
          ]}
        />
      )}
    </>
  )
}
