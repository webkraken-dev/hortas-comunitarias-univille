<template>
  <div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <h2>{{ podeCriar ? 'Associações' : 'Minha associação' }}</h2>
      <router-link v-if="podeCriar" to="/associacoes/criar" class="btn btn-success">
        + Nova Associação
      </router-link>
    </div>
    
    <div v-if="isLoading" class="text-center py-5">
      <div class="spinner-border text-success" role="status">
        <span class="visually-hidden">Carregando...</span>
      </div>
    </div>
    
    <div v-else-if="associacoes.length === 0" class="alert alert-info">
      <template v-if="podeCriar">Nenhuma associação cadastrada. Clique em "Nova Associação" para começar.</template>
      <template v-else>Nenhuma associação ligada ao seu usuário.</template>
    </div>
    
    <div v-else class="table-responsive">
      <table class="table table-striped table-hover">
        <thead class="table-success">
          <tr>
            <th>ID</th>
            <th>Nome</th>
            <th>Email</th>
            <th>Telefone</th>
            <th v-if="podeEditar || podeExcluir">Ações</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="assoc in associacoes" :key="assoc.id">
            <td>{{ assoc.id }}</td>
            <td>{{ assoc.nome }}</td>
            <td>{{ assoc.email || '-' }}</td>
            <td>{{ assoc.telefone || '-' }}</td>
            <td v-if="podeEditar || podeExcluir">
              <router-link 
                v-if="podeEditar"
                :to="`/associacoes/${assoc.id}/editar`"
                class="btn btn-sm btn-primary me-2"
              >
                Editar
              </router-link>
              <button 
                v-if="podeExcluir"
                @click="confirmDelete(assoc)"
                class="btn btn-sm btn-danger"
              >
                Excluir
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<script>
import { computed, onMounted } from 'vue'
import { useStore } from 'vuex'
import { podeFazer } from '@/utils/permissoes'

export default {
  name: 'AssociacoesList',
  setup() {
    const store = useStore()
    
    const associacoes = computed(() => store.getters['associacoes/allAssociacoes'])
    const isLoading = computed(() => store.getters['associacoes/isLoading'])

    // Só o admin da plataforma cadastra, edita e exclui associações; os demais só consultam a própria
    const cargo = computed(() => store.getters['auth/cargoSlug'])
    const podeCriar = computed(() => podeFazer(cargo.value, 'associacoes', 'criar'))
    const podeEditar = computed(() => podeFazer(cargo.value, 'associacoes', 'editar'))
    const podeExcluir = computed(() => podeFazer(cargo.value, 'associacoes', 'excluir'))
    
    onMounted(() => {
      store.dispatch('associacoes/fetchAssociacoes')
    })
    
    const confirmDelete = async (item) => {
      if (confirm(`Tem certeza que deseja excluir "${item.nome}"?`)) {
        const result = await store.dispatch('associacoes/deleteAssociacao', item.id)
        if (!result.success) {
          alert(result.message)
        }
      }
    }
    
    return {
      associacoes,
      isLoading,
      podeCriar,
      podeEditar,
      podeExcluir,
      confirmDelete
    }
  }
}
</script>