import { createRouter, createWebHistory } from 'vue-router'
import { jwtDecode } from 'jwt-decode'
import { PLATAFORMA, ADMIN_ASSOCIACAO, ADMINS, TODOS, GESTORES_DE_USUARIOS, ehPlataforma, podeAcessar, avisarAcessoNegado } from '@/utils/permissoes'

// roles: cargos que podem abrir a rota (cargo_slug do JWT). Sem roles = qualquer pessoa logada.
// O administrador da plataforma tem uma área própria (/plataforma/...) e não abre as páginas
// de associação, horta e canteirista; os demais perfis não abrem a área da plataforma.

const routes = [
  {
    path: '/',
    name: 'Home',
    component: () => import('@/views/Dashboard/Dashboard.vue'),
    // Sem roles: o guard manda o admin da plataforma para /plataforma
    meta: { requiresAuth: true }
  },

  // ---------- Área da plataforma ----------
  {
    path: '/plataforma',
    name: 'PlataformaPainel',
    component: () => import('@/views/Plataforma/Painel.vue'),
    meta: { requiresAuth: true, roles: PLATAFORMA }
  },
  {
    path: '/plataforma/mensalidades',
    name: 'PlataformaMensalidades',
    component: () => import('@/views/Plataforma/Mensalidades.vue'),
    meta: { requiresAuth: true, roles: PLATAFORMA }
  },

  {
    path: '/login',
    name: 'Login',
    component: () => import('@/views/Auth/Login.vue'),
    meta: { guest: true }
  },
  {
    path: '/cadastro',
    name: 'Cadastro',
    component: () => import('@/views/Auth/Cadastro.vue'),
    meta: { guest: true }
  },
  {
    path: '/associacoes',
    name: 'AssociacoesList',
    component: () => import('@/views/Associacoes/List.vue'),
    meta: { requiresAuth: true, roles: [...PLATAFORMA, ...ADMIN_ASSOCIACAO] }
  },
  {
    path: '/hortas',
    name: 'HortasList',
    component: () => import('@/views/Hortas/List.vue'),
    meta: { requiresAuth: true, roles: ADMIN_ASSOCIACAO }
  },
  {
    path: '/canteiros',
    name: 'CanteirosList',
    component: () => import('@/views/Canteiros/Admin.vue'),
    meta: { requiresAuth: true, roles: TODOS }
  },
  {
    path: '/associacoes/criar',
    name: 'AssociacoesCreate',
    component: () => import('@/views/Associacoes/Create.vue'),
    meta: { requiresAuth: true, roles: PLATAFORMA }
  },
  {
    path: '/hortas/criar',
    name: 'HortasCreate',
    component: () => import('@/views/Hortas/Create.vue'),
    meta: { requiresAuth: true, roles: ADMIN_ASSOCIACAO }
  },
  {
    path: '/canteiros/criar',
    name: 'CanteirosCreate',
    component: () => import('@/views/Canteiros/Create.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    path: '/associacoes/:id/editar',
    name: 'AssociacoesEdit',
    component: () => import('@/views/Associacoes/Edit.vue'),
    meta: { requiresAuth: true, roles: PLATAFORMA }
  },
  {
    path: '/hortas/:id/editar',
    name: 'HortasEdit',
    component: () => import('@/views/Hortas/Edit.vue'),
    meta: { requiresAuth: true, roles: ADMIN_ASSOCIACAO }
  },
  {
    path: '/canteiristas',
    name: 'CanteiristasList',
    component: () => import('@/views/Canteiristas/List.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    path: '/canteiristas/criar',
    name: 'CanteiristasCreate',
    component: () => import('@/views/Canteiristas/Create.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    path: '/canteiristas/:id/editar',
    name: 'CanteiristasEdit',
    component: () => import('@/views/Canteiristas/Edit.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    // Mensalidades dos canteiristas: a horta define e cobra; a associação acompanha e vê o repasse
    path: '/mensalidades',
    name: 'MensalidadesList',
    component: () => import('@/views/Mensalidades/List.vue'),
    // O canteirista consulta só as próprias mensalidades (e os pagamentos delas)
    meta: { requiresAuth: true, roles: TODOS }
  },
  // Pagamento é sempre de uma mensalidade: forma, data e estorno ficam em Mensalidades.
  // Recebimentos e gastos que não são mensalidade são lançados no Caixa.
  { path: '/pagamentos', redirect: '/mensalidades' },
  { path: '/pagamentos/:pathMatch(.*)*', redirect: '/mensalidades' },
  {
    // Caixa (entradas e saídas): da horta (a horta lança, canteiristas e associação consultam)
    // e da associação (só a associação vê). A página escolhe o caixa pelo perfil.
    path: '/caixa',
    name: 'Caixa',
    component: () => import('@/views/Financeiro/Caixa.vue'),
    meta: { requiresAuth: true, roles: TODOS }
  },
  // Endereço antigo (antes as duas telas se confundiam)
  { path: '/mensalidades-associacao', redirect: '/mensalidades' },
  {
    path: '/inventario',
    name: 'InventarioList',
    component: () => import('@/views/Inventario/List.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    path: '/inventario/:id',
    name: 'InventarioDetalhe',
    component: () => import('@/views/Inventario/Detalhe.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    path: '/plataforma/planos',
    name: 'PlanosList',
    component: () => import('@/views/Planos/List.vue'),
    meta: { requiresAuth: true, roles: PLATAFORMA }
  },
  {
    path: '/dependentes',
    name: 'DependentesList',
    component: () => import('@/views/Dependentes/List.vue'),
    meta: { requiresAuth: true, roles: TODOS }
  },
  {
    path: '/dependentes/criar',
    name: 'DependentesCreate',
    component: () => import('@/views/Dependentes/Create.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    path: '/dependentes/:id/editar',
    name: 'DependentesEdit',
    component: () => import('@/views/Dependentes/Edit.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    path: '/notificacoes',
    name: 'NotificacoesList',
    component: () => import('@/views/Notificacoes/List.vue'),
    meta: { requiresAuth: true, roles: TODOS }
  },
  {
    path: '/notificacoes/criar',
    name: 'NotificacoesCreate',
    component: () => import('@/views/Notificacoes/Create.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    path: '/notificacoes/:id/editar',
    name: 'NotificacoesEdit',
    component: () => import('@/views/Notificacoes/Edit.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    path: '/canteiros/:id/editar',
    name: 'CanteirosEdit',
    component: () => import('@/views/Canteiros/Edit.vue'),
    meta: { requiresAuth: true, roles: ADMINS }
  },
  {
    path: '/usuarios',
    name: 'UsuariosList',
    component: () => import('@/views/Usuarios/List.vue'),
    meta: { requiresAuth: true, roles: GESTORES_DE_USUARIOS }
  },
  {
    path: '/perfil',
    name: 'Perfil',
    component: () => import('@/views/Perfil/Perfil.vue'),
    meta: { requiresAuth: true }
  },
  { path: '/planos', redirect: '/plataforma/planos' },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/'
  }
]

const router = createRouter({
  history: createWebHistory(),
  routes
})

router.beforeEach((to, from, next) => {
  let authenticated = false
  let cargoSlug = null
  try {
    const token = localStorage.getItem('token')
    const decoded = token ? jwtDecode(token) : null
    authenticated = !!decoded && decoded.exp * 1000 > Date.now()
    cargoSlug = decoded?.cargo_slug || null
  } catch { /* Token inválido: voltar ao login. */ }
  if (!authenticated) {
    localStorage.removeItem('token')
    localStorage.removeItem('user')
  }
  if (to.meta.requiresAuth && !authenticated) return next('/login')
  // Página inicial de cada contexto: a plataforma tem o próprio painel
  const inicio = ehPlataforma(cargoSlug) ? '/plataforma' : '/'
  if (to.meta.guest && authenticated) return next(inicio)
  if (to.path === '/' && inicio !== '/') return next(inicio)
  // Rotas restritas por cargo (cargo_slug do JWT)
  if (!podeAcessar(to, cargoSlug)) {
    avisarAcessoNegado('Essa página não está disponível para o seu perfil.')
    return next(inicio)
  }
  next()
})

export default router
