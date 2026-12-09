<template>
  <section aria-labelledby="usuario-permissoes-titulo" :aria-busy="estado.carregando || estado.salvando !== null">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
      <h6 id="usuario-permissoes-titulo" class="fw-bold mb-0">Permissões</h6>
      <button type="button" class="btn btn-sm btn-outline-secondary" :disabled="estado.carregando || estado.salvando !== null" @click="carregar">
        Recarregar permissões
      </button>
    </div>
    <p class="text-muted small">O checkbox indica o acesso efetivo. Alterá-lo cria uma exceção apenas para este usuário. Restaurar remove a exceção e volta ao padrão do cargo.</p>
    <div v-if="estado.erro" class="alert alert-danger" role="alert">{{ estado.erro }}</div>
    <p v-if="estado.aviso" class="text-success" role="status">{{ estado.aviso }}</p>
    <p v-if="estado.carregando" role="status">Carregando permissões...</p>
    <template v-else-if="estado.pronto">
      <p class="small text-muted">{{ estado.cargo.length }} do cargo · {{ estado.efetivas.length }} efetivas · {{ estado.excecoes.length }} exceções</p>
      <p v-if="!grupos.length" class="text-muted">Nenhuma permissão cadastrada.</p>
      <div v-for="grupo in grupos" :key="grupo.modulo" class="mb-4">
        <h6 class="bg-body-tertiary p-2 rounded">{{ grupo.nome }}</h6>
        <div class="table-responsive">
          <table class="table table-sm align-middle">
            <caption class="visually-hidden">Permissões de {{ grupo.nome }}</caption>
            <thead><tr><th scope="col">Permissão</th><th scope="col">Cargo</th><th scope="col">Acesso efetivo</th><th scope="col">Origem</th><th scope="col">Ação</th></tr></thead>
            <tbody>
              <tr v-for="item in grupo.itens" :key="item.uuid">
                <td>{{ item.descricao || item.slug }} <span class="text-muted small">({{ acoes[item.tipo] || item.tipo }})</span></td>
                <td>{{ item.herdada ? 'Permitida' : 'Não concedida' }}</td>
                <td>
                  <label class="d-inline-flex align-items-center gap-2">
                    <input type="checkbox" class="form-check-input mt-0" :checked="item.efetiva"
                      :disabled="estado.salvando !== null" :aria-label="`Permitir ${item.descricao || item.slug}`"
                      @change="alterar(item.uuid, $event)" />
                    <span>{{ item.efetiva ? 'Permitido' : 'Negado' }}</span>
                  </label>
                </td>
                <td>
                  <span class="badge" :class="item.excecao ? (Number(item.excecao.liberado) ? 'bg-warning text-dark' : 'bg-danger') : 'bg-secondary'">
                    {{ item.excecao ? (Number(item.excecao.liberado) ? 'Exceção: concedida' : 'Exceção: revogada') : (item.herdada ? 'Herdada do cargo' : 'Sem concessão') }}
                  </span>
                </td>
                <td>
                  <button v-if="item.excecao" type="button" class="btn btn-sm btn-outline-secondary" :disabled="estado.salvando !== null" @click="gestao.restaurar(item.uuid)">Restaurar padrão do cargo</button>
                  <span v-if="estado.salvando === item.uuid" class="small ms-2" role="status">Salvando...</span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </section>
</template>

<script>
import { computed, reactive, watch, onBeforeUnmount } from 'vue'
import permissoesService from '@/services/permissoes.service'
import { criarGestaoPermissoes, estadoInicial, listarPermissoes } from '@/utils/gestao-permissoes.mjs'

const modulos = ['Usuários', 'Associações', 'Hortas', 'Endereços', 'Canteiros', 'Canteiros e usuários', 'Cargos', 'Permissões', 'Permissões de cargo', 'Permissões de exceção', 'Categorias financeiras', 'Financeiro da horta', 'Financeiro da associação', 'Mensalidades da associação', 'Mensalidades da plataforma', 'Planos', 'Recursos do plano', 'Chaves', 'Fila de usuários', 'Permissões do usuário', 'Canteiristas', 'Canteiristas e canteiros', 'Itens do inventário', 'Movimentações do inventário', 'Dependentes', 'Pagamentos', 'Notificações']

export default {
  name: 'PermissoesUsuario',
  props: { usuario: { type: Object, required: true } },
  emits: ['ocupado'],
  setup(props, { emit }) {
    const estado = reactive(estadoInicial())
    const gestao = criarGestaoPermissoes(permissoesService, estado)
    const carregar = () => gestao.carregar(props.usuario.uuid, props.usuario.cargo_uuid || props.usuario.cargo?.uuid)
    watch(() => [props.usuario.uuid, props.usuario.cargo_uuid || props.usuario.cargo?.uuid], carregar, { immediate: true })
    watch(() => estado.salvando !== null, ocupado => emit('ocupado', ocupado), { flush: 'sync' })
    onBeforeUnmount(gestao.invalidar)
    const grupos = computed(() => {
      const porModulo = new Map()
      listarPermissoes(estado).forEach(item => {
        const modulo = Number(item.modulo)
        if (!porModulo.has(modulo)) porModulo.set(modulo, { modulo, nome: modulos[modulo] || `Módulo ${modulo}`, itens: [] })
        porModulo.get(modulo).itens.push(item)
      })
      return [...porModulo.values()].sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'))
    })
    async function alterar(uuid, evento) {
      // Sem mudança otimista: o checkbox só reflete uma resposta confirmada pela API.
      const valor = evento.target.checked
      evento.target.checked = !valor
      await gestao.alterar(uuid, valor)
    }
    return { estado, gestao, carregar, grupos, alterar, acoes: ['LER', 'CRIAR', 'EDITAR', 'DELETAR'] }
  }
}
</script>
