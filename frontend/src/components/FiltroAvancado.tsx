import { useState, type FormEvent } from 'react'
import type { Coluna, TipoCampo } from './Grade'

/** Uma condição da pesquisa avançada, no formato que o Listagem::consultar() espera. */
export type Condicao = { campo: string; op: string; valor: string; valor2?: string }

// Operadores de cada tipo: os mesmos de Listagem::OPERADORES (core/Listagem.php).
const OPERADORES_DATA: [string, string][] = [
  ['igual', 'em'],
  ['apartir', 'a partir de'],
  ['ate', 'até'],
  ['entre', 'entre'],
]
const OPERADORES_NUMERO: [string, string][] = [
  ['igual', 'é igual a'],
  ['diferente', 'é diferente de'],
  ['maior', 'maior que'],
  ['menor', 'menor que'],
  ['entre', 'entre'],
]
const OPERADORES: Record<TipoCampo, [op: string, rotulo: string][]> = {
  texto: [
    ['contem', 'contém'],
    ['nao_contem', 'não contém'],
    ['igual', 'é igual a'],
    ['diferente', 'é diferente de'],
    ['comeca', 'começa com'],
  ],
  inteiro: OPERADORES_NUMERO,
  decimal: OPERADORES_NUMERO,
  data: OPERADORES_DATA,
  datetime: OPERADORES_DATA,
  booleano: [['igual', 'é']],
  lista: [
    ['igual', 'é'],
    ['diferente', 'não é'],
  ],
}

type Props = {
  colunas: Coluna[]
  condicoes: Condicao[]
  onAplicar: (condicoes: Condicao[]) => void
}

/** Linhas "campo + operador + valor", combinadas com E. Só vale depois de "Aplicar". */
export default function FiltroAvancado({ colunas, condicoes, onAplicar }: Props) {
  const [linhas, setLinhas] = useState<Condicao[]>(() => (condicoes.length ? condicoes : [nova(colunas[0])]))

  const coluna = (campo: string) => colunas.find((c) => c.campo === campo) ?? colunas[0]

  function mudar(i: number, mudanca: Partial<Condicao>) {
    setLinhas(linhas.map((l, j) => (j === i ? { ...l, ...mudanca } : l)))
  }

  function aplicar(e: FormEvent) {
    e.preventDefault()
    // Linha sem valor é ignorada; valor2 só existe no "entre".
    onAplicar(
      linhas
        .filter((l) => l.valor.trim() && (l.op !== 'entre' || l.valor2?.trim()))
        .map(({ valor2, ...l }) => (l.op === 'entre' ? { ...l, valor2 } : l)),
    )
  }

  return (
    <form className="grade-filtros" onSubmit={aplicar}>
      {linhas.map((linha, i) => {
        const c = coluna(linha.campo)
        const tipo = c.tipo
        return (
          <div className="grade-condicao" key={i}>
            <select aria-label="Campo" value={linha.campo} onChange={(e) => mudar(i, nova(coluna(e.target.value)))}>
              {colunas.map((c) => (
                <option key={c.campo} value={c.campo}>
                  {c.titulo}
                </option>
              ))}
            </select>
            <select aria-label="Operador" value={linha.op} onChange={(e) => mudar(i, { op: e.target.value })}>
              {OPERADORES[tipo].map(([op, rotulo]) => (
                <option key={op} value={op}>
                  {rotulo}
                </option>
              ))}
            </select>
            <Valor coluna={c} valor={linha.valor} onChange={(valor) => mudar(i, { valor })} />
            {linha.op === 'entre' && (
              <>
                <span>e</span>
                <Valor coluna={c} valor={linha.valor2 ?? ''} onChange={(valor2) => mudar(i, { valor2 })} />
              </>
            )}
            <button
              type="button"
              className="btn-secundario"
              aria-label="Remover condição"
              onClick={() => setLinhas(linhas.filter((_, j) => j !== i))}
            >
              ✕
            </button>
          </div>
        )
      })}

      <div className="grade-filtros-acoes">
        <button type="button" className="link-botao" onClick={() => setLinhas([...linhas, nova(colunas[0])])} disabled={linhas.length >= 10}>
          + Adicionar condição
        </button>
        <button type="submit" className="btn-primario">
          Aplicar
        </button>
      </div>
    </form>
  )
}

function Valor({ coluna, valor, onChange }: { coluna: Coluna; valor: string; onChange: (v: string) => void }) {
  if (coluna.tipo === 'booleano') {
    return (
      <select aria-label="Valor" value={valor} onChange={(e) => onChange(e.target.value)}>
        <option value="1">Sim</option>
        <option value="0">Não</option>
      </select>
    )
  }
  if (coluna.tipo === 'lista') {
    return (
      <select aria-label="Valor" value={valor} onChange={(e) => onChange(e.target.value)}>
        {coluna.opcoes?.map((o) => (
          <option key={o.valor} value={o.valor}>
            {o.rotulo}
          </option>
        ))}
      </select>
    )
  }
  // Aqui sobram texto, inteiro, decimal, data e datetime.
  return (
    <input
      aria-label="Valor"
      type={coluna.tipo === 'texto' ? 'text' : coluna.tipo === 'inteiro' || coluna.tipo === 'decimal' ? 'number' : 'date'}
      step={coluna.tipo === 'decimal' ? 'any' : coluna.tipo === 'inteiro' ? 1 : undefined}
      value={valor}
      onChange={(e) => onChange(e.target.value)}
      maxLength={100}
    />
  )
}

/** Condição nova para a coluna: 1º operador do tipo e um valor inicial que já é válido nos selects. */
function nova(coluna: Coluna): Condicao {
  const tipo = coluna.tipo
  const valor = tipo === 'booleano' ? '1' : tipo === 'lista' ? (coluna.opcoes?.[0]?.valor ?? '') : ''
  return { campo: coluna.campo, op: OPERADORES[tipo][0][0], valor }
}
