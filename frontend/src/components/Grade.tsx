import { useEffect, useState, type ReactNode } from 'react'
import { useSearchParams } from 'react-router-dom'
import { get, mensagemErro } from '../api'
import FiltroAvancado, { type Condicao } from './FiltroAvancado'

/**
 * Listagem padrão: pesquisa simples, condições (pesquisa avançada), ordenação e paginação.
 * O backend é o Listagem::consultar() (core/Listagem.php); o estado fica na URL da página.
 * Ver docs/FRONTEND.md#grade-listagens.
 */

export type TipoCampo = 'texto' | 'data' | 'booleano' | 'lista'
export type Opcao = { valor: string; rotulo: string }

export type Coluna<T> = {
  campo: string
  titulo: string
  /** Com tipo, a coluna pode ser filtrada e ordenada (precisa estar em `campos` no backend). */
  tipo?: TipoCampo
  /** Opções do tipo 'lista'. */
  opcoes?: Opcao[]
  /** Padrão: true quando tem tipo. */
  ordenavel?: boolean
  /** Conteúdo da célula. Padrão: formatado conforme o tipo. */
  render?: (linha: T) => ReactNode
}

type Pagina<T> = { items: T[]; total: number; page: number; perPage: number }

type Props<T> = {
  url: string
  colunas: Coluna<T>[]
  /** Ordem inicial, ex.: 'nome' ou '-criado_em' (a mesma do backend). */
  ordemPadrao: string
}

const POR_PAGINA = [20, 50, 100, 500, 1000, 2000]
const ESPERA_BUSCA = 400 // ms depois da última tecla

export default function Grade<T extends { id: number | string }>({ url, colunas, ordemPadrao }: Props<T>) {
  const [params, setParams] = useSearchParams()
  const pagina = Number(params.get('pagina')) || 1
  const porPagina = Number(params.get('porPagina')) || POR_PAGINA[0]
  const ordem = params.get('ordem') || ordemPadrao
  const busca = params.get('busca') ?? ''
  const condicoes = lerCondicoes(params.get('filtros'))

  const [texto, setTexto] = useState(busca)
  const [dados, setDados] = useState<Pagina<T> | null>(null)
  const [carregando, setCarregando] = useState(true)
  const [erro, setErro] = useState('')
  const [filtrosAbertos, setFiltrosAbertos] = useState(false)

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
  if (!consulta.has('ordem')) consulta.set('ordem', ordemPadrao)
  const chaveConsulta = consulta.toString()

  useEffect(() => {
    let atual = true
    setCarregando(true)
    get<Pagina<T>>(`${url}?${chaveConsulta}`)
      .then((d) => atual && (setDados(d), setErro('')))
      .catch((e) => atual && setErro(mensagemErro(e)))
      .finally(() => atual && setCarregando(false))
    return () => {
      atual = false
    }
  }, [url, chaveConsulta])

  function ordenar(campo: string) {
    alterar({ ordem: ordem === campo ? `-${campo}` : campo })
  }

  const filtraveis = colunas.filter((c) => c.tipo)
  const total = dados?.total ?? 0
  const ultimaPagina = Math.max(1, Math.ceil(total / porPagina))
  const primeiro = total ? (pagina - 1) * porPagina + 1 : 0
  const ultimo = Math.min(pagina * porPagina, total)

  return (
    <div className="grade">
      <div className="grade-topo">
        <input
          type="search"
          className="grade-busca"
          placeholder="Pesquisar…"
          aria-label="Pesquisar"
          value={texto}
          onChange={(e) => setTexto(e.target.value)}
          maxLength={100}
        />
        <button
          type="button"
          className="btn-secundario"
          aria-expanded={filtrosAbertos}
          onClick={() => setFiltrosAbertos(!filtrosAbertos)}
        >
          Filtros{condicoes.length > 0 && ` (${condicoes.length})`}
        </button>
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

      {filtrosAbertos && (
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
                const ordenavel = c.ordenavel ?? !!c.tipo
                const sentido = ordem === c.campo ? 'ascending' : ordem === `-${c.campo}` ? 'descending' : undefined
                return (
                  <th key={c.campo} aria-sort={sentido}>
                    {ordenavel ? (
                      <button type="button" className="grade-ordenar" onClick={() => ordenar(c.campo)}>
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
                  <td key={c.campo}>{c.render ? c.render(linha) : formatar(c, (linha as Record<string, unknown>)[c.campo])}</td>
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
            {!dados && carregando && (
              <tr>
                <td colSpan={colunas.length} className="grade-vazio">
                  Carregando…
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

/** Célula padrão conforme o tipo da coluna. */
function formatar<T>(coluna: Coluna<T>, valor: unknown): ReactNode {
  if (valor === null || valor === undefined || valor === '') return '—'
  switch (coluna.tipo) {
    case 'booleano':
      return valor === true || valor === 1 || valor === '1' ? 'Sim' : 'Não'
    case 'lista':
      return coluna.opcoes?.find((o) => o.valor === String(valor))?.rotulo ?? String(valor)
    case 'data': {
      // "AAAA-MM-DD HH:MM:SS" → "DD/MM/AAAA HH:MM"
      const [data, hora] = String(valor).split(/[ T]/)
      return data.split('-').reverse().join('/') + (hora ? ' ' + hora.slice(0, 5) : '')
    }
    default:
      return String(valor)
  }
}
