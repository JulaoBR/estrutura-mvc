import QRCode from 'qrcode'
import { useState, type FormEvent, type KeyboardEvent } from 'react'
import { useSearchParams } from 'react-router-dom'
import { errosDosCampos, mensagemErro, post, put } from '../../api'
import { avisar } from '../../components/Aviso'
import Avatar from '../../components/Avatar'
import { useAuth, type MetodoDoisFatores, type Usuario } from '../auth/AuthContext'
import CampoSenha from '../auth/CampoSenha'

const ABAS = [
  ['informacoes', 'Informações'],
  ['seguranca', 'Segurança'],
] as const
type Aba = (typeof ABAS)[number][0]

/**
 * O próprio usuário altera os seus dados (aba Informações), a senha e a verificação em 2 etapas
 * (aba Segurança). A aba fica na URL (?aba=seguranca): F5 e link direto abrem a aba certa.
 */
export default function Perfil() {
  const { usuario } = useAuth()
  const [params, setParams] = useSearchParams()
  const aba: Aba = params.get('aba') === 'seguranca' ? 'seguranca' : 'informacoes'
  if (!usuario) return null

  function abrir(nova: Aba) {
    setParams(nova === 'informacoes' ? {} : { aba: nova }, { replace: true })
  }

  /** Setas ←/→ trocam de aba (padrão de acessibilidade das abas). */
  function teclas(e: KeyboardEvent) {
    if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return
    const i = ABAS.findIndex(([chave]) => chave === aba)
    const nova = ABAS[(i + (e.key === 'ArrowRight' ? 1 : -1) + ABAS.length) % ABAS.length][0]
    abrir(nova)
    document.getElementById(`aba-${nova}`)?.focus()
  }

  return (
    <>
      <h1>Meu perfil</h1>
      <p className="texto-suave">Seus dados de acesso ao sistema</p>

      <div role="tablist" aria-label="Meu perfil" className="abas">
        {ABAS.map(([chave, rotulo]) => (
          <button
            key={chave}
            id={`aba-${chave}`}
            type="button"
            role="tab"
            className="aba"
            aria-selected={aba === chave}
            aria-controls={`painel-${chave}`}
            tabIndex={aba === chave ? 0 : -1}
            onClick={() => abrir(chave)}
            onKeyDown={teclas}
          >
            {rotulo}
          </button>
        ))}
      </div>

      <div role="tabpanel" id={`painel-${aba}`} aria-labelledby={`aba-${aba}`} className="perfil-blocos">
        {aba === 'informacoes' ? (
          <SeusDados usuario={usuario} />
        ) : (
          <>
            <TrocarSenha />
            <DoisFatores usuario={usuario} />
          </>
        )}
      </div>
    </>
  )
}

function SeusDados({ usuario }: { usuario: Usuario }) {
  const { atualizar } = useAuth()
  const [nome, setNome] = useState(usuario.nome)
  const [email, setEmail] = useState(usuario.email ?? '')
  const [erros, setErros] = useState<Record<string, string>>({})
  const [erro, setErro] = useState('')
  const [salvando, setSalvando] = useState(false)
  const alterado = nome !== usuario.nome || email !== (usuario.email ?? '')

  async function salvar(e: FormEvent) {
    e.preventDefault()
    setSalvando(true)
    setErro('')
    setErros({})
    try {
      const { dados, mensagem } = await put<Usuario>('/perfil', { nome, email })
      atualizar(dados)
      setNome(dados.nome)
      setEmail(dados.email ?? '')
      avisar(mensagem)
    } catch (err) {
      setErro(mensagemErro(err))
      setErros(errosDosCampos(err))
    }
    setSalvando(false)
  }

  return (
    <form className="card" onSubmit={salvar} noValidate>
      <h2>Seus dados</h2>
      <div className="perfil-cabecalho">
        <Avatar nome={nome.trim() || usuario.nome} grande />
        <div>
          <strong>{usuario.login}</strong>
          <small className="campo-dica">O login só muda pela tela de usuários.</small>
        </div>
      </div>

      <label className="campo">
        Nome
        <input value={nome} onChange={(e) => setNome(e.target.value)} maxLength={150} autoComplete="name" />
        {erros.nome && <small className="campo-erro">{erros.nome}</small>}
      </label>
      <label className="campo">
        E-mail
        <input type="email" value={email} onChange={(e) => setEmail(e.target.value)} maxLength={150} autoComplete="email" />
        {erros.email ? (
          <small className="campo-erro">{erros.email}</small>
        ) : (
          <small className="campo-dica">Para onde vai o link de "Esqueci minha senha".</small>
        )}
      </label>

      {erro && (
        <div className="alerta-erro" role="alert">
          {erro}
        </div>
      )}
      <div className="rodape-acoes">
        <button type="submit" className="btn-primario" disabled={salvando || !alterado}>
          {salvando ? 'Salvando…' : 'Salvar'}
        </button>
      </div>
    </form>
  )
}

