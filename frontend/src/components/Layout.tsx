import { useEffect, useRef, useState } from 'react'
import { Link, NavLink, Outlet, useLocation } from 'react-router-dom'
import { useAuth } from '../modules/auth/AuthContext'
import Avatar from './Avatar'

// Itens do menu lateral. Para uma nova tela: crie a página, a rota em App.tsx e o item aqui.
const MENU = [{ rotulo: 'Início', para: '/' }]

const MOBILE = '(max-width: 900px)'
const CHAVE_MENU = 'menu-aberto'

const ehMobile = () => window.matchMedia(MOBILE).matches

// Desktop: começa aberto (ou como o usuário deixou). Mobile: sempre começa fechado.
const estadoInicial = () => !ehMobile() && localStorage.getItem(CHAVE_MENU) !== '0'

export default function Layout() {
  const { usuario, sair } = useAuth()
  const [aberto, setAberto] = useState(estadoInicial)
  const { pathname } = useLocation()

  // Guarda a preferência só no desktop.
  useEffect(() => {
    if (!ehMobile()) localStorage.setItem(CHAVE_MENU, aberto ? '1' : '0')
  }, [aberto])

  // Mobile: fecha ao navegar.
  useEffect(() => {
    if (ehMobile()) setAberto(false)
  }, [pathname])

  // Ao cruzar o tamanho de tela, volta ao estado inicial daquele tamanho.
  useEffect(() => {
    const media = window.matchMedia(MOBILE)
    const mudou = () => setAberto(estadoInicial())
    media.addEventListener('change', mudou)
    return () => media.removeEventListener('change', mudou)
  }, [])

  // Mobile: Esc fecha o menu.
  useEffect(() => {
    if (!aberto) return
    const tecla = (e: KeyboardEvent) => {
      if (e.key === 'Escape' && ehMobile()) setAberto(false)
    }
    window.addEventListener('keydown', tecla)
    return () => window.removeEventListener('keydown', tecla)
  }, [aberto])

  return (
    <div className={aberto ? 'app menu-aberto' : 'app'}>
      <header className="topo">
        <button
          type="button"
          className="btn-icone"
          aria-label={aberto ? 'Recolher menu' : 'Abrir menu'}
          title={aberto ? 'Recolher menu' : 'Abrir menu'}
          aria-expanded={aberto}
          aria-controls="menu-lateral"
          onClick={() => setAberto((a) => !a)}
        >
          <IconePainel aberto={aberto} />
        </button>
        <span className="marca">{import.meta.env.VITE_APP_NAME}</span>
        {usuario && <MenuUsuario nome={usuario.nome} login={usuario.login} sair={sair} />}
      </header>

      <aside id="menu-lateral" className="menu-lateral">
        <nav>
          {MENU.map((item) => (
            <NavLink key={item.para} to={item.para} end className="menu-item">
              {item.rotulo}
            </NavLink>
          ))}
        </nav>
      </aside>

      <div className="menu-fundo" onClick={() => setAberto(false)} aria-hidden="true" />

      <main className="conteudo">
        <Outlet />
      </main>
    </div>
  )
}

// Painel lateral com seta: aponta para a esquerda (recolher) ou para a direita (abrir).
function IconePainel({ aberto }: { aberto: boolean }) {
  return (
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <rect x="3" y="4" width="18" height="16" rx="2" />
      <path d="M9 4v16" />
      <path d={aberto ? 'M16 10l-2 2 2 2' : 'M14 10l2 2-2 2'} />
    </svg>
  )
}

// Avatar no canto direito do topo; ao clicar abre o menu com Meu perfil e Sair.
function MenuUsuario({ nome, login, sair }: { nome: string; login: string; sair: () => void }) {
  const [aberto, setAberto] = useState(false)
  const caixa = useRef<HTMLDivElement>(null)
  const botao = useRef<HTMLButtonElement>(null)
  const { pathname } = useLocation()

  useEffect(() => setAberto(false), [pathname])

  // Fecha com clique fora ou Esc (devolvendo o foco ao botão).
  useEffect(() => {
    if (!aberto) return
    const clique = (e: MouseEvent) => {
      if (!caixa.current?.contains(e.target as Node)) setAberto(false)
    }
    const tecla = (e: KeyboardEvent) => {
      if (e.key === 'Escape') {
        setAberto(false)
        botao.current?.focus()
      }
    }
    document.addEventListener('mousedown', clique)
    document.addEventListener('keydown', tecla)
    return () => {
      document.removeEventListener('mousedown', clique)
      document.removeEventListener('keydown', tecla)
    }
  }, [aberto])

  return (
    <div className="menu-usuario" ref={caixa}>
      <button
        ref={botao}
        type="button"
        className="btn-usuario"
        aria-label="Menu do usuário"
        aria-haspopup="menu"
        aria-expanded={aberto}
        onClick={() => setAberto((a) => !a)}
      >
        <Avatar nome={nome} />
        <span className="btn-usuario-nome">{nome}</span>
      </button>

      {aberto && (
        <div className="menu-suspenso" role="menu">
          <div className="menu-suspenso-cabecalho">
            <strong>{nome}</strong>
            <span className="texto-suave">{login}</span>
          </div>
          <Link to="/perfil" role="menuitem" className="menu-suspenso-item">
            Meu perfil
          </Link>
          <button type="button" role="menuitem" className="menu-suspenso-item" onClick={sair}>
            Sair
          </button>
        </div>
      )}
    </div>
  )
}
