<template>
  <div class="gg-dashboard">
    <header class="gg-cabecalho">
      <h1>Olá, {{ primeiroNome }}!</h1>
      <p>{{ nomeDoCargo }} · {{ subtitulo }}</p>
    </header>

    <!-- 3 indicadores, escolhidos pelo que cada perfil faz (Manual do Usuário) -->
    <div class="gg-kpis">
      <KpiCard v-for="kpi in kpis" :key="kpi.rotulo" v-bind="kpi" :carregando="carregando" />
    </div>

    <div class="gg-grade">
      <!-- Pendências tiradas das regras de negócio: o que alguém precisa resolver -->
      <PainelCard titulo="Precisa de atenção" icone="fa-regular fa-circle-check">
        <p v-if="carregando" class="gg-vazio">Carregando…</p>
        <ul v-else-if="pendencias.length" class="gg-pendencias">
          <li v-for="p in pendencias" :key="p.titulo">
            <span class="gg-pendencia-icone" :class="p.cor"><i :class="p.icone"></i></span>
            <span class="gg-pendencia-texto">
              <strong>{{ p.titulo }}</strong>
              <small>{{ p.texto }}</small>
            </span>
            <router-link v-if="p.link" :to="p.link" class="btn btn-sm btn-outline-primary">{{ p.acao }}</router-link>
          </li>
        </ul>
        <div v-else class="gg-tudo-certo">
          <i class="fa-solid fa-circle-check"></i>
          <span>Tudo em dia. Nenhuma pendência agora.</span>
        </div>
      </PainelCard>

      <!-- Canteiros: situação geral para quem administra, lista própria para o canteirista -->
      <PainelCard
        :titulo="ehCanteirista ? 'Meus canteiros' : 'Canteiros'"
        icone="fa-solid fa-border-all"
        link="/canteiros"
      >
        <template v-if="ehCanteirista">
          <ul v-if="canteiros.length" class="gg-lista">
            <li v-for="c in canteiros.slice(0, 4)" :key="c.uuid">
              <span class="gg-lista-texto">
                <strong>Canteiro {{ c.numero_identificador }}</strong>
                <small>{{ c.horta_nome || 'Horta' }} · {{ formatarNumero(c.tamanho_m2) }} m²</small>
              </span>
              <span class="gg-etiqueta">{{ c.plantio_atual || 'Sem plantio' }}</span>
            </li>
          </ul>
          <p v-else class="gg-vazio">{{ carregando ? 'Carregando…' : 'Nenhum canteiro no seu nome.' }}</p>
        </template>
        <template v-else>
          <BarraDeStatus v-if="canteiros.length" :partes="statusDosCanteiros" />
          <p v-else class="gg-vazio">{{ carregando ? 'Carregando…' : 'Nenhum canteiro cadastrado.' }}</p>
        </template>
      </PainelCard>
    </div>

    <div class="gg-grade gg-grade-meio">
      <!-- Financeiro: mensalidades do canteirista, ou os últimos pagamentos registrados -->
      <PainelCard v-if="ehCanteirista" titulo="Minhas mensalidades" icone="fa-solid fa-file-invoice-dollar" link="/pagamentos" texto-link="Meus pagamentos">
        <ul v-if="minhasMensalidades.length" class="gg-lista">
          <li v-for="m in minhasMensalidades" :key="m.uuid">
            <span class="gg-lista-texto">
              <strong>Vence em {{ formatarData(m.data_vencimento) }}</strong>
              <small>{{ formatarMoeda(m.valor_em_centavos / 100) }}</small>
            </span>
            <span class="gg-situacao" :class="situacao(m)">{{ ROTULO_SITUACAO[situacao(m)] }}</span>
          </li>
        </ul>
        <p v-else class="gg-vazio">{{ carregando ? 'Carregando…' : 'Nenhuma mensalidade lançada.' }}</p>
      </PainelCard>

      <PainelCard v-else titulo="Últimos pagamentos" icone="fa-solid fa-wallet" link="/pagamentos">
        <ul v-if="ultimosPagamentos.length" class="gg-lista">
          <li v-for="p in ultimosPagamentos" :key="p.id">
            <span class="gg-lista-texto">
              <strong>{{ p.mensalidade_pagador || p.carteirista_nome || 'Pagamento' }}</strong>
              <small>{{ formatarData(p.data_pagamento) }} · {{ formaDePagamento(p.forma_pagamento) }}</small>
            </span>
            <b>{{ formatarMoeda(p.valor) }}</b>
          </li>
        </ul>
        <p v-else class="gg-vazio">{{ carregando ? 'Carregando…' : 'Nenhum pagamento registrado.' }}</p>
      </PainelCard>

      <PainelCard :titulo="ehCanteirista ? 'Avisos' : 'Notificações'" icone="fa-regular fa-bell" link="/notificacoes">
        <ul v-if="avisosRecentes.length" class="gg-lista">
          <li v-for="n in avisosRecentes" :key="n.id">
            <span class="gg-ponto" :class="{ novo: !n.lida }" :title="n.lida ? 'Lido' : 'Não lido'"></span>
            <span class="gg-lista-texto">
              <strong>{{ n.titulo }}</strong>
              <small>{{ n.mensagem }}</small>
            </span>
          </li>
        </ul>
        <p v-else class="gg-vazio">{{ carregando ? 'Carregando…' : 'Nenhum aviso por enquanto.' }}</p>
      </PainelCard>
    </div>
  </div>
