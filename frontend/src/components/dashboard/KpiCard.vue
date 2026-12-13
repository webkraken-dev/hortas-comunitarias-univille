<template>
  <component :is="to ? 'router-link' : 'article'" :to="to" class="gg-kpi">
    <span class="gg-kpi-icone" :class="cor"><i :class="icone"></i></span>
    <span class="gg-kpi-texto">
      <span class="gg-kpi-rotulo">{{ rotulo }}</span>
      <span class="gg-kpi-valor">{{ carregando ? '…' : valor }}</span>
      <span v-if="detalhe && !carregando" class="gg-kpi-detalhe">{{ detalhe }}</span>
    </span>
  </component>
</template>

<script>
// Indicador do painel inicial: cartão branco com ícone colorido, número e uma linha de detalhe
export default {
  name: 'KpiCard',
  props: {
    rotulo: { type: String, required: true },
    valor: { type: [String, Number], default: '–' },
    detalhe: { type: String, default: '' },
    icone: { type: String, required: true },
    cor: { type: String, default: 'verde', validator: v => ['verde', 'azul', 'laranja', 'roxo'].includes(v) },
    to: { type: String, default: '' },
    carregando: { type: Boolean, default: false }
  }
}
</script>

<style scoped>
.gg-kpi {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 18px;
  background: var(--gg-superficie);
  border: 1px solid var(--gg-borda);
  border-radius: var(--gg-raio);
  box-shadow: var(--gg-sombra);
  text-decoration: none;
  transition: border-color 0.15s;
}

a.gg-kpi:hover {
  border-color: var(--gg-marca-borda);
}

.gg-kpi-icone {
  width: 44px;
  height: 44px;
  border-radius: 12px;
  flex-shrink: 0;
  display: grid;
  place-items: center;
  font-size: 18px;
}

.verde { background: var(--gg-verde-fundo); color: var(--gg-verde); }
.azul { background: var(--gg-azul-fundo); color: var(--gg-azul); }
.laranja { background: var(--gg-laranja-fundo); color: var(--gg-laranja); }
.roxo { background: var(--gg-roxo-fundo); color: var(--gg-roxo); }

.gg-kpi-texto {
  min-width: 0;
}

.gg-kpi-rotulo {
  display: block;
  font-size: 13px;
  font-weight: 600;
  color: var(--gg-texto-suave);
}

.gg-kpi-valor {
  display: block;
  font-size: 24px;
  line-height: 1.25;
  font-weight: 800;
  color: var(--gg-texto);
  white-space: nowrap;
}

.gg-kpi-detalhe {
  display: block;
  font-size: 12px;
  color: var(--gg-texto-fraco);
}
</style>
