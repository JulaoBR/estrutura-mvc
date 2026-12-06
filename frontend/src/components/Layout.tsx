import { useEffect, useState } from 'react'
import { NavLink, Outlet, useLocation } from 'react-router-dom'
import { useAuth } from '../auth/AuthContext'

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
          className="btn-menu"
          aria-label={aberto ? 'Fechar menu' : 'Abrir menu'}
          aria-expanded={aberto}
          aria-controls="menu-lateral"
          onClick={() => setAberto((a) => !a)}
        >
          <span />
          <span />
          <span />
        </button>
        <span className="marca">{import.meta.env.VITE_APP_NAME}</span>
        <div className="topo-usuario">
          <span className="topo-nome">{usuario?.nome}</span>
          <button type="button" className="btn-secundario" onClick={sair}>
            Sair
          </button>
        </div>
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
