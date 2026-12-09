<template>
  <label class="gg-tema" title="Tema do site">
    <i :class="icone"></i>
    <select :value="tema" aria-label="Tema do site" @change="definirTema($event.target.value)">
      <option value="claro">Claro</option>
      <option value="escuro">Escuro</option>
      <option value="automatico">Automático</option>
    </select>
  </label>
</template>

<script>
import { computed } from 'vue'
import { useTema } from '@/composables/useTema'

const ICONES = {
  claro: 'fa-solid fa-sun',
  escuro: 'fa-solid fa-moon',
  automatico: 'fa-solid fa-circle-half-stroke'
}

export default {
  name: 'ThemeSelector',
  setup() {
    const { tema, definirTema } = useTema()
    const icone = computed(() => ICONES[tema.value] || ICONES.claro)
    return { tema, definirTema, icone }
  }
}
</script>

<style scoped>
.gg-tema {
  display: flex;
  align-items: center;
  gap: 9px;
  background: var(--gg-superficie);
  border: 1px solid var(--gg-borda);
  border-radius: 999px;
  padding: 10px 16px;
  font-size: 13px;
  font-weight: 700;
  color: var(--gg-texto);
  margin: 0;
  cursor: pointer;
}

.gg-tema select {
  border: 0;
  outline: 0;
  background: transparent;
  color: inherit;
  font-weight: 700;
  cursor: pointer;
}

.gg-tema select option {
  background: var(--gg-superficie);
  color: var(--gg-texto);
}

@media (max-width: 575.98px) {
  .gg-tema select {
    max-width: 80px;
  }
}
</style>
