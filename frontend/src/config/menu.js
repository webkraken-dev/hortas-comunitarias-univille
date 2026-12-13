// Itens do menu lateral, agrupados por seção.
// Cada perfil só vê os itens que o router libera para ele (meta.roles em router/index.js),
// então para mudar quem vê um item basta mudar a rota, não este arquivo.
// labelCanteirista: nome que o canteirista vê no lugar do nome padrão.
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
      { to: '/associacoes', label: 'Associações', icone: 'fa-solid fa-building' },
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
      { to: '/pagamentos', label: 'Pagamentos', labelCanteirista: 'Meus pagamentos', icone: 'fa-solid fa-wallet' },
      { to: '/mensalidades', label: 'Mensalidades', icone: 'fa-solid fa-file-invoice-dollar' },
      { to: '/mensalidades-associacao', label: 'Mensalidades da associação', icone: 'fa-solid fa-receipt' },
      { to: '/planos', label: 'Planos', icone: 'fa-solid fa-layer-group' }
    ]
  },
  {
    secao: 'Administração',
    itens: [
      { to: '/usuarios', label: 'Usuários', icone: 'fa-solid fa-users-gear' }
    ]
  }
]
