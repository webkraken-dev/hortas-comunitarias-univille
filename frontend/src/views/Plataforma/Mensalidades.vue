<template>
  <div class="plataforma-mensalidades">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h2 class="mb-0">Mensalidades das associações</h2>
        <small class="text-muted">O que cada associação paga à plataforma, conforme o plano contratado</small>
      </div>
      <div class="d-flex flex-wrap align-items-center gap-2">
        <select v-model="filtroAssociacao" class="form-select filtro" aria-label="Filtrar por associação">
          <option value="">Todas as associações</option>
          <option v-for="a in listaAssociacoes" :key="a.uuid" :value="a.uuid">{{ a.nome }}</option>
        </select>
        <select v-model="filtroStatus" class="form-select filtro" aria-label="Filtrar por situação">
          <option value="">Todas as situações</option>
          <option value="paga">Pagas</option>
          <option value="pendente">Pendentes</option>
          <option value="atrasada">Atrasadas</option>
          <option value="cancelada">Canceladas</option>
        </select>
        <button class="btn btn-success text-nowrap" @click="abrirNova">
          <i class="fa-solid fa-plus me-1"></i> Nova mensalidade
        </button>
      </div>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-sm-4">
        <div class="resumo"><span>Em aberto</span><strong>{{ formatarCentavos(totais.aberto) }}</strong></div>
      </div>
      <div class="col-sm-4">
        <div class="resumo atraso"><span>Em atraso</span><strong>{{ formatarCentavos(totais.atrasado) }}</strong></div>
      </div>
      <div class="col-sm-4">
        <div class="resumo pago"><span>Recebido</span><strong>{{ formatarCentavos(totais.pago) }}</strong></div>
      </div>
    </div>

    <div v-if="mensagemErro" class="alert alert-danger">{{ mensagemErro }}</div>
    <div v-if="mensagemSucesso" class="alert alert-success">{{ mensagemSucesso }}</div>

    <div v-if="isLoading" class="text-center my-4">
      <div class="spinner-border text-success" role="status"></div>
    </div>

    <div v-else-if="filtradas.length === 0" class="text-muted text-center my-4">
      Nenhuma mensalidade encontrada.
    </div>

    <div v-else class="table-responsive">
      <table class="table table-hover align-middle">
        <thead class="table-light">
          <tr>
            <th>Associação</th>
            <th>Plano</th>
            <th class="text-end">Valor</th>
            <th>Vencimento</th>
            <th>Situação</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in filtradas" :key="m.uuid">
            <td>
              <strong>{{ nomeAssociacaoDaMensalidade(m) }}</strong>
              <div class="small text-muted">{{ nomeUsuario(m.usuario_uuid) }}</div>
            </td>
            <td>{{ nomePlano(m.plano_uuid) }}</td>
            <td class="text-end">{{ formatarCentavos(m.valor_em_centavos) }}</td>
            <td>{{ formatarDataISO(m.data_vencimento) }}</td>
            <td>
              <span class="badge" :class="CLASSE_SITUACAO[situacao(m)]">{{ rotuloStatus(m) }}</span>
              <div v-if="m.data_pagamento" class="small text-muted">em {{ formatarDataISO(m.data_pagamento) }}</div>
            </td>
            <td class="text-end text-nowrap">
              <template v-if="emAberto(m)">
                <button class="btn btn-sm btn-outline-success me-1" @click="pagando = m">Registrar pagamento</button>
                <button class="btn btn-sm btn-outline-secondary" :disabled="cancelando === m.uuid" @click="cancelar(m)">
                  {{ cancelando === m.uuid ? '...' : 'Cancelar' }}
                </button>
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <RegistrarPagamentoModal
      v-if="pagando"
      :mensalidade="pagando"
      :pagador="nomeAssociacaoDaMensalidade(pagando)"
      @fechar="pagando = null"
      @salvo="aoPagar"
    />

    <div v-if="modalNovaAberto" class="modal-backdrop-custom">
      <div class="modal-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="mb-0">Nova mensalidade da plataforma</h5>
          <button class="btn-close" aria-label="Fechar" @click="modalNovaAberto = false"></button>
        </div>

        <div v-if="erroForm" class="alert alert-danger">{{ erroForm }}</div>

        <form @submit.prevent="salvarNova">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label" for="nova-associacao">Associação *</label>
              <select id="nova-associacao" v-model="formNova.associacao_uuid" class="form-select" required @change="escolherResponsavel">
                <option value="" disabled>Selecione</option>
                <option v-for="a in listaAssociacoes" :key="a.uuid" :value="a.uuid">{{ a.nome }}</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label" for="nova-responsavel">Responsável pela cobrança *</label>
              <select id="nova-responsavel" v-model="formNova.usuario_uuid" class="form-select" required :disabled="!formNova.associacao_uuid">
                <option value="" disabled>{{ responsaveisDaAssociacao.length ? 'Selecione' : 'Associação sem administrador cadastrado' }}</option>
                <option v-for="u in responsaveisDaAssociacao" :key="u.uuid" :value="u.uuid">{{ nomeUsuario(u.uuid) }}</option>
              </select>
              <small class="text-muted">Administrador da associação que recebe a cobrança.</small>
            </div>
            <div class="col-12">
              <label class="form-label" for="nova-plano">Plano *</label>
              <select id="nova-plano" v-model="formNova.plano_uuid" class="form-select" required @change="aplicarValorDoPlano">
                <option value="" disabled>Selecione</option>
                <option v-for="p in listaPlanos" :key="p.uuid" :value="p.uuid">
                  {{ p.nome }} ({{ formatarCentavos(p.valor_em_centavos) }})
                </option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label" for="nova-valor">Valor (R$) *</label>
              <input id="nova-valor" v-model.number="formNova.valor" type="number" min="0.01" step="0.01" class="form-control" required />
            </div>
            <div class="col-md-6">
              <label class="form-label" for="nova-vencimento">Vencimento *</label>
              <input id="nova-vencimento" v-model="formNova.data_vencimento" type="date" class="form-control" required />
            </div>
          </div>
          <p class="small text-muted mt-3 mb-0">A mensalidade é criada em aberto (aguardando pagamento).</p>

          <div class="d-flex justify-content-end gap-2 mt-4">
            <button type="button" class="btn btn-outline-secondary" @click="modalNovaAberto = false">Cancelar</button>
            <button type="submit" class="btn btn-success" :disabled="criando">{{ criando ? 'Salvando...' : 'Salvar' }}</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</template>

