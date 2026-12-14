<template>
  <div class="modal d-block" tabindex="-1" role="dialog" aria-labelledby="titulo-modal-pagamento" @click.self="fechar">
    <div class="modal-dialog modal-dialog-centered">
      <form class="modal-content" @submit.prevent="salvar">
        <div class="modal-header">
          <h5 id="titulo-modal-pagamento" class="modal-title">Registrar pagamento</h5>
          <button type="button" class="btn-close" aria-label="Fechar" @click="fechar"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted small mb-3">
            {{ pagador }} · vencimento {{ formatarDataISO(mensalidade.data_vencimento) }} ·
            {{ formatarCentavos(mensalidade.valor_em_centavos) }}
          </p>

          <div v-if="erro" class="alert alert-danger py-2">{{ erro }}</div>

          <div class="mb-3">
            <label for="pg-valor" class="form-label">Valor (R$)</label>
            <input id="pg-valor" v-model.number="form.valor" type="number" min="0.01" step="0.01" class="form-control" required />
          </div>
          <div class="mb-3">
            <label for="pg-data" class="form-label">Data do pagamento</label>
            <input id="pg-data" v-model="form.data_pagamento" type="date" :max="hoje" class="form-control" required />
          </div>
          <div class="mb-3">
            <label for="pg-forma" class="form-label">Forma de pagamento</label>
            <select id="pg-forma" v-model="form.forma_pagamento" class="form-select" required>
              <option value="pix">PIX</option>
              <option value="dinheiro">Dinheiro</option>
            </select>
          </div>
          <div>
            <label for="pg-observacao" class="form-label">Observação</label>
            <textarea id="pg-observacao" v-model="form.observacao" class="form-control" rows="2" maxlength="500"></textarea>
          </div>
          <slot />
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" :disabled="salvando" @click="fechar">Cancelar</button>
          <button type="submit" class="btn btn-success" :disabled="salvando">
            {{ salvando ? 'Salvando...' : 'Registrar pagamento' }}
          </button>
        </div>
      </form>
    </div>
  </div>
  <div class="modal-backdrop show"></div>
</template>

<script>
import { reactive, ref } from 'vue'
import { useStore } from 'vuex'
import { hojeISO } from '@/store/modules/mensalidades'
import { formatarCentavos, formatarDataISO } from '@/utils/format'

// Lança o pagamento de uma mensalidade em aberto (store mensalidades/registrarPagamento).
// Serve às duas cobranças: a da plataforma e a dos canteiristas; o tipo vem do store.
export default {
  name: 'RegistrarPagamentoModal',
  props: {
    mensalidade: { type: Object, required: true },
    pagador: { type: String, default: '' }
  },
  emits: ['fechar', 'salvo'],
  setup(props, { emit }) {
    const store = useStore()
    const hoje = hojeISO()
    const salvando = ref(false)
    const erro = ref('')
    const form = reactive({
      valor: Number(props.mensalidade.valor_em_centavos || 0) / 100,
      data_pagamento: hoje,
      forma_pagamento: 'pix',
      observacao: ''
    })

    const fechar = () => {
      if (!salvando.value) emit('fechar')
    }

    const salvar = async () => {
      erro.value = ''
      salvando.value = true
      const result = await store.dispatch('mensalidades/registrarPagamento', { mensalidade: props.mensalidade, ...form })
      salvando.value = false
      if (!result.success) {
        erro.value = result.message
        return
      }
      emit('salvo', { valorEmCentavos: Math.round(form.valor * 100) })
    }

    return { hoje, form, salvando, erro, fechar, salvar, formatarCentavos, formatarDataISO }
  }
}
</script>
