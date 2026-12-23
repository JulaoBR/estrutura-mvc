import Grade from '../../components/Grade'

// Colunas e filtros: config/grades/usuarios.php. Botões (Novo, Editar...): UsuarioController::index (backend).
export default function Usuarios() {
  return (
    <>
      <h1>Usuários</h1>
      <p className="texto-suave">Quem tem acesso ao sistema</p>
      <Grade url="/usuarios" />
    </>
  )
}
