import api from './api'

// Há duas cobranças diferentes, cada uma com a sua tabela:
//  'plataforma': a associação paga à plataforma, conforme o plano (só o admin da plataforma gerencia);
//  'canteirista': o canteirista paga à horta, que repassa um percentual à associação
//                 (tabela mensalidades_da_associacao; só o admin da horta gerencia).
export const ENDPOINT = {
  plataforma: '/mensalidades-da-plataforma',
  canteirista: '/mensalidades-da-associacao'
}

const url = tipo => {
  if (!ENDPOINT[tipo]) throw new Error(`Tipo de mensalidade desconhecido: ${tipo}`)
  return ENDPOINT[tipo]
}

export default {
  getAll(tipo, params = {}) {
    return api.get(url(tipo), { params })
  },

  getById(tipo, id) {
    return api.get(`${url(tipo)}/${id}`)
  },

  create(tipo, data) {
    return api.post(url(tipo), data)
  },

  // Só mensalidade de canteirista: uma por mês de mes_inicio a mes_fim (AAAA-MM), vencendo no dia_vencimento
  createLote(data) {
    return api.post(`${ENDPOINT.canteirista}/lote`, data)
  },

  update(tipo, id, data) {
    return api.put(`${url(tipo)}/${id}`, data)
  },

  delete(tipo, id) {
    return api.delete(`${url(tipo)}/${id}`)
  }
}
