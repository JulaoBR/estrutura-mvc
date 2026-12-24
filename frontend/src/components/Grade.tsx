import { useEffect, useRef, useState, type CSSProperties } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { del, get, mensagemErro, post, put, type Resultado } from '../api'
import { acharCadastro } from '../cadastros'
import { avisar } from './Aviso'
import Confirmar from './Confirmar'
import { AbrirFormulario, type Cadastro } from './Formulario'
import Icone from './icones'
import { useFalhaNaTela } from './PaginaErro'
import FiltroAvancado, { type Condicao } from './FiltroAvancado'

/**
 * Listagem padrão: pesquisa simples, condições (pesquisa avançada), ordenação e paginação.
 * As colunas vêm do backend (config/grades/<nome>.php), na primeira resposta (definicao=1),
 * junto com os dados; depois, cada mudança busca só os dados. O estado fica na URL da página.
 * Botões (topo e por linha) vêm do controller: com 'api', a Grade confirma, chama e recarrega;
 * com 'formulario', abre a tela de cadastro (src/cadastros.ts) como tela ou modal ('modo').
 * Um item com 'itens' é um grupo: vira um dropdown (MenuBotoes).
 * Ver docs/FRONTEND.md#grade-listagens.
 */

export type TipoCampo = 'texto' | 'inteiro' | 'decimal' | 'data' | 'datetime' | 'booleano' | 'lista'
export type Opcao = { valor: string; rotulo: string }

/** Uma coluna, como o backend devolve (já com os valores padrão preenchidos). */
export type Coluna = {
  campo: string
  titulo: string
  tipo: TipoCampo
  filtro: boolean
  ordenar: boolean
  busca: boolean
  casas?: number // decimal
  rotulos?: [string, string] // booleano
  opcoes?: Opcao[] // lista
  total?: boolean // inteiro e decimal: soma das linhas da página no rodapé
}

/** Botão, como o controller define em Listagem::consultar(..., acoes: [...], topo: [...]). */
type Acao = {
  acao: string
  rotulo: string // no botão da linha, é a dica ao passar o mouse
  icone?: string // botão da linha: só o ícone (components/icones.tsx); no dropdown, ao lado do rótulo
  itens?: Acao[] // grupo (dropdown): os botões dele; o grupo não tem api nem formulario
  api?: string // 'PUT /usuarios/{id}/desativar'
  confirmar?: string // 'Desativar {nome}?'
  formulario?: string // '/usuarios/{id}'
  modo?: 'pagina' | 'modal' // com formulario; o backend preenche 'pagina'
  se?: Record<string, string | number | boolean> // só nas linhas com esses valores
}

type Definicao = { ordem: string; colunas: Coluna[]; acoes: Acao[]; topo: Acao[] }
type Linha = { id: number | string } & Record<string, unknown>
type Resposta = { items: Linha[]; total: number; page: number; perPage: number; definicao?: Definicao }

const POR_PAGINA = [20, 50, 100, 500, 1000, 2000]
const ESPERA_BUSCA = 400 // ms depois da última tecla

const CHAMADAS: Record<string, (url: string) => Promise<Resultado<unknown>>> = { POST: post, PUT: put, DELETE: del }

