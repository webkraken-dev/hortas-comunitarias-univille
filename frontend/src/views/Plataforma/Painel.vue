<template>
  <div class="gg-dashboard">
    <header class="gg-cabecalho">
      <h1>Olá, {{ primeiroNome }}!</h1>
      <p>Administrador da plataforma · associações, planos e mensalidades da plataforma</p>
    </header>

    <div class="gg-kpis">
      <KpiCard v-for="kpi in kpis" :key="kpi.rotulo" v-bind="kpi" :carregando="carregando" />
    </div>

    <div class="gg-grade">
      <PainelCard titulo="Mensalidades em atraso" icone="fa-solid fa-triangle-exclamation" link="/plataforma/mensalidades" texto-link="Ver mensalidades">
        <p v-if="carregando" class="gg-vazio">Carregando…</p>
        <ul v-else-if="atrasadas.length" class="gg-lista">
          <li v-for="m in atrasadas.slice(0, 5)" :key="m.uuid">
            <span class="gg-lista-texto">
              <strong>{{ nomeAssociacaoDaMensalidade(m) }}</strong>
              <small>Venceu em {{ formatarDataISO(m.data_vencimento) }} · {{ nomePlano(m.plano_uuid) }}</small>
            </span>
            <b>{{ formatarCentavos(m.valor_em_centavos) }}</b>
          </li>
        </ul>
        <div v-else class="gg-tudo-certo">
          <i class="fa-solid fa-circle-check"></i>
          <span>Nenhuma associação em atraso.</span>
        </div>
      </PainelCard>

      <PainelCard titulo="Associações por plano" icone="fa-solid fa-layer-group" link="/plataforma/planos" texto-link="Gerenciar planos">
        <p v-if="carregando" class="gg-vazio">Carregando…</p>
        <ul v-else-if="associacoesPorPlano.length" class="gg-lista">
          <li v-for="p in associacoesPorPlano" :key="p.nome">
            <span class="gg-lista-texto">
              <strong>{{ p.nome }}</strong>
              <small>{{ p.valor }}</small>
            </span>
            <span class="gg-etiqueta">{{ plural(p.quantidade, 'associação', 'associações') }}</span>
          </li>
        </ul>
        <p v-else class="gg-vazio">Nenhuma mensalidade de plano lançada ainda.</p>
      </PainelCard>
    </div>
  </div>
</template>

<script>
import { ref, computed, onMounted } from 'vue'
import { useStore } from 'vuex'
import api from '@/services/api'
import KpiCard from '@/components/dashboard/KpiCard.vue'
import PainelCard from '@/components/dashboard/PainelCard.vue'
import { situacao } from '@/store/modules/mensalidades'
import { formatarCentavos, formatarDataISO, indexarPorUuid, listaDaResposta } from '@/utils/format'

