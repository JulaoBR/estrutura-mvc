import type { Cadastro } from './components/Formulario'
import FormUsuario from './modules/usuarios/FormUsuario'

/**
 * Formulários de cadastro. Cada um abre em rota + '/novo' e rota + '/:id' (rotas geradas em App.tsx),
 * como tela ou como modal, conforme o botão no controller ('formulario' + 'modo').
 * Ver docs/FRONTEND.md#telas-de-cadastro.
 */
export const CADASTROS: Cadastro[] = [
  { rota: '/usuarios', formulario: FormUsuario, titulos: ['Novo usuário', 'Editar usuário'] },
]

/** '/usuarios/novo' → { cadastro, id: null }; '/usuarios/5' → { cadastro, id: '5' }; não registrado → null. */
export function acharCadastro(caminho: string): { cadastro: Cadastro; id: string | null } | null {
  for (const cadastro of CADASTROS) {
    const resto = caminho.startsWith(cadastro.rota + '/') ? caminho.slice(cadastro.rota.length + 1) : ''
    if (resto && !resto.includes('/')) return { cadastro, id: resto === 'novo' ? null : decodeURIComponent(resto) }
  }
  return null
}
