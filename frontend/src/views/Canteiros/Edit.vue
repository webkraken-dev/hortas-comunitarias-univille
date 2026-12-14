<template>
  <div class="container mt-4">
    <div class="row">
      <div class="col-md-8 mx-auto">
        <div class="card shadow">
          <div class="card-body">
            <h2 class="mb-4">Editar Canteiro</h2>

            <div v-if="errorMessage" class="alert alert-danger">
              {{ errorMessage }}
            </div>

            <form v-if="form" @submit.prevent="handleSubmit">
              <div class="mb-3">
                <label class="form-label" for="canteiro-numero">Número Identificador</label>
                <input id="canteiro-numero" v-model="form.numero_identificador" class="form-control" />
              </div>

              <div class="mb-3">
                <label class="form-label" for="canteiro-tamanho">Tamanho (m²)</label>
                <input id="canteiro-tamanho" v-model="form.tamanho_m2" type="number" step="0.01" min="0" class="form-control" />
              </div>

              <div class="mb-3">
                <label class="form-label" for="canteiro-localizacao">Localização</label>
                <input id="canteiro-localizacao" v-model="form.localizacao" class="form-control" />
              </div>

              <fieldset class="border rounded p-3 mb-3">
                <legend class="float-none w-auto px-2 fs-6 mb-0">Canteirista</legend>
                <div class="row g-3">
                  <div class="col-md-7">
                    <label class="form-label" for="canteiro-canteirista">Canteirista responsável</label>
                    <select id="canteiro-canteirista" v-model="form.canteirista_uuid" class="form-select">
                      <option value="">Nenhum (canteiro livre)</option>
                      <option v-for="c in canteiristasDisponiveis" :key="c.id" :value="c.id">
                        {{ c.usuario?.nome_completo || c.nome || 'Sem nome' }}
                      </option>
                    </select>
                  </div>
                  <div class="col-md-5">
                    <label class="form-label" for="canteiro-assumiu">Assumiu o canteiro em</label>
                    <input
                      id="canteiro-assumiu"
                      v-model="form.data_inicio_canteirista"
                      type="date"
                      class="form-control"
                      :disabled="!form.canteirista_uuid"
                      :max="hoje"
                    />
                  </div>
                </div>
                <div class="form-text">
                  <template v-if="trocaDeCanteirista && original.canteirista_uuid">
                    {{ original.canteirista_nome }} deixa o canteiro ao salvar.
                  </template>
                  Só canteiristas ativos da mesma horta aparecem aqui.
                </div>
              </fieldset>

              <div class="mb-3">
                <label class="form-label" for="canteiro-status">Status</label>
                <select v-if="!form.canteirista_uuid" id="canteiro-status" v-model="form.status" class="form-select">
                  <option value="Disponível">Disponível</option>
                  <option value="Em Preparo">Em Preparo</option>
                </select>
                <input v-else id="canteiro-status" class="form-control" value="Ocupado" disabled />
              </div>

              <div class="mb-3">
                <label class="form-label" for="canteiro-plantio">Plantio Atual</label>
                <input id="canteiro-plantio" v-model="form.plantio_atual" class="form-control" />
              </div>

              <div class="d-flex gap-2">
                <button type="submit" class="btn btn-success" :disabled="loading">{{ loading ? 'Salvando...' : 'Salvar' }}</button>
                <router-link to="/canteiros" class="btn btn-secondary">Cancelar</router-link>
              </div>
            </form>

            <div v-else-if="loading" class="text-muted">Carregando canteiro...</div>
            <div v-else class="text-muted">
              Canteiro não encontrado.
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import canteirosService from '@/services/canteiros.service'
import canteiristasService from '@/services/canteiristas.service'
import { hojeISO } from '@/store/modules/mensalidades'

// A edição do canteiro é o único lugar onde se atribui (ou troca, ou remove) o canteirista.
export default {
  name: 'CanteirosEdit',
  data() {
    return {
      loading: false,
      errorMessage: '',
      form: null,
      original: {},
      horta_uuid: null,
      canteiristas: [],
      hoje: hojeISO()
    }
  },
  computed: {
    canteiristasDisponiveis() {
      return this.canteiristas
        .filter(c => c.horta_vinculada === this.horta_uuid && (c.ativo || c.id === this.original.canteirista_uuid))
        .sort((a, b) => String(a.usuario?.nome_completo || '').localeCompare(String(b.usuario?.nome_completo || ''), 'pt-BR'))
    },
    trocaDeCanteirista() {
      return (this.form?.canteirista_uuid || '') !== (this.original.canteirista_uuid || '')
    }
  },
  watch: {
    // Novo canteirista: por padrão assumiu hoje; voltando ao atual, recupera a data original
    'form.canteirista_uuid'(novo) {
      if (!this.form) return
      if (!novo) this.form.data_inicio_canteirista = ''
      else if (novo === this.original.canteirista_uuid) this.form.data_inicio_canteirista = this.original.data_inicio_canteirista || this.hoje
      else this.form.data_inicio_canteirista = this.hoje
    }
  },
  async mounted() {
    this.loading = true
    try {
      const [{ data }, canteiristas] = await Promise.all([
        canteirosService.getById(this.$route.params.id),
        canteiristasService.getAll().catch(() => ({ data: [] }))
      ])
      this.canteiristas = canteiristas.data || []
      this.horta_uuid = data.horta_uuid
      this.original = {
        canteirista_uuid: data.canteirista_uuid || '',
        canteirista_nome: data.canteirista_nome || '',
        data_inicio_canteirista: data.data_inicio_canteirista || ''
      }
      this.form = {
        numero_identificador: data.numero_identificador,
        tamanho_m2: data.tamanho_m2,
        localizacao: data.localizacao || '',
        status: data.status === 'Ocupado' ? 'Disponível' : (data.status || 'Disponível'),
        plantio_atual: data.plantio_atual || '',
        canteirista_uuid: this.original.canteirista_uuid,
        data_inicio_canteirista: this.original.data_inicio_canteirista
      }
    } catch (e) { this.errorMessage = e.response?.data?.error || 'Canteiro não encontrado.' }
    finally { this.loading = false }
  },
  methods: {
    async handleSubmit() {
      this.errorMessage = ''

      if (!String(this.form.numero_identificador || '').trim()) {
        this.errorMessage = 'Número identificador é obrigatório.'
        return
      }

      if (!this.form.tamanho_m2 || Number(this.form.tamanho_m2) <= 0) {
        this.errorMessage = 'Tamanho deve ser maior que zero.'
        return
      }

      if (!(this.form.localizacao || '').trim()) {
        this.errorMessage = 'Localização é obrigatória.'
        return
      }

      if (this.form.canteirista_uuid && !this.form.data_inicio_canteirista) {
        this.errorMessage = 'Informe a data em que o canteirista assumiu o canteiro.'
        return
      }

      this.loading = true
      try {
        await canteirosService.update(this.$route.params.id, {
          ...this.form,
          tamanho_m2: Number(this.form.tamanho_m2),
          canteirista_uuid: this.form.canteirista_uuid || null,
          data_inicio_canteirista: this.form.canteirista_uuid ? this.form.data_inicio_canteirista : null
        })
        this.$router.push('/canteiros')
      } catch (e) { this.errorMessage = e.response?.data?.error || 'Erro ao salvar canteiro.' }
      finally { this.loading = false }
    }
  }
}
</script>
