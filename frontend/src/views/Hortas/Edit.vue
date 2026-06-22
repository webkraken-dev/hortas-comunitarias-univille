<template>
  <div class="container mt-4">
    <div class="row">
      <div class="col-md-8 mx-auto">
        <div class="card shadow">
          <div class="card-body">
            <h2 class="mb-4">Editar Horta</h2>

            <div v-if="errorMessage" class="alert alert-danger">
              {{ errorMessage }}
            </div>

            <div v-if="isLoading" class="text-center py-5">
              <div class="spinner-border text-success"></div>
            </div>

            <form v-else @submit.prevent="handleSubmit">
              <div class="mb-3">
                <label for="nome" class="form-label">Nome da Horta <span class="text-danger">*</span></label>
                <input
                  id="nome"
                  v-model="form.nome"
                  type="text"
                  class="form-control"
                  :class="{ 'is-invalid': errors.nome }"
                  required
                />
                <div v-if="errors.nome" class="invalid-feedback">{{ errors.nome }}</div>
              </div>

              <div class="mb-3">
                <label for="localizacao" class="form-label">Localização <span class="text-danger">*</span></label>
                <textarea
                  id="localizacao"
                  v-model="form.localizacao"
                  class="form-control"
                  :class="{ 'is-invalid': errors.localizacao }"
                  rows="3"
                  required
                ></textarea>
                <div v-if="errors.localizacao" class="invalid-feedback">{{ errors.localizacao }}</div>
              </div>

              <div class="mb-3">
                <label for="associacao" class="form-label">Associação Vinculada</label>
                <select
                  id="associacao"
                  v-model="form.associacao_vinculada_uuid"
                  class="form-select"
                >
                  <option value="">Selecione uma associação</option>
                  <option v-for="a in associacoes" :key="a.id" :value="a.id">
                    {{ a.nome }}
                  </option>
                </select>
              </div>

              <div class="row">
                <div class="col-md-6 mb-3">
                  <label for="administrador" class="form-label">Administrador da Horta</label>
                  <select id="administrador" v-model="form.administrador_uuid" class="form-select">
                    <option value="">Selecione o administrador</option>
                    <option v-for="a in administradores" :key="a.uuid" :value="a.uuid">
                      {{ a.nome }}
                    </option>
                  </select>
                </div>
                <div class="col-md-6 mb-3">
                  <label for="tesoureiro" class="form-label">Tesoureiro da Horta</label>
                  <select id="tesoureiro" v-model="form.tesoureiro_uuid" class="form-select">
                    <option value="">Selecione o tesoureiro</option>
                    <option v-for="t in tesoureiros" :key="t.uuid" :value="t.uuid">
                      {{ t.nome }}
                    </option>
                  </select>
                </div>
              </div>

              <div class="mb-3">
                <label for="telefone" class="form-label">Telefone <span class="text-danger">*</span></label>
                <input
                  id="telefone"
                  v-model="form.telefone"
                  type="tel"
                  class="form-control"
                  :class="{ 'is-invalid': errors.telefone }"
                  placeholder="(00) 00000-0000"
                  maxlength="15"
                  required
                  @input="formatTelefone"
                />
                <div v-if="errors.telefone" class="invalid-feedback">{{ errors.telefone }}</div>
              </div>

              <div class="d-flex gap-2">
                <button type="submit" class="btn btn-success" :disabled="loading">
                  <span v-if="loading">Salvando...</span>
                  <span v-else>Salvar</span>
                </button>
                <router-link to="/hortas" class="btn btn-secondary">Cancelar</router-link>
              </div>
            </form>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { ref, reactive, onMounted, computed } from 'vue'
import { useStore } from 'vuex'
import { useRouter, useRoute } from 'vue-router'
import hortasService from '@/services/hortas.service'

export default {
  name: 'HortasEdit',
  setup() {
    const store = useStore()
    const router = useRouter()
    const route = useRoute()

    const form = reactive({
      nome: '',
      localizacao: '',
      associacao_vinculada_uuid: '',
      administrador_uuid: '',
      tesoureiro_uuid: '',
      telefone: ''
    })
    const errors = reactive({
      nome: '',
      localizacao: '',
      telefone: ''
    })
    const administradores = ref([])
    const tesoureiros = ref([])
    const loading = ref(false)
    const errorMessage = ref('')
    const isLoading = computed(() => store.getters['hortas/isLoading'])
    const associacoes = computed(() => store.getters['associacoes/allAssociacoes'])

    const loadResponsaveis = async () => {
      try {
        const response = await hortasService.getResponsaveisDisponiveis()
        administradores.value = response.data.administradores || []
        tesoureiros.value = response.data.tesoureiros || []
      } catch {
        administradores.value = []
        tesoureiros.value = []
      }
    }

    onMounted(async () => {
      await Promise.all([
        store.dispatch('associacoes/fetchAssociacoes'),
        loadResponsaveis(),
        store.dispatch('hortas/fetchHorta', route.params.id)
      ])

      const horta = store.state.hortas.currentHorta
      if (horta) {
        form.nome = horta.nome || ''
        form.localizacao = horta.localizacao || ''
        form.telefone = horta.telefone || ''
        form.associacao_vinculada_uuid = horta.associacao_vinculada_uuid || ''
        form.administrador_uuid = horta.administrador_uuid || ''
        form.tesoureiro_uuid = horta.tesoureiro_uuid || ''
      }
    })

    const validateForm = () => {
      let isValid = true
      errorMessage.value = ''
      errors.nome = ''
      errors.localizacao = ''
      errors.telefone = ''

      if (!form.nome.trim()) {
        errors.nome = 'Nome é obrigatório'
        isValid = false
      }

      if (!form.localizacao.trim()) {
        errors.localizacao = 'Localização é obrigatória'
        isValid = false
      }

      if (!form.telefone.trim()) {
        errors.telefone = 'Telefone é obrigatório'
        isValid = false
      }

      return isValid
    }

    const handleSubmit = async () => {
      if (!validateForm()) {
        errorMessage.value = 'Por favor, corrija os erros no formulário'
        return
      }

      loading.value = true
      errorMessage.value = ''

      const payload = {
        nome: form.nome.trim(),
        localizacao: form.localizacao.trim(),
        telefone: form.telefone
      }

      if (form.associacao_vinculada_uuid) {
        payload.associacao_vinculada_uuid = form.associacao_vinculada_uuid
      }
      payload.administrador_uuid = form.administrador_uuid || null
      payload.tesoureiro_uuid = form.tesoureiro_uuid || null

      const result = await store.dispatch('hortas/updateHorta', {
        id: route.params.id,
        data: payload
      })
      loading.value = false

      if (result.success) {
        await store.dispatch('hortas/fetchHortas')
        router.push('/hortas')
      } else {
        errorMessage.value = result.message || 'Erro ao atualizar horta'
      }
    }

    const formatTelefone = (event) => {
      let value = event.target.value.replace(/\D/g, '').substring(0, 11)
      if (value.length > 0) {
        if (value.length <= 2) {
          value = `(${value}`
        } else if (value.length <= 7) {
          value = `(${value.substring(0, 2)}) ${value.substring(2)}`
        } else {
          value = `(${value.substring(0, 2)}) ${value.substring(2, 7)}-${value.substring(7)}`
        }
      }
      form.telefone = value
    }

    return {
      form,
      errors,
      loading,
      errorMessage,
      isLoading,
      associacoes,
      administradores,
      tesoureiros,
      handleSubmit,
      formatTelefone
    }
  }
}
</script>
