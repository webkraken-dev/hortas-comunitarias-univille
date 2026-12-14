<template>
  <div class="mensalidades-list">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h2 class="mb-0">{{ ehCanteirista ? 'Minhas mensalidades' : 'Mensalidades dos canteiristas' }}</h2>
        <small class="text-muted">{{ subtitulo }}</small>
      </div>
      <div class="d-flex flex-wrap align-items-center gap-2">
        <select v-if="!podeGerenciar && listaHortas.length > 1" v-model="filtroHorta" class="form-select filtro" aria-label="Filtrar por horta">
          <option value="">Todas as hortas</option>
          <option v-for="h in listaHortas" :key="h.uuid" :value="h.uuid">{{ h.nome }}</option>
        </select>
        <select v-model="filtroStatus" class="form-select filtro" aria-label="Filtrar por situação">
          <option value="">Todas as situações</option>
          <option value="paga">Pagas</option>
          <option value="pendente">Pendentes</option>
          <option value="atrasada">Atrasadas</option>
          <option value="cancelada">Canceladas</option>
        </select>
        <button v-if="podeGerenciar" class="btn btn-success text-nowrap" @click="abrirNova">
          <i class="fa-solid fa-plus me-1"></i> Nova mensalidade
        </button>
      </div>
    </div>

    <div class="row g-3 mb-4">
      <div :class="colunaResumo">
        <div class="resumo"><span>Em aberto</span><strong>{{ formatarCentavos(totais.aberto) }}</strong></div>
      </div>
      <div :class="colunaResumo">
        <div class="resumo atraso"><span>Em atraso</span><strong>{{ formatarCentavos(totais.atrasado) }}</strong></div>
      </div>
      <div :class="colunaResumo">
        <div class="resumo pago"><span>{{ ehCanteirista ? 'Pago' : 'Recebido pela horta' }}</span><strong>{{ formatarCentavos(totais.pago) }}</strong></div>
      </div>
      <div v-if="!ehCanteirista" :class="colunaResumo">
        <div class="resumo repasse">
          <span>Repasse à associação</span>
          <strong>{{ formatarCentavos(totais.repasse) }}</strong>
          <small v-if="percentualUnico !== null">{{ formatarPercentual(percentualUnico) }} do recebido</small>
        </div>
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
            <th v-if="!ehCanteirista">Canteirista</th>
            <th v-if="mostrarHorta">Horta</th>
            <th class="text-end">Valor</th>
            <th v-if="!ehCanteirista" class="text-end">Repasse à associação</th>
            <th>Vencimento</th>
            <th>Situação</th>
            <th v-if="podeGerenciar"></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="m in filtradas" :key="m.uuid">
            <td v-if="!ehCanteirista">{{ nomeUsuario(m.usuario_uuid) }}</td>
            <td v-if="mostrarHorta">{{ nomeHorta(hortaDaMensalidade(m)) }}</td>
            <td class="text-end">{{ formatarCentavos(m.valor_em_centavos) }}</td>
            <td v-if="!ehCanteirista" class="text-end text-muted">
              {{ formatarCentavos(repasseDe(m)) }}
              <div class="small">{{ formatarPercentual(percentualDaHorta(hortaDaMensalidade(m))) }}</div>
            </td>
            <td>{{ formatarDataISO(m.data_vencimento) }}</td>
            <td>
              <span class="badge" :class="CLASSE_SITUACAO[situacao(m)]">{{ rotuloStatus(m) }}</span>
              <div v-if="situacao(m) === 'paga'" class="small text-muted">
                <template v-if="pagamentoDe(m)">
                  {{ formaDePagamento(pagamentoDe(m).forma_pagamento) }} em {{ formatarDataISO(pagamentoDe(m).data_pagamento) }}
                  <template v-if="Number(pagamentoDe(m).valor) * 100 !== Number(m.valor_em_centavos)">
                    · {{ formatarCentavos(Math.round(Number(pagamentoDe(m).valor) * 100)) }}
                  </template>
                </template>
                <template v-else-if="m.data_pagamento">em {{ formatarDataISO(m.data_pagamento) }}</template>
              </div>
              <div v-if="pagamentoDe(m)?.observacao" class="small text-muted fst-italic">{{ pagamentoDe(m).observacao }}</div>
            </td>
            <td v-if="podeGerenciar" class="text-end text-nowrap">
              <template v-if="emAberto(m)">
                <button class="btn btn-sm btn-outline-success me-1" @click="pagando = m">Registrar pagamento</button>
                <button class="btn btn-sm btn-outline-secondary" :disabled="cancelando === m.uuid" @click="cancelar(m)">
                  {{ cancelando === m.uuid ? '...' : 'Cancelar' }}
                </button>
              </template>
              <button v-else-if="situacao(m) === 'paga' && pagamentoDe(m)" class="btn btn-sm btn-outline-secondary"
                :disabled="estornando === m.uuid" title="Desfaz o pagamento: a mensalidade volta para em aberto e a entrada sai do caixa"
                @click="estornar(m)">
                {{ estornando === m.uuid ? '...' : 'Estornar' }}
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <RegistrarPagamentoModal
      v-if="pagando"
      :mensalidade="pagando"
      :pagador="nomeUsuario(pagando.usuario_uuid)"
      @fechar="pagando = null"
      @salvo="aoPagar"
    >
      <p class="small text-muted mt-3 mb-0">
        Repasse à associação: {{ formatarCentavos(repasseDe(pagando)) }}
        ({{ formatarPercentual(percentualDaHorta(hortaDaMensalidade(pagando))) }} da mensalidade).
      </p>
    </RegistrarPagamentoModal>

    <div v-if="modalNovaAberto" class="modal-backdrop-custom">
      <div class="modal-card">
        <div class="d-flex justify-content-between align-items-center mb-3">
          <h5 class="mb-0">Nova mensalidade</h5>
          <button class="btn-close" aria-label="Fechar" @click="modalNovaAberto = false"></button>
        </div>

        <div v-if="erroForm" class="alert alert-danger">{{ erroForm }}</div>

        <form @submit.prevent="salvarNova">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label" for="nova-canteirista">Canteirista *</label>
              <select id="nova-canteirista" v-model="formNova.usuario_uuid" class="form-select" required>
                <option value="" disabled>{{ canteiristasDaHorta.length ? 'Selecione' : 'Nenhum canteirista na horta' }}</option>
                <option v-for="u in canteiristasDaHorta" :key="u.uuid" :value="u.uuid">{{ u.nome_completo || u.email }}</option>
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
          <p class="small text-muted mt-3 mb-0">
            A mensalidade é criada em aberto (aguardando pagamento).
            <template v-if="formNova.valor > 0">
              Ao receber, {{ formatarCentavos(Math.round(formNova.valor * 100 * percentualDaHorta(minhaHorta))) }}
              ({{ formatarPercentual(percentualDaHorta(minhaHorta)) }}) são repassados à associação.
            </template>
          </p>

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
import pagamentosService from '@/services/pagamentos.service'
import RegistrarPagamentoModal from '@/components/mensalidades/RegistrarPagamentoModal.vue'
import { situacao, STATUS, STATUS_LABEL } from '@/store/modules/mensalidades'
import { podeFazer, dadosDoToken } from '@/utils/permissoes'
import { formatarCentavos, formatarDataISO, indexarPorUuid, listaDaResposta } from '@/utils/format'