function TrocarSenha() {
  const [atual, setAtual] = useState('')
  const [nova, setNova] = useState('')
  const [repetir, setRepetir] = useState('')
  const [erros, setErros] = useState<Record<string, string>>({})
  const [erro, setErro] = useState('')
  const [salvando, setSalvando] = useState(false)

  async function salvar(e: FormEvent) {
    e.preventDefault()
    setErro('')
    if (nova !== repetir) {
      setErros({ repetir: 'As senhas não conferem.' })
      return
    }
    setSalvando(true)
    setErros({})
    try {
      const { mensagem } = await put('/perfil/senha', { senha_atual: atual, senha: nova })
      setAtual('')
      setNova('')
      setRepetir('')
      avisar(mensagem)
    } catch (err) {
      setErro(mensagemErro(err))
      setErros(errosDosCampos(err))
    }
    setSalvando(false)
  }

  return (
    <form className="card" onSubmit={salvar} noValidate>
      <h2>Trocar a senha</h2>
      <p className="campo-dica">Pelo menos 8 caracteres. Depois de 5 tentativas com a senha atual errada, a troca fica bloqueada por 15 minutos.</p>

      <CampoSenha rotulo="Senha atual" valor={atual} onChange={setAtual} autoComplete="current-password" erro={erros.senha_atual} />
      <CampoSenha rotulo="Nova senha" valor={nova} onChange={setNova} autoComplete="new-password" erro={erros.senha} />
      <CampoSenha rotulo="Repita a nova senha" valor={repetir} onChange={setRepetir} autoComplete="new-password" erro={erros.repetir} />

      {erro && (
        <div className="alerta-erro" role="alert">
          {erro}
        </div>
      )}
      <div className="rodape-acoes">
        <button type="submit" className="btn-primario" disabled={salvando || !atual || !nova || !repetir}>
          {salvando ? 'Salvando…' : 'Trocar a senha'}
        </button>
      </div>
    </form>
  )
}

/**
 * Ligar: método + senha atual → (app) QR code e chave, (e-mail) código enviado → código → ligada.
 * Desligar: senha atual. Quem perder o celular ou o e-mail pede ao administrador (tela de usuários).
 */
