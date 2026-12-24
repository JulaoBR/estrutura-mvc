import { Navigate, Route, Routes, useLocation } from 'react-router-dom'
import { useAuth } from './modules/auth/AuthContext'
import Layout from './components/Layout'
import PaginaErro from './components/PaginaErro'
import { TelaFormulario } from './components/Formulario'
import { CADASTROS } from './cadastros'
import Home from './modules/home/Home'
import EsqueciSenha from './modules/auth/EsqueciSenha'
import Login from './modules/auth/Login'
import VerificarCodigo from './modules/auth/VerificarCodigo'
import RedefinirSenha from './modules/auth/RedefinirSenha'
import Perfil from './modules/perfil/Perfil'
import Usuarios from './modules/usuarios/Usuarios'
import Auditoria from './modules/auditoria/Auditoria'

export default function App() {
  const { usuario, carregando, falha } = useAuth()

  if (carregando) {
    return <div className="tela-carregando">Carregando…</div>
  }

  // Não deu para perguntar ao backend quem está logado (servidor fora, sem rede): não é "deslogado".
  if (falha) {
    return (
      <div className="tela-carregando">
        <PaginaErro {...falha} aoTentarDeNovo={() => window.location.reload()} inicio={false} />
      </div>
    )
  }

  // Deslogado: só existem as telas de acesso.
  if (!usuario) {
    return (
      <Routes>
        <Route path="/login" element={<Login />} />
        <Route path="/login/codigo" element={<VerificarCodigo />} />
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
        <Route path="auditoria" element={<Auditoria />} />
        {/* Telas de cadastro (src/cadastros.ts): /usuarios/novo e /usuarios/:id */}
        {CADASTROS.flatMap((c) => [
          <Route key={`${c.rota}/novo`} path={`${c.rota}/novo`} element={<TelaFormulario cadastro={c} novo />} />,
          <Route key={`${c.rota}/:id`} path={`${c.rota}/:id`} element={<TelaFormulario cadastro={c} novo={false} />} />,
        ])}
        <Route path="*" element={<NaoEncontrada />} />
      </Route>
    </Routes>
  )
}

function NaoEncontrada() {
  return <PaginaErro titulo="Página não encontrada" mensagem={`O endereço ${useLocation().pathname} não existe.`} />
}
