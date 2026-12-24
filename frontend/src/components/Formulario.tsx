import { createContext, useContext, useEffect, useState, type ComponentType, type FormEvent, type ReactNode } from 'react'
import { useLocation, useNavigate, useParams } from 'react-router-dom'
import { errosDosCampos, mensagemErro, type Resultado } from '../api'
import { avisar } from './Aviso'
import Confirmar from './Confirmar'
import Modal from './Modal'

/**
 * Padrão das telas de cadastro (criar/editar). Ver docs/FRONTEND.md#telas-de-cadastro.
 *
 * - O formulário é um componente ({ id }) registrado em src/cadastros.ts.
 * - O backend decide como abrir, no botão: 'formulario' => '/usuarios/{id}', 'modo' => 'pagina' | 'modal'.
 * - AbrirFormulario é a casca (tela ou modal, Cancelar, "Descartar as alterações?");
 *   Formulario, Campo e useDados são as peças que o formulário usa.
 * - Ações do registro (desativar, enviar link...) ficam no formulário (acoes do <Formulario>), não na grade.
 */

/** Um formulário registrado: abre em rota + '/novo' (id null) e rota + '/:id'. */
export type Cadastro = {
  rota: string
  formulario: ComponentType<{ id: string | null }>
  titulos: [novo: string, editar: string]
}

type Contexto = {
  erros: Record<string, string>
  setErros: (erros: Record<string, string>) => void
  setAlterado: (alterado: boolean) => void
  setMudouNoBanco: () => void
  cancelar: () => void
  concluir: () => void
}

/** Botão do rodapé, à esquerda, para uma ação do registro (ex.: Desativar). Chama a API e mostra a mensagem. */
export type AcaoFormulario = {
  rotulo: string
  confirmar?: string // pergunta antes, ex.: 'Desativar Ana? O acesso é bloqueado na hora.'
  executar: () => Promise<Resultado<unknown>>
}

const FormularioContext = createContext<Contexto | null>(null)

function useContexto(): Contexto {
  const ctx = useContext(FormularioContext)
  if (!ctx) throw new Error('Formulario, Campo e useDados precisam estar dentro de <AbrirFormulario>')
  return ctx
}

/**
 * Casca: tela (título + card na área de conteúdo) ou modal. Cancelar com alterações pergunta antes.
 * aoConcluir(recarregar): true se algo mudou no banco (salvou ou executou uma ação), para a grade buscar de novo.
 */
export function AbrirFormulario({
  modo,
  cadastro,
  id,
  aoConcluir,
}: {
  modo: 'pagina' | 'modal'
  cadastro: Cadastro
  id: string | null
  aoConcluir: (recarregar: boolean) => void
}) {
  const [erros, setErros] = useState<Record<string, string>>({})
  const [alterado, setAlterado] = useState(false)
  const [mudouNoBanco, setMudou] = useState(false)
  const [perguntando, setPerguntando] = useState(false)
  const Form = cadastro.formulario
  const titulo = cadastro.titulos[id === null ? 0 : 1]
  const cancelar = () => (alterado ? setPerguntando(true) : aoConcluir(mudouNoBanco))

  const conteudo = (
    <FormularioContext.Provider
      value={{ erros, setErros, setAlterado, setMudouNoBanco: () => setMudou(true), cancelar, concluir: () => aoConcluir(true) }}
    >
      <Form id={id} />
    </FormularioContext.Provider>
  )

  return (
    <>
      {modo === 'modal' ? (
        <Modal titulo={titulo} onFechar={cancelar}>
          {conteudo}
        </Modal>
      ) : (
        <>
          <h1>{titulo}</h1>
          <div className="card tela-formulario">{conteudo}</div>
        </>
      )}
      {perguntando && (
        <Confirmar
          mensagem="Descartar as alterações?"
          rotulo="Descartar"
          onConfirmar={() => aoConcluir(mudouNoBanco)}
          onCancelar={() => setPerguntando(false)}
        />
      )}
    </>
  )
}

/**
 * Formulário aberto como tela (rotas geradas em App.tsx a partir de src/cadastros.ts).
 * Ao concluir, volta para a grade com a mesma consulta (navigate(-1)); aberto por link ou F5 sem
 * ter passado pela grade, vai para a rota da lista. A grade monta de novo: os dados vêm atualizados.
 */
export function TelaFormulario({ cadastro, novo }: { cadastro: Cadastro; novo: boolean }) {
  const { id = '' } = useParams()
  const navigate = useNavigate()
  const veioDaGrade = Boolean((useLocation().state as { voltar?: boolean } | null)?.voltar)

  return (
    <AbrirFormulario
      key={novo ? 'novo' : id} // de /usuarios/5 para /usuarios/novo: formulário novo, sem os dados do anterior
      modo="pagina"
      cadastro={cadastro}
      id={novo ? null : id}
      aoConcluir={() => (veioDaGrade ? navigate(-1) : navigate(cadastro.rota, { replace: true }))}
    />
  )
}