function DoisFatores({ usuario }: { usuario: Usuario }) {
  const { atualizar } = useAuth()
  const [etapa, setEtapa] = useState<'situacao' | 'ligar' | 'confirmar' | 'desligar'>('situacao')
  const [metodo, setMetodo] = useState<MetodoDoisFatores>('app')
  const [senha, setSenha] = useState('')
  const [codigo, setCodigo] = useState('')
  const [qr, setQr] = useState('') // imagem (data URL) do QR code
  const [segredo, setSegredo] = useState('')
  const [instrucao, setInstrucao] = useState('')
  const [erros, setErros] = useState<Record<string, string>>({})
  const [erro, setErro] = useState('')
  const [salvando, setSalvando] = useState(false)

  function recomecar() {
    setEtapa('situacao')
    setSenha('')
    setCodigo('')
    setQr('')
    setSegredo('')
    setErro('')
    setErros({})
  }

  /** Chama a API mostrando "Salvando…" e os erros (geral e por campo). */
  async function chamar(e: FormEvent, acao: () => Promise<void>) {
    e.preventDefault()
    setSalvando(true)
    setErro('')
    setErros({})
    try {
      await acao()
    } catch (err) {
      setErro(mensagemErro(err))
      setErros(errosDosCampos(err))
    }
    setSalvando(false)
  }

  const iniciar = (e: FormEvent) =>
    chamar(e, async () => {
      const { dados, mensagem } = await post<{ segredo?: string; uri?: string }>('/perfil/dois-fatores', { metodo, senha_atual: senha })
      if (dados.uri) {
        setQr(await QRCode.toDataURL(dados.uri, { margin: 1, width: 200 }))
        setSegredo(dados.segredo ?? '')
      }
      setInstrucao(mensagem)
      setSenha('')
      setEtapa('confirmar')
    })

  const confirmar = (e: FormEvent) =>
    chamar(e, async () => {
      const { dados, mensagem } = await post<Usuario>('/perfil/dois-fatores/confirmar', { codigo })
      atualizar(dados)
      avisar(mensagem)
      recomecar()
    })

  const desligar = (e: FormEvent) =>
    chamar(e, async () => {
      const { dados, mensagem } = await put<Usuario>('/perfil/dois-fatores/desligar', { senha_atual: senha })
      atualizar(dados)
      avisar(mensagem)
      recomecar()
    })

  const alerta = erro && (
    <div className="alerta-erro" role="alert">
      {erro}
    </div>
  )
  const cancelar = (
    <button type="button" className="btn-secundario" onClick={recomecar}>
      Cancelar
    </button>
  )

  return (
    <div className="card">
      <h2>Verificação em 2 etapas</h2>

      {etapa === 'situacao' && (
        <>
          <p>
            {usuario.dois_fatores === 'email' && <strong>Ligada: código por e-mail.</strong>}
            {usuario.dois_fatores === 'app' && <strong>Ligada: código do app autenticador.</strong>}
            {!usuario.dois_fatores && <strong>Desligada.</strong>}
          </p>
          <p className="campo-dica">
            Com ela ligada, o login pede, além da senha, um código enviado para o seu e-mail ou gerado por um app
            autenticador (Google ou Microsoft Authenticator). Se perder o acesso ao celular ou ao e-mail, peça a um
            administrador para desligar.
          </p>
          <div className="rodape-acoes">
            {usuario.dois_fatores ? (
              <button type="button" className="btn-secundario" onClick={() => setEtapa('desligar')}>
                Desligar
              </button>
            ) : (
              <button type="button" className="btn-primario" onClick={() => setEtapa('ligar')}>
                Ligar
              </button>
            )}
          </div>
        </>
      )}

      {etapa === 'ligar' && (
        <form onSubmit={iniciar} noValidate>
          <fieldset className="opcoes-metodo">
            <legend>Como receber o código</legend>
            <label className="campo-check">
              <input type="radio" name="metodo" checked={metodo === 'app'} onChange={() => setMetodo('app')} />
              App autenticador (recomendado)
            </label>
            <label className="campo-check">
              <input type="radio" name="metodo" checked={metodo === 'email'} onChange={() => setMetodo('email')} disabled={!usuario.email} />
              E-mail{usuario.email ? ` (${usuario.email})` : ': cadastre um e-mail na aba Informações'}
            </label>
            {erros.metodo && <small className="campo-erro">{erros.metodo}</small>}
          </fieldset>
          <CampoSenha rotulo="Senha atual" valor={senha} onChange={setSenha} autoComplete="current-password" erro={erros.senha_atual} />
          {alerta}
          <div className="rodape-acoes">
            {cancelar}
            <button type="submit" className="btn-primario" disabled={salvando || !senha}>
              {salvando ? 'Aguarde…' : 'Continuar'}
            </button>
          </div>
        </form>
      )}

      {etapa === 'confirmar' && (
        <form onSubmit={confirmar} noValidate>
          <p>{instrucao}</p>
          {qr && (
            <div className="qr-totp">
              <img src={qr} alt="QR code para o app autenticador" width={200} height={200} />
              <small className="campo-dica">
                Sem câmera? Digite esta chave no app: <code className="chave-totp">{segredo.match(/.{1,4}/g)?.join(' ')}</code>
              </small>
            </div>
          )}
          <label className="campo">
            Código de 6 dígitos
            <input
              className="campo-codigo"
              value={codigo}
              onChange={(e) => setCodigo(e.target.value.replace(/\D/g, '').slice(0, 6))}
              inputMode="numeric"
              autoComplete="one-time-code"
              maxLength={6}
              autoFocus
            />
            {erros.codigo && <small className="campo-erro">{erros.codigo}</small>}
          </label>
          {alerta}
          <div className="rodape-acoes">
            {cancelar}
            <button type="submit" className="btn-primario" disabled={salvando || codigo.length !== 6}>
              {salvando ? 'Conferindo…' : 'Confirmar e ligar'}
            </button>
          </div>
        </form>
      )}

      {etapa === 'desligar' && (
        <form onSubmit={desligar} noValidate>
          <p>O login vai voltar a pedir só a senha.</p>
          <CampoSenha rotulo="Senha atual" valor={senha} onChange={setSenha} autoComplete="current-password" erro={erros.senha_atual} />
          {alerta}
          <div className="rodape-acoes">
            {cancelar}
            <button type="submit" className="btn-primario" disabled={salvando || !senha}>
              {salvando ? 'Aguarde…' : 'Desligar'}
            </button>
          </div>
        </form>
      )}
    </div>
  )
}
