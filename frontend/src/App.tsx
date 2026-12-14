import { Navigate, Route, Routes } from 'react-router-dom'
import { useAuth } from './modules/auth/AuthContext'
import Layout from './components/Layout'
import Home from './modules/home/Home'
import EsqueciSenha from './modules/auth/EsqueciSenha'
import Login from './modules/auth/Login'
import RedefinirSenha from './modules/auth/RedefinirSenha'
import Perfil from './modules/perfil/Perfil'
import Usuarios from './modules/usuarios/Usuarios'

export default function App() {
  const { usuario, carregando } = useAuth()

  if (carregando) {
    return <div className="tela-carregando">Carregando…</div>
  }

  // Deslogado: só existem as telas de acesso.
  if (!usuario) {
    return (
      <Routes>
        <Route path="/login" element={<Login />} />
        <Route path="/esqueci-senha" element={<EsqueciSenha />} />
        <Route path="/redefinir-senha" element={<RedefinirSenha />} />
        <Route path="*" element={<Navigate to="/login" replace />} />
      </Routes>
    )
  }

  return (
    <Routes>
      <Route element={<Layout />}>
        <Route index element={<Home />} />
        <Route path="perfil" element={<Perfil />} />
        <Route path="usuarios" element={<Usuarios />} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
