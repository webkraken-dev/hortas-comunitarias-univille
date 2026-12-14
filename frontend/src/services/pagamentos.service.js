import api from './api'

// Pagamento é sempre de uma mensalidade: só se registra (quitando a mensalidade) e se estorna.
// Não existe pagamento avulso; outros recebimentos e gastos são lançados no Caixa.

export default {
  getAll(params = {}) {
    return api.get('/pagamentos', { params })
  },

  getById(id) {
    return api.get(`/pagamentos/${id}`)
  },

  // Registra o pagamento de uma mensalidade e a quita (mensalidade_tipo: associacao | plataforma)
  registrarDeMensalidade(data) {
    return api.post('/pagamentos/mensalidade', data)
  },

  // Estorno: o pagamento é desfeito e a mensalidade volta para em aberto
  estornar(id) {
    return api.delete(`/pagamentos/${id}`)
  }
}
