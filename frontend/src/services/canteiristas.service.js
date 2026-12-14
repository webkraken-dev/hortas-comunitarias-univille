import api from './api'

export default {
  getAll(params = {}) {
    return api.get('/canteiristas', { params })
  },

  getById(id) {
    return api.get(`/canteiristas/${id}`)
  },

  create(data) {
    return api.post('/canteiristas', data)
  },

  update(id, data) {
    return api.put(`/canteiristas/${id}`, data)
  },

  // Canteirista não é excluído: inativar bloqueia o acesso, cancela mensalidades em aberto e libera os canteiros
  ativar(id) {
    return api.patch(`/canteiristas/${id}/ativar`)
  },

  desativar(id, motivo = null) {
    return api.patch(`/canteiristas/${id}/desativar`, { motivo })
  }
}
