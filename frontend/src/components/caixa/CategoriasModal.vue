<template>
  <div class="modal-backdrop-custom" @click.self="$emit('fechar')">
    <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="cat-titulo">
      <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 id="cat-titulo" class="mb-0">Categorias do caixa</h5>
        <button class="btn-close" aria-label="Fechar" @click="$emit('fechar')"></button>
      </div>

      <div v-if="erro" class="alert alert-danger">{{ erro }}</div>

      <div v-if="faltandoSugeridas.length" class="sugestao mb-3">
        <div class="small">
          Sugestões ainda não cadastradas: <strong>{{ faltandoSugeridas.map(c => c.nome).join(', ') }}</strong>.
        </div>
        <button class="btn btn-sm btn-outline-success text-nowrap" :disabled="ocupado" @click="adicionarSugeridas">
          Adicionar sugestões
        </button>
      </div>

      <div class="row g-3">
        <div v-for="grupo in grupos" :key="grupo.tipo" class="col-md-6">
          <h6 class="grupo-titulo" :class="grupo.classe">{{ grupo.titulo }}</h6>
          <ul class="list-unstyled mb-0">
            <li v-for="c in grupo.itens" :key="c.uuid" class="cat-item">
              <span class="cor" :style="{ background: c.cor || '#9E9E9E' }"></span>
              <span class="flex-grow-1">{{ c.nome }}<small v-if="Number(c.tipo) === TIPO_CATEGORIA.AMBOS" class="text-muted"> (entrada e saída)</small></span>
              <button class="btn btn-sm btn-link text-danger p-0" :disabled="ocupado" :aria-label="`Excluir categoria ${c.nome}`" @click="excluir(c)">
                <i class="fa-regular fa-trash-can"></i>
              </button>
            </li>
            <li v-if="!grupo.itens.length" class="text-muted small">Nenhuma categoria.</li>
          </ul>
        </div>
      </div>

      <form class="nova mt-4" @submit.prevent="criar">
        <h6 class="mb-2">Nova categoria</h6>
        <div class="row g-2 align-items-end">
          <div class="col-sm-5">
            <label class="form-label small" for="cat-nome">Nome *</label>
            <input id="cat-nome" v-model.trim="form.nome" class="form-control" maxlength="100" required />
          </div>
          <div class="col-sm-4">
            <label class="form-label small" for="cat-tipo">Tipo *</label>
            <select id="cat-tipo" v-model.number="form.tipo" class="form-select">
              <option :value="TIPO_CATEGORIA.RECEITA">Entrada</option>
              <option :value="TIPO_CATEGORIA.DESPESA">Saída</option>
              <option :value="TIPO_CATEGORIA.AMBOS">Entrada e saída</option>
            </select>
          </div>
          <div class="col-4 col-sm-1">
            <label class="form-label small" for="cat-cor">Cor</label>
            <input id="cat-cor" v-model="form.cor" type="color" class="form-control form-control-color w-100" />
          </div>
          <div class="col-8 col-sm-2">
            <button type="submit" class="btn btn-success w-100" :disabled="ocupado">Adicionar</button>
          </div>
        </div>
      </form>
    </div>
  </div>
</template>

<script>
import { reactive, ref, computed } from 'vue'
import caixaService, { TIPO_CATEGORIA, CATEGORIAS_SUGERIDAS } from '@/services/caixa.service'
import { dadosDoToken } from '@/utils/permissoes'

const normalizar = texto => String(texto || '').trim().toLocaleLowerCase('pt-BR')

export default {
  name: 'CategoriasModal',
  props: {
    escopo: { type: String, required: true },
    categorias: { type: Array, default: () => [] }
  },
  emits: ['fechar', 'alterado'],
  setup(props, { emit }) {
    const form = reactive({ nome: '', tipo: TIPO_CATEGORIA.RECEITA, cor: '#2E7D32' })
    const ocupado = ref(false)
    const erro = ref('')

    const grupos = computed(() => {
      const ordenar = lista => lista.slice().sort((a, b) => String(a.nome).localeCompare(String(b.nome), 'pt-BR'))
      const tipo = c => Number(c.tipo)
      return [
        { tipo: 'entrada', titulo: 'Entradas', classe: 'text-success', itens: ordenar(props.categorias.filter(c => tipo(c) !== TIPO_CATEGORIA.DESPESA)) },
        { tipo: 'saida', titulo: 'Saídas', classe: 'text-danger', itens: ordenar(props.categorias.filter(c => tipo(c) !== TIPO_CATEGORIA.RECEITA)) }
      ]
    })

    const faltandoSugeridas = computed(() => {
      const existentes = new Set(props.categorias.map(c => normalizar(c.nome)))
      return (CATEGORIAS_SUGERIDAS[props.escopo] || []).filter(c => !existentes.has(normalizar(c.nome)))
    })

    // A categoria pertence à horta OU à associação do usuário logado
    const dono = () => {
      const token = dadosDoToken()
      return props.escopo === 'horta' ? { horta_uuid: token.horta_uuid } : { associacao_uuid: token.associacao_uuid }
    }

    const mensagemDe = (e, padrao) => {
      const corpo = e.response?.data || {}
      return corpo.error || corpo.message || padrao
    }

    const executar = async (acao, padrao) => {
      ocupado.value = true
      erro.value = ''
      try {
        await acao()
        emit('alterado')
        return true
      } catch (e) {
        erro.value = mensagemDe(e, padrao)
        return false
      } finally {
        ocupado.value = false
      }
    }

    const criar = async () => {
      if (props.categorias.some(c => normalizar(c.nome) === normalizar(form.nome))) {
        erro.value = 'Já existe uma categoria com esse nome.'
        return
      }
      const ok = await executar(
        () => caixaService.criarCategoria({ nome: form.nome, descricao: null, icone: null, tipo: form.tipo, cor: form.cor.toUpperCase(), ...dono() }),
        'Não foi possível criar a categoria.'
      )
      if (ok) form.nome = ''
    }

    const adicionarSugeridas = () => executar(
      async () => {
        for (const c of faltandoSugeridas.value) {
          await caixaService.criarCategoria({ descricao: null, icone: null, ...c, ...dono() })
        }
      },
      'Não foi possível criar as categorias sugeridas.'
    )

    const excluir = c => executar(() => caixaService.excluirCategoria(c.uuid), 'Não foi possível excluir a categoria.')

    return { TIPO_CATEGORIA, form, ocupado, erro, grupos, faltandoSugeridas, criar, adicionarSugeridas, excluir }
  }
}
</script>

<style scoped>
.sugestao {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  background: var(--gg-verde-fundo, #e8f5e9);
  border: 1px solid var(--gg-verde-borda, #c8e6c9);
  border-radius: 8px;
  padding: 10px 12px;
}

.grupo-titulo {
  font-size: 12px;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  font-weight: 700;
}

.cat-item {
  display: flex;
  align-items: center;
  gap: 8px;
  padding: 6px 0;
  border-bottom: 1px solid var(--gg-borda);
}

.cor {
  width: 12px;
  height: 12px;
  border-radius: 50%;
  flex-shrink: 0;
}

.nova {
  border-top: 1px solid var(--gg-borda);
  padding-top: 16px;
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
  width: min(720px, 95vw);
  max-height: 90vh;
  overflow: auto;
  border-radius: 12px;
  padding: 24px;
}
</style>
