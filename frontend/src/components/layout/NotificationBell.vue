<template>
  <div class="gg-sino" @focusout="fecharDepois">
    <button
      class="gg-sino-btn"
      type="button"
      :aria-label="`Notificações: ${naoLidas} não lidas`"
      :aria-expanded="aberto"
      @click="aberto = !aberto"
    >
      <i class="fa-regular fa-bell"></i>
      <span v-if="naoLidas" class="gg-sino-contador">{{ naoLidas > 9 ? '9+' : naoLidas }}</span>
    </button>

    <div v-if="aberto" class="gg-sino-painel">
      <div class="gg-sino-topo">
        <span>{{ titulo }}</span>
        <span class="gg-sino-etiqueta">{{ naoLidas }} não lida{{ naoLidas === 1 ? '' : 's' }}</span>
      </div>
      <ul>
        <li v-for="n in recentes" :key="n.id" :class="{ nova: !n.lida }">
          <strong>
            <i :class="iconePorPrioridade(n.prioridade)"></i>
            {{ n.titulo }}
          </strong>
          <span>{{ n.mensagem }}</span>
        </li>
        <li v-if="!recentes.length" class="gg-sino-vazio">Nenhum aviso por enquanto.</li>
      </ul>
      <router-link to="/notificacoes" class="gg-sino-rodape" @mousedown.prevent @click="aberto = false">
        Ver todos
      </router-link>
    </div>
  </div>
</template>

<script>
import { ref, computed, onMounted } from 'vue'
import { useStore } from 'vuex'

export default {
  name: 'NotificationBell',
  setup() {
    const store = useStore()
    const aberto = ref(false)

    const lista = computed(() => store.getters['notificacoes/allNotificacoes'] || [])
    const naoLidas = computed(() => store.getters['notificacoes/unreadCount'] || 0)
    const recentes = computed(() => (store.getters['notificacoes/vigentes'] || []).slice(0, 4))
    const titulo = computed(() => (store.getters['auth/cargoSlug'] === 'canteirista' ? 'Avisos' : 'Notificações'))

    const iconePorPrioridade = prioridade => {
      if (prioridade === 'alta') return 'fa-solid fa-triangle-exclamation text-danger'
      if (prioridade === 'media') return 'fa-solid fa-circle-exclamation text-warning'
      return 'fa-solid fa-circle-info text-primary'
    }

    const fecharDepois = () => setTimeout(() => { aberto.value = false }, 150)

    onMounted(() => {
      if (!lista.value.length) store.dispatch('notificacoes/fetchNotificacoes')
    })

    return { aberto, naoLidas, recentes, titulo, iconePorPrioridade, fecharDepois }
  }
}
</script>

<style scoped>
.gg-sino {
  position: relative;
}

.gg-sino-btn {
  position: relative;
  width: 44px;
  height: 44px;
  border-radius: 12px;
  border: 1px solid var(--gg-borda);
  background: var(--gg-superficie);
  color: var(--gg-texto-2);
  font-size: 18px;
}

.gg-sino-btn:hover {
  background: var(--gg-superficie-2);
}

.gg-sino-contador {
  position: absolute;
  top: -6px;
  right: -6px;
  min-width: 20px;
  height: 20px;
  padding: 0 5px;
  border-radius: 999px;
  background: #f43f5e;
  color: #fff;
  font-size: 11px;
  font-weight: 800;
  display: grid;
  place-items: center;
  border: 2px solid var(--gg-superficie);
}

.gg-sino-painel {
  position: absolute;
  right: 0;
  top: calc(100% + 8px);
  width: 320px;
  background: var(--gg-superficie);
  border: 1px solid var(--gg-borda);
  border-radius: 14px;
  box-shadow: 0 12px 30px rgba(15, 23, 42, 0.14);
  overflow: hidden;
  z-index: 60;
}

.gg-sino-topo {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 12px 14px;
  background: var(--gg-superficie-2);
  border-bottom: 1px solid var(--gg-borda);
  font-size: 12px;
  font-weight: 800;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: var(--gg-texto-2);
}

.gg-sino-etiqueta {
  background: var(--gg-marca-clara);
  color: var(--gg-marca);
  padding: 2px 10px;
  border-radius: 999px;
  text-transform: none;
  letter-spacing: 0;
}

.gg-sino-painel ul {
  list-style: none;
  margin: 0;
  padding: 0;
  max-height: 320px;
  overflow-y: auto;
}

.gg-sino-painel li {
  padding: 11px 14px;
  border-bottom: 1px solid var(--gg-borda);
  font-size: 13px;
}

.gg-sino-painel li.nova {
  background: var(--gg-marca-clara);
}

.gg-sino-painel li strong {
  display: block;
  color: var(--gg-texto);
}

.gg-sino-painel li strong i {
  margin-right: 4px;
}

.gg-sino-painel li span {
  display: block;
  color: var(--gg-texto-suave);
  margin-top: 2px;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.gg-sino-vazio {
  color: var(--gg-texto-fraco);
}

.gg-sino-rodape {
  display: block;
  text-align: center;
  padding: 10px;
  font-weight: 700;
  font-size: 13px;
  text-decoration: none;
}

@media (max-width: 575.98px) {
  .gg-sino-painel {
    width: min(320px, calc(100vw - 32px));
  }
}
</style>
