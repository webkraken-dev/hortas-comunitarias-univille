<template>
  <div id="app">
    <!-- Páginas internas (precisam de login) usam o layout com menu lateral -->
    <AppLayout v-if="usaLayout">
      <router-view />
    </AppLayout>

    <!-- Login e cadastro ocupam a tela inteira -->
    <template v-else>
      <AvisoAcessoNegado />
      <router-view />
    </template>
  </div>
</template>

<script>
import { computed } from 'vue'
import { useStore } from 'vuex'
import { useRoute } from 'vue-router'
import AppLayout from '@/layouts/AppLayout.vue'
import AvisoAcessoNegado from '@/components/common/AvisoAcessoNegado.vue'

export default {
  name: 'App',
  components: { AppLayout, AvisoAcessoNegado },
  setup() {
    const store = useStore()
    const route = useRoute()
    const usaLayout = computed(() => store.getters['auth/isAuthenticated'] && !route.meta.guest)
    return { usaLayout }
  }
}
</script>
