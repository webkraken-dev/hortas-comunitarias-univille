<template>
  <section class="gg-painel">
    <header class="gg-painel-titulo">
      <span><i v-if="icone" :class="icone"></i>{{ titulo }}</span>
      <router-link v-if="link" :to="link">{{ textoLink }} →</router-link>
    </header>
    <slot />
  </section>
</template>

<script>
// Caixa branca com título, usada nos blocos do painel inicial
export default {
  name: 'PainelCard',
  props: {
    titulo: { type: String, required: true },
    icone: { type: String, default: '' },
    link: { type: String, default: '' },
    textoLink: { type: String, default: 'Ver todos' }
  }
}
</script>

<style scoped>
.gg-painel {
  background: var(--gg-superficie);
  border: 1px solid var(--gg-borda);
  border-radius: var(--gg-raio);
  padding: 18px;
  box-shadow: var(--gg-sombra);
  min-width: 0;
}

.gg-painel-titulo {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: 14px;
  color: var(--gg-texto);
  font-size: 14px;
  font-weight: 800;
}

.gg-painel-titulo i {
  margin-right: 8px;
  color: var(--gg-marca);
}

.gg-painel-titulo a {
  font-size: 12px;
  font-weight: 600;
  white-space: nowrap;
  text-decoration: none;
}
</style>
