<template>
  <div class="hortas-page">
    <div class="container-fluid px-4 py-4">
      <!-- Cabeçalho -->
      <div class="d-flex justify-content-between align-items-start mb-4">
        <div>
          <h1 class="hortas-page__title">Hortas Comunitárias</h1>
          <p class="hortas-page__subtitle">Gerencie as hortas cadastradas no sistema</p>
        </div>
        <button class="btn btn-success btn-nova-horta" @click="openCreateModal">
          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" class="me-1">
            <path d="M8 4a.5.5 0 0 1 .5.5v3h3a.5.5 0 0 1 0 1h-3v3a.5.5 0 0 1-1 0v-3h-3a.5.5 0 0 1 0-1h3v-3A.5.5 0 0 1 8 4"/>
          </svg>
          Nova Horta
        </button>
      </div>

      <HortasSummary
        :total="estatisticas.total_hortas"
        :ativas="estatisticas.hortas_ativas"
        :total-canteiros="estatisticas.total_canteiros"
      />

      <!-- Busca -->
      <div class="search-bar card border-0 shadow-sm mb-4">
        <div class="card-body py-3">
          <div class="d-flex gap-2 align-items-center">
            <div class="search-input-wrapper flex-grow-1">
              <svg class="search-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                <path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.04.045.085.098l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.1-.172m-5.48 0a5 5 0 1 1 0-10 5 5 0 0 1 0 10"/>
              </svg>
              <input
                v-model="searchQuery"
                type="text"
                class="form-control search-input"
                placeholder="Buscar por nome ou localização..."
              />
            </div>
            <button class="btn btn-filtros" type="button">
              <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" class="me-1">
                <path d="M1.5 1.5A.5.5 0 0 1 2 1h12a.5.5 0 0 1 .5.5v2a.5.5 0 0 1-.128.334L10 8.692V13.5a.5.5 0 0 1-.342.474l-3 1A.5.5 0 0 1 6 14.5V8.692L1.628 3.834A.5.5 0 0 1 1.5 3.5z"/>
              </svg>
              Filtros
            </button>
          </div>
        </div>
      </div>

      <!-- Tabela -->
      <div class="card border-0 shadow-sm table-card">
        <div class="card-body p-0">
          <div class="table-card__header px-4 py-3">
            <h2 class="table-card__title">Lista de Hortas Comunitárias</h2>
          </div>

          <div v-if="isLoading" class="text-center py-5">
            <div class="spinner-border text-success" role="status">
              <span class="visually-hidden">Carregando...</span>
            </div>
          </div>

          <div v-else-if="displayedHortas.length === 0" class="text-center py-5 text-muted">
            <template v-if="searchQuery">
              Nenhuma horta encontrada para "{{ searchQuery }}".
            </template>
            <template v-else>
              Nenhuma horta cadastrada. Clique em "Nova Horta" para começar.
            </template>
          </div>

          <div v-else class="table-responsive">
            <table class="table hortas-table mb-0">
              <thead>
                <tr>
                  <th
                    v-for="col in sortableColumns"
                    :key="col.key"
                    class="sortable-th"
                    :class="{ 'sortable-th--active': sortColumn === col.key }"
                    @click="toggleSort(col.key)"
                  >
                    <span class="th-content">
                      {{ col.label }}
                      <span class="sort-indicator">
                        <svg v-if="sortColumn !== col.key" xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16" class="sort-icon sort-icon--neutral">
                          <path d="M3.5 6h9l-4.5 5z"/>
                          <path d="M3.5 10h9l-4.5-5z" opacity="0.3"/>
                        </svg>
                        <svg v-else-if="sortDirection === 'asc'" xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16" class="sort-icon">
                          <path d="M3.5 10h9l-4.5-5z"/>
                        </svg>
                        <svg v-else xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16" class="sort-icon">
                          <path d="M3.5 6h9l-4.5 5z"/>
                        </svg>
                      </span>
                    </span>
                  </th>
                  <th class="text-end">Ações</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="h in displayedHortas" :key="h.id">
                  <td class="fw-medium">{{ h.nome }}</td>
                  <td>{{ h.localizacao || '—' }}</td>
                  <td>
                    <span v-if="h.associacaoNome !== '—'" class="badge-associacao">
                      {{ h.associacaoNome }}
                    </span>
                    <span v-else class="text-muted">—</span>
                  </td>
                  <td>{{ h.administrador }}</td>
                  <td>{{ h.tesoureiro }}</td>
                  <td>
                    <span class="badge-canteiros">
                      {{ h.canteirosCount }} {{ h.canteirosCount === 1 ? 'canteiro' : 'canteiros' }}
                    </span>
                  </td>
                  <td>
                    <span
                      class="badge-status"
                      :class="h.statusClass"
                    >
                      {{ h.statusLabel }}
                    </span>
                  </td>
                  <td class="text-end">
                    <div class="action-buttons">
                      <button
                        class="btn-action btn-action--view"
                        title="Visualizar"
                        @click="openViewModal(h)"
                      >
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                          <path d="M16 8s-3-5.5-8-5.5S0 8 0 8s3 5.5 8 5.5S16 8 16 8M1.173 8a13 13 0 0 1 1.66-2.043C4.12 4.668 5.88 3.5 8 3.5s3.879 1.168 5.168 2.457A13 13 0 0 1 14.828 8q-.086.13-.195.288c-.335.48-.83 1.12-1.465 1.755C11.879 11.332 10.119 12.5 8 12.5s-3.879-1.168-5.168-2.457A13 13 0 0 1 1.172 8z"/>
                          <path d="M8 5.5a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5M4.5 8a3.5 3.5 0 1 1 7 0 3.5 3.5 0 0 1-7 0"/>
                        </svg>
                      </button>
                      <button
                        class="btn-action btn-action--edit"
                        title="Editar"
                        @click="openEditModal(h)"
                      >
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                          <path d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1 0 .708l-10 10a.5.5 0 0 1-.168.11l-5 2a.5.5 0 0 1-.65-.65l2-5a.5.5 0 0 1 .11-.168zM11.207 2.5 13.5 4.793 14.793 3.5 12.5 1.207zm1.586 3L10.5 3.207 4 9.707V10h.5a.5.5 0 0 1 .5.5v.5h.5a.5.5 0 0 1 .5.5v.5h.293zm-9.761 5.175-.106.106-1.528 3.821 3.821-1.528.106-.106A.5.5 0 0 1 5 12.5V12h-.5a.5.5 0 0 1-.5-.5V11h-.5a.5.5 0 0 1-.468-.325"/>
                        </svg>
                      </button>
                      <button
                        class="btn-action btn-action--delete"
                        title="Excluir"
                        @click="confirmDelete(h)"
                      >
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
                          <path d="M5.5 5.5A.5.5 0 0 1 6 6v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m2.5 0a.5.5 0 0 1 .5.5v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5m3 .5a.5.5 0 0 0-1 0v6a.5.5 0 0 0 1 0z"/>
                          <path d="M14.5 3a1 1 0 0 1-1 1H13v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4h-.5a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1H6a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1h3.5a1 1 0 0 1 1 1zM4.118 4 4 4.059V13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V4.059L11.882 4zM2.5 3h11V2h-11z"/>
                        </svg>
                      </button>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal: Cadastrar -->
    <div v-if="showCreateModal" class="modal-overlay" @click.self="closeCreateModal">
      <div class="modal-dialog-custom">
        <div class="modal-header-custom">
          <h3>Cadastrar Nova Horta Comunitária</h3>
          <button class="btn-close-custom" @click="closeCreateModal">&times;</button>
        </div>
        <form @submit.prevent="handleCreate">
          <div class="modal-body-custom">
            <div v-if="createError" class="alert alert-danger py-2">{{ createError }}</div>

            <div class="mb-3">
              <label class="form-label fw-medium">Nome da Horta</label>
              <input
                v-model="createForm.nome"
                type="text"
                class="form-control"
                placeholder="Ex: Horta Comunitária Central"
                required
              />
            </div>

            <div class="mb-3">
              <label class="form-label fw-medium">Localização <span class="text-danger">*</span></label>
              <textarea
                v-model="createForm.localizacao"
                class="form-control"
                rows="3"
                placeholder="Endereço e referências da localização"
              ></textarea>
            </div>

            <div class="mb-3">
              <label class="form-label fw-medium">Associação Vinculada</label>
              <select v-model="createForm.associacao_vinculada_uuid" class="form-select">
                <option value="">Selecione uma associação</option>
                <option v-for="a in associacoes" :key="a.id" :value="a.id">
                  {{ a.nome }}
                </option>
              </select>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label fw-medium">Administrador da Horta</label>
                <select v-model="createForm.administrador_uuid" class="form-select">
                  <option value="">Selecione o administrador</option>
                  <option v-for="a in administradores" :key="a.uuid" :value="a.uuid">
                    {{ a.nome }}
                  </option>
                </select>
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label fw-medium">Tesoureiro da Horta</label>
                <select v-model="createForm.tesoureiro_uuid" class="form-select">
                  <option value="">Selecione o tesoureiro</option>
                  <option v-for="t in tesoureiros" :key="t.uuid" :value="t.uuid">
                    {{ t.nome }}
                  </option>
                </select>
              </div>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label fw-medium">Telefone <span class="text-danger">*</span></label>
                <input
                  v-model="createForm.telefone"
                  type="tel"
                  class="form-control"
                  placeholder="(00) 00000-0000"
                  maxlength="15"
                  @input="formatTelefone"
                  required
                />
              </div>
            </div>
          </div>
          <div class="modal-footer-custom">
            <button type="button" class="btn btn-outline-secondary" @click="closeCreateModal">
              Cancelar
            </button>
            <button type="submit" class="btn btn-success" :disabled="createLoading">
              {{ createLoading ? 'Cadastrando...' : 'Cadastrar' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal: Editar -->
    <div v-if="showEditModal" class="modal-overlay" @click.self="closeEditModal">
      <div class="modal-dialog-custom">
        <div class="modal-header-custom">
          <h3>Editar Horta Comunitária</h3>
          <button class="btn-close-custom" @click="closeEditModal">&times;</button>
        </div>
        <form @submit.prevent="handleEdit">
          <div class="modal-body-custom">
            <div v-if="editError" class="alert alert-danger py-2">{{ editError }}</div>

            <div class="mb-3">
              <label class="form-label fw-medium">Nome da Horta</label>
              <input
                v-model="editForm.nome"
                type="text"
                class="form-control"
                placeholder="Ex: Horta Comunitária Central"
                required
              />
            </div>

            <div class="mb-3">
              <label class="form-label fw-medium">Localização <span class="text-danger">*</span></label>
              <textarea
                v-model="editForm.localizacao"
                class="form-control"
                rows="3"
                placeholder="Endereço e referências da localização"
              ></textarea>
            </div>

            <div class="mb-3">
              <label class="form-label fw-medium">Associação Vinculada</label>
              <select v-model="editForm.associacao_vinculada_uuid" class="form-select">
                <option value="">Selecione uma associação</option>
                <option v-for="a in associacoes" :key="a.id" :value="a.id">
                  {{ a.nome }}
                </option>
              </select>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label fw-medium">Administrador da Horta</label>
                <select v-model="editForm.administrador_uuid" class="form-select">
                  <option value="">Selecione o administrador</option>
                  <option v-for="a in administradores" :key="a.uuid" :value="a.uuid">
                    {{ a.nome }}
                  </option>
                </select>
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label fw-medium">Tesoureiro da Horta</label>
                <select v-model="editForm.tesoureiro_uuid" class="form-select">
                  <option value="">Selecione o tesoureiro</option>
                  <option v-for="t in tesoureiros" :key="t.uuid" :value="t.uuid">
                    {{ t.nome }}
                  </option>
                </select>
              </div>
            </div>

            <div class="row">
              <div class="col-md-6 mb-3">
                <label class="form-label fw-medium">Telefone <span class="text-danger">*</span></label>
                <input
                  v-model="editForm.telefone"
                  type="tel"
                  class="form-control"
                  placeholder="(00) 00000-0000"
                  maxlength="15"
                  @input="formatEditTelefone"
                  required
                />
              </div>
              <div class="col-md-6 mb-3">
                <label class="form-label fw-medium">Status</label>
                <select v-model="editForm.status" class="form-select">
                  <option v-for="s in statusOptions" :key="s.value" :value="s.value">
                    {{ s.label }}
                  </option>
                </select>
              </div>
            </div>
          </div>
          <div class="modal-footer-custom">
            <button type="button" class="btn btn-outline-secondary" @click="closeEditModal">
              Cancelar
            </button>
            <button type="submit" class="btn btn-success" :disabled="editLoading">
              {{ editLoading ? 'Salvando...' : 'Salvar' }}
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Modal: Visualizar -->
    <div v-if="viewHorta" class="modal-overlay" @click.self="viewHorta = null">
      <div class="modal-dialog-custom">
        <div class="modal-header-custom">
          <h3>{{ viewHorta.nome }}</h3>
          <button class="btn-close-custom" @click="viewHorta = null">&times;</button>
        </div>
        <div class="modal-body-custom">
          <dl class="view-details">
            <dt>Localização</dt>
            <dd>{{ viewHorta.localizacao || '—' }}</dd>
            <dt>Associação</dt>
            <dd>{{ viewHorta.associacaoNome }}</dd>
            <dt>Administrador</dt>
            <dd>{{ viewHorta.administrador }}</dd>
            <dt>Tesoureiro</dt>
            <dd>{{ viewHorta.tesoureiro }}</dd>
            <dt>Telefone</dt>
            <dd>{{ viewHorta.telefone || '—' }}</dd>
            <dt>Canteiros</dt>
            <dd>{{ viewHorta.canteirosCount }}</dd>
            <dt>Status</dt>
            <dd>
              <span class="badge-status" :class="viewHorta.statusClass">
                {{ viewHorta.statusLabel }}
              </span>
            </dd>
          </dl>
        </div>
        <div class="modal-footer-custom">
          <button class="btn btn-outline-secondary" @click="viewHorta = null">Fechar</button>
          <button
            type="button"
            class="btn btn-success"
            @click="openEditModalFromView"
          >
            Editar
          </button>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { computed, onMounted, reactive, ref } from 'vue'
import { useStore } from 'vuex'
import { useRoute, useRouter } from 'vue-router'
import HortasSummary from '@/components/HortasSummary.vue'
import hortasService from '@/services/hortas.service'

const SORTABLE_COLUMNS = [
  { key: 'nome', label: 'Nome' },
  { key: 'localizacao', label: 'Localização' },
  { key: 'associacaoNome', label: 'Associação Vinculada' },
  { key: 'administrador', label: 'Administrador' },
  { key: 'tesoureiro', label: 'Tesoureiro' },
  { key: 'canteirosCount', label: 'Canteiros' },
  { key: 'statusLabel', label: 'Status' }
]

const STATUS_OPTIONS = [
  { value: 'ativo', label: 'Ativa' },
  { value: 'inativo', label: 'Inativa' },
  { value: 'manutencao', label: 'Em Manutenção' }
]

const STATUS_DISPLAY = {
  ativo: { label: 'Ativa', class: 'badge-status--active' },
  inativo: { label: 'Inativa', class: 'badge-status--inactive' },
  manutencao: { label: 'Em Manutenção', class: 'badge-status--maintenance' }
}

function resolveHortaStatus(horta) {
  if (horta.status && horta.status !== 'excluido') return horta.status
  if (horta.status_da_horta) return horta.status_da_horta
  return 'ativo'
}

function getStatusInfo(horta) {
  const key = resolveHortaStatus(horta)
  return STATUS_DISPLAY[key] || STATUS_DISPLAY.ativo
}

export default {
  name: 'HortasList',
  components: { HortasSummary },
  setup() {
    const store = useStore()
    const route = useRoute()
    const router = useRouter()

    const searchQuery = ref('')
    const sortColumn = ref(null)
    const sortDirection = ref('asc')
    const showCreateModal = ref(false)
    const createLoading = ref(false)
    const createError = ref('')
    const showEditModal = ref(false)
    const editLoading = ref(false)
    const editError = ref('')
    const editingHortaId = ref(null)
    const viewHorta = ref(null)

    const createForm = reactive({
      nome: '',
      localizacao: '',
      associacao_vinculada_uuid: '',
      administrador_uuid: '',
      tesoureiro_uuid: '',
      telefone: ''
    })

    const editForm = reactive({
      nome: '',
      localizacao: '',
      associacao_vinculada_uuid: '',
      administrador_uuid: '',
      tesoureiro_uuid: '',
      telefone: '',
      status: 'ativo'
    })

    const administradores = ref([])
    const tesoureiros = ref([])

    const hortas = computed(() => store.getters['hortas/allHortas'])
    const estatisticas = computed(() => store.getters['hortas/estatisticas'])
    const associacoes = computed(() => store.getters['associacoes/allAssociacoes'])
    const isLoading = computed(() => store.getters['hortas/isLoading'])

    const enrichedHortas = computed(() =>
      hortas.value.map(h => {
        const status = getStatusInfo(h)
        return {
          ...h,
          associacaoNome: h.associacao_nome || '—',
          administrador: h.administrador || '—',
          tesoureiro: h.tesoureiro || '—',
          canteirosCount: h.canteiros_count ?? 0,
          statusLabel: status.label,
          statusClass: status.class
        }
      })
    )

    const filteredHortas = computed(() => {
      const q = searchQuery.value.trim().toLowerCase()
      if (!q) return enrichedHortas.value
      return enrichedHortas.value.filter(h =>
        (h.nome || '').toLowerCase().includes(q) ||
        (h.localizacao || '').toLowerCase().includes(q)
      )
    })

    const displayedHortas = computed(() => {
      const list = [...filteredHortas.value]
      if (!sortColumn.value) return list

      const col = sortColumn.value
      const dir = sortDirection.value === 'asc' ? 1 : -1

      list.sort((a, b) => {
        let valA = a[col]
        let valB = b[col]

        if (col === 'canteirosCount') {
          return (Number(valA) - Number(valB)) * dir
        }

        valA = String(valA ?? '').toLowerCase()
        valB = String(valB ?? '').toLowerCase()
        if (valA < valB) return -1 * dir
        if (valA > valB) return 1 * dir
        return 0
      })

      return list
    })

    const toggleSort = (column) => {
      if (sortColumn.value === column) {
        sortDirection.value = sortDirection.value === 'asc' ? 'desc' : 'asc'
      } else {
        sortColumn.value = column
        sortDirection.value = 'asc'
      }
    }

    const resetCreateForm = () => {
      createForm.nome = ''
      createForm.localizacao = ''
      createForm.associacao_vinculada_uuid = ''
      createForm.administrador_uuid = ''
      createForm.tesoureiro_uuid = ''
      createForm.telefone = ''
      createError.value = ''
    }

    const openCreateModal = () => {
      resetCreateForm()
      showCreateModal.value = true
    }

    const closeCreateModal = () => {
      showCreateModal.value = false
      createError.value = ''
    }

    const applyTelefoneMask = (event, form) => {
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

    const formatTelefone = (event) => applyTelefoneMask(event, createForm)
    const formatEditTelefone = (event) => applyTelefoneMask(event, editForm)

    const handleCreate = async () => {
      if (!createForm.nome.trim()) {
        createError.value = 'Nome da horta é obrigatório'
        return
      }
      if (!createForm.localizacao.trim()) {
        createError.value = 'Localização é obrigatória'
        return
      }
      if (!createForm.telefone.trim()) {
        createError.value = 'Telefone é obrigatório'
        return
      }

      createLoading.value = true
      createError.value = ''

      const payload = {
        nome: createForm.nome.trim(),
        localizacao: createForm.localizacao.trim(),
        telefone: createForm.telefone
      }
      if (createForm.associacao_vinculada_uuid) {
        payload.associacao_vinculada_uuid = createForm.associacao_vinculada_uuid
      }
      if (createForm.administrador_uuid) {
        payload.administrador_uuid = createForm.administrador_uuid
      }
      if (createForm.tesoureiro_uuid) {
        payload.tesoureiro_uuid = createForm.tesoureiro_uuid
      }

      const result = await store.dispatch('hortas/createHorta', payload)
      createLoading.value = false

      if (result.success) {
        closeCreateModal()
        await store.dispatch('hortas/fetchHortas')
      } else {
        createError.value = result.message
      }
    }

    const fillEditForm = (horta) => {
      editForm.nome = horta.nome || ''
      editForm.localizacao = horta.localizacao || ''
      editForm.telefone = horta.telefone || ''
      editForm.associacao_vinculada_uuid = horta.associacao_vinculada_uuid || ''
      editForm.administrador_uuid = horta.administrador_uuid || ''
      editForm.tesoureiro_uuid = horta.tesoureiro_uuid || ''
      editForm.status = resolveHortaStatus(horta)
    }

    const openEditModal = (horta) => {
      editingHortaId.value = horta.id
      editError.value = ''
      fillEditForm(horta)
      showEditModal.value = true
    }

    const openEditModalFromView = () => {
      if (!viewHorta.value) return
      const horta = viewHorta.value
      viewHorta.value = null
      openEditModal(horta)
    }

    const closeEditModal = () => {
      showEditModal.value = false
      editingHortaId.value = null
      editError.value = ''
    }

    const handleEdit = async () => {
      if (!editForm.nome.trim()) {
        editError.value = 'Nome da horta é obrigatório'
        return
      }
      if (!editForm.localizacao.trim()) {
        editError.value = 'Localização é obrigatória'
        return
      }
      if (!editForm.telefone.trim()) {
        editError.value = 'Telefone é obrigatório'
        return
      }

      editLoading.value = true
      editError.value = ''

      const payload = {
        nome: editForm.nome.trim(),
        localizacao: editForm.localizacao.trim(),
        telefone: editForm.telefone,
        status: editForm.status,
        administrador_uuid: editForm.administrador_uuid || null,
        tesoureiro_uuid: editForm.tesoureiro_uuid || null
      }
      if (editForm.associacao_vinculada_uuid) {
        payload.associacao_vinculada_uuid = editForm.associacao_vinculada_uuid
      }

      const result = await store.dispatch('hortas/updateHorta', {
        id: editingHortaId.value,
        data: payload
      })
      editLoading.value = false

      if (result.success) {
        closeEditModal()
        await store.dispatch('hortas/fetchHortas')
      } else {
        editError.value = result.message
      }
    }

    const openViewModal = (horta) => {
      viewHorta.value = horta
    }

    const confirmDelete = async (item) => {
      if (confirm(`Tem certeza que deseja excluir "${item.nome}"? Esta ação não pode ser desfeita.`)) {
        const result = await store.dispatch('hortas/deleteHorta', item.id)
        if (result.success) {
          await store.dispatch('hortas/fetchHortas')
        } else {
          alert(result.message)
        }
      }
    }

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
        store.dispatch('hortas/fetchHortas'),
        store.dispatch('associacoes/fetchAssociacoes'),
        loadResponsaveis()
      ])

      const editarId = route.query.editar
      if (editarId) {
        const horta = enrichedHortas.value.find(h => h.id === editarId)
        if (horta) {
          openEditModal(horta)
        }
        router.replace({ path: '/hortas', query: {} })
      }
    })

    return {
      sortableColumns: SORTABLE_COLUMNS,
      statusOptions: STATUS_OPTIONS,
      searchQuery,
      sortColumn,
      sortDirection,
      showCreateModal,
      createForm,
      createLoading,
      createError,
      showEditModal,
      editForm,
      editLoading,
      editError,
      viewHorta,
      hortas,
      estatisticas,
      associacoes,
      administradores,
      tesoureiros,
      isLoading,
      displayedHortas,
      toggleSort,
      openCreateModal,
      closeCreateModal,
      formatTelefone,
      formatEditTelefone,
      handleCreate,
      openEditModal,
      openEditModalFromView,
      closeEditModal,
      handleEdit,
      openViewModal,
      confirmDelete
    }
  }
}
</script>

