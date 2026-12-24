import type { Cadastro } from './components/Formulario'
import DetalheAuditoria from './modules/auditoria/DetalheAuditoria'
import FormUsuario from './modules/usuarios/FormUsuario'

/**
 * Formulários de cadastro. Cada um abre em rota + '/novo' e rota + '/:id' (rotas geradas em App.tsx),
 * como tela ou como modal, conforme o botão no controller ('formulario' + 'modo').
 * Ver docs/FRONTEND.md#telas-de-cadastro.
 */
export const CADASTROS: Cadastro[] = [
  { rota: '/usuarios', formulario: FormUsuario, titulos: ['Novo usuário', 'Editar usuário'] },
  // Somente leitura: o botão Detalhes da grade de auditoria abre em modal (sem Salvar).
  { rota: '/auditoria', formulario: DetalheAuditoria, titulos: ['Detalhes da auditoria', 'Detalhes da auditoria'] },
]

/** '/usuarios/novo' → { cadastro, id: null }; '/usuarios/5' → { cadastro, id: '5' }; não registrado → null. */
export function acharCadastro(caminho: string): { cadastro: Cadastro; id: string | null } | null {
  for (const cadastro of CADASTROS) {
    const resto = caminho.startsWith(cadastro.rota + '/') ? caminho.slice(cadastro.rota.length + 1) : ''
    if (resto && !resto.includes('/')) return { cadastro, id: resto === 'novo' ? null : decodeURIComponent(resto) }
  }
  return null
}
