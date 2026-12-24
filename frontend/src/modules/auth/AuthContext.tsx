import { createContext, useContext, useEffect, useState, type ReactNode } from 'react'
import { get, post } from '../../api'
import { descreverErro } from '../../components/PaginaErro'

export type Usuario = {
  id: number
  nome: string
  login: string
  email: string | null
  dois_fatores: MetodoDoisFatores | null // verificação em 2 etapas ligada
  permissoes: string[] // do perfil; '*' = tudo
}

export type MetodoDoisFatores = 'email' | 'app'

type AuthValor = {
  usuario: Usuario | null
  carregando: boolean
  /** Ao abrir, não deu para perguntar ao backend quem está logado (servidor fora, sem rede, demora). */
  falha: { titulo: string; mensagem: string } | null
  /** Por que a sessão caiu (ex.: "Sua conta foi acessada em outro dispositivo..."), para a tela de login. */
  saida: string
  /** Login e senha. Com a verificação em 2 etapas ligada, devolve o método e o login termina em confirmarCodigo(). */
  entrar: (login: string, senha: string) => Promise<MetodoDoisFatores | null>
  confirmarCodigo: (codigo: string) => Promise<void>
  sair: () => Promise<void>
  atualizar: (usuario: Usuario) => void // depois de salvar o próprio perfil (nome no topo etc.)
}

const AuthContext = createContext<AuthValor | null>(null)

export function AuthProvider({ children }: { children: ReactNode }) {
  const [usuario, setUsuario] = useState<Usuario | null>(null)
  const [carregando, setCarregando] = useState(true)
  const [saida, setSaida] = useState('')
  const [falha, setFalha] = useState<AuthValor['falha']>(null)

  // A sessão (cookie) é a fonte da verdade: ao abrir, pergunta ao backend quem está logado.
  useEffect(() => {
    get<Usuario | null>('/auth/me')
      .then(setUsuario)
      .catch((e) => setFalha(descreverErro(e)))
      .finally(() => setCarregando(false))
  }, [])

  useEffect(() => {
    const expirou = (e: Event) => {
      setSaida((e as CustomEvent<string | undefined>).detail ?? '')
      setUsuario(null)
    }
    window.addEventListener('sessao-expirada', expirou)
    return () => window.removeEventListener('sessao-expirada', expirou)
  }, [])

  async function entrar(login: string, senha: string) {
    const { dados } = await post<Usuario | { dois_fatores: MetodoDoisFatores }>('/auth/login', { login, senha })
    if ('dois_fatores' in dados && !('id' in dados)) return dados.dois_fatores
    setSaida('')
    setUsuario(dados as Usuario)
    return null
  }

  async function confirmarCodigo(codigo: string) {
    setUsuario((await post<Usuario>('/auth/codigo', { codigo })).dados)
    setSaida('')
  }

  async function sair() {
    try {
      await post('/auth/logout')
    } finally {
      setSaida('')
      setUsuario(null)
    }
  }

  return (
    <AuthContext.Provider value={{ usuario, carregando, falha, saida, entrar, confirmarCodigo, sair, atualizar: setUsuario }}>
      {children}
    </AuthContext.Provider>
  )
}

export function useAuth(): AuthValor {
  const ctx = useContext(AuthContext)
  if (!ctx) throw new Error('useAuth precisa estar dentro de <AuthProvider>')
  return ctx
}
