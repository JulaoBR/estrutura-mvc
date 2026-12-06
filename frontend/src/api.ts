import axios from 'axios'

/** Formato padrão das respostas da API (ver docs/API.md). */
type Resposta<T> = {
  success: boolean
  data: T
  message?: string
  errors?: Record<string, string>
}

// O axios lê o cookie XSRF-TOKEN e envia o header X-XSRF-TOKEN sozinho (mesma origem).
const api = axios.create({ baseURL: `${import.meta.env.BASE_URL}api`, withCredentials: true })

// 401 fora das rotas de login = sessão expirou. O AuthContext escuta e volta para o login.
api.interceptors.response.use(undefined, (erro) => {
  if (erro.response?.status === 401 && !erro.config?.url?.startsWith('/auth/')) {
    window.dispatchEvent(new Event('sessao-expirada'))
  }
  return Promise.reject(erro)
})

export async function get<T>(url: string): Promise<T> {
  const { data } = await api.get<Resposta<T>>(url)
  return data.data
}

export async function post<T>(url: string, body?: unknown): Promise<T> {
  const { data } = await api.post<Resposta<T>>(url, body)
  return data.data
}

/** Mensagem para mostrar ao usuário a partir de um erro da API. */
export function mensagemErro(erro: unknown): string {
  if (axios.isAxiosError<Resposta<unknown>>(erro)) {
    return erro.response?.data?.message ?? 'Não foi possível conectar ao servidor.'
  }
  return 'Erro inesperado.'
}