/**
 * Dados do formulário. Compara com o original (o que veio do banco) para o "Descartar as alterações?"
 * e apaga o erro de um campo quando ele é alterado.
 *   const { dados, carregar, alterar } = useDados<Dados>(id ? null : VAZIO)
 *   get(...).then(carregar)        alterar('nome', valor)
 */
export function useDados<T extends Record<string, unknown>>(inicial: T | null) {
  const { erros, setErros, setAlterado } = useContexto()
  const [original, setOriginal] = useState(inicial)
  const [dados, setDados] = useState(inicial)

  useEffect(() => setAlterado(JSON.stringify(dados) !== JSON.stringify(original)), [dados, original])

  return {
    dados,
    carregar(novos: T) {
      setOriginal(novos)
      setDados(novos)
    },
    alterar<K extends keyof T>(campo: K, valor: T[K]) {
      setDados((d) => d && { ...d, [campo]: valor })
      if (erros[campo as string]) setErros({ ...erros, [campo]: '' })
    },
  }
}

/**
 * O <form> com Cancelar e Salvar. salvar() chama a API (post/put); no sucesso mostra a mensagem
 * do backend e conclui; no erro, a mensagem fica aqui e os erros por campo vão para cada <Campo>.
 * acoes: botões do registro no rodapé, à esquerda (só na edição; o formulário decide quais mostrar).
 */
export function Formulario({
  carregando,
  erro: erroCarga = '',
  salvar,
  acoes = [],
  children,
}: {
  carregando: boolean
  erro?: string
  salvar: () => Promise<Resultado<unknown>>
  acoes?: AcaoFormulario[]
  children: ReactNode
}) {
  const { setErros, setMudouNoBanco, cancelar, concluir } = useContexto()
  const [erro, setErro] = useState('')
  const [salvando, setSalvando] = useState(false)
  const [confirmando, setConfirmando] = useState<AcaoFormulario | null>(null)

  async function executar(acao: AcaoFormulario) {
    try {
      const { mensagem } = await acao.executar()
      avisar(mensagem)
      setMudouNoBanco()
    } catch (err) {
      avisar(mensagemErro(err), 'erro')
    }
    setConfirmando(null)
  }

  async function enviar(e: FormEvent) {
    e.preventDefault()
    setSalvando(true)
    setErro('')
    try {
      const { mensagem } = await salvar()
      avisar(mensagem)
      concluir()
    } catch (err) {
      setErro(mensagemErro(err))
      setErros(errosDosCampos(err))
      setSalvando(false)
    }
  }

  const alerta = (erro || erroCarga) && (
    <div className="alerta-erro" role="alert">
      {erro || erroCarga}
    </div>
  )

  if (carregando) {
    return (
      <>
        {alerta || <p className="texto-suave">Carregando…</p>}
        <div className="rodape-acoes">
          <button type="button" className="btn-secundario" onClick={cancelar}>
            Voltar
          </button>
        </div>
      </>
    )
  }

  return (
    <form onSubmit={enviar} noValidate>
      {children}
      {alerta}
      <div className="rodape-acoes">
        {acoes.length > 0 && (
          <div className="rodape-acoes-registro">
            {acoes.map((a) => (
              <button key={a.rotulo} type="button" className="btn-secundario" onClick={() => (a.confirmar ? setConfirmando(a) : executar(a))}>
                {a.rotulo}
              </button>
            ))}
          </div>
        )}
        <button type="button" className="btn-secundario" onClick={cancelar}>
          Cancelar
        </button>
        <button type="submit" className="btn-primario" disabled={salvando}>
          {salvando ? 'Salvando…' : 'Salvar'}
        </button>
      </div>
      {confirmando && (
        <Confirmar
          mensagem={confirmando.confirmar!}
          rotulo={confirmando.rotulo}
          onConfirmar={() => executar(confirmando)}
          onCancelar={() => setConfirmando(null)}
        />
      )}
    </form>
  )
}

/** Rótulo + campo + erro do backend (422) para `nome`, ou a dica, logo abaixo. */
export function Campo({ nome, rotulo, dica, children }: { nome: string; rotulo: string; dica?: string; children: JSX.Element }) {
  const erro = useContexto().erros[nome]

  return (
    <label className="campo">
      {rotulo}
      {children}
      {erro ? <small className="campo-erro">{erro}</small> : dica && <small className="campo-dica">{dica}</small>}
    </label>
  )
}