const CLASSE_SITUACAO = { paga: 'bg-success', pendente: 'bg-warning text-dark', atrasada: 'bg-danger', cancelada: 'bg-secondary' }

// Mensalidade do canteirista (tabela mensalidades_da_associacao):
//  * a HORTA define o valor, cobra e registra o pagamento (admin de horta);
//  * a ASSOCIAÇÃO acompanha todas as suas hortas e o repasse (admin de associação, só leitura);
//  * o repasse é o percentual da horta (hortas.percentual_taxa_associado), definido pela associação.
export default {
  name: 'MensalidadesList',
  components: { RegistrarPagamentoModal },
  setup() {
    const store = useStore()
    const cargoSlug = computed(() => store.getters['auth/cargoSlug'])
    const podeGerenciar = computed(() => podeFazer(cargoSlug.value, 'mensalidadesCanteiristas', 'criar'))
    const minhaHorta = dadosDoToken().horta_uuid || null
    const ehCanteirista = computed(() => cargoSlug.value === 'canteirista')
    // A associação acompanha várias hortas; horta e canteirista veem só a própria
    const mostrarHorta = computed(() => !podeGerenciar.value && !ehCanteirista.value)
    const colunaResumo = computed(() => (ehCanteirista.value ? 'col-sm-4' : 'col-sm-6 col-lg-3'))
    const subtitulo = computed(() => {
      if (ehCanteirista.value) return 'Suas mensalidades e os pagamentos registrados pela horta.'
      if (podeGerenciar.value) return 'Defina e cobre a mensalidade dos canteiristas da sua horta. Parte do valor recebido é repassada à associação e o pagamento entra no caixa da horta.'
      return 'Cobradas pelas hortas da associação. Acompanhe o que foi recebido e o repasse de cada horta.'
    })

    const filtroStatus = ref('')
    const filtroHorta = ref('')
    const mensagemSucesso = ref('')
    const pagando = ref(null)
    const cancelando = ref(null)
    const estornando = ref(null)

    // Pagamento é sempre de uma mensalidade: forma, data e observação vêm do pagamento ativo dela
    const pagamentos = ref({})
    const carregarPagamentos = async () => {
      try {
        const lista = listaDaResposta(await pagamentosService.getAll())
        pagamentos.value = Object.fromEntries(lista
          .filter(p => p.mensalidade_tipo === 'associacao' && p.mensalidade_uuid)
          .map(p => [p.mensalidade_uuid, p]))
      } catch {
        pagamentos.value = {}
      }
    }
    const pagamentoDe = m => pagamentos.value[m.uuid] || null
    const formaDePagamento = forma => ({ pix: 'PIX', dinheiro: 'Dinheiro' }[forma] || forma || 'Pago')

    const usuarios = ref({})
    const cargos = ref({})
    const hortas = ref({})

    const modalNovaAberto = ref(false)
    const criando = ref(false)
    const erroForm = ref('')
    const formNova = reactive({ usuario_uuid: '', valor: null, data_vencimento: '' })

    const mensalidades = computed(() => store.getters['mensalidades/allMensalidades'])
    const isLoading = computed(() => store.getters['mensalidades/isLoading'])
    const mensagemErro = computed(() => store.state.mensalidades.error)

    const nomeUsuario = uuid => {
      const u = usuarios.value[uuid]
      return u ? (u.nome_completo || u.email) : '—'
    }
    const hortaDaMensalidade = m => usuarios.value[m.usuario_uuid]?.horta_uuid || null
    const nomeHorta = uuid => hortas.value[uuid]?.nome || '—'
    const listaHortas = computed(() =>
      Object.values(hortas.value).sort((a, b) => String(a.nome).localeCompare(String(b.nome), 'pt-BR'))
    )

    // Percentual (0 a 1) que a horta repassa à associação
    const percentualDaHorta = uuid => (Number(hortas.value[uuid]?.percentual_taxa_associado) || 0) / 100
    const formatarPercentual = fracao => `${(fracao * 100).toLocaleString('pt-BR', { maximumFractionDigits: 2 })}%`
    const repasseDe = m => Math.round((Number(m.valor_em_centavos) || 0) * percentualDaHorta(hortaDaMensalidade(m)))
    // Mostra "X% do recebido" quando todas as hortas visíveis usam o mesmo percentual
    const percentualUnico = computed(() => {
      const visiveis = filtroHorta.value ? [filtroHorta.value] : (podeGerenciar.value ? [minhaHorta] : Object.keys(hortas.value))
      const percentuais = [...new Set(visiveis.filter(Boolean).map(percentualDaHorta))]
      return percentuais.length === 1 ? percentuais[0] : null
    })

    const filtradas = computed(() =>
      mensalidades.value
        .filter(m => !filtroStatus.value || situacao(m) === filtroStatus.value)
        .filter(m => !filtroHorta.value || hortaDaMensalidade(m) === filtroHorta.value)
        .slice()
        .sort((a, b) => String(b.data_vencimento).localeCompare(String(a.data_vencimento)))
    )

    const emAberto = m => ['pendente', 'atrasada'].includes(situacao(m))
    const somar = lista => lista.reduce((s, m) => s + (Number(m.valor_em_centavos) || 0), 0)
    const totais = computed(() => {
      const pagas = filtradas.value.filter(m => situacao(m) === 'paga')
      return {
        aberto: somar(filtradas.value.filter(emAberto)),
        atrasado: somar(filtradas.value.filter(m => situacao(m) === 'atrasada')),
        pago: somar(pagas),
        repasse: pagas.reduce((s, m) => s + repasseDe(m), 0)
      }
    })

    const rotuloStatus = m => {
      const status = Number(m.status)
      const rotulo = STATUS_LABEL[status] ?? `Status ${m.status}`
      return status === STATUS.AGUARDANDO && situacao(m) === 'atrasada' ? `${rotulo} (vencida)` : rotulo
    }

    const canteiristasDaHorta = computed(() =>
      Object.values(usuarios.value)
        .filter(u => u.horta_uuid === minhaHorta && cargos.value[u.cargo_uuid]?.slug === 'canteirista')
        .sort((a, b) => nomeUsuario(a.uuid).localeCompare(nomeUsuario(b.uuid), 'pt-BR'))
    )

    const carregarReferencias = async () => {
      // O canteirista não lista usuários nem cargos (a API negaria); ele só vê as próprias mensalidades
      if (ehCanteirista.value) return
      const [resUsuarios, resCargos, resHortas] = await Promise.allSettled([
        api.get('/usuarios'), api.get('/cargos'), api.get('/hortas')
      ])
      if (resUsuarios.status === 'fulfilled') usuarios.value = indexarPorUuid(listaDaResposta(resUsuarios.value))
      if (resCargos.status === 'fulfilled') cargos.value = indexarPorUuid(listaDaResposta(resCargos.value))
      // /hortas devolve já formatado ({ id, nome, percentual_taxa_associado })
      if (resHortas.status === 'fulfilled') {
        hortas.value = indexarPorUuid(listaDaResposta(resHortas.value).map(h => ({
          ...h, uuid: h.uuid || h.id, nome: h.nome || h.nome_da_horta
        })))
      }
    }

    const abrirNova = () => {
      Object.assign(formNova, { usuario_uuid: '', valor: null, data_vencimento: '' })
      erroForm.value = ''
      modalNovaAberto.value = true
    }

    const salvarNova = async () => {
      criando.value = true
      erroForm.value = ''
      const result = await store.dispatch('mensalidades/createMensalidade', {
        usuario_uuid: formNova.usuario_uuid,
        valor_em_centavos: Math.round(Number(formNova.valor) * 100),
        data_vencimento: formNova.data_vencimento
      })
      criando.value = false
      if (result.success) {
        modalNovaAberto.value = false
        mensagemSucesso.value = `Mensalidade lançada para ${nomeUsuario(formNova.usuario_uuid)}.`
      } else {
        erroForm.value = result.message
      }
    }

    const aoPagar = ({ valorEmCentavos }) => {
      mensagemSucesso.value = `Pagamento de ${formatarCentavos(valorEmCentavos)} registrado para ${nomeUsuario(pagando.value.usuario_uuid)}.`
      pagando.value = null
      carregarPagamentos()
    }

    const estornar = async m => {
      const pagamento = pagamentoDe(m)
      if (!pagamento) return
      if (!confirm(`Estornar o pagamento de ${nomeUsuario(m.usuario_uuid)} (${formatarCentavos(Math.round(Number(pagamento.valor) * 100))})? A mensalidade volta para em aberto e a entrada sai do caixa da horta.`)) return
      mensagemSucesso.value = ''
      estornando.value = m.uuid
      const result = await store.dispatch('mensalidades/estornarPagamento', pagamento)
      estornando.value = null
      if (result.success) {
        mensagemSucesso.value = `Pagamento de ${nomeUsuario(m.usuario_uuid)} estornado.`
        carregarPagamentos()
      } else {
        store.commit('mensalidades/SET_ERROR', result.message)
      }
    }

    const cancelar = async m => {
      if (!confirm(`Cancelar a mensalidade de ${nomeUsuario(m.usuario_uuid)} com vencimento em ${formatarDataISO(m.data_vencimento)}?`)) return
      mensagemSucesso.value = ''
      cancelando.value = m.uuid
      const result = await store.dispatch('mensalidades/cancelarMensalidade', m)
      cancelando.value = null
      if (!result.success) store.commit('mensalidades/SET_ERROR', result.message)
    }

    onMounted(() => {
      store.dispatch('mensalidades/fetchMensalidades', 'canteirista')
      carregarReferencias()
      carregarPagamentos()
    })

    return {
      CLASSE_SITUACAO,
      podeGerenciar, minhaHorta, ehCanteirista, mostrarHorta, colunaResumo, subtitulo,
      pagamentoDe, formaDePagamento, estornando, estornar,
      filtroStatus, filtroHorta, isLoading, mensagemErro, mensagemSucesso,
      filtradas, totais, percentualUnico, situacao, emAberto, rotuloStatus,
      nomeUsuario, nomeHorta, hortaDaMensalidade, listaHortas, percentualDaHorta, repasseDe,
      canteiristasDaHorta,
      formatarCentavos, formatarDataISO, formatarPercentual,
      pagando, aoPagar, cancelando, cancelar,
      modalNovaAberto, criando, erroForm, formNova, abrirNova, salvarNova
    }
  }
}
</script>

<style scoped>
.mensalidades-list {
  padding: 20px;
}

.filtro {
  width: auto;
}

.resumo {
  height: 100%;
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

.resumo small {
  color: var(--gg-texto-suave);
  font-size: 12px;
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
