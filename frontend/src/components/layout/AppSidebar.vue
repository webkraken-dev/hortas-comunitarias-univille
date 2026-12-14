<template>
  <aside class="gg-sidebar" :class="{ aberto }" aria-label="Menu principal">
    <div class="gg-sidebar-topo">
      <router-link :to="inicio" class="gg-marca" @click="$emit('fechar')">
        <span class="gg-marca-icone"><i class="fa-solid fa-leaf"></i></span>
        <span>
          <strong>{{ APP.nome }}</strong>
          <small>{{ APP.subtitulo }}</small>
        </span>
      </router-link>
      <button class="gg-sidebar-fechar" type="button" aria-label="Fechar menu" @click="$emit('fechar')">
        <i class="fa-solid fa-xmark"></i>
      </button>
    </div>

    <nav class="gg-nav">
      <div v-for="grupo in secoes" :key="grupo.secao" class="gg-nav-grupo">
        <span class="gg-nav-titulo">{{ grupo.secao }}</span>
        <router-link
          v-for="item in grupo.itens"
          :key="item.to"
          :to="item.to"
          class="gg-nav-item"
          :class="{ ativo: estaAtivo(item.to) }"
          @click="$emit('fechar')"
        >
          <i :class="item.icone"></i>
          <span>{{ item.label }}</span>
        </router-link>
      </div>
    </nav>

    <div class="gg-sidebar-rodape">
      <router-link to="/perfil" class="gg-usuario" title="Meu perfil" @click="$emit('fechar')">
        <span class="gg-avatar">{{ iniciais }}</span>
        <span class="gg-usuario-texto">
          <strong>{{ usuario?.nome || 'Usuário' }}</strong>
          <small>{{ nomeDoCargo }}</small>
        </span>
      </router-link>
      <button class="gg-sair" type="button" title="Sair" aria-label="Sair" @click="sair">
        <i class="fa-solid fa-right-from-bracket"></i>
      </button>
    </div>
  </aside>
</template>

<script>
import { computed } from 'vue'
import { useStore } from 'vuex'
import { useRoute, useRouter } from 'vue-router'
import { APP } from '@/config/app'
import { NOMES_DOS_CARGOS, ehPlataforma } from '@/utils/permissoes'
import { useMenu } from '@/composables/useMenu'

export default {
  name: 'AppSidebar',
  props: {
    aberto: { type: Boolean, default: false }
  },
  emits: ['fechar'],
  setup() {
    const store = useStore()
    const route = useRoute()
    const router = useRouter()
    const { secoes, cargoSlug } = useMenu()

    const usuario = computed(() => store.getters['auth/currentUser'])
    const nomeDoCargo = computed(() => NOMES_DOS_CARGOS[cargoSlug.value] || 'Usuário')
    const iniciais = computed(() => {
      const partes = (usuario.value?.nome || 'U').trim().split(/\s+/)
      return ((partes[0]?.[0] || '') + (partes.length > 1 ? partes[partes.length - 1][0] : '')).toUpperCase()
    })

    // "/" só fica ativo na própria página inicial; os outros ficam ativos também nas subpáginas
    // "/" e "/plataforma" (páginas iniciais) só ficam ativos na própria página;
    // os outros ficam ativos também nas subpáginas
    const inicio = computed(() => (ehPlataforma(cargoSlug.value) ? '/plataforma' : '/'))
    const estaAtivo = to => (to === '/' || to === '/plataforma' ? route.path === to : route.path === to || route.path.startsWith(to + '/'))

    const sair = () => {
      store.dispatch('auth/logout')
      router.push('/login')
    }

    return { APP, secoes, usuario, nomeDoCargo, iniciais, inicio, estaAtivo, sair }
  }
}
</script>