<style scoped>
.hortas-page {
  background: #f5f6f8;
  min-height: calc(100vh - 120px);
}

.hortas-page__title {
  font-size: 1.75rem;
  font-weight: 700;
  color: #212529;
  margin-bottom: 0.25rem;
}

.hortas-page__subtitle {
  color: #6c757d;
  margin-bottom: 0;
  font-size: 0.95rem;
}

.btn-nova-horta {
  padding: 0.5rem 1.25rem;
  border-radius: 8px;
  font-weight: 500;
  display: inline-flex;
  align-items: center;
}

.search-bar,
.table-card {
  border-radius: 12px;
}

.search-input-wrapper {
  position: relative;
}

.search-icon {
  position: absolute;
  left: 14px;
  top: 50%;
  transform: translateY(-50%);
  color: #adb5bd;
  pointer-events: none;
}

.search-input {
  padding-left: 2.5rem;
  border-radius: 8px;
  border-color: #dee2e6;
  height: 44px;
}

.search-input:focus {
  border-color: #28a745;
  box-shadow: 0 0 0 0.2rem rgba(40, 167, 69, 0.15);
}

.btn-filtros {
  border: 1px solid #dee2e6;
  background: #fff;
  color: #495057;
  border-radius: 8px;
  padding: 0.5rem 1rem;
  height: 44px;
  display: inline-flex;
  align-items: center;
  white-space: nowrap;
}

