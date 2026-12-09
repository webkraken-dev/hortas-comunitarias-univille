import api from './api'

export default {
  getDoUsuario(uuid) {
    return api.get(`/permissoes-do-usuario/${uuid}`)
  },
  getDoCargo(uuid) {
    return api.get(`/permissoes-de-cargo/cargo/${uuid}`)
  },
  criarExcecao(data) {
    return api.post('/permissoes-de-excecao', data)
  },
  removerExcecao(uuid) {
    return api.delete(`/permissoes-de-excecao/${uuid}`)
  },
  getCatalogo() {
    return api.get('/permissoes')
  },
  getExcecoes() {
    return api.get('/permissoes-de-excecao')
  }
}