<script>
import { ref, reactive, computed, onMounted } from 'vue'
import { useStore } from 'vuex'
import api from '@/services/api'
import RegistrarPagamentoModal from '@/components/mensalidades/RegistrarPagamentoModal.vue'
import { situacao, STATUS, STATUS_LABEL } from '@/store/modules/mensalidades'
import { formatarCentavos, formatarDataISO, indexarPorUuid, listaDaResposta } from '@/utils/format'

const CLASSE_SITUACAO = { paga: 'bg-success', pendente: 'bg-warning text-dark', atrasada: 'bg-danger', cancelada: 'bg-secondary' }

// Cobrança da plataforma: cada associação paga à plataforma o valor do seu plano.
// Só o administrador da plataforma abre esta tela (router: roles PLATAFORMA).
export default {
  name: 'PlataformaMensalidades',
  components: { RegistrarPagamentoModal },
  setup() {
    const store = useStore()
    const filtroStatus = ref('')
    const filtroAssociacao = ref('')
    const mensagemSucesso = ref('')
    const pagando = ref(null)
    const cancelando = ref(null)

    const usuarios = ref({})
    const planos = ref({})
    const cargos = ref({})
    const associacoes = ref({})

    const modalNovaAberto = ref(false)
    const criando = ref(false)
    const erroForm = ref('')
    const formNova = reactive({ associacao_uuid: '', usuario_uuid: '', plano_uuid: '', valor: null, data_vencimento: '' })

    const mensalidades = computed(() => store.getters['mensalidades/allMensalidades'])
    const isLoading = computed(() => store.getters['mensalidades/isLoading'])
    const mensagemErro = computed(() => store.state.mensalidades.error)

    const associacaoDaMensalidade = m => usuarios.value[m.usuario_uuid]?.associacao_uuid || null
    const nomeAssociacao = uuid => associacoes.value[uuid]?.nome || '—'
    const nomeAssociacaoDaMensalidade = m => nomeAssociacao(associacaoDaMensalidade(m))
    const nomeUsuario = uuid => {
      const u = usuarios.value[uuid]
      return u ? (u.nome_completo || u.email) : '—'
    }
    const nomePlano = uuid => planos.value[uuid]?.nome || '—'

    const listaAssociacoes = computed(() =>
      Object.values(associacoes.value).sort((a, b) => String(a.nome).localeCompare(String(b.nome), 'pt-BR'))
    )
    const listaPlanos = computed(() => Object.values(planos.value).filter(p => !Number(p.excluido)))

    const filtradas = computed(() =>
      mensalidades.value
        .filter(m => !filtroStatus.value || situacao(m) === filtroStatus.value)
        .filter(m => !filtroAssociacao.value || associacaoDaMensalidade(m) === filtroAssociacao.value)
        .slice()
        .sort((a, b) => String(b.data_vencimento).localeCompare(String(a.data_vencimento)))
    )

    const emAberto = m => ['pendente', 'atrasada'].includes(situacao(m))
    const somar = lista => lista.reduce((s, m) => s + (Number(m.valor_em_centavos) || 0), 0)
    const totais = computed(() => ({
      aberto: somar(filtradas.value.filter(emAberto)),
      atrasado: somar(filtradas.value.filter(m => situacao(m) === 'atrasada')),
      pago: somar(filtradas.value.filter(m => situacao(m) === 'paga'))
    }))

    const rotuloStatus = m => {
      const status = Number(m.status)
      const rotulo = STATUS_LABEL[status] ?? `Status ${m.status}`
      return status === STATUS.AGUARDANDO && situacao(m) === 'atrasada' ? `${rotulo} (vencida)` : rotulo
    }

    // Quem responde pela associação perante a plataforma é o administrador da associação
    const responsaveisDaAssociacao = computed(() =>
      Object.values(usuarios.value).filter(u =>
        u.associacao_uuid === formNova.associacao_uuid &&
        cargos.value[u.cargo_uuid]?.slug === 'admin_associacao_geral'
      )
    )

    const carregarReferencias = async () => {
      const [resUsuarios, resPlanos, resCargos, resAssociacoes] = await Promise.allSettled([
        api.get('/usuarios'), api.get('/planos'), api.get('/cargos'), api.get('/associacoes')
      ])
      if (resUsuarios.status === 'fulfilled') usuarios.value = indexarPorUuid(listaDaResposta(resUsuarios.value))
      if (resPlanos.status === 'fulfilled') planos.value = indexarPorUuid(listaDaResposta(resPlanos.value))
      if (resCargos.status === 'fulfilled') cargos.value = indexarPorUuid(listaDaResposta(resCargos.value))
      // /associacoes devolve já formatado ({ id, nome })
      if (resAssociacoes.status === 'fulfilled') {
        associacoes.value = indexarPorUuid(listaDaResposta(resAssociacoes.value).map(a => ({
          ...a,
          uuid: a.uuid || a.id,
          nome: a.nome || a.nome_fantasia || a.razao_social
        })))
      }
    }

    const abrirNova = () => {
      Object.assign(formNova, { associacao_uuid: filtroAssociacao.value, usuario_uuid: '', plano_uuid: '', valor: null, data_vencimento: '' })
      escolherResponsavel()
      erroForm.value = ''
      modalNovaAberto.value = true
    }

    // Se a associação tem um único administrador, já vem selecionado
    const escolherResponsavel = () => {
      formNova.usuario_uuid = responsaveisDaAssociacao.value.length === 1 ? responsaveisDaAssociacao.value[0].uuid : ''
    }

    const aplicarValorDoPlano = () => {
      const plano = planos.value[formNova.plano_uuid]
      if (plano) formNova.valor = Number(plano.valor_em_centavos) / 100
    }

    const salvarNova = async () => {
      criando.value = true
      erroForm.value = ''
      const result = await store.dispatch('mensalidades/createMensalidade', {
        usuario_uuid: formNova.usuario_uuid,
        plano_uuid: formNova.plano_uuid,
        valor_em_centavos: Math.round(Number(formNova.valor) * 100),
        data_vencimento: formNova.data_vencimento
      })
      criando.value = false
      if (result.success) {
        modalNovaAberto.value = false
        mensagemSucesso.value = `Mensalidade lançada para ${nomeAssociacao(formNova.associacao_uuid)}.`
      } else {
        erroForm.value = result.message
      }
    }

    const aoPagar = ({ valorEmCentavos }) => {
      mensagemSucesso.value = `Pagamento de ${formatarCentavos(valorEmCentavos)} registrado para ${nomeAssociacaoDaMensalidade(pagando.value)}.`
      pagando.value = null
    }

    const cancelar = async m => {
      if (!confirm(`Cancelar a mensalidade de ${nomeAssociacaoDaMensalidade(m)} com vencimento em ${formatarDataISO(m.data_vencimento)}?`)) return
      mensagemSucesso.value = ''
      cancelando.value = m.uuid
      const result = await store.dispatch('mensalidades/cancelarMensalidade', m)
      cancelando.value = null
      if (!result.success) store.commit('mensalidades/SET_ERROR', result.message)
    }

    onMounted(() => {
      store.dispatch('mensalidades/fetchMensalidades', 'plataforma')
      carregarReferencias()
    })

    return {
      CLASSE_SITUACAO,
      filtroStatus, filtroAssociacao, isLoading, mensagemErro, mensagemSucesso,
      filtradas, totais, situacao, emAberto, rotuloStatus,
      nomeUsuario, nomePlano, nomeAssociacaoDaMensalidade,
      listaAssociacoes, listaPlanos, responsaveisDaAssociacao,
      formatarCentavos, formatarDataISO,
      pagando, aoPagar, cancelando, cancelar,
      modalNovaAberto, criando, erroForm, formNova, abrirNova, escolherResponsavel, aplicarValorDoPlano, salvarNova
    }
  }
}
</script>

<style scoped>
.plataforma-mensalidades {
  padding: 20px;
}

.filtro {
  width: auto;
}

.resumo {
  background: var(--gg-superficie);
  border: 1px solid var(--gg-borda);
  border-radius: var(--gg-raio, 12px);
  padding: 14px 16px;
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.resumo span {
  font-size: 12px;
  color: var(--gg-texto-suave);
  text-transform: uppercase;
  letter-spacing: 0.04em;
  font-weight: 700;
}

.resumo strong {
  font-size: 20px;
  color: var(--gg-texto);
}

.resumo.atraso strong {
  color: var(--gg-vermelho, #dc3545);
}

.resumo.pago strong {
  color: var(--gg-marca);
}

.modal-backdrop-custom {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1050;
}

.modal-card {
  background: var(--gg-superficie);
  width: min(640px, 95vw);
  max-height: 90vh;
  overflow: auto;
  border-radius: 12px;
  padding: 24px;
}
</style>