export default function Grade({ url }: { url: string }) {
  const [params, setParams] = useSearchParams()
  const navigate = useNavigate()
  const pagina = Number(params.get('pagina')) || 1
  const porPagina = Number(params.get('porPagina')) || POR_PAGINA[0]
  const busca = params.get('busca') ?? ''
  const condicoes = lerCondicoes(params.get('filtros'))

  const [definicao, setDefinicao] = useState<Definicao | null>(null)
  const [texto, setTexto] = useState(busca)
  const [dados, setDados] = useState<Resposta | null>(null)
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')
  const [filtrosAbertos, setFiltrosAbertos] = useState(false)
  const [confirmando, setConfirmando] = useState<{ acao: Acao; linha: Linha } | null>(null)
  const [modal, setModal] = useState<{ cadastro: Cadastro; id: string | null } | null>(null)
  const [recargas, setRecargas] = useState(0)
  const falhou = useFalhaNaTela()

  const ordem = params.get('ordem') || definicao?.ordem

  /** Muda parâmetros da URL; qualquer mudança que não seja de página volta para a página 1. */
  function alterar(valores: Record<string, string | null>) {
    setParams(
      (atual) => {
        const novo = new URLSearchParams(atual)
        for (const [chave, valor] of Object.entries(valores)) {
          if (valor === null || valor === '') novo.delete(chave)
          else novo.set(chave, valor)
        }
        if (!('pagina' in valores)) novo.delete('pagina')
        return novo
      },
      { replace: 'busca' in valores }, // digitar não enche o histórico do navegador
    )
  }

  // Voltar/avançar no navegador muda a URL: o campo de busca acompanha.
  useEffect(() => setTexto(busca), [busca])

  useEffect(() => {
    if (texto.trim() === busca) return
    const id = setTimeout(() => alterar({ busca: texto.trim() }), ESPERA_BUSCA)
    return () => clearTimeout(id)
  }, [texto])

  const consulta = new URLSearchParams()
  for (const chave of ['pagina', 'porPagina', 'ordem', 'busca', 'filtros']) {
    const valor = params.get(chave)
    if (valor) consulta.set(chave, valor)
  }
  const chaveConsulta = consulta.toString()

  useEffect(() => {
    let atual = true
    // Primeira carga: pede também a definição (colunas e opções), na mesma resposta.
    const pedido = new URLSearchParams(chaveConsulta)
    if (!definicao) pedido.set('definicao', '1')

    setCarregando(true)
    get<Resposta>(`${url}?${pedido}`)
      .then((d) => {
        if (!atual) return
        if (d.definicao) setDefinicao(d.definicao)
        setDados(d)
        setErro('')
      })
      .catch((e) => {
        if (!atual) return
        // A grade nem abriu (sem permissão, servidor fora, demora): página de erro. Consulta do link que
        // não vale mais (422) e erros com a grade aberta (filtro, página) ficam no alerta, sem perder a tela.
        if (!definicao && e?.response?.status !== 422) falhou(e)
        else setErro(mensagemErro(e))
      })
      .finally(() => atual && setCarregando(false))
    return () => {
      atual = false
    }
  }, [url, chaveConsulta, recargas])

  /** linha: vazia nos botões do topo. */
  function clicar(acao: Acao, linha: Linha | null) {
    if (acao.formulario) abrir(acao, linha)
    else if (acao.confirmar && linha) setConfirmando({ acao, linha })
    else executar(acao, linha)
  }

  /** Tela: navega (a volta usa navigate(-1) e mantém esta consulta). Modal: abre por cima e recarrega ao salvar. */
  function abrir(acao: Acao, linha: Linha | null) {
    const caminho = trocar(acao.formulario!, linha, encodeURIComponent)
    const achado = acharCadastro(caminho)
    if (!achado) {
      avisar(`Formulário ${caminho} não está registrado em src/cadastros.ts.`, 'erro')
      return
    }
    if (acao.modo === 'modal') setModal(achado)
    else navigate(caminho, { state: { voltar: true } })
  }

  /** Botão com 'api': chama, mostra a mensagem do backend e recarrega a página atual. */
  async function executar(acao: Acao, linha: Linha | null) {
    const [metodo, caminho] = acao.api!.split(' ')
    try {
      const { mensagem } = await CHAMADAS[metodo](trocar(caminho, linha, encodeURIComponent))
      avisar(mensagem)
      setRecargas((n) => n + 1)
    } catch (e) {
      avisar(mensagemErro(e), 'erro')
    }
    setConfirmando(null)
  }

  if (!definicao) {
    if (!erro) return <p className="texto-suave">Carregando…</p>
    // Ex.: link com uma consulta que não vale mais (coluna removida da grade).
    return (
      <div className="alerta-erro" role="alert">
        {erro}{' '}
        {chaveConsulta && (
          <button type="button" className="link-botao" onClick={() => setParams({})}>
            Limpar a consulta
          </button>
        )}
      </div>
    )
  }

  const { colunas, acoes, topo } = definicao
  const temBusca = colunas.some((c) => c.busca)
  const filtraveis = colunas.filter((c) => c.filtro)
  const temTotal = colunas.some((c) => c.total) && !!dados?.items.length
  const total = dados?.total ?? 0
  const ultimaPagina = Math.max(1, Math.ceil(total / porPagina))

  return (
    <div className="grade">
      <div className="grade-topo">
        {temBusca && (
          <input
            type="search"
            className="grade-busca"
            placeholder="Pesquisar…"
            aria-label="Pesquisar"
            value={texto}
            onChange={(e) => setTexto(e.target.value)}
            maxLength={100}
          />
        )}
        {filtraveis.length > 0 && (
          <button
            type="button"
            className="btn-secundario"
            aria-expanded={filtrosAbertos}
            onClick={() => setFiltrosAbertos(!filtrosAbertos)}
          >
            Filtros{condicoes.length > 0 && ` (${condicoes.length})`}
          </button>
        )}
        {(busca || condicoes.length > 0) && (
          <button
            type="button"
            className="btn-secundario"
            onClick={() => {
              setTexto('')
              alterar({ busca: null, filtros: null })
            }}
          >
            Limpar
          </button>
        )}
        {topo.length > 0 && (
          <div className="grade-topo-botoes">
            {topo.map((a) =>
              a.itens ? (
                <MenuBotoes key={a.acao} grupo={a} itens={a.itens} rotulo={a.rotulo} onEscolher={(item) => clicar(item, null)} />
              ) : (
                <button key={a.acao} type="button" className="btn-primario" onClick={() => clicar(a, null)}>
                  {a.rotulo}
                </button>
              ),
            )}
          </div>
        )}
      </div>

      {filtrosAbertos && filtraveis.length > 0 && (
        <FiltroAvancado
          key={params.get('filtros') ?? ''} // recomeça quando a URL muda (Limpar, voltar no navegador)
          colunas={filtraveis}
          condicoes={condicoes}
          onAplicar={(novas) => alterar({ filtros: novas.length ? JSON.stringify(novas) : null })}
        />
      )}

      {erro && (
        <div className="alerta-erro" role="alert">
          {erro}
        </div>
      )}

      <div className="grade-rolagem">
        <table className={`grade-tabela${carregando ? ' carregando' : ''}`} aria-busy={carregando}>
          <thead>
            <tr>
              {acoes.length > 0 && (
                <th className="grade-acoes">{acoes.length === 1 ? acoes[0].rotulo : 'Ações'}</th>
              )}
              {colunas.map((c) => {
                const sentido = ordem === c.campo ? 'ascending' : ordem === `-${c.campo}` ? 'descending' : undefined
                return (
                  <th key={c.campo} aria-sort={sentido} className={numerico(c) ? 'grade-numero' : undefined}>
                    {c.ordenar ? (
                      <button
                        type="button"
                        className="grade-ordenar"
                        onClick={() => alterar({ ordem: ordem === c.campo ? `-${c.campo}` : c.campo })}
                      >
                        {c.titulo}
                        <span aria-hidden="true">{sentido === 'ascending' ? ' ▲' : sentido === 'descending' ? ' ▼' : ''}</span>
                      </button>
                    ) : (
                      c.titulo
                    )}
                  </th>
                )
              })}
            </tr>
          </thead>
          <tbody>
            {dados?.items.map((linha) => (
              <tr key={linha.id}>
                {acoes.length > 0 && (
                  <td className="grade-acoes">
                    {visiveis(acoes, linha).map((a) =>
                      a.itens ? (
                        <MenuBotoes
                          key={a.acao}
                          grupo={a}
                          itens={a.itens}
                          rotulo={`${a.rotulo}: ${linha.id}`}
                          onEscolher={(item) => clicar(item, linha)}
                        />
                      ) : (
                        <button
                          key={a.acao}
                          type="button"
                          className="btn-icone grade-acao"
                          title={a.rotulo}
                          aria-label={`${a.rotulo}: ${linha.id}`}
                          onClick={() => clicar(a, linha)}
                        >
                          <Icone nome={a.icone!} />
                        </button>
                      ),
                    )}
                  </td>
                )}
                {colunas.map((c) => (
                  <td key={c.campo} className={numerico(c) ? 'grade-numero' : undefined}>
                    {formatar(c, linha[c.campo])}
                  </td>
                ))}
              </tr>
            ))}
            {dados && !dados.items.length && (
              <tr>
                <td colSpan={colunas.length + (acoes.length > 0 ? 1 : 0)} className="grade-vazio">
                  Nenhum registro encontrado.
                </td>
              </tr>
            )}
          </tbody>
          {temTotal && (
            <tfoot>
              <tr>
                {acoes.length > 0 && <td className="grade-acoes">Total</td>}
                {colunas.map((c, i) => (
                  <td key={c.campo} className={numerico(c) ? 'grade-numero' : undefined}>
                    {c.total ? formatar(c, somar(c, dados!.items)) : i === 0 && !acoes.length ? 'Total' : ''}
                  </td>
                ))}
              </tr>
            </tfoot>
          )}
        </table>
      </div>

      <div className="grade-rodape">
        <label>
          Linhas por página{' '}
          <select value={porPagina} onChange={(e) => alterar({ porPagina: e.target.value })}>
            {POR_PAGINA.map((n) => (
              <option key={n} value={n}>
                {n}
              </option>
            ))}
          </select>
        </label>
        <nav className="grade-paginas" aria-label="Paginação">
          <button type="button" className="btn-secundario" disabled={pagina <= 1} onClick={() => alterar({ pagina: null })} aria-label="Primeira página">
            «
          </button>
          <button type="button" className="btn-secundario" disabled={pagina <= 1} onClick={() => alterar({ pagina: String(pagina - 1) })} aria-label="Página anterior">
            ‹
          </button>
          <span>
            Página {pagina} de {ultimaPagina}
          </span>
          <button type="button" className="btn-secundario" disabled={pagina >= ultimaPagina} onClick={() => alterar({ pagina: String(pagina + 1) })} aria-label="Próxima página">
            ›
          </button>
          <button type="button" className="btn-secundario" disabled={pagina >= ultimaPagina} onClick={() => alterar({ pagina: String(ultimaPagina) })} aria-label="Última página">
            »
          </button>
        </nav>
      </div>

      {confirmando && (
        <Confirmar
          mensagem={trocar(confirmando.acao.confirmar!, confirmando.linha)}
          rotulo={confirmando.acao.rotulo}
          onConfirmar={() => executar(confirmando.acao, confirmando.linha)}
          onCancelar={() => setConfirmando(null)}
        />
      )}

      {modal && (
        <AbrirFormulario
          modo="modal"
          cadastro={modal.cadastro}
          id={modal.id}
          aoConcluir={(recarregar) => {
            setModal(null)
            if (recarregar) setRecargas((n) => n + 1)
          }}
        />
      )}
    </div>
  )
}

/**
 * Dropdown de um grupo de botões. Com ícone (linha), o gatilho é o ícone; sem (topo), o rótulo com ▾.
 * A lista usa position: fixed para não ser cortada pela rolagem da tabela; fecha ao escolher,
 * ao clicar fora, com Esc e ao rolar ou redimensionar a janela.
 */
function MenuBotoes({ grupo, itens, rotulo, onEscolher }: { grupo: Acao; itens: Acao[]; rotulo: string; onEscolher: (item: Acao) => void }) {
  const [posicao, setPosicao] = useState<CSSProperties | null>(null)
  const gatilho = useRef<HTMLButtonElement>(null)
  const lista = useRef<HTMLDivElement>(null)

  useEffect(() => {
    if (!posicao) return
    const botoes = () => [...(lista.current?.querySelectorAll('button') ?? [])]
    const fechar = () => setPosicao(null)
    const fora = (e: MouseEvent) => {
      const alvo = e.target as Node
      if (!lista.current?.contains(alvo) && !gatilho.current?.contains(alvo)) fechar()
    }
    const tecla = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        fechar()
        gatilho.current?.focus()
      } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault()
        const todos = botoes()
        const atual = todos.indexOf(document.activeElement as HTMLButtonElement)
        const passo = e.key === 'ArrowDown' ? 1 : -1
        todos[(atual + passo + todos.length) % todos.length]?.focus()
      }
    }
    botoes()[0]?.focus({ preventScroll: true })
    document.addEventListener('mousedown', fora)
    document.addEventListener('keydown', tecla)
    window.addEventListener('scroll', fechar, true)
    window.addEventListener('resize', fechar)
    return () => {
      document.removeEventListener('mousedown', fora)
      document.removeEventListener('keydown', tecla)
      window.removeEventListener('scroll', fechar, true)
      window.removeEventListener('resize', fechar)
    }
  }, [posicao])

  /** Abaixo do gatilho; perto do fim da tela, acima. Na metade direita, alinhado pela direita. */
  function abrir() {
    const r = gatilho.current!.getBoundingClientRect()
    const vertical = r.bottom > innerHeight * 0.65 ? { bottom: innerHeight - r.top + 4 } : { top: r.bottom + 4 }
    const horizontal = r.left > innerWidth / 2 ? { right: innerWidth - r.right } : { left: r.left }
    setPosicao({ ...vertical, ...horizontal })
  }

  return (
    <>
      <button
        ref={gatilho}
        type="button"
        className={grupo.icone ? 'btn-icone grade-acao' : 'btn-primario'}
        title={grupo.icone ? grupo.rotulo : undefined}
        aria-label={rotulo}
        aria-haspopup="menu"
        aria-expanded={!!posicao}
        onClick={() => (posicao ? setPosicao(null) : abrir())}
      >
        {grupo.icone ? <Icone nome={grupo.icone} /> : `${grupo.rotulo} ▾`}
      </button>
      {posicao && (
        <div ref={lista} role="menu" className="menu-botoes" style={posicao}>
          {itens.map((a) => (
            <button
              key={a.acao}
              type="button"
              role="menuitem"
              onClick={() => {
                setPosicao(null)
                onEscolher(a)
              }}
            >
              {a.icone && <Icone nome={a.icone} />}
              {a.rotulo}
            </button>
          ))}
        </div>
      )}
    </>
  )
}

