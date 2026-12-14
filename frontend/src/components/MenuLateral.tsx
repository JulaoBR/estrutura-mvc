import { useEffect, useState } from 'react'
import { NavLink, useLocation } from 'react-router-dom'
import { get, mensagemErro } from '../api'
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

export default function MenuLateral() {
  const [menu, setMenu] = useState<ItemMenu[] | null>(null)
  const [erro, setErro] = useState('')

  useEffect(() => {
    get<ItemMenu[]>('/menu')
      .then(setMenu)
      .catch((e) => setErro(mensagemErro(e)))
  }, [])

  if (erro) return <p className="menu-erro">{erro}</p>
  if (!menu) return null

  return (
    <nav aria-label="Menu principal">
      <ListaMenu itens={menu} nivel={1} chave="m" />
    </nav>
  )
}

function ListaMenu({ itens, nivel, chave }: { itens: ItemMenu[]; nivel: number; chave: string }) {
  return (
    <ul className={`menu-lista menu-nivel-${nivel}`}>
      {itens.map((item, i) => (
        <li key={i}>
          {item.itens ? (
            <GrupoMenu item={item} nivel={nivel} chave={`${chave}-${i}`} />
          ) : (
            <NavLink to={item.rota!} end className="menu-item">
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
