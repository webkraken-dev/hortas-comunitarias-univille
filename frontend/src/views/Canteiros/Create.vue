<template>
  <div class="container mt-4">
    <div class="row">
      <div class="col-md-8 mx-auto">
        <div class="card shadow">
          <div class="card-body">
            <h2 class="mb-4">Novo Canteiro</h2>

            <div v-if="errorMessage" class="alert alert-danger">
              {{ errorMessage }}
            </div>

            <form @submit.prevent="handleSubmit">
              <div class="mb-3">
                <label class="form-label">Número Identificador <span class="text-danger">*</span></label>
                <input v-model="form.numero_identificador" class="form-control" placeholder="Ex: C-001" />
              </div>

              <div class="mb-3">
                <label class="form-label">Tamanho (m²) <span class="text-danger">*</span></label>
                <input v-model="form.tamanho_m2" type="number" step="0.01" min="0" class="form-control" />
              </div>

              <div class="mb-3">
                <label class="form-label">Localização <span class="text-danger">*</span></label>
                <input v-model="form.localizacao" class="form-control" placeholder="Ex: Setor A - Fileira 1" />
              </div>

              <div v-if="escolheHorta" class="mb-3">
                <label class="form-label">Horta <span class="text-danger">*</span></label>
                <select v-model="form.horta_uuid" class="form-select">
                  <option value="">Selecione uma horta</option>
                  <option v-for="h in hortas" :key="h.uuid || h.id" :value="h.uuid || h.id">
                    {{ h.nome_da_horta || h.nome }}
                  </option>
                </select>
              </div>

              <div class="mb-3">
                <label class="form-label">Status</label>
                <select v-model="form.status" class="form-select">
                  <option value="Disponível">Disponível</option>
                  <option value="Em Preparo">Em Preparo</option>
                </select>
                <div class="form-text">O canteirista é atribuído depois, na edição do canteiro (ele passa a "Ocupado").</div>
              </div>

              <div class="mb-3">
                <label class="form-label">Plantio Atual</label>
                <input v-model="form.plantio_atual" class="form-control" placeholder="Ex: Tomates" />
              </div>

              <div class="d-flex gap-2">
                <button type="submit" class="btn btn-success" :disabled="loading">{{ loading ? 'Salvando...' : 'Salvar' }}</button>
                <router-link to="/canteiros" class="btn btn-secondary">Cancelar</router-link>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import api from '@/services/api'
import canteirosService from '@/services/canteiros.service'
import { dadosDoToken } from '@/utils/permissoes'

// A horta do canteiro vem da sessão; só quem não tem horta na sessão (admin da plataforma) escolhe
export default {
  name: 'CanteirosCreate',
  data() {
    return {
      loading: false,
      errorMessage: '',
      hortas: [],
      escolheHorta: !dadosDoToken().horta_uuid,
      form: {
        numero_identificador: '',
        tamanho_m2: '',
        localizacao: '',
        horta_uuid: '',
        status: 'Disponível',
        plantio_atual: ''
      }
    }
  },
  async mounted() {
    if (!this.escolheHorta) return
    try {
      this.hortas = (await api.get('/hortas')).data
    } catch (e) { this.errorMessage = e.response?.data?.error || 'Erro ao carregar hortas.' }
  },
  methods: {
    async handleSubmit() {
      this.errorMessage = ''

      if (!this.form.numero_identificador.trim()) {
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

      if (this.escolheHorta && !this.form.horta_uuid) {
        this.errorMessage = 'Selecione uma horta.'
        return
      }

      this.loading = true
      try {
        const { horta_uuid, ...dados } = this.form
        await canteirosService.create({
          ...dados,
          ...(this.escolheHorta ? { horta_uuid } : {}),
          tamanho_m2: Number(this.form.tamanho_m2)
        })
        this.$router.push('/canteiros')
      } catch (e) { this.errorMessage = e.response?.data?.error || 'Erro ao salvar canteiro.' }
      finally { this.loading = false }
    }
  }
}
</script>
