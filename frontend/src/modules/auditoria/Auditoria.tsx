import Grade from '../../components/Grade'

// Colunas e filtros: config/grades/auditoria.php. Botão Detalhes: AuditoriaController::index (backend).
export default function Auditoria() {
  return (
    <>
      <h1>Auditoria</h1>
      <p className="texto-suave">Quem incluiu, alterou ou excluiu cada registro, e quando</p>
      <Grade url="/auditoria" />
    </>
  )
}