<style scoped>
.gg-sidebar {
  width: 256px;
  flex-shrink: 0;
  height: 100vh;
  position: sticky;
  top: 0;
  display: flex;
  flex-direction: column;
  background: var(--gg-menu-fundo);
  border-right: 1px solid var(--gg-menu-borda);
  padding: 16px 14px;
  z-index: 40;
}

.gg-sidebar-topo {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 6px 6px 18px;
}

.gg-marca {
  display: flex;
  align-items: center;
  gap: 12px;
  text-decoration: none;
}

.gg-marca-icone {
  width: 40px;
  height: 40px;
  border-radius: 12px;
  display: grid;
  place-items: center;
  background: var(--gg-marca);
  color: #fff;
  font-size: 18px;
  box-shadow: 0 4px 10px rgba(37, 99, 235, 0.25);
}

.gg-marca strong {
  display: block;
  color: var(--gg-texto);
  font-size: 15px;
  line-height: 1.2;
}

.gg-marca small {
  display: block;
  color: var(--gg-marca);
  font-size: 12px;
  font-weight: 600;
}

.gg-sidebar-fechar {
  display: none;
  border: 0;
  background: transparent;
  color: var(--gg-texto-suave);
  font-size: 18px;
}

.gg-nav {
  flex: 1;
  overflow-y: auto;
  margin: 0 -4px;
  padding: 0 4px;
}

.gg-nav-grupo + .gg-nav-grupo {
  margin-top: 14px;
}

.gg-nav-titulo {
  display: block;
  padding: 0 12px 6px;
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--gg-texto-fraco);
}

.gg-nav-item {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 12px;
  border-radius: 12px;
  color: var(--gg-texto-suave);
  font-weight: 600;
  text-decoration: none;
  transition: background 0.15s, color 0.15s;
}

.gg-nav-item i {
  width: 20px;
  text-align: center;
  font-size: 15px;
}

.gg-nav-item:hover {
  background: var(--gg-superficie);
  color: var(--gg-texto);
}

.gg-nav-item.ativo {
  background: var(--gg-menu-ativo);
  color: var(--gg-marca);
}

.gg-sidebar-rodape {
  display: flex;
  align-items: center;
  gap: 8px;
  border-top: 1px solid var(--gg-menu-borda);
  padding-top: 12px;
  margin-top: 12px;
}

.gg-usuario {
  flex: 1;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 10px;
  text-decoration: none;
  padding: 6px;
  border-radius: 12px;
}

.gg-usuario:hover {
  background: var(--gg-superficie);
}

.gg-avatar {
  width: 36px;
  height: 36px;
  border-radius: 50%;
  flex-shrink: 0;
  display: grid;
  place-items: center;
  background: var(--gg-marca-clara);
  border: 1px solid var(--gg-marca-borda);
  color: var(--gg-marca);
  font-weight: 800;
  font-size: 13px;
}

.gg-usuario-texto {
  min-width: 0;
}

.gg-usuario-texto strong,
.gg-usuario-texto small {
  display: block;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.gg-usuario-texto strong {
  color: var(--gg-texto);
  font-size: 13px;
}

.gg-usuario-texto small {
  color: var(--gg-marca);
  font-size: 12px;
  font-weight: 600;
}

.gg-sair {
  border: 0;
  background: transparent;
  color: var(--gg-texto-fraco);
  padding: 8px;
  border-radius: 10px;
}

.gg-sair:hover {
  color: var(--gg-vermelho);
  background: var(--gg-vermelho-fundo);
}

/* Celular e tablet: o menu vira uma gaveta que abre pelo botão da barra superior */
@media (max-width: 991.98px) {
  .gg-sidebar {
    position: fixed;
    left: 0;
    top: 0;
    transform: translateX(-100%);
    transition: transform 0.25s ease;
    box-shadow: 0 10px 40px rgba(15, 23, 42, 0.25);
  }

  .gg-sidebar.aberto {
    transform: translateX(0);
  }

  .gg-sidebar-fechar {
    display: block;
  }
}
</style>