.btn-filtros:hover {
  background: #f8f9fa;
}

.table-card__header {
  border-bottom: 1px solid #eef0f2;
}

.table-card__title {
  font-size: 1rem;
  font-weight: 600;
  margin: 0;
  color: #212529;
}

.hortas-table thead th {
  background: #fafbfc;
  border-bottom: 1px solid #eef0f2;
  color: #6c757d;
  font-size: 0.8rem;
  font-weight: 600;
  text-transform: none;
  padding: 0.875rem 1rem;
  white-space: nowrap;
}

.hortas-table tbody td {
  padding: 1rem;
  vertical-align: middle;
  border-bottom: 1px solid #f0f2f4;
  color: #495057;
  font-size: 0.9rem;
}

.hortas-table tbody tr:last-child td {
  border-bottom: none;
}

.hortas-table tbody tr:hover {
  background: #fafbfc;
}

.sortable-th {
  cursor: pointer;
  user-select: none;
  transition: color 0.15s;
}

.sortable-th:hover {
  color: #212529;
}

.sortable-th--active {
  color: #212529;
}

.th-content {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}

.sort-indicator {
  display: inline-flex;
  flex-direction: column;
  line-height: 0;
}

.sort-icon {
  color: #28a745;
}

.sort-icon--neutral {
  color: #ced4da;
}