/** Aplica o 'se' de cada botão à linha; o grupo leva só os itens visíveis e some se ficar vazio. */
function visiveis(acoes: Acao[], linha: Linha): Acao[] {
  const mostra = (a: Acao) => Object.entries(a.se ?? {}).every(([campo, valor]) => texto01(linha[campo]) === texto01(valor))
  return acoes.flatMap((a) => {
    if (!a.itens) return mostra(a) ? [a] : []
    const itens = a.itens.filter(mostra)
    return itens.length ? [{ ...a, itens }] : []
  })
}

/** Troca {campo} pelo valor da linha: 'Desativar {nome}?' → 'Desativar Ana?'. */
function trocar(texto: string, linha: Linha | null, codificar = (v: string) => v): string {
  return texto.replace(/\{(\w+)\}/g, (_, campo: string) => codificar(String(linha?.[campo] ?? '')))
}

/** Booleano do banco vem como 1, '1' ou true conforme o driver: compara tudo como '1'/'0'. */
function texto01(valor: unknown): string {
  return valor === true ? '1' : valor === false ? '0' : String(valor)
}

function lerCondicoes(json: string | null): Condicao[] {
  try {
    const lista = JSON.parse(json ?? '[]')
    return Array.isArray(lista) ? lista : []
  } catch {
    return []
  }
}

