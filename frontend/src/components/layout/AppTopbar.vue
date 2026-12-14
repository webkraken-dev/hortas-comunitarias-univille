<template>
  <header class="gg-topbar">
    <button class="gg-menu-btn" type="button" aria-label="Abrir menu" @click="$emit('abrir-menu')">
      <i class="fa-solid fa-bars"></i>
    </button>

    <!-- Busca: encontra uma página do menu pelo nome -->
    <div class="gg-busca" @focusout="fecharBuscaDepois">
      <i class="fa-solid fa-magnifying-glass"></i>
      <input
        v-model="busca"
        type="search"
        placeholder="Buscar uma página..."
        aria-label="Buscar uma página"
        @focus="buscaAberta = true"
        @keydown.enter.prevent="irParaPrimeiro"
        @keydown.esc="busca = ''"
      />
      <ul v-if="buscaAberta && busca" class="gg-busca-resultados">
        <li v-for="item in resultados" :key="item.to">
          <router-link :to="item.to" @mousedown.prevent @click="limparBusca">
            <i :class="item.icone"></i> {{ item.label }}
          </router-link>
        </li>
        <li v-if="!resultados.length" class="gg-busca-vazio">Nenhuma página encontrada</li>
      </ul>
    </div>

    <div class="gg-topbar-acoes">
      <ThemeSelector />
      <!-- Avisos são das hortas e associações; a plataforma não recebe -->
      <NotificationBell v-if="!plataforma" />
    </div>
  </header>
</template>

<script>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useMenu } from '@/composables/useMenu'
import { ehPlataforma } from '@/utils/permissoes'
import ThemeSelector from '@/components/layout/ThemeSelector.vue'
import NotificationBell from '@/components/layout/NotificationBell.vue'

const normalizar = texto => texto.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

export default {
  name: 'AppTopbar',
  components: { ThemeSelector, NotificationBell },
  emits: ['abrir-menu'],
  setup() {
    const router = useRouter()
    const { itens, cargoSlug } = useMenu()
    const plataforma = computed(() => ehPlataforma(cargoSlug.value))
    const busca = ref('')
    const buscaAberta = ref(false)

    const resultados = computed(() => {
      const termo = normalizar(busca.value.trim())
      return itens.value.filter(item => normalizar(item.label).includes(termo)).slice(0, 6)
    })

    const limparBusca = () => {
      busca.value = ''
      buscaAberta.value = false
    }

    const irParaPrimeiro = () => {
      if (resultados.value.length) {
        router.push(resultados.value[0].to)
        limparBusca()
      }
    }

    const fecharBuscaDepois = () => setTimeout(() => { buscaAberta.value = false }, 150)

    return { plataforma, busca, buscaAberta, resultados, limparBusca, irParaPrimeiro, fecharBuscaDepois }
  }
}
</script>

<style scoped>
.gg-topbar {
  display: flex;
  align-items: center;
  gap: 14px;
  padding-bottom: 16px;
  margin-bottom: 22px;
  border-bottom: 1px solid var(--gg-borda);
}

.gg-menu-btn {
  display: none;
  border: 1px solid var(--gg-borda);
  background: var(--gg-superficie);
  color: var(--gg-texto);
  width: 44px;
  height: 44px;
  border-radius: 12px;
  flex-shrink: 0;
}

.gg-busca {
  flex: 1;
  position: relative;
  display: flex;
  align-items: center;
  gap: 12px;
  background: var(--gg-superficie);
  border: 1px solid var(--gg-borda);
  border-radius: 999px;
  padding: 11px 20px;
  color: var(--gg-texto-suave);
  box-shadow: var(--gg-sombra);
}

.gg-busca input {
  flex: 1;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--gg-texto);
  font-size: 14px;
  min-width: 0;
}

.gg-busca-resultados {
  position: absolute;
  top: calc(100% + 8px);
  left: 0;
  right: 0;
  list-style: none;
  margin: 0;
  padding: 6px;
  background: var(--gg-superficie);
  border: 1px solid var(--gg-borda);
  border-radius: 14px;
  box-shadow: 0 12px 30px rgba(15, 23, 42, 0.12);
  z-index: 50;
}

.gg-busca-resultados a {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 9px 12px;
  border-radius: 10px;
  color: var(--gg-texto-2);
  text-decoration: none;
  font-weight: 600;
}

.gg-busca-resultados a:hover {
  background: var(--gg-marca-clara);
  color: var(--gg-marca);
}

.gg-busca-resultados i {
  width: 18px;
  text-align: center;
}

.gg-busca-vazio {
  padding: 9px 12px;
  color: var(--gg-texto-fraco);
}

.gg-topbar-acoes {
  display: flex;
  align-items: center;
  gap: 10px;
}

@media (max-width: 991.98px) {
  .gg-menu-btn {
    display: grid;
    place-items: center;
  }
}

@media (max-width: 575.98px) {
  .gg-topbar {
    flex-wrap: wrap;
  }

  .gg-busca {
    order: 3;
    flex-basis: 100%;
  }

  .gg-topbar-acoes {
    margin-left: auto;
  }
}
</style>
