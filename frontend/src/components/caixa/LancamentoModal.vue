<template>
  <div class="modal-backdrop-custom" @click.self="$emit('fechar')">
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="lanc-titulo">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 id="lanc-titulo" class="mb-0">{{ lancamento ? 'Editar lançamento' : 'Novo lançamento' }}</h5>
        <button class="btn-close" aria-label="Fechar" @click="$emit('fechar')"></button>
      </div>

      <div v-if="erro" class="alert alert-danger">{{ erro }}</div>

      <form @submit.prevent="salvar">
        <div class="tipo-toggle mb-3" role="radiogroup" aria-label="Tipo do lançamento">
          <button type="button" class="btn" :class="form.tipo === TIPO.ENTRADA ? 'btn-success' : 'btn-outline-success'"
            role="radio" :aria-checked="form.tipo === TIPO.ENTRADA" @click="mudarTipo(TIPO.ENTRADA)">
            <i class="fa-solid fa-arrow-down me-1"></i> Entrada
          </button>
          <button type="button" class="btn" :class="form.tipo === TIPO.SAIDA ? 'btn-danger' : 'btn-outline-danger'"
            role="radio" :aria-checked="form.tipo === TIPO.SAIDA" @click="mudarTipo(TIPO.SAIDA)">
            <i class="fa-solid fa-arrow-up me-1"></i> Saída
          </button>
        </div>

        <div class="row g-3">
          <div class="col-12">
            <label class="form-label" for="lanc-descricao">Descrição *</label>
            <input id="lanc-descricao" v-model.trim="form.descricao_do_lancamento" type="text" class="form-control"
              :placeholder="form.tipo === TIPO.ENTRADA ? 'Ex.: Doação da padaria do bairro' : 'Ex.: Compra de mangueiras'" required />
          </div>
          <div class="col-md-6">
            <label class="form-label" for="lanc-valor">Valor (R$) *</label>
            <input id="lanc-valor" v-model.number="form.valor" type="number" min="0.01" step="0.01" class="form-control" required />
          </div>
          <div class="col-md-6">
            <label class="form-label" for="lanc-data">Data *</label>
            <input id="lanc-data" v-model="form.data_do_lancamento" type="date" class="form-control" required />
          </div>
          <div class="col-12">
            <label class="form-label" for="lanc-categoria">Categoria</label>
            <select id="lanc-categoria" v-model="form.categoria_uuid" class="form-select">
              <option value="">Sem categoria</option>
              <option v-for="c in categoriasDoTipo" :key="c.uuid" :value="c.uuid">{{ c.nome }}</option>
            </select>
            <div v-if="!categoriasDoTipo.length" class="form-text">
              Nenhuma categoria de {{ form.tipo === TIPO.ENTRADA ? 'entrada' : 'saída' }} cadastrada. Use "Categorias" para criar.
            </div>
          </div>
          <div class="col-12">
            <label class="form-label" for="lanc-anexo">Link do comprovante</label>
            <input id="lanc-anexo" v-model.trim="form.url_anexo" type="url" class="form-control" placeholder="https://..." />
          </div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-4">
          <button type="button" class="btn btn-outline-secondary" @click="$emit('fechar')">Cancelar</button>
          <button type="submit" class="btn btn-success" :disabled="salvando">{{ salvando ? 'Salvando...' : 'Salvar' }}</button>
        </div>
      </form>
    </div>
  </div>
</template>

<script>
import { reactive, ref, computed } from 'vue'
import caixaService, { TIPO, TIPO_CATEGORIA } from '@/services/caixa.service'

const hojeISO = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

export default {
  name: 'LancamentoModal',
  props: {
    escopo: { type: String, required: true },
    categorias: { type: Array, default: () => [] },
    lancamento: { type: Object, default: null },
    tipoInicial: { type: Number, default: TIPO.ENTRADA }
  },
  emits: ['fechar', 'salvo'],
  setup(props, { emit }) {
    // O modal é montado de novo a cada abertura (v-if): o formulário parte do lançamento recebido
    const form = reactive({
      tipo: props.lancamento ? Number(props.lancamento.tipo) : props.tipoInicial,
      descricao_do_lancamento: props.lancamento?.descricao_do_lancamento || '',
      valor: props.lancamento ? Number(props.lancamento.valor_em_centavos) / 100 : null,
      data_do_lancamento: props.lancamento ? String(props.lancamento.data_do_lancamento).substring(0, 10) : hojeISO(),
      categoria_uuid: props.lancamento?.categoria_uuid || '',
      url_anexo: props.lancamento?.url_anexo || ''
    })
    const salvando = ref(false)
    const erro = ref('')

    const combina = (categoria, tipo) => {
      const t = Number(categoria.tipo)
      return t === TIPO_CATEGORIA.AMBOS || t === tipo
    }
    const categoriasDoTipo = computed(() =>
      props.categorias.filter(c => combina(c, form.tipo))
        .sort((a, b) => String(a.nome).localeCompare(String(b.nome), 'pt-BR'))
    )

    const mudarTipo = tipo => {
      form.tipo = tipo
      const atual = props.categorias.find(c => c.uuid === form.categoria_uuid)
      if (atual && !combina(atual, tipo)) form.categoria_uuid = ''
    }

    const salvar = async () => {
      erro.value = ''
      const valorEmCentavos = Math.round(Number(form.valor) * 100)
      if (!(valorEmCentavos > 0)) {
        erro.value = 'Informe um valor maior que zero.'
        return
      }
      const dados = {
        tipo: form.tipo,
        descricao_do_lancamento: form.descricao_do_lancamento,
        valor_em_centavos: valorEmCentavos,
        data_do_lancamento: form.data_do_lancamento,
        categoria_uuid: form.categoria_uuid || null,
        url_anexo: form.url_anexo || null
      }
      salvando.value = true
      try {
        const resposta = props.lancamento
          ? await caixaService.atualizar(props.escopo, props.lancamento.uuid, dados)
          : await caixaService.criar(props.escopo, dados)
        emit('salvo', resposta.data)
      } catch (e) {
        const corpo = e.response?.data || {}
        erro.value = corpo.error || corpo.message || 'Não foi possível salvar o lançamento.'
      } finally {
        salvando.value = false
      }
    }

    return { TIPO, form, salvando, erro, categoriasDoTipo, mudarTipo, salvar }
  }
}
</script>

<style scoped>
.tipo-toggle {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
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
  width: min(560px, 95vw);
  max-height: 90vh;
  overflow: auto;
  border-radius: 12px;
  padding: 24px;
}
</style>
