import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'
import { get, post } from '../../api'

export type Usuario = {
  id: number
  nome: string
  login: string
  email: string | null
  permissoes: string[] // do perfil; '*' = tudo
}

type AuthValor = {
  usuario: Usuario | null
  carregando: boolean
  entrar: (login: string, senha: string) => Promise<void>
  sair: () => Promise<void>
}

const AuthContext = createContext<AuthValor | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [usuario, setUsuario] = useState<Usuario | null>(null)
  const [carregando, setCarregando] = useState(true)

  // A sessão (cookie) é a fonte da verdade: ao abrir, pergunta ao backend quem está logado.
  useEffect(() => {
    get<Usuario | null>('/auth/me')
      .then(setUsuario)
      .catch(() => setUsuario(null))
      .finally(() => setCarregando(false))
  }, [])

  useEffect(() => {
    const expirou = () => setUsuario(null)
    window.addEventListener('sessao-expirada', expirou)
    return () => window.removeEventListener('sessao-expirada', expirou)
  }, [])

  async function entrar(login: string, senha: string) {
    setUsuario((await post<Usuario>('/auth/login', { login, senha })).dados)
  }

  async function sair() {
    try {
      await post('/auth/logout')
    } finally {
      setUsuario(null)
    }
  }

  return <AuthContext.Provider value={{ usuario, carregando, entrar, sair }}>{children}</AuthContext.Provider>
}

export function useAuth(): AuthValor {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth precisa estar dentro de <AuthProvider>')
  return ctx
}
