import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { get, mensagemErro } from '../../api'
import { useSuspenso } from '../../components/useSuspenso'

// Formato esperado de GET /api/notificacoes?pagina=N (o mesmo do paginate() do backend).
type Notificacao = {
  id: number
  titulo: string
  mensagem: string
  link: string | null // rota do sistema para abrir ao clicar, ex.: '/financeiro/pagar'
  lida: boolean
  criado_em: string // 'AAAA-MM-DD HH:MM:SS'
}

type Pagina = { items: Notificacao[]; total: number; page: number; perPage: number }

// TEMPORÁRIO: enquanto a API de notificações não existe, usa dados de exemplo.
// Quando o backend estiver pronto, apague esta linha e as funções exemplo*() no fim do arquivo.
const USAR_EXEMPLO = true

const buscar = (pagina: number) => (USAR_EXEMPLO ? exemplo(pagina) : get<Pagina>(`/notificacoes?pagina=${pagina}`))
const contarNaoLidas = () =>
  USAR_EXEMPLO ? exemploNaoLidas() : get<{ total: number }>('/notificacoes/nao-lidas').then((r) => r.total)

const INTERVALO_CONTADOR = 60_000 // atualiza o número do sino a cada 1 minuto

// Sino no topo: ao abrir, busca as últimas notificações; "Carregar mais" traz a próxima página.
export default function Notificacoes() {
  const { aberto, setAberto, caixa, botao } = useSuspenso()
  const [itens, setItens] = useState<Notificacao[]>([])
  const [total, setTotal] = useState(0)
  const [pagina, setPagina] = useState(0)
  const [carregando, setCarregando] = useState(false)
  const [erro, setErro] = useState('')
  const [naoLidas, setNaoLidas] = useState(0)

  // Número do sino: busca ao entrar e depois a cada INTERVALO_CONTADOR, só com a aba visível.
  // Falha aqui é silenciosa: o contador não é essencial e não deve encher a tela de erros.
  useEffect(() => {
    const atualizar = () => {
      if (!document.hidden) contarNaoLidas().then(setNaoLidas, () => {})
    }
    atualizar()
    const timer = setInterval(atualizar, INTERVALO_CONTADOR)
    document.addEventListener('visibilitychange', atualizar)
    return () => {
      clearInterval(timer)
      document.removeEventListener('visibilitychange', atualizar)
    }
  }, [])

  async function carregar(proxima: number) {
    setCarregando(true)
    setErro('')
    try {
      const resposta = await buscar(proxima)
      setItens((atuais) => (proxima === 1 ? resposta.items : [...atuais, ...resposta.items]))
      setTotal(resposta.total)
      setPagina(proxima)
    } catch (e) {
      setErro(mensagemErro(e))
    } finally {
      setCarregando(false)
    }
  }

  function alternar() {
    if (!aberto) {
      // Cada abertura busca de novo, para mostrar sempre as mais recentes (e atualiza o número).
      setItens([])
      carregar(1)
      contarNaoLidas().then(setNaoLidas, () => {})
    }
    setAberto(!aberto)
  }

  return (
    <div className="topo-suspenso" ref={caixa}>
      <button
        ref={botao}
        type="button"
        className="btn-icone"
        aria-label={naoLidas ? `Notificações: ${naoLidas} não lidas` : 'Notificações'}
        title="Notificações"
        aria-haspopup="true"
        aria-expanded={aberto}
        onClick={alternar}
      >
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M6 8a6 6 0 1112 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.9 1.9 0 003.4 0" />
        </svg>
        {naoLidas > 0 && (
          <span className="contador" aria-hidden="true">
            {naoLidas > 99 ? '99+' : naoLidas}
          </span>
        )}
      </button>

      {aberto && (
        <div className="menu-suspenso notificacoes" role="region" aria-label="Notificações">
          <div className="notificacoes-titulo">Notificações</div>

          <ul className="notificacoes-lista" aria-busy={carregando}>
            {itens.map((n) => (
              <li key={n.id}>
                <ItemNotificacao notificacao={n} />
              </li>
            ))}
          </ul>

          {!carregando && !erro && itens.length === 0 && <p className="notificacoes-aviso">Nenhuma notificação.</p>}

          {erro && (
            <p className="notificacoes-aviso notificacoes-erro">
              {erro}{' '}
              <button type="button" className="link-botao" onClick={() => carregar(pagina + 1)}>
                Tentar novamente
              </button>
            </p>
          )}

          {carregando && <p className="notificacoes-aviso">Carregando…</p>}

          {!carregando && !erro && itens.length < total && (
            <button type="button" className="notificacoes-mais" onClick={() => carregar(pagina + 1)}>
              Carregar mais
            </button>
          )}
        </div>
      )}
    </div>
  )
}

function ItemNotificacao({ notificacao: n }: { notificacao: Notificacao }) {
  const conteudo = (
    <>
      {!n.lida && <span className="notificacao-ponto" aria-label="Não lida" />}
      <strong>{n.titulo}</strong>
      <span className="notificacao-mensagem">{n.mensagem}</span>
      <time dateTime={n.criado_em.replace(' ', 'T')}>{quando(n.criado_em)}</time>
    </>
  )
  const classe = n.lida ? 'notificacao' : 'notificacao nao-lida'

  return n.link ? (
    <Link to={n.link} className={classe}>
      {conteudo}
    </Link>
  ) : (
    <div className={classe}>{conteudo}</div>
  )
}

// "agora", "há 5 min", "há 3 h", "ontem" ou a data (dd/mm).
function quando(dataHora: string): string {
  const data = new Date(dataHora.replace(' ', 'T'))
  const minutos = Math.floor((Date.now() - data.getTime()) / 60000)
  if (minutos < 1) return 'agora'
  if (minutos < 60) return `há ${minutos} min`
  if (minutos < 24 * 60) return `há ${Math.floor(minutos / 60)} h`
  if (minutos < 48 * 60) return 'ontem'
  return data.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit' })
}

// TEMPORÁRIO: 23 notificações falsas (3 não lidas), 10 por página, com atraso para simular a rede.
async function exemploNaoLidas(): Promise<number> {
  return (await exemplo(1, 23)).items.filter((n) => !n.lida).length
}

async function exemplo(pagina: number, porPagina = 10): Promise<Pagina> {
  const modelos = [
    { titulo: 'Conta a pagar vencendo', mensagem: 'A conta "Energia elétrica" vence amanhã.', link: '/financeiro/pagar' },
    { titulo: 'Novo cliente cadastrado', mensagem: 'Fazenda Boa Vista foi cadastrada por Maria.', link: '/clientes' },
    { titulo: 'Relatório pronto', mensagem: 'O relatório de vendas do mês está disponível para download.', link: null },
    { titulo: 'Estoque baixo', mensagem: 'Ração bovina 40kg está abaixo do estoque mínimo.', link: '/relatorios/estoque' },
  ]
  const todas = Array.from({ length: 23 }, (_, i) => ({
    id: i + 1,
    ...modelos[i % modelos.length],
    lida: i > 2,
    criado_em: new Date(Date.now() - i * i * 25 * 60000).toLocaleString('sv-SE'),
  }))

  await new Promise((r) => setTimeout(r, 400))
  return {
    items: todas.slice((pagina - 1) * porPagina, pagina * porPagina),
    total: todas.length,
    page: pagina,
    perPage: porPagina,
  }
}
