import { Navigate, Route, Routes } from 'react-router-dom'
import { useAuth } from './auth/AuthContext'
import Layout from './components/Layout'
import Home from './pages/Home'
import Login from './pages/Login'

export default function App() {
  const { usuario, carregando } = useAuth()

  if (carregando) {
    return <div className="tela-carregando">Carregando…</div>
  }

  // Deslogado: só existe a tela de login.
  if (!usuario) {
    return (
      <Routes>
        <Route path="/login" element={<Login />} />
        <Route path="*" element={<Navigate to="/login" replace />} />
      </Routes>
    )
  }

  return (
    <Routes>
      <Route element={<Layout />}>
        <Route index element={<Home />} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
