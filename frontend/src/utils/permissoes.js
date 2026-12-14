// Quem pode o quê no site, conforme o Manual do Usuário (docs/MANUAL_USUARIO.md).
// A API é quem garante a permissão; aqui só escondemos o que o perfil não pode usar.
import { jwtDecode } from 'jwt-decode'

// Dois contextos que não se misturam:
//  * PLATAFORMA: o administrador da plataforma só cuida das associações clientes, dos planos,
//    das mensalidades que as associações pagam à plataforma e dos usuários. Não entra em hortas,
//    canteiros, canteiristas, inventário, pagamentos ou avisos de nenhuma associação.
//  * ASSOCIAÇÃO em diante: associação → hortas → canteiristas.
export const PLATAFORMA = ['admin_plataforma']
export const ADMIN_ASSOCIACAO = ['admin_associacao_geral']
export const ADMIN_HORTA = ['admin_horta_geral']
export const ADMINS = [...ADMIN_ASSOCIACAO, ...ADMIN_HORTA]
export const TODOS = [...ADMINS, 'canteirista']
// Gestão de usuários: cada administrador gerencia os usuários do próprio contexto
export const GESTORES_DE_USUARIOS = [...PLATAFORMA, ...ADMINS]

export function ehPlataforma(cargoSlug) {
  return PLATAFORMA.includes(cargoSlug)
}

export const NOMES_DOS_CARGOS = {
  admin_plataforma: 'Administrador da plataforma',
  admin_associacao_geral: 'Administrador de associação',
  admin_horta_geral: 'Administrador de horta',
  canteirista: 'Canteirista'
}

// Quem pode criar, editar e excluir em cada cadastro.
// Quem não está aqui só consulta. O admin de horta não abre Associações nem Hortas:
// quem configura as hortas (e o percentual de repasse) é a associação.
// A mensalidade do canteirista é definida e cobrada pela horta; a associação só acompanha.
export const ACOES = {
  associacoes: { criar: PLATAFORMA, editar: PLATAFORMA, excluir: PLATAFORMA },
  hortas: { criar: ADMIN_ASSOCIACAO, editar: ADMIN_ASSOCIACAO, excluir: ADMIN_ASSOCIACAO },
  mensalidadesCanteiristas: { criar: ADMIN_HORTA, editar: ADMIN_HORTA, excluir: ADMIN_HORTA },
  // Caixa da horta: a horta movimenta; canteiristas (gestão à vista) e associação só consultam.
  // Caixa da associação: só a associação vê e movimenta (a horta não enxerga).
  caixaHorta: { ver: TODOS, lancar: ADMIN_HORTA },
  caixaAssociacao: { ver: ADMIN_ASSOCIACAO, lancar: ADMIN_ASSOCIACAO }
}

export function podeFazer(cargoSlug, cadastro, acao) {
  return (ACOES[cadastro]?.[acao] || []).includes(cargoSlug)
}

export function ehAdmin(cargoSlug) {
  return ADMINS.includes(cargoSlug)
}

// Rota sem meta.roles fica aberta para qualquer pessoa logada
export function podeAcessar(rota, cargoSlug) {
  const roles = rota?.meta?.roles
  return !roles || roles.includes(cargoSlug)
}

// Mostra o aviso de acesso negado (componente AvisoAcessoNegado, no App.vue)
export function avisarAcessoNegado(mensagem) {
  window.dispatchEvent(new CustomEvent('acesso-negado', { detail: { mensagem } }))
}

// Dados do usuário logado guardados no token (usuario_uuid, cargo_uuid, cargo_slug, associacao_uuid, horta_uuid)
export function dadosDoToken() {
  try {
    const token = localStorage.getItem('token')
    return token ? jwtDecode(token) : {}
  } catch {
    return {}
  }
}

// Cargo do usuário logado, lido do token (mesma fonte que o guard do router usa)
export function cargoDoToken() {
  return dadosDoToken().cargo_slug || null
}

// Cargos que cada perfil pode dar a outro usuário (subconjunto de CARGOS_ATRIBUIVEIS do UsuarioService).
// A plataforma só cria os próprios administradores e o administrador de cada associação;
// daí para baixo (admin de horta, canteirista) quem cadastra é a associação ou a horta.
export const CARGOS_ATRIBUIVEIS = {
  admin_plataforma: ['admin_plataforma', 'admin_associacao_geral'],
  admin_associacao_geral: ['admin_associacao_geral', 'admin_horta_geral', 'canteirista'],
  admin_horta_geral: ['canteirista']
}
