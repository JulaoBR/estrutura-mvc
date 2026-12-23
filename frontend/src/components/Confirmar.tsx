import { useState } from 'react'
import Modal from './Modal'

/**
 * Pergunta antes de uma ação ("Desativar Ana?"). Enquanto onConfirmar (pode ser async) roda,
 * os botões ficam desabilitados; quem fecha a janela é a tela, no fim do onConfirmar ou no onCancelar.
 */
export default function Confirmar({
  mensagem,
  rotulo = 'Confirmar',
  onConfirmar,
  onCancelar,
}: {
  mensagem: string
  rotulo?: string
  onConfirmar: () => void | Promise<void>
  onCancelar: () => void
}) {
  const [executando, setExecutando] = useState(false)

  async function confirmar() {
    setExecutando(true)
    try {
      await onConfirmar()
    } finally {
      setExecutando(false)
    }
  }

  return (
    <Modal titulo="Confirmar" onFechar={() => !executando && onCancelar()}>
      <p className="modal-texto">{mensagem}</p>
      <div className="rodape-acoes">
        <button type="button" className="btn-secundario" onClick={onCancelar} disabled={executando}>
          Cancelar
        </button>
        <button type="button" className="btn-primario" onClick={confirmar} disabled={executando} autoFocus>
          {executando ? 'Aguarde…' : rotulo}
        </button>
      </div>
    </Modal>
  )
}