</template>

<script>
import { ref, computed, onMounted } from 'vue'
import { useStore } from 'vuex'
import { ADMINS, ADMIN_ASSOCIACAO, NOMES_DOS_CARGOS } from '@/utils/permissoes'
import { situacao, tipoDoCargo } from '@/store/modules/mensalidades'
import { estoqueBaixo as itemComEstoqueBaixo } from '@/store/modules/inventario'
import canteirosService from '@/services/canteiros.service'
import pagamentosService from '@/services/pagamentos.service'
import dependentesService from '@/services/dependentes.service'
import associacoesService from '@/services/associacoes.service'
import inventarioService from '@/services/inventario.service'
import mensalidadesService from '@/services/mensalidades.service'
import mensalidadesAssociacaoService from '@/services/mensalidadesAssociacao.service'
import KpiCard from '@/components/dashboard/KpiCard.vue'
import PainelCard from '@/components/dashboard/PainelCard.vue'
import BarraDeStatus from '@/components/dashboard/BarraDeStatus.vue'

// A API às vezes devolve a lista direto e às vezes dentro de "data"
const lista = resposta => {
  const corpo = resposta?.data
  return Array.isArray(corpo) ? corpo : Array.isArray(corpo?.data) ? corpo.data : []
}

const SUBTITULOS = {
  admin_plataforma: 'resumo da plataforma',
  admin_associacao_geral: 'resumo da sua associação',
  admin_horta_geral: 'resumo da sua horta',
  canteirista: 'seus canteiros, mensalidades e avisos'
}

const ROTULO_SITUACAO = { paga: 'Paga', pendente: 'Pendente', atrasada: 'Atrasada', cancelada: 'Cancelada' }

