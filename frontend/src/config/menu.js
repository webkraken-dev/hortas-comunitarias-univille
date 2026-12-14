// Itens do menu lateral, agrupados por seção.
// Há dois menus que não se misturam:
//  * MENU_PLATAFORMA: só o administrador da plataforma (associações clientes, planos,
//    mensalidades que as associações pagam à plataforma e usuários);
//  * MENU: associação, horta e canteirista.
// Dentro de cada menu, cada perfil só vê os itens que o router libera para ele
// (meta.roles em router/index.js); para mudar quem vê um item basta mudar a rota.
// labelCanteirista: nome que o canteirista vê no lugar do nome padrão.

export const MENU_PLATAFORMA = [
  {
    secao: 'Plataforma',
    itens: [
      { to: '/plataforma', label: 'Painel da plataforma', icone: 'fa-solid fa-chart-pie' }
    ]
  },
  {
    secao: 'Gestão',
    itens: [
      { to: '/associacoes', label: 'Associações', icone: 'fa-solid fa-building' },
      { to: '/plataforma/planos', label: 'Planos', icone: 'fa-solid fa-layer-group' },
      { to: '/plataforma/mensalidades', label: 'Mensalidades das associações', icone: 'fa-solid fa-file-invoice-dollar' }
    ]
  },
  {
    secao: 'Administração',
    itens: [
      { to: '/usuarios', label: 'Usuários', icone: 'fa-solid fa-users-gear' }
    ]
  }
]

export const MENU = [
  {
    secao: 'Geral',
    itens: [
      { to: '/', label: 'Visão geral', icone: 'fa-solid fa-chart-pie' },
      { to: '/notificacoes', label: 'Notificações', labelCanteirista: 'Avisos', icone: 'fa-regular fa-bell' }
    ]
  },
  {
    secao: 'Hortas',
    itens: [
      { to: '/associacoes', label: 'Minha associação', icone: 'fa-solid fa-building' },
      { to: '/hortas', label: 'Hortas', icone: 'fa-solid fa-tree' },
      { to: '/canteiros', label: 'Canteiros', labelCanteirista: 'Meus canteiros', icone: 'fa-solid fa-border-all' },
      { to: '/canteiristas', label: 'Canteiristas', icone: 'fa-solid fa-people-group' },
      { to: '/dependentes', label: 'Dependentes', icone: 'fa-solid fa-children' },
      { to: '/inventario', label: 'Inventário', icone: 'fa-solid fa-boxes-packing' }
    ]
  },
  {
    secao: 'Financeiro',
    itens: [
      { to: '/caixa', label: 'Caixa', labelCanteirista: 'Caixa da horta', icone: 'fa-solid fa-cash-register' },
      { to: '/mensalidades', label: 'Mensalidades dos canteiristas', labelCanteirista: 'Minhas mensalidades', icone: 'fa-solid fa-file-invoice-dollar' }
    ]
  },
  {
    secao: 'Administração',
    itens: [
      { to: '/usuarios', label: 'Usuários', icone: 'fa-solid fa-users-gear' }
    ]
  }
]