// Painel do administrador da plataforma: só o que é da plataforma (associações clientes,
// planos e o que as associações pagam). Nada de hortas, canteiros ou canteiristas.
export default {
  name: 'PlataformaPainel',
  components: { KpiCard, PainelCard },
  setup() {
    const store = useStore()
    const carregando = ref(true)
    const associacoes = ref({})
    const planos = ref({})
    const usuarios = ref({})
    const mensalidades = ref([])

    const usuario = computed(() => store.getters['auth/currentUser'])
    const primeiroNome = computed(() => (usuario.value?.nome || 'bem-vindo').split(' ')[0])
    const plural = (n, singular, pluralTexto = singular + 's') => `${n} ${n === 1 ? singular : pluralTexto}`

    const nomeAssociacaoDaMensalidade = m => associacoes.value[usuarios.value[m.usuario_uuid]?.associacao_uuid]?.nome || '—'
    const nomePlano = uuid => planos.value[uuid]?.nome || 'Sem plano'

    const somar = lista => lista.reduce((s, m) => s + (Number(m.valor_em_centavos) || 0), 0)
    const emAberto = computed(() => mensalidades.value.filter(m => ['pendente', 'atrasada'].includes(situacao(m))))
    const atrasadas = computed(() =>
      emAberto.value.filter(m => situacao(m) === 'atrasada')
        .sort((a, b) => String(a.data_vencimento).localeCompare(String(b.data_vencimento)))
    )
    const mesAtual = new Date().toISOString().slice(0, 7)
    const pagasNoMes = computed(() =>
      mensalidades.value.filter(m => situacao(m) === 'paga' && String(m.data_pagamento || '').startsWith(mesAtual))
    )

    // Plano atual de cada associação = plano da mensalidade mais recente dela
    const associacoesPorPlano = computed(() => {
      const planoAtual = {}
      const recentes = [...mensalidades.value]
        .filter(m => situacao(m) !== 'cancelada')
        .sort((a, b) => String(a.data_vencimento).localeCompare(String(b.data_vencimento)))
      recentes.forEach(m => {
        const associacao = usuarios.value[m.usuario_uuid]?.associacao_uuid
        if (associacao) planoAtual[associacao] = m.plano_uuid || null
      })
      const contagem = {}
      Object.values(planoAtual).forEach(uuid => { contagem[uuid || ''] = (contagem[uuid || ''] || 0) + 1 })
      return Object.entries(contagem)
        .map(([uuid, quantidade]) => ({
          nome: nomePlano(uuid),
          valor: uuid && planos.value[uuid] ? `${formatarCentavos(planos.value[uuid].valor_em_centavos)} por mês` : '—',
          quantidade
        }))
        .sort((a, b) => b.quantidade - a.quantidade)
    })

    const kpis = computed(() => [
      { rotulo: 'Associações', valor: Object.keys(associacoes.value).length, detalhe: 'clientes da plataforma', icone: 'fa-solid fa-building', cor: 'roxo', to: '/associacoes' },
      { rotulo: 'Planos', valor: Object.values(planos.value).filter(p => !Number(p.excluido)).length, detalhe: 'disponíveis para contratação', icone: 'fa-solid fa-layer-group', cor: 'azul', to: '/plataforma/planos' },
      { rotulo: 'Em aberto', valor: formatarCentavos(somar(emAberto.value)), detalhe: plural(atrasadas.value.length, 'atrasada'), icone: 'fa-solid fa-file-invoice-dollar', cor: 'laranja', to: '/plataforma/mensalidades' },
      { rotulo: 'Recebido no mês', valor: formatarCentavos(somar(pagasNoMes.value)), detalhe: plural(pagasNoMes.value.length, 'mensalidade paga', 'mensalidades pagas'), icone: 'fa-solid fa-wallet', cor: 'verde', to: '/plataforma/mensalidades' }
    ])

    onMounted(async () => {
      const [resAssociacoes, resPlanos, resUsuarios, resMensalidades] = await Promise.allSettled([
        api.get('/associacoes'), api.get('/planos'), api.get('/usuarios'), api.get('/mensalidades-da-plataforma')
      ])
      if (resAssociacoes.status === 'fulfilled') {
        associacoes.value = indexarPorUuid(listaDaResposta(resAssociacoes.value).map(a => ({
          ...a, uuid: a.uuid || a.id, nome: a.nome || a.nome_fantasia || a.razao_social
        })))
      }
      if (resPlanos.status === 'fulfilled') planos.value = indexarPorUuid(listaDaResposta(resPlanos.value))
      if (resUsuarios.status === 'fulfilled') usuarios.value = indexarPorUuid(listaDaResposta(resUsuarios.value))
      if (resMensalidades.status === 'fulfilled') mensalidades.value = listaDaResposta(resMensalidades.value)
      carregando.value = false
    })

    return {
      carregando, primeiroNome, kpis, atrasadas, associacoesPorPlano,
      nomeAssociacaoDaMensalidade, nomePlano, plural, formatarCentavos, formatarDataISO
    }
  }
}
</script>

<style scoped>
.gg-dashboard {
  max-width: 1200px;
}

.gg-cabecalho {
  margin-bottom: 20px;
}

.gg-cabecalho h1 {
  font-size: 26px;
  font-weight: 800;
  color: var(--gg-texto);
  margin: 0;
}

.gg-cabecalho p {
  color: var(--gg-texto-suave);
  margin: 4px 0 0;
}

.gg-kpis {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
  gap: 16px;
  margin-bottom: 16px;
}

.gg-grade {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
  gap: 16px;
}

.gg-lista {
  list-style: none;
  margin: 0;
  padding: 0;
}

.gg-lista li {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 0;
  border-bottom: 1px solid var(--gg-borda);
}

.gg-lista li:last-child {
  border-bottom: 0;
}

.gg-lista-texto {
  flex: 1;
  min-width: 0;
}

.gg-lista-texto strong,
.gg-lista-texto small {
  display: block;
}

.gg-lista-texto strong {
  color: var(--gg-texto);
  font-size: 14px;
}

.gg-lista-texto small {
  color: var(--gg-texto-suave);
  font-size: 12px;
}

.gg-etiqueta {
  font-size: 12px;
  font-weight: 700;
  padding: 4px 10px;
  border-radius: 999px;
  background: var(--gg-marca-clara);
  color: var(--gg-marca);
  white-space: nowrap;
}

.gg-vazio {
  color: var(--gg-texto-suave);
  margin: 0;
}

.gg-tudo-certo {
  display: flex;
  align-items: center;
  gap: 10px;
  color: var(--gg-marca);
  font-weight: 600;
}
</style>