.badge-associacao {
  display: inline-block;
  background: #e3f2fd;
  color: #1565c0;
  padding: 0.25rem 0.75rem;
  border-radius: 20px;
  font-size: 0.8rem;
  font-weight: 500;
}

.badge-canteiros {
  display: inline-block;
  background: #e8f5e9;
  color: #2e7d32;
  padding: 0.25rem 0.75rem;
  border-radius: 20px;
  font-size: 0.8rem;
  font-weight: 500;
}

.badge-status {
  display: inline-block;
  padding: 0.3rem 0.85rem;
  border-radius: 20px;
  font-size: 0.78rem;
  font-weight: 600;
}

.badge-status--active {
  background: #212529;
  color: #fff;
}

.badge-status--maintenance {
  background: #fff3e0;
  color: #e65100;
}

.badge-status--inactive {
  background: #f8d7da;
  color: #842029;
}

.action-buttons {
  display: inline-flex;
  gap: 6px;
  justify-content: flex-end;
}

.btn-action {
  width: 34px;
  height: 34px;
  border-radius: 8px;
  border: 1px solid #dee2e6;
  background: #fff;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  color: #495057;
  cursor: pointer;
  transition: all 0.15s;
  text-decoration: none;
  padding: 0;
}

.btn-action:hover {
  background: #f8f9fa;
  color: #212529;
}

