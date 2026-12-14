// Círculo com as iniciais do nome. Quando o usuário tiver foto, ela entra aqui no lugar das iniciais.
export default function Avatar({ nome, grande = false }: { nome: string; grande?: boolean }) {
  const partes = nome.trim().split(/\s+/)
  const iniciais = (partes[0][0] + (partes.length > 1 ? partes[partes.length - 1][0] : '')).toUpperCase()

  return (
    <span className={grande ? 'avatar avatar-grande' : 'avatar'} aria-hidden="true">
      {iniciais}
    </span>
  )
}
