<template>
  <div>
    <div class="gg-barra" role="img" :aria-label="descricao">
      <span
        v-for="parte in segmentos"
        :key="parte.rotulo"
        :style="{ width: parte.largura, background: parte.cor }"
      ></span>
    </div>
    <ul class="gg-legenda">
      <li v-for="parte in segmentos" :key="parte.rotulo">
        <i :style="{ background: parte.cor }"></i>
        <span>{{ parte.rotulo }}</span>
        <b>{{ parte.valor }}</b>
      </li>
    </ul>
  </div>
</template>

<script>
import { computed } from 'vue'

// Barra horizontal dividida por status, com a contagem de cada um embaixo.
// partes: [{ rotulo, valor, cor }]
export default {
  name: 'BarraDeStatus',
  props: {
    partes: { type: Array, required: true }
  },
  setup(props) {
    const total = computed(() => props.partes.reduce((soma, p) => soma + p.valor, 0))
    const segmentos = computed(() =>
      props.partes.map(p => ({ ...p, largura: total.value ? `${(p.valor / total.value) * 100}%` : '0' }))
    )
    const descricao = computed(() => props.partes.map(p => `${p.rotulo}: ${p.valor}`).join(', '))
    return { segmentos, descricao }
  }
}
</script>

<style scoped>
.gg-barra {
  display: flex;
  height: 12px;
  border-radius: 999px;
  overflow: hidden;
  background: var(--gg-borda);
  gap: 2px;
}

.gg-barra span {
  height: 100%;
}

.gg-legenda {
  list-style: none;
  margin: 14px 0 0;
  padding: 0;
  display: grid;
  gap: 10px;
  font-size: 13px;
}

.gg-legenda li {
  display: flex;
  align-items: center;
  gap: 8px;
  color: var(--gg-texto-2);
}

.gg-legenda i {
  width: 10px;
  height: 10px;
  border-radius: 3px;
  flex-shrink: 0;
}

.gg-legenda b {
  margin-left: auto;
  color: var(--gg-texto);
}
</style>