.btn-action--delete {
  color: #dc3545;
  border-color: #f5c2c7;
}

.btn-action--delete:hover {
  background: #fff5f5;
  color: #bb2d3b;
}

/* Modal */
.modal-overlay {
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.45);
  display: flex;
  align-items: center;
  justify-content: center;
  z-index: 1050;
  padding: 1rem;
}

.modal-dialog-custom {
  background: #fff;
  border-radius: 12px;
  width: 100%;
  max-width: 560px;
  box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
  overflow: hidden;
}

.modal-header-custom {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 1.25rem 1.5rem;
  border-bottom: 1px solid #eef0f2;
}

.modal-header-custom h3 {
  font-size: 1.1rem;
  font-weight: 600;
  margin: 0;
}

.btn-close-custom {
  background: none;
  border: none;
  font-size: 1.5rem;
  line-height: 1;
  color: #adb5bd;
  cursor: pointer;
  padding: 0;
}

.btn-close-custom:hover {
  color: #495057;
}

.modal-body-custom {
  padding: 1.25rem 1.5rem;
}

.modal-footer-custom {
  display: flex;
  justify-content: flex-end;
  gap: 0.75rem;
  padding: 1rem 1.5rem;
  border-top: 1px solid #eef0f2;
}

.view-details {
  display: grid;
  grid-template-columns: 140px 1fr;
  gap: 0.5rem 1rem;
  margin: 0;
}

.view-details dt {
  font-weight: 600;
  color: #6c757d;
  font-size: 0.875rem;
}

.view-details dd {
  margin: 0;
  color: #212529;
  font-size: 0.9rem;
}
</style>
