import api from './api'

// Dois caixas isolados, cada um com a sua tabela:
//  'horta':      financeiro_da_horta — o admin da horta lança; canteiristas e associação só consultam.
//  'associacao': financeiro_da_associacao — só a associação vê e lança.
// tipo: 1 = entrada, 2 = saída. Valores sempre em centavos.
export const TIPO = { ENTRADA: 1, SAIDA: 2 }
// categorias_financeiras.tipo: 1 = receita, 2 = despesa, 3 = serve para os dois
export const TIPO_CATEGORIA = { RECEITA: 1, DESPESA: 2, AMBOS: 3 }

const ENDPOINT = {
  horta: '/financeiro-da-horta',
  associacao: '/financeiro-da-associacao'
}

const url = escopo => {
  if (!ENDPOINT[escopo]) throw new Error(`Caixa desconhecido: ${escopo}`)
  return ENDPOINT[escopo]
}

// Repasse das mensalidades à associação: por enquanto a horta lança à mão, como saída no próprio caixa
export const CATEGORIA_REPASSE = 'Repasse à associação'

// Categorias sugeridas para começar o caixa (o administrador pode criar outras)
export const CATEGORIAS_SUGERIDAS = {
  horta: [
    { nome: 'Mensalidades', tipo: TIPO_CATEGORIA.RECEITA, cor: '#2E7D32' },
    { nome: 'Doações', tipo: TIPO_CATEGORIA.RECEITA, cor: '#00897B' },
    { nome: 'Feiras e vendas', tipo: TIPO_CATEGORIA.RECEITA, cor: '#7CB342' },
    { nome: 'Locação de espaços', tipo: TIPO_CATEGORIA.RECEITA, cor: '#1E88E5' },
    { nome: CATEGORIA_REPASSE, tipo: TIPO_CATEGORIA.DESPESA, cor: '#5E35B1' },
    { nome: 'Compra de materiais', tipo: TIPO_CATEGORIA.DESPESA, cor: '#F4511E' },
    { nome: 'Manutenção do espaço', tipo: TIPO_CATEGORIA.DESPESA, cor: '#E53935' },
    { nome: 'Mão de obra', tipo: TIPO_CATEGORIA.DESPESA, cor: '#8E24AA' },
    { nome: 'Aquisição de ferramentas', tipo: TIPO_CATEGORIA.DESPESA, cor: '#6D4C41' }
  ],
  associacao: [
    { nome: 'Repasses das hortas', tipo: TIPO_CATEGORIA.RECEITA, cor: '#2E7D32' },
    { nome: 'Doações', tipo: TIPO_CATEGORIA.RECEITA, cor: '#00897B' },
    { nome: 'Eventos e feiras', tipo: TIPO_CATEGORIA.RECEITA, cor: '#7CB342' },
    { nome: 'Locação de espaços', tipo: TIPO_CATEGORIA.RECEITA, cor: '#1E88E5' },
    { nome: 'Mensalidade da plataforma', tipo: TIPO_CATEGORIA.DESPESA, cor: '#5E35B1' },
    { nome: 'Compra de materiais', tipo: TIPO_CATEGORIA.DESPESA, cor: '#F4511E' },
    { nome: 'Manutenção', tipo: TIPO_CATEGORIA.DESPESA, cor: '#E53935' },
    { nome: 'Mão de obra', tipo: TIPO_CATEGORIA.DESPESA, cor: '#8E24AA' },
    { nome: 'Aquisição de ferramentas', tipo: TIPO_CATEGORIA.DESPESA, cor: '#6D4C41' }
  ]
}

export default {
  listar(escopo) {
    return api.get(url(escopo))
  },

  criar(escopo, data) {
    return api.post(url(escopo), data)
  },

  atualizar(escopo, uuid, data) {
    return api.put(`${url(escopo)}/${uuid}`, data)
  },

  excluir(escopo, uuid) {
    return api.delete(`${url(escopo)}/${uuid}`)
  },

  // Categorias do escopo do usuário logado (a API já filtra pela horta ou associação dele)
  listarCategorias() {
    return api.get('/categorias-financeiras')
  },

  criarCategoria(data) {
    return api.post('/categorias-financeiras', data)
  },

  excluirCategoria(uuid) {
    return api.delete(`/categorias-financeiras/${uuid}`)
  }
}
