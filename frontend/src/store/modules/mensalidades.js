import mensalidadesService from '@/services/mensalidades.service'
import pagamentosService from '@/services/pagamentos.service'

// Códigos de status das tabelas mensalidades_da_plataforma e mensalidades_da_associacao
// (docs/db/README.md e MensalidadeDaPlataformaService::STATUS_*)
export const STATUS = {
  AGUARDANDO: 0,
  PAGO: 1,
  COMPENSADO: 2,
  CANCELADO: 3,
  EM_ATRASO: 4
}

export const STATUS_LABEL = {
  [STATUS.AGUARDANDO]: 'Aguardando pagamento',
  [STATUS.PAGO]: 'Pago',
  [STATUS.COMPENSADO]: 'Compensado',
  [STATUS.CANCELADO]: 'Cancelado',
  [STATUS.EM_ATRASO]: 'Em atraso'
}

// Data de hoje no fuso local, no formato YYYY-MM-DD que o backend espera
export const hojeISO = () => {
  const d = new Date()
  const pad = n => String(n).padStart(2, '0')
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`
}

// Situação exibida na tela: paga, pendente, atrasada ou cancelada.
// Uma mensalidade aguardando pagamento com vencimento já passado conta como atrasada.
export const situacao = m => {
  const status = Number(m.status)
  if (status === STATUS.PAGO || status === STATUS.COMPENSADO) return 'paga'
  if (status === STATUS.CANCELADO) return 'cancelada'
  if (status === STATUS.EM_ATRASO) return 'atrasada'
  return m.data_vencimento && m.data_vencimento < hojeISO() ? 'atrasada' : 'pendente'
}

// mensalidade_tipo que o backend de pagamentos espera para cada tipo de cobrança
const TIPO_NO_PAGAMENTO = { plataforma: 'plataforma', canteirista: 'associacao' }

// Mensagem de erro da API (inclui os detalhes de validação, quando vierem)
export const mensagemDaApi = (err, padrao) => {
  const data = err?.response?.data
  if (!data) return padrao
  const detalhes = data.details ? Object.values(data.details).join(' ') : ''
  return [data.error || data.message, detalhes].filter(Boolean).join(': ') || padrao
}

// Cada tela diz qual cobrança quer ver: 'plataforma' (Plataforma/Mensalidades.vue)
// ou 'canteirista' (Mensalidades/List.vue). O tipo não depende mais do cargo.
const state = {
  mensalidades: [],
  tipo: null,
  loading: false,
  error: null
}

const getters = {
  allMensalidades: state => state.mensalidades,
  tipo: state => state.tipo,
  isLoading: state => state.loading
}

const mutations = {
  SET_MENSALIDADES(state, { list, tipo }) {
    state.mensalidades = list
    state.tipo = tipo
  },
  ADD_MENSALIDADE(state, mensalidade) {
    state.mensalidades.unshift(mensalidade)
  },
  SET_LOADING(state, loading) {
    state.loading = loading
  },
  SET_ERROR(state, error) {
    state.error = error
  }
}

const actions = {
  async fetchMensalidades({ commit }, tipo) {
    commit('SET_LOADING', true)
    try {
      const res = await mensalidadesService.getAll(tipo)
      const list = res.data?.data || res.data || []
      commit('SET_MENSALIDADES', { list, tipo })
      commit('SET_ERROR', null)
    } catch (err) {
      commit('SET_MENSALIDADES', { list: [], tipo })
      commit('SET_ERROR', mensagemDaApi(err, err.message))
    } finally {
      commit('SET_LOADING', false)
    }
  },
  async createMensalidade({ commit, state }, data) {
    try {
      const res = await mensalidadesService.create(state.tipo, {
        ...data,
        status: STATUS.AGUARDANDO,
        dias_atraso: 0
      })
      commit('ADD_MENSALIDADE', res.data)
      return { success: true, data: res.data }
    } catch (err) {
      return { success: false, message: mensagemDaApi(err, 'Erro ao criar mensalidade') }
    }
  },
  // Lança as mensalidades do período de uma vez; devolve quantas foram criadas e os meses que já existiam
  async createMensalidadesEmLote({ dispatch, state }, data) {
    try {
      const res = await mensalidadesService.createLote(data)
      await dispatch('fetchMensalidades', state.tipo)
      return { success: true, criadas: res.data?.criadas || [], mesesIgnorados: res.data?.meses_ignorados || [] }
    } catch (err) {
      return { success: false, message: mensagemDaApi(err, 'Erro ao criar mensalidades') }
    }
  },
  async cancelarMensalidade({ dispatch, state }, mensalidade) {
    try {
      await mensalidadesService.update(state.tipo, mensalidade.uuid, { status: STATUS.CANCELADO })
      await dispatch('fetchMensalidades', state.tipo)
      return { success: true }
    } catch (err) {
      return { success: false, message: mensagemDaApi(err, 'Erro ao cancelar mensalidade') }
    }
  },
  // Estorna o pagamento: a mensalidade volta para em aberto e a entrada some do caixa da horta
  async estornarPagamento({ dispatch, state }, pagamento) {
    try {
      await pagamentosService.estornar(pagamento.id)
      await dispatch('fetchMensalidades', state.tipo)
      return { success: true }
    } catch (err) {
      return { success: false, message: mensagemDaApi(err, 'Erro ao estornar pagamento') }
    }
  },
  // Lança o pagamento e quita a mensalidade no backend (mesma transação), depois recarrega a lista
  async registrarPagamento({ dispatch, state }, { mensalidade, valor, forma_pagamento, data_pagamento, observacao }) {
    try {
      const res = await pagamentosService.registrarDeMensalidade({
        mensalidade_tipo: TIPO_NO_PAGAMENTO[state.tipo],
        mensalidade_uuid: mensalidade.uuid,
        valor,
        forma_pagamento,
        data_pagamento,
        observacao: observacao || null
      })
      await dispatch('fetchMensalidades', state.tipo)
      return { success: true, data: res.data?.data }
    } catch (err) {
      return { success: false, message: mensagemDaApi(err, 'Erro ao registrar pagamento') }
    }
  }
}

export default { namespaced: true, state, getters, mutations, actions }
