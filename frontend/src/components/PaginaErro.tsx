import axios from 'axios'
import { Component, useCallback, useState, type ReactNode } from 'react'
import { Link } from 'react-router-dom'

/**
 * Página de erro, a única do sistema: endereço inexistente, tela que não carregou (403, 404, 500,
 * demora, sem rede) e erro de programação. Abre no lugar do conteúdo, mantendo o menu e o endereço.
 *
 * - Tela que não carregou: chame falhou(erro) de useFalhaNaTela(); a <ProtecaoTela> do Layout mostra esta página.
 * - Mensagem personalizada: no backend, throw new HttpException('Este pedido foi excluído.', 404).
 *   O título vem do status e o texto é a mensagem.
 */
export default function PaginaErro({
  titulo,
  mensagem,
  aoTentarDeNovo,
  inicio = true,
}: {
  titulo: string
  mensagem: string
  aoTentarDeNovo?: () => void
  inicio?: boolean // false quando ir para o início não resolve (ex.: o sistema nem abriu)
}) {
  return (
    <div className="pagina-erro" role="alert">
      <h1>{titulo}</h1>
      <p>{mensagem}</p>
      <div className="pagina-erro-acoes">
        {aoTentarDeNovo && (
          <button type="button" className="btn-primario" onClick={aoTentarDeNovo}>
            Tentar de novo
          </button>
        )}
        {inicio && (
          <Link to="/" className="btn-secundario">
            Ir para o início
          </Link>
        )}
      </div>
    </div>
  )
}

/** Título e mensagem para um erro: da API (status + mensagem do backend), de rede ou de programação. */
export function descreverErro(erro: unknown): { titulo: string; mensagem: string } {
  if (!axios.isAxiosError<{ message?: string }>(erro)) {
    return { titulo: 'Algo deu errado', mensagem: 'Ocorreu um erro inesperado nesta tela. Tente de novo; se continuar, avise o suporte.' }
  }
  if (erro.code === 'ECONNABORTED' || erro.code === 'ETIMEDOUT') {
    return { titulo: 'Sem resposta', mensagem: 'O servidor demorou para responder. Tente de novo.' }
  }
  if (!erro.response) {
    return { titulo: 'Sem conexão', mensagem: 'Não foi possível conectar ao servidor. Verifique a internet e tente de novo.' }
  }
  const status = erro.response.status
  const titulo = status === 404 ? 'Não encontrado' : status === 403 ? 'Sem permissão' : status >= 500 ? 'Erro no servidor' : 'Não foi possível carregar'
  return { titulo, mensagem: erro.response.data?.message ?? 'Tente de novo em instantes.' }
}

/**
 * Para a tela que não conseguiu carregar: falhou(erro) troca a tela pela página de erro.
 * Funciona lançando o erro na renderização, que a <ProtecaoTela> mais próxima pega.
 */
export function useFalhaNaTela() {
  const [, setEstado] = useState()
  return useCallback((erro: unknown) => {
    setEstado(() => {
      throw erro
    })
  }, [])
}

/** Em volta do conteúdo (Layout): erro de renderização ou falhou() vira a página de erro. Limpa ao mudar de endereço. */
export class ProtecaoTela extends Component<{ endereco: string; children: ReactNode }, { erro: unknown }> {
  state = { erro: null as unknown }

  static getDerivedStateFromError(erro: unknown) {
    return { erro }
  }

  componentDidUpdate(anterior: { endereco: string }) {
    if (this.state.erro && anterior.endereco !== this.props.endereco) this.setState({ erro: null })
  }

  render() {
    if (!this.state.erro) return this.props.children
    return <PaginaErro {...descreverErro(this.state.erro)} aoTentarDeNovo={() => this.setState({ erro: null })} />
  }
}
