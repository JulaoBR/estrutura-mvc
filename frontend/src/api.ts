import axios from 'axios'

/** Formato padrão das respostas da API (ver docs/API.md). */
type Resposta<T> = {
  success: boolean
  data: T
  message?: string
  errors?: Record<string, string>
}

// O axios lê o cookie XSRF-TOKEN e envia o header X-XSRF-TOKEN sozinho (mesma origem).
// timeout: sem resposta em 30 s, a chamada falha ("O servidor demorou para responder"), em vez de esperar para sempre.
const api = axios.create({ baseURL: `${import.meta.env.BASE_URL}api`, withCredentials: true, timeout: 30000 })

// 401 fora das rotas de login = sessão expirou (ou a conta entrou em outro dispositivo). O AuthContext
// escuta, volta para o login e mostra a mensagem do backend (detail).
api.interceptors.response.use(undefined, (erro) => {
  if (erro.response?.status === 401 && !erro.config?.url?.startsWith('/auth/')) {
    window.dispatchEvent(new CustomEvent('sessao-expirada', { detail: erro.response.data?.message }))
  }
  return Promise.reject(erro)
})

/** Resultado de post/put/del: os dados e a mensagem do backend (ex.: "Usuário salvo."), para o avisar(). */
export type Resultado<T> = { dados: T; mensagem: string }

export async function get<T>(url: string): Promise<T> {
  const { data } = await api.get<Resposta<T>>(url)
  return data.data
}

export function post<T>(url: string, body?: unknown): Promise<Resultado<T>> {
  return enviar<T>('post', url, body)
}

export function put<T>(url: string, body?: unknown): Promise<Resultado<T>> {
  return enviar<T>('put', url, body)
}

export function del<T>(url: string): Promise<Resultado<T>> {
  return enviar<T>('delete', url)
}

async function enviar<T>(metodo: 'post' | 'put' | 'delete', url: string, body?: unknown): Promise<Resultado<T>> {
  const { data } = await api.request<Resposta<T>>({ method: metodo, url, data: body })
  return { dados: data.data, mensagem: data.message ?? '' }
}

/** Mensagem para mostrar ao usuário a partir de um erro da API. */
export function mensagemErro(erro: unknown): string {
  if (axios.isAxiosError<Resposta<unknown>>(erro)) {
    if (erro.code === 'ECONNABORTED' || erro.code === 'ETIMEDOUT') return 'O servidor demorou para responder. Tente de novo.'
    return erro.response?.data?.message ?? 'Não foi possível conectar ao servidor.'
  }
  return 'Erro inesperado.'
}

/** Erros por campo de um 422 (ex.: { login: 'Já existe um usuário com este login.' }), para mostrar no formulário. */
export function errosDosCampos(erro: unknown): Record<string, string> {
  return (axios.isAxiosError<Resposta<unknown>>(erro) && erro.response?.data?.errors) || {}
}
