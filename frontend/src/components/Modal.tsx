import { useEffect, useId, useRef, type ReactNode } from 'react'

/**
 * Janela sobre a tela (<dialog> nativo: prende o foco e fecha com Esc).
 * Renderize só quando estiver aberta: {aberto && <Modal titulo="..." onFechar={...}>...</Modal>}
 */
export default function Modal({ titulo, onFechar, children }: { titulo: string; onFechar: () => void; children: ReactNode }) {
  const ref = useRef<HTMLDialogElement>(null)
  const idTitulo = useId()

  useEffect(() => {
    const anterior = document.activeElement as HTMLElement | null
    if (!ref.current?.open) ref.current?.showModal()
    return () => anterior?.focus() // ao fechar, o foco volta para quem abriu
  }, [])

  return (
    <dialog
      ref={ref}
      className="modal"
      aria-labelledby={idTitulo}
      onCancel={(e) => {
        e.preventDefault() // Esc: quem decide fechar é a tela, pelo onFechar
        onFechar()
      }}
    >
      <div className="modal-topo">
        <h2 id={idTitulo}>{titulo}</h2>
        <button type="button" className="btn-icone" aria-label="Fechar" onClick={onFechar}>
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
            <path d="M6 6l12 12M18 6L6 18" />
          </svg>
        </button>
      </div>
      {children}
    </dialog>
  )
}