export default {
  name: 'Dashboard',
  components: { KpiCard, PainelCard, BarraDeStatus },
  setup() {
    const store = useStore()

    const cargo = computed(() => store.getters['auth/cargoSlug'])
    const usuario = computed(() => store.getters['auth/currentUser'])
    const ehCanteirista = computed(() => cargo.value === 'canteirista')
    const ehAdmin = computed(() => ADMINS.includes(cargo.value))
    // A plataforma cobra as associações; a associação cobra os canteiristas
    const cobraMensalidades = computed(() => ADMIN_ASSOCIACAO.includes(cargo.value))

    const carregando = ref(true)
    const canteiros = ref([])
    const pagamentos = ref([])
    const dependentes = ref([])
    const associacoes = ref([])
    const itens = ref([])
    const mensalidades = ref([])

    const notificacoes = computed(() => store.getters['notificacoes/vigentes'] || [])
    const naoLidas = computed(() => store.getters['notificacoes/unreadCount'] || 0)

    // Formatação
    const formatarMoeda = valor => (Number(valor) || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
    const formatarNumero = valor => (Number(valor) || 0).toLocaleString('pt-BR', { maximumFractionDigits: 3 })
    const formatarData = data => {
      if (!data) return '—'
      const d = new Date(String(data).length === 10 ? `${data}T12:00:00` : data)
      return isNaN(d) ? '—' : d.toLocaleDateString('pt-BR')
    }
    const formaDePagamento = forma => ({ pix: 'PIX', dinheiro: 'Dinheiro' }[forma] || forma || '—')
    const plural = (n, singular, plural = singular + 's') => `${n} ${n === 1 ? singular : plural}`

    const primeiroNome = computed(() => (usuario.value?.nome || 'bem-vindo').split(' ')[0])
    const nomeDoCargo = computed(() => NOMES_DOS_CARGOS[cargo.value] || 'Usuário')
    const subtitulo = computed(() => SUBTITULOS[cargo.value] || 'resumo do sistema')

    // Canteiros
    const contar = status => canteiros.value.filter(c => c.status === status).length
    const disponiveis = computed(() => contar('Disponível'))
    const statusDosCanteiros = computed(() => [
      { rotulo: 'Ocupados', valor: contar('Ocupado'), cor: '#22b45b' },
      { rotulo: 'Disponíveis', valor: disponiveis.value, cor: '#2995f5' },
      { rotulo: 'Em preparo', valor: contar('Em Preparo'), cor: '#ffad32' }
    ])
    const areaTotal = computed(() => canteiros.value.reduce((soma, c) => soma + (Number(c.tamanho_m2) || 0), 0))

    // Pagamentos
    const mesAtual = new Date().toISOString().slice(0, 7)
    const pagamentosDoMes = computed(() => pagamentos.value.filter(p => String(p.data_pagamento || '').startsWith(mesAtual)))
    const totalDoMes = computed(() => pagamentosDoMes.value.reduce((soma, p) => soma + (Number(p.valor) || 0), 0))
    const ultimosPagamentos = computed(() =>
      [...pagamentos.value]
        .sort((a, b) => String(b.data_pagamento || '').localeCompare(String(a.data_pagamento || '')))
        .slice(0, 4)
    )

    // Mensalidades
    const porVencimento = (a, b) => String(a.data_vencimento).localeCompare(String(b.data_vencimento))
    const emAberto = computed(() => mensalidades.value.filter(m => ['pendente', 'atrasada'].includes(situacao(m))))
    const atrasadas = computed(() => emAberto.value.filter(m => situacao(m) === 'atrasada'))
    const valorDe = lista => lista.reduce((soma, m) => soma + (Number(m.valor_em_centavos) || 0), 0) / 100
    const proximaEmAberto = computed(() => [...emAberto.value].sort(porVencimento)[0])
    // Canteirista: primeiro o que está em aberto (vencimento mais próximo), depois as pagas mais recentes
    const minhasMensalidades = computed(() => {
      const abertas = [...emAberto.value].sort(porVencimento)
      const pagas = mensalidades.value.filter(m => situacao(m) === 'paga').sort((a, b) => porVencimento(b, a))
      return [...abertas, ...pagas].slice(0, 4)
    })

    const itensAbaixoDoMinimo = computed(() => itens.value.filter(itemComEstoqueBaixo))
    const avisosRecentes = computed(() => notificacoes.value.slice(0, 3))
    const paginaDeMensalidades = computed(() => (cargo.value === 'admin_plataforma' ? '/mensalidades' : '/mensalidades-associacao'))

    // Indicadores por perfil
    const kpis = computed(() => {
      const canteirosOcupados = { rotulo: 'Canteiros ocupados', valor: `${contar('Ocupado')} de ${canteiros.value.length}`, detalhe: plural(disponiveis.value, 'disponível', 'disponíveis'), icone: 'fa-solid fa-border-all', cor: 'verde', to: '/canteiros' }
      const recebido = { rotulo: 'Recebido no mês', valor: formatarMoeda(totalDoMes.value), detalhe: plural(pagamentosDoMes.value.length, 'pagamento'), icone: 'fa-solid fa-wallet', cor: 'azul', to: '/pagamentos' }
      const mensalidadesEmAberto = { rotulo: 'Mensalidades em aberto', valor: emAberto.value.length, detalhe: plural(atrasadas.value.length, 'atrasada'), icone: 'fa-solid fa-file-invoice-dollar', cor: 'laranja', to: paginaDeMensalidades.value }

      switch (cargo.value) {
        case 'admin_plataforma':
          return [
            { rotulo: 'Associações', valor: associacoes.value.length, detalhe: 'usando a plataforma', icone: 'fa-solid fa-building', cor: 'roxo', to: '/associacoes' },
            mensalidadesEmAberto,
            recebido
          ]
        case 'admin_associacao_geral':
          return [canteirosOcupados, mensalidadesEmAberto, recebido]
        case 'admin_horta_geral':
          return [
            canteirosOcupados,
            recebido,
            { rotulo: 'Dependentes', valor: dependentes.value.length, detalhe: 'ligados aos canteiristas', icone: 'fa-solid fa-children', cor: 'roxo', to: '/dependentes' }
          ]
        default:
          return [
            { rotulo: 'Meus canteiros', valor: canteiros.value.length, detalhe: `${formatarNumero(areaTotal.value)} m² no total`, icone: 'fa-solid fa-border-all', cor: 'verde', to: '/canteiros' },
            { rotulo: 'Mensalidades em aberto', valor: emAberto.value.length, detalhe: proximaEmAberto.value ? `próxima vence em ${formatarData(proximaEmAberto.value.data_vencimento)}` : 'nada a pagar', icone: 'fa-solid fa-file-invoice-dollar', cor: 'laranja' },
            { rotulo: 'Pago este mês', valor: formatarMoeda(totalDoMes.value), detalhe: plural(pagamentosDoMes.value.length, 'pagamento'), icone: 'fa-solid fa-wallet', cor: 'azul', to: '/pagamentos' }
          ]
      }
    })

    // Pendências: cada uma vem de uma regra do sistema e leva para a tela onde se resolve
    const pendencias = computed(() => {
      const itensPendentes = []

      if (atrasadas.value.length) {
        const total = formatarMoeda(valorDe(atrasadas.value))
        itensPendentes.push(ehCanteirista.value
          ? { titulo: `Você tem ${plural(atrasadas.value.length, 'mensalidade atrasada', 'mensalidades atrasadas')}`, texto: `Total de ${total}. Se já pagou, avise o administrador da sua horta.`, icone: 'fa-solid fa-triangle-exclamation', cor: 'vermelho' }
          : { titulo: plural(atrasadas.value.length, 'mensalidade atrasada', 'mensalidades atrasadas'), texto: `Total de ${total}. Registre o pagamento assim que for feito.`, icone: 'fa-solid fa-triangle-exclamation', cor: 'vermelho', link: paginaDeMensalidades.value, acao: 'Ver mensalidades' })
      }

      if (ehAdmin.value && itensAbaixoDoMinimo.value.length) {
        const nomes = itensAbaixoDoMinimo.value.slice(0, 3).map(i => i.nome).join(', ')
        itensPendentes.push({ titulo: `${plural(itensAbaixoDoMinimo.value.length, 'item', 'itens')} abaixo do estoque mínimo`, texto: nomes + (itensAbaixoDoMinimo.value.length > 3 ? '…' : ''), icone: 'fa-solid fa-box-open', cor: 'laranja', link: '/inventario', acao: 'Ver inventário' })
      }

      if (ehAdmin.value && cargo.value !== 'admin_plataforma' && disponiveis.value) {
        itensPendentes.push({ titulo: plural(disponiveis.value, 'canteiro livre', 'canteiros livres'), texto: 'Pode ser entregue a quem está na fila de espera da horta.', icone: 'fa-solid fa-border-all', cor: 'azul', link: '/canteiros', acao: 'Ver canteiros' })
      }

      if (naoLidas.value) {
        itensPendentes.push({ titulo: plural(naoLidas.value, 'aviso não lido', 'avisos não lidos'), texto: notificacoes.value.find(n => !n.lida)?.titulo || '', icone: 'fa-regular fa-bell', cor: 'roxo', link: '/notificacoes', acao: 'Ler' })
      }

      return itensPendentes
    })

    // Busca só o que o perfil pode ver, para a API não responder "acesso negado"
    onMounted(async () => {
      const buscas = [
        canteirosService.getAll().then(r => { canteiros.value = lista(r) }),
        pagamentosService.getAll().then(r => { pagamentos.value = lista(r) }),
        store.dispatch('notificacoes/fetchNotificacoes')
      ]
      if (ehAdmin.value) buscas.push(inventarioService.getItens().then(r => { itens.value = lista(r) }))
      if (cobraMensalidades.value) buscas.push(mensalidadesService.getAll(tipoDoCargo(cargo.value)).then(r => { mensalidades.value = lista(r) }))
      if (cargo.value === 'admin_plataforma') buscas.push(associacoesService.getAll().then(r => { associacoes.value = lista(r) }))
      if (cargo.value === 'admin_horta_geral') buscas.push(dependentesService.getAll().then(r => { dependentes.value = lista(r) }))
      // O canteirista recebe só as próprias mensalidades (MensalidadeDaAssociacaoService)
      if (ehCanteirista.value) buscas.push(mensalidadesAssociacaoService.getAll().then(r => { mensalidades.value = lista(r) }))

      await Promise.allSettled(buscas)
      carregando.value = false
    })

    return {
      ROTULO_SITUACAO, situacao,
      carregando, canteiros, ehCanteirista,
      primeiroNome, nomeDoCargo, subtitulo, kpis, pendencias,
      statusDosCanteiros, ultimosPagamentos, minhasMensalidades, avisosRecentes,
      formatarMoeda, formatarNumero, formatarData, formaDePagamento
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
  margin: 0;
}

.gg-cabecalho p {
  margin: 4px 0 0;
  color: var(--gg-texto-suave);
}

.gg-kpis {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 16px;
  margin-bottom: 16px;
}

.gg-grade {
  display: grid;
  grid-template-columns: 1.6fr 1fr;
  gap: 16px;
  margin-bottom: 16px;
}

.gg-grade-meio {
  grid-template-columns: 1fr 1fr;
}

/* Pendências */
.gg-pendencias {
  list-style: none;
  margin: 0;
  padding: 0;
}

.gg-pendencias li {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 12px 0;
  border-bottom: 1px solid var(--gg-borda);
}

.gg-pendencias li:first-child {
  padding-top: 0;
}

.gg-pendencias li:last-child {
  border-bottom: 0;
  padding-bottom: 0;
}

.gg-pendencia-icone {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  flex-shrink: 0;
  display: grid;
  place-items: center;
}

.gg-pendencia-icone.vermelho { background: var(--gg-vermelho-fundo); color: var(--gg-vermelho); }
.gg-pendencia-icone.laranja { background: var(--gg-laranja-fundo); color: var(--gg-laranja); }
.gg-pendencia-icone.azul { background: var(--gg-azul-fundo); color: var(--gg-azul); }
.gg-pendencia-icone.roxo { background: var(--gg-roxo-fundo); color: var(--gg-roxo); }

.gg-pendencia-texto {
  flex: 1;
  min-width: 0;
}

.gg-pendencia-texto strong {
  display: block;
  color: var(--gg-texto);
  font-size: 14px;
}

.gg-pendencia-texto small {
  display: block;
  color: var(--gg-texto-suave);
  font-size: 13px;
}

.gg-tudo-certo {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 16px;
  border-radius: 12px;
  background: var(--gg-verde-fundo);
  color: var(--gg-verde);
  font-weight: 700;
}

/* Listas */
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
  font-size: 13px;
}

.gg-lista li:first-child {
  padding-top: 0;
}

.gg-lista li:last-child {
  border-bottom: 0;
  padding-bottom: 0;
}

.gg-lista-texto {
  flex: 1;
  min-width: 0;
}

.gg-lista-texto strong,
.gg-lista-texto small {
  display: block;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.gg-lista-texto strong {
  color: var(--gg-texto);
}

.gg-lista-texto small {
  color: var(--gg-texto-suave);
  font-size: 12px;
}

.gg-lista b {
  color: var(--gg-texto);
  white-space: nowrap;
}

.gg-ponto {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  flex-shrink: 0;
  background: var(--gg-borda-forte);
}

.gg-ponto.novo {
  background: var(--gg-marca);
}

.gg-etiqueta {
  font-size: 12px;
  color: var(--gg-texto-suave);
  background: var(--gg-superficie-2);
  border: 1px solid var(--gg-borda);
  border-radius: 999px;
  padding: 2px 10px;
  white-space: nowrap;
}

.gg-situacao {
  font-size: 12px;
  font-weight: 700;
  border-radius: 999px;
  padding: 3px 10px;
  white-space: nowrap;
}

.gg-situacao.paga { background: var(--gg-verde-fundo); color: var(--gg-verde); }
.gg-situacao.pendente { background: var(--gg-laranja-fundo); color: var(--gg-laranja); }
.gg-situacao.atrasada { background: var(--gg-vermelho-fundo); color: var(--gg-vermelho); }
.gg-situacao.cancelada { background: var(--gg-superficie-2); color: var(--gg-texto-suave); }

.gg-vazio {
  color: var(--gg-texto-fraco);
  margin: 0;
  padding: 12px 0;
}

@media (max-width: 991.98px) {
  .gg-kpis,
  .gg-grade,
  .gg-grade-meio {
    grid-template-columns: 1fr;
  }
}
</style>
