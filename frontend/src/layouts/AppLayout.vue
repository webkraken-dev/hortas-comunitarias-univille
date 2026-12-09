<template>
  <div class="gg-app">
    <AppSidebar :aberto="menuAberto" @fechar="menuAberto = false" />
    <div v-if="menuAberto" class="gg-fundo-escuro" @click="menuAberto = false"></div>

    <div class="gg-principal">
      <AppTopbar @abrir-menu="menuAberto = true" />
      <AvisoAcessoNegado />
      <main class="gg-conteudo">
        <slot />
      </main>
      <footer class="gg-rodape">
        © {{ ano }} {{ APP.nome }} · {{ APP.instituicao }}
      </footer>
    </div>
  </div>
</template>

<script>
import { ref } from 'vue'
import { APP } from '@/config/app'
import AppSidebar from '@/components/layout/AppSidebar.vue'
import AppTopbar from '@/components/layout/AppTopbar.vue'
import AvisoAcessoNegado from '@/components/common/AvisoAcessoNegado.vue'

// Layout das páginas internas: menu lateral à esquerda, barra superior e o conteúdo da página.
export default {
  name: 'AppLayout',
  components: { AppSidebar, AppTopbar, AvisoAcessoNegado },
  setup() {
    const menuAberto = ref(false)
    return { APP, menuAberto, ano: new Date().getFullYear() }
  }
}
</script>

<style scoped>
.gg-app {
  display: flex;
  min-height: 100vh;
  background: var(--gg-fundo);
}

.gg-principal {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
  padding: 24px 32px 16px;
}

.gg-conteudo {
  flex: 1;
}

.gg-rodape {
  margin-top: 32px;
  padding-top: 14px;
  border-top: 1px solid var(--gg-borda);
  color: var(--gg-texto-fraco);
  font-size: 12px;
  text-align: center;
}

.gg-fundo-escuro {
  display: none;
}

@media (max-width: 991.98px) {
  .gg-principal {
    padding: 16px;
  }

  .gg-fundo-escuro {
    display: block;
    position: fixed;
    inset: 0;
    background: rgba(15, 23, 42, 0.45);
    z-index: 35;
  }
}
</style>
