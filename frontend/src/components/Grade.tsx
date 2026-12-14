import { useEffect, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { get, mensagemErro } from '../api'
import FiltroAvancado, { type Condicao } from './FiltroAvancado'

/**
 * Listagem padrão: pesquisa simples, condições (pesquisa avançada), ordenação e paginação.
 * As colunas vêm do backend (config/grades/<nome>.php), na primeira resposta (definicao=1),
 * junto com os dados; depois, cada mudança busca só os dados. O estado fica na URL da página.
 * Ver docs/FRONTEND.md#grade-listagens.
 */

export type TipoCampo = 'texto' | 'decimal' | 'data' | 'datetime' | 'booleano' | 'lista'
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
}

type Definicao = { ordem: string; colunas: Coluna[] }
type Linha = { id: number | string } & Record<string, unknown>
type Resposta = { items: Linha[]; total: number; page: number; perPage: number; definicao?: Definicao }

const POR_PAGINA = [20, 50, 100, 500, 1000, 2000]
const ESPERA_BUSCA = 400 // ms depois da última tecla

export default function Grade({ url }: { url: string }) {
  const [params, setParams] = useSearchParams()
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
      .catch((e) => atual && setErro(mensagemErro(e)))
      .finally(() => atual && setCarregando(false))
    return () => {
      atual = false
    }
  }, [url, chaveConsulta])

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

  const { colunas } = definicao
  const temBusca = colunas.some((c) => c.busca)
  const filtraveis = colunas.filter((c) => c.filtro)
  const total = dados?.total ?? 0
  const ultimaPagina = Math.max(1, Math.ceil(total / porPagina))
  const primeiro = total ? (pagina - 1) * porPagina + 1 : 0
  const ultimo = Math.min(pagina * porPagina, total)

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
              {colunas.map((c) => {
                const sentido = ordem === c.campo ? 'ascending' : ordem === `-${c.campo}` ? 'descending' : undefined
                return (
                  <th key={c.campo} aria-sort={sentido} className={c.tipo === 'decimal' ? 'grade-numero' : undefined}>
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
                {colunas.map((c) => (
                  <td key={c.campo} className={c.tipo === 'decimal' ? 'grade-numero' : undefined}>
                    {formatar(c, linha[c.campo])}
                  </td>
                ))}
              </tr>
            ))}
            {dados && !dados.items.length && (
              <tr>
                <td colSpan={colunas.length} className="grade-vazio">
                  Nenhum registro encontrado.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      <div className="grade-rodape">
        <span>
          {primeiro}–{ultimo} de {total}
        </span>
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
    </div>
  )
}

function lerCondicoes(json: string | null): Condicao[] {
  try {
    const lista = JSON.parse(json ?? '[]')
    return Array.isArray(lista) ? lista : []
  } catch {
    return []
  }
}

/** Célula formatada conforme o tipo da coluna. */
function formatar(coluna: Coluna, valor: unknown): string {
  if (valor === null || valor === undefined || valor === '') return '—'
  switch (coluna.tipo) {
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