/** Soma da coluna nas linhas da página, em inteiros (centavos etc.) para não acumular erro de arredondamento. */
function somar(coluna: Coluna, linhas: Linha[]): number {
  const escala = 10 ** (coluna.casas ?? 0)
  return linhas.reduce((soma, linha) => soma + Math.round(Number(linha[coluna.campo] ?? 0) * escala), 0) / escala
}

const numerico = (c: Coluna) => c.tipo === 'inteiro' || c.tipo === 'decimal'

/** Célula formatada conforme o tipo da coluna. */
function formatar(coluna: Coluna, valor: unknown): string {
  if (valor === null || valor === undefined || valor === '') return '—'
  switch (coluna.tipo) {
    case 'inteiro':
      return String(valor) // sem separador de milhar: é o caso do id
    case 'decimal': {
      const casas = coluna.casas ?? 2
      return Number(valor).toLocaleString('pt-BR', { minimumFractionDigits: casas, maximumFractionDigits: casas })
    }
    case 'booleano': {
      const [sim, nao] = coluna.rotulos ?? ['Sim', 'Não']
      return valor === true || valor === 1 || valor === '1' ? sim : nao
    }
    case 'lista':
      return coluna.opcoes?.find((o) => o.valor === String(valor))?.rotulo ?? String(valor)
    case 'data':
    case 'datetime': {
      // "AAAA-MM-DD" ou "AAAA-MM-DD HH:MM:SS" → "DD/MM/AAAA" ou "DD/MM/AAAA HH:MM"
      const [data, hora] = String(valor).split(/[ T]/)
      const dia = data.split('-').reverse().join('/')
      return coluna.tipo === 'datetime' && hora ? `${dia} ${hora.slice(0, 5)}` : dia
    }
    default:
      return String(valor)
  }
}
