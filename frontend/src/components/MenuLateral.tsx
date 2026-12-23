import { useEffect, useState } from 'react'
import { NavLink, useLocation, useNavigate } from 'react-router-dom'
import { get, mensagemErro } from '../api'
import { acharCadastro } from '../cadastros'
import Icone from './icones'

// Formato devolvido por GET /api/menu (definido em config/menu.php).
type ItemMenu = {
  rotulo: string
  rota?: string
  icone?: string
  itens?: ItemMenu[]
}

// O item (ou algum subitem dele) é a tela atual?
function contemRota(item: ItemMenu, pathname: string): boolean {
  if (item.rota) return item.rota === pathname || (item.rota !== '/' && pathname.startsWith(item.rota + '/'))
  return item.itens!.some((filho) => contemRota(filho, pathname))
}

// Minúsculas, sem acentos e sem caracteres especiais: "Relatórios / Vendas" -> "relatorios vendas".
const normalizar = (texto: string) =>
  texto
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, ' ')
    .trim()

type Pagina = { rotulo: string; rota: string; caminho: string[]; busca: string }

// Só os itens com link, cada um com o caminho dos grupos acima dele.
function paginas(itens: ItemMenu[], caminho: string[] = []): Pagina[] {
  return itens.flatMap((item) =>
    item.itens
      ? paginas(item.itens, [...caminho, item.rotulo])
      : [{ rotulo: item.rotulo, rota: item.rota!, caminho, busca: normalizar([...caminho, item.rotulo].join(' ')) }],
  )
}

export default function MenuLateral() {
  const [menu, setMenu] = useState<ItemMenu[] | null>(null)
  const [erro, setErro] = useState('')
  const [busca, setBusca] = useState('')
  const { pathname } = useLocation()
  const navigate = useNavigate()

  // Ao abrir uma página, limpa a pesquisa e volta a mostrar o menu completo.
  useEffect(() => setBusca(''), [pathname])

  useEffect(() => {
    get<ItemMenu[]>('/menu')
      .then(setMenu)
      .catch((e) => setErro(mensagemErro(e)))
  }, [])

  if (erro) return <p className="menu-erro">{erro}</p>
  if (!menu) return null

  // Cada palavra digitada precisa aparecer no nome da página ou no caminho dela.
  const palavras = normalizar(busca).split(' ').filter(Boolean)
  const encontradas = palavras.length
    ? paginas(menu).filter((p) => palavras.every((palavra) => p.busca.includes(palavra)))
    : null

  return (
    <nav aria-label="Menu principal">
      <input
        type="search"
        className="menu-busca"
        placeholder="Pesquisar no menu…"
        aria-label="Pesquisar páginas do menu"
        value={busca}
        onChange={(e) => setBusca(e.target.value)}
        onKeyDown={(e) => {
          // Esc com texto só limpa a pesquisa (não fecha o menu no celular).
          if (e.key === 'Escape' && busca) {
            e.stopPropagation()
            setBusca('')
          }
          if (e.key === 'Enter' && encontradas?.length) {
            setBusca('')
            navigate(encontradas[0].rota)
          }
        }}
      />

      {encontradas === null ? (
        <ListaMenu itens={menu} nivel={1} chave="m" />
      ) : encontradas.length ? (
        <ul className="menu-lista">
          {encontradas.map((p, i) => (
            <li key={i}>
              <NavLink to={p.rota} end className={classeItem(p.rota, pathname, 'menu-resultado')}>
                <span>{p.rotulo}</span>
                {p.caminho.length > 0 && <small>{p.caminho.join(' › ')}</small>}
              </NavLink>
            </li>
          ))}
        </ul>
      ) : (
        <p className="menu-vazio">Nenhuma página encontrada.</p>
      )}
    </nav>
  )
}

/**
 * Classe do link: ativo na própria rota ou num formulário de cadastro dela (ex.: "Usuários" em /usuarios/5).
 * Não usa o prefixo da URL: /produtos não pode ficar ativo em /produtos/categorias, que é outro item.
 */
function classeItem(rota: string, pathname: string, extra = '') {
  return ({ isActive }: { isActive: boolean }) => {
    const ativo = isActive || acharCadastro(pathname)?.cadastro.rota === rota
    return ['menu-item', extra, ativo && 'active'].filter(Boolean).join(' ')
  }
}

function ListaMenu({ itens, nivel, chave }: { itens: ItemMenu[]; nivel: number; chave: string }) {
  const { pathname } = useLocation()

  return (
    <ul className={`menu-lista menu-nivel-${nivel}`}>
      {itens.map((item, i) => (
        <li key={i}>
          {item.itens ? (
            <GrupoMenu item={item} nivel={nivel} chave={`${chave}-${i}`} />
          ) : (
            <NavLink to={item.rota!} end className={classeItem(item.rota!, pathname)}>
              {item.icone && <Icone nome={item.icone} />}
              <span>{item.rotulo}</span>
            </NavLink>
          )}
        </li>
      ))}
    </ul>
  )
}

// Grupo com submenu: abre/fecha ao clicar e já começa aberto se contém a tela atual.
function GrupoMenu({ item, nivel, chave }: { item: ItemMenu; nivel: number; chave: string }) {
  const { pathname } = useLocation()
  const ativo = contemRota(item, pathname)
  const [aberto, setAberto] = useState(ativo)

  // Ao navegar para uma tela dentro do grupo, abre o grupo.
  useEffect(() => {
    if (ativo) setAberto(true)
  }, [ativo])

  return (
    <>
      <button
        type="button"
        className={ativo ? 'menu-item menu-grupo grupo-ativo' : 'menu-item menu-grupo'}
        aria-expanded={aberto}
        aria-controls={chave}
        onClick={() => setAberto((a) => !a)}
      >
        {item.icone && <Icone nome={item.icone} />}
        <span>{item.rotulo}</span>
        <svg className="menu-seta" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M9 6l6 6-6 6" />
        </svg>
      </button>
      <div id={chave} hidden={!aberto}>
        <ListaMenu itens={item.itens!} nivel={nivel + 1} chave={chave} />
      </div>
    </>
  )
}
