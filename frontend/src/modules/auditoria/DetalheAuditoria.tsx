import { useEffect, useState } from 'react'
import { get } from '../../api'
import { useFalhaNaTela } from '../../components/PaginaErro'

type Valor = { campo: string; titulo: string; de: string | null; para: string | null; mudou: boolean }
type Evento = { id: number; criado_em: string; usuario_nome: string | null; acao_rotulo: string; campos: string | null }
type Outro = { id: number; tabela_titulo: string; registro_id: string; acao_rotulo: string; resumo: string | null }
type Detalhe = {
  id: number
  criado_em: string
  usuario_nome: string | null
  ip: string | null
  origem: string | null
  acao: string
  acao_rotulo: string
  tabela_titulo: string
  registro_id: string
  valores: Valor[]
  historico: Evento[]
  mesma_operacao: Outro[]
}

/**
 * Detalhes de um registro da auditoria (botão Detalhes da grade, em modal; registrado em src/cadastros.ts).
 * Somente leitura: DE → PARA campo a campo, a vida do registro e o que foi gravado na mesma operação.
 * Clicar num evento da vida do registro ou da mesma operação mostra os detalhes dele aqui mesmo.
 */
export default function DetalheAuditoria({ id }: { id: string | null }) {
  const [atual, setAtual] = useState(id)
  const [detalhe, setDetalhe] = useState<Detalhe | null>(null)
  const falhou = useFalhaNaTela()

  useEffect(() => {
    if (!atual) return
    setDetalhe(null)
    get<Detalhe>(`/auditoria/${encodeURIComponent(atual)}`).then(setDetalhe).catch(falhou)
  }, [atual])

  if (!atual) return <p className="texto-suave">Abra os detalhes pelo botão da grade de auditoria.</p>
  if (!detalhe) return <p className="texto-suave">Carregando…</p>

  const d = detalhe
  const mostraDe = d.acao !== 'inclusao' // inclusão não tem "antes"
  const mostraPara = d.acao !== 'exclusao' // exclusão não tem "depois"

  return (
    <div className="auditoria-detalhe">
      <dl className="auditoria-cabecalho">
        <dt>Ação</dt>
        <dd>
          <strong>{d.acao_rotulo}</strong> em {d.tabela_titulo} #{d.registro_id}
        </dd>
        <dt>Quando</dt>
        <dd>{dataHora(d.criado_em)}</dd>
        <dt>Quem</dt>
        <dd>{d.usuario_nome ?? '(sistema)'}</dd>
        <dt>Origem</dt>
        <dd>
          {d.origem ?? '—'}
          {d.ip && <span className="texto-suave"> · IP {d.ip}</span>}
        </dd>
      </dl>

      <table className="tabela-de-para">
        <thead>
          <tr>
            <th>Campo</th>
            {mostraDe && <th>De</th>}
            {mostraPara && <th>Para</th>}
          </tr>
        </thead>
        <tbody>
          {d.valores.map((v) => (
            <tr key={v.campo} className={v.mudou ? 'mudou' : undefined}>
              <td>{v.titulo}</td>
              {mostraDe && <td>{v.de ?? <span className="texto-suave">(vazio)</span>}</td>}
              {mostraPara && <td>{v.para ?? <span className="texto-suave">(vazio)</span>}</td>}
            </tr>
          ))}
        </tbody>
      </table>

      <h3>Vida do registro</h3>
      <ol className="linha-tempo">
        {d.historico.map((e) => (
          <li key={e.id} aria-current={e.id === d.id ? 'true' : undefined}>
            <button type="button" className="link-botao" onClick={() => setAtual(String(e.id))} disabled={e.id === d.id}>
              {dataHora(e.criado_em)} · {e.acao_rotulo}
            </button>
            <span className="texto-suave">
              {' '}
              {e.usuario_nome ?? '(sistema)'}
              {e.campos && ` · ${e.campos}`}
            </span>
          </li>
        ))}
      </ol>

      {d.mesma_operacao.length > 0 && (
        <>
          <h3>Gravado junto, na mesma operação</h3>
          <ul className="linha-tempo">
            {d.mesma_operacao.map((o) => (
              <li key={o.id}>
                <button type="button" className="link-botao" onClick={() => setAtual(String(o.id))}>
                  {o.acao_rotulo} em {o.tabela_titulo} #{o.registro_id}
                </button>
                {o.resumo && <span className="texto-suave"> · {o.resumo}</span>}
              </li>
            ))}
          </ul>
        </>
      )}
    </div>
  )
}

/** '2026-12-24 14:02:08' → '24/12/2026 14:02:08' */
function dataHora(valor: string): string {
  const [dia, hora = ''] = valor.split(/[ T]/)
  const [a, m, d] = dia.split('-')
  return `${d}/${m}/${a} ${hora.slice(0, 8)}`
}
