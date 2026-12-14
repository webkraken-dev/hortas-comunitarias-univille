<template>
  <div class="caixa">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
      <div>
        <h2 class="mb-0">{{ titulo }}</h2>
        <small class="text-muted">{{ subtitulo }}</small>
      </div>
      <div class="d-flex flex-wrap gap-2 no-print">
        <button class="btn btn-outline-secondary" @click="imprimir">
          <i class="fa-solid fa-print me-1"></i> Imprimir demonstrativo
        </button>
        <template v-if="podeLancar">
          <button class="btn btn-outline-secondary" @click="modalCategorias = true">
            <i class="fa-solid fa-tags me-1"></i> Categorias
          </button>
          <button class="btn btn-outline-danger" @click="abrirNovo(TIPO.SAIDA)">
            <i class="fa-solid fa-arrow-up me-1"></i> Nova saída
          </button>
          <button class="btn btn-success" @click="abrirNovo(TIPO.ENTRADA)">
            <i class="fa-solid fa-arrow-down me-1"></i> Nova entrada
          </button>
        </template>
      </div>
    </div>

    <!-- Associação: dois caixas que não se misturam -->
    <ul v-if="escopos.length > 1" class="nav nav-tabs mb-3 no-print" role="tablist">
      <li v-for="e in escopos" :key="e.id" class="nav-item" role="presentation">
        <button class="nav-link" :class="{ active: escopo === e.id }" role="tab" :aria-selected="escopo === e.id" @click="trocarEscopo(e.id)">
          <i :class="e.icone" class="me-1"></i> {{ e.label }}
          <span v-if="e.somenteLeitura" class="badge bg-secondary ms-1">consulta</span>
        </button>
      </li>
    </ul>

    <div v-if="somenteLeitura" class="alert alert-light border small py-2 no-print">
      <i class="fa-regular fa-eye me-1"></i>
      {{ cargoSlug === 'canteirista'
        ? 'Gestão à vista: aqui você acompanha todas as entradas e saídas da sua horta.'
        : 'Consulta: o caixa de cada horta é movimentado pela própria horta.' }}
    </div>

    <!-- Período e escopo -->
    <div class="filtros mb-3 no-print">
      <select v-if="escopo === 'horta' && listaHortas.length > 1" v-model="filtroHorta" class="form-select" aria-label="Horta">
        <option value="">Todas as hortas</option>
        <option v-for="h in listaHortas" :key="h.uuid" :value="h.uuid">{{ h.nome }}</option>
      </select>
      <select v-model="modoPeriodo" class="form-select" aria-label="Tipo de período">
        <option value="mes">Mês</option>
        <option value="ano">Ano</option>
        <option value="tudo">Todo o período</option>
      </select>
      <input v-if="modoPeriodo === 'mes'" v-model="mes" type="month" class="form-control" aria-label="Mês" />
      <select v-else-if="modoPeriodo === 'ano'" v-model.number="ano" class="form-select" aria-label="Ano">
        <option v-for="a in anosDisponiveis" :key="a" :value="a">{{ a }}</option>
      </select>
    </div>

    <p class="periodo-impressao">{{ titulo }}{{ nomeHortaFiltrada ? ` — ${nomeHortaFiltrada}` : '' }} · {{ rotuloPeriodo }}</p>

    <div v-if="erro" class="alert alert-danger">{{ erro }}</div>
    <div v-if="sucesso" class="alert alert-success no-print">{{ sucesso }}</div>

    <div v-if="carregando" class="text-center my-5">
      <div class="spinner-border text-success" role="status"><span class="visually-hidden">Carregando</span></div>
    </div>

    <template v-else>
      <!-- Resumo -->
      <div class="resumos mb-4">
        <div class="resumo">
          <span>Saldo anterior</span>
          <strong>{{ formatarCentavos(resumo.saldoAnterior) }}</strong>
          <small>{{ modoPeriodo === 'tudo' ? 'início do caixa' : `até ${formatarDataISO(diaAnterior(periodo.inicio))}` }}</small>
        </div>
        <div class="resumo entrada">
          <span>Entradas</span>
          <strong>{{ formatarCentavos(resumo.entradas) }}</strong>
          <small>{{ resumo.qtdEntradas }} lançamento(s)</small>
        </div>
        <div class="resumo saida">
          <span>Saídas</span>
          <strong>{{ formatarCentavos(resumo.saidas) }}</strong>
          <small>{{ resumo.qtdSaidas }} lançamento(s)</small>
        </div>
        <div class="resumo" :class="resumo.resultado >= 0 ? 'entrada' : 'saida'">
          <span>Resultado do período</span>
          <strong>{{ sinal(resumo.resultado) }}{{ formatarCentavos(Math.abs(resumo.resultado)) }}</strong>
          <small>entradas − saídas</small>
        </div>
        <div class="resumo destaque" :class="{ negativo: resumo.saldoFinal < 0 }">
          <span>Saldo em caixa</span>
          <strong>{{ formatarCentavos(resumo.saldoFinal) }}</strong>
          <small>{{ modoPeriodo === 'tudo' ? 'hoje' : `em ${formatarDataISO(periodo.fim)}` }}</small>
        </div>
      </div>

      <!-- Demonstrativo por categoria -->
      <div class="row g-3 mb-4">
        <div v-for="lado in demonstrativo" :key="lado.tipo" class="col-lg-6">
          <section class="painel h-100">
            <header class="painel-topo">
              <h6 class="mb-0" :class="lado.tipo === TIPO.ENTRADA ? 'text-success' : 'text-danger'">
                <i :class="lado.tipo === TIPO.ENTRADA ? 'fa-solid fa-arrow-down' : 'fa-solid fa-arrow-up'" class="me-1"></i>
                {{ lado.titulo }} por categoria
              </h6>
              <strong>{{ formatarCentavos(lado.total) }}</strong>
            </header>
            <div v-if="!lado.linhas.length" class="text-muted small p-3">Nenhuma {{ lado.tipo === TIPO.ENTRADA ? 'entrada' : 'saída' }} no período.</div>
            <table v-else class="table table-sm mb-0 demonstrativo">
              <tbody>
                <tr v-for="linha in lado.linhas" :key="linha.chave"
                  class="linha-categoria" :class="{ ativa: filtroCategoria === linha.chave && filtroTipo === String(lado.tipo) }"
                  tabindex="0" :title="'Ver lançamentos de ' + linha.nome"
                  @click="filtrarCategoria(lado.tipo, linha.chave)" @keydown.enter="filtrarCategoria(lado.tipo, linha.chave)">
                  <td class="w-50">
                    <span class="cor" :style="{ background: linha.cor }"></span>
                    {{ linha.nome }}
                    <small class="text-muted">({{ linha.qtd }})</small>
                    <div class="barra" aria-hidden="true">
                      <div :style="{ width: `${linha.percentual}%`, background: linha.cor }"></div>
                    </div>
                  </td>
                  <td class="text-end text-muted">{{ formatarPercentual(linha.percentual) }}</td>
                  <td class="text-end fw-semibold">{{ formatarCentavos(linha.total) }}</td>
                </tr>
              </tbody>
            </table>
          </section>
        </div>
      </div>

      <!-- Evolução mês a mês (ano ou todo o período) -->
      <section v-if="modoPeriodo !== 'mes' && evolucaoMensal.length" class="painel mb-4">
        <header class="painel-topo"><h6 class="mb-0">Evolução mês a mês</h6></header>
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Mês</th>
                <th class="text-end">Entradas</th>
                <th class="text-end">Saídas</th>
                <th class="text-end">Resultado</th>
                <th class="text-end">Saldo no fim do mês</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="m in evolucaoMensal" :key="m.mes">
                <td>{{ rotuloMes(m.mes) }}</td>
                <td class="text-end text-success">{{ formatarCentavos(m.entradas) }}</td>
                <td class="text-end text-danger">{{ formatarCentavos(m.saidas) }}</td>
                <td class="text-end" :class="m.entradas - m.saidas >= 0 ? 'text-success' : 'text-danger'">
                  {{ sinal(m.entradas - m.saidas) }}{{ formatarCentavos(Math.abs(m.entradas - m.saidas)) }}
                </td>
                <td class="text-end fw-semibold">{{ formatarCentavos(m.saldo) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <!-- Extrato -->
      <section class="painel">
        <header class="painel-topo flex-wrap gap-2">
          <h6 class="mb-0">Extrato detalhado</h6>
          <div class="d-flex flex-wrap gap-2 no-print">
            <input v-model.trim="busca" type="search" class="form-control form-control-sm" placeholder="Buscar descrição" aria-label="Buscar descrição" />
            <select v-model="filtroTipo" class="form-select form-select-sm" aria-label="Filtrar por tipo">
              <option value="">Entradas e saídas</option>
              <option :value="String(TIPO.ENTRADA)">Só entradas</option>
              <option :value="String(TIPO.SAIDA)">Só saídas</option>
            </select>
            <select v-model="filtroCategoria" class="form-select form-select-sm" aria-label="Filtrar por categoria">
              <option value="">Todas as categorias</option>
              <option v-for="c in categoriasNoPeriodo" :key="c.chave" :value="c.chave">{{ c.nome }}</option>
            </select>
            <button v-if="temFiltroExtrato" class="btn btn-sm btn-link" @click="limparFiltros">Limpar</button>
          </div>
        </header>

        <div v-if="!extrato.length" class="text-muted text-center p-4">
          {{ lancamentosDoEscopo.length ? 'Nenhum lançamento encontrado para os filtros escolhidos.' : 'Nenhum lançamento no caixa ainda.' }}
        </div>
        <div v-else class="table-responsive">
          <table class="table table-hover align-middle mb-0 extrato">
            <thead class="table-light">
              <tr>
                <th>Data</th>
                <th>Descrição</th>
                <th>Categoria</th>
                <th v-if="mostrarColunaHorta">Horta</th>
                <th class="text-end">Entrada</th>
                <th class="text-end">Saída</th>
                <th v-if="!temFiltroExtrato" class="text-end">Saldo</th>
                <th v-if="podeLancar" class="no-print"><span class="visually-hidden">Ações</span></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="l in extrato" :key="l.uuid">
                <td class="text-nowrap">{{ formatarDataISO(l.data_do_lancamento) }}</td>
                <td>
                  {{ l.descricao_do_lancamento }}
                  <span v-if="l.pagamento_uuid" class="badge bg-light text-success border ms-1" title="Lançado automaticamente ao registrar o pagamento da mensalidade">automático</span>
                  <a v-if="l.url_anexo" :href="l.url_anexo" target="_blank" rel="noopener noreferrer" class="ms-1 small no-print" title="Abrir comprovante">
                    <i class="fa-solid fa-paperclip"></i><span class="visually-hidden">Comprovante</span>
                  </a>
                </td>
                <td>
                  <span class="cor" :style="{ background: corDaCategoria(l) }"></span>
                  {{ nomeDaCategoria(l) }}
                </td>
                <td v-if="mostrarColunaHorta">{{ nomeHorta(l.horta_uuid) }}</td>
                <td class="text-end text-success text-nowrap">{{ ehEntrada(l) ? formatarCentavos(l.valor_em_centavos) : '' }}</td>
                <td class="text-end text-danger text-nowrap">{{ ehEntrada(l) ? '' : formatarCentavos(l.valor_em_centavos) }}</td>
                <td v-if="!temFiltroExtrato" class="text-end text-nowrap fw-semibold" :class="{ 'text-danger': saldoApos[l.uuid] < 0 }">
                  {{ formatarCentavos(saldoApos[l.uuid]) }}
                </td>
                <td v-if="podeLancar" class="text-end text-nowrap no-print">
                  <template v-if="!l.pagamento_uuid">
                    <button class="btn btn-sm btn-link p-1" :aria-label="`Editar ${l.descricao_do_lancamento}`" @click="editar(l)">
                      <i class="fa-regular fa-pen-to-square"></i>
                    </button>
                    <button class="btn btn-sm btn-link text-danger p-1" :disabled="excluindo === l.uuid" :aria-label="`Excluir ${l.descricao_do_lancamento}`" @click="excluir(l)">
                      <i class="fa-regular fa-trash-can"></i>
                    </button>
                  </template>
                </td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="fw-semibold">
                <td :colspan="mostrarColunaHorta ? 4 : 3">Total {{ temFiltroExtrato ? 'filtrado' : 'do período' }}</td>
                <td class="text-end text-success text-nowrap">{{ formatarCentavos(totaisExtrato.entradas) }}</td>
                <td class="text-end text-danger text-nowrap">{{ formatarCentavos(totaisExtrato.saidas) }}</td>
                <td v-if="!temFiltroExtrato" class="text-end text-nowrap">{{ formatarCentavos(resumo.saldoFinal) }}</td>
                <td v-if="podeLancar" class="no-print"></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </section>
    </template>

    <LancamentoModal
      v-if="modalLancamento"
      :escopo="escopo"
      :categorias="categorias"
      :lancamento="editando"
      :tipo-inicial="tipoNovo"
      @fechar="fecharLancamento"
      @salvo="aoSalvar"
    />

    <CategoriasModal
      v-if="modalCategorias"
      :escopo="escopo"
      :categorias="categorias"
      @fechar="modalCategorias = false"
      @alterado="carregarCategorias"
    />
  </div>
</template>

<script>
import { ref, computed, onMounted, watch } from 'vue'
import { useStore } from 'vuex'
import api from '@/services/api'
import caixaService, { TIPO } from '@/services/caixa.service'
import LancamentoModal from '@/components/caixa/LancamentoModal.vue'
import CategoriasModal from '@/components/caixa/CategoriasModal.vue'
import { podeFazer } from '@/utils/permissoes'
import { formatarCentavos, formatarDataISO, indexarPorUuid, listaDaResposta } from '@/utils/format'

const SEM_CATEGORIA = 'sem-categoria'
const COR_SEM_CATEGORIA = '#9E9E9E'
const MESES = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro']

const hoje = new Date()
const pad = n => String(n).padStart(2, '0')
const dataDe = l => String(l.data_do_lancamento || '').substring(0, 10)
const valorDe = l => Number(l.valor_em_centavos) || 0

// Caixa (entradas e saídas) com demonstrativo:
//  * admin da horta: movimenta o caixa da própria horta;
//  * canteirista: consulta o caixa da horta (gestão à vista);
//  * admin da associação: movimenta o caixa da associação e consulta o caixa das hortas.
// A horta e o canteirista não enxergam o caixa da associação (a API também bloqueia).
export default {
  name: 'CaixaFinanceiro',
  components: { LancamentoModal, CategoriasModal },
  setup() {
    const store = useStore()
    const cargoSlug = computed(() => store.getters['auth/cargoSlug'])

    const escopos = computed(() => {
      const lista = []
      if (podeFazer(cargoSlug.value, 'caixaAssociacao', 'ver')) {
        lista.push({ id: 'associacao', label: 'Caixa da associação', icone: 'fa-solid fa-building', somenteLeitura: false })
      }
      if (podeFazer(cargoSlug.value, 'caixaHorta', 'ver')) {
        lista.push({
          id: 'horta',
          label: cargoSlug.value === 'admin_associacao_geral' ? 'Caixa das hortas' : 'Caixa da horta',
          icone: 'fa-solid fa-seedling',
          somenteLeitura: !podeFazer(cargoSlug.value, 'caixaHorta', 'lancar')
        })
      }
      return lista
    })
    const escopo = ref(escopos.value[0]?.id || 'horta')
    const podeLancar = computed(() =>
      podeFazer(cargoSlug.value, escopo.value === 'horta' ? 'caixaHorta' : 'caixaAssociacao', 'lancar'))
    const somenteLeitura = computed(() => !podeLancar.value)

    const titulo = computed(() => escopos.value.find(e => e.id === escopo.value)?.label || 'Caixa')
    const subtitulo = computed(() => {
      if (escopo.value === 'associacao') return 'Entradas e saídas da associação. As hortas não têm acesso a este caixa.'
      if (cargoSlug.value === 'admin_associacao_geral') return 'Entradas e saídas de cada horta da associação (somente consulta).'
      if (podeLancar.value) return 'Registre as entradas e saídas da horta. Os canteiristas acompanham este demonstrativo.'
      return 'Todas as entradas e saídas da sua horta.'
    })

    // ---------- Dados ----------
    const lancamentos = ref({ horta: [], associacao: [] })
    const categorias = ref([])
    const hortas = ref({})
    const carregando = ref(false)
    const erro = ref('')
    const sucesso = ref('')

    const mensagemDe = (e, padrao) => {
      const corpo = e.response?.data || {}
      return corpo.error || corpo.message || padrao
    }

    const carregarLancamentos = async () => {
      carregando.value = true
      erro.value = ''
      try {
        const resposta = await caixaService.listar(escopo.value)
        lancamentos.value = { ...lancamentos.value, [escopo.value]: listaDaResposta(resposta) }
      } catch (e) {
        erro.value = mensagemDe(e, 'Não foi possível carregar o caixa.')
      } finally {
        carregando.value = false
      }
    }

    // Só quem lança precisa da lista de categorias; quem consulta recebe o nome junto do lançamento
    const carregarCategorias = async () => {
      if (!podeLancar.value) { categorias.value = []; return }
      try {
        const lista = listaDaResposta(await caixaService.listarCategorias())
        categorias.value = lista.filter(c => (escopo.value === 'horta' ? c.horta_uuid : c.associacao_uuid && !c.horta_uuid))
      } catch {
        categorias.value = []
      }
    }

    const carregarHortas = async () => {
      if (cargoSlug.value !== 'admin_associacao_geral') return
      try {
        hortas.value = indexarPorUuid(listaDaResposta(await api.get('/hortas')).map(h => ({
          ...h, uuid: h.uuid || h.id, nome: h.nome || h.nome_da_horta
        })))
      } catch { /* sem nomes das hortas: a coluna mostra "—" */ }
    }

    const trocarEscopo = id => {
      if (escopo.value === id) return
      escopo.value = id
      limparFiltros()
      sucesso.value = ''
    }

    watch(escopo, () => { carregarLancamentos(); carregarCategorias() })

    // ---------- Filtros ----------
    const filtroHorta = ref('')
    const modoPeriodo = ref('mes')
    const mes = ref(`${hoje.getFullYear()}-${pad(hoje.getMonth() + 1)}`)
    const ano = ref(hoje.getFullYear())
    const busca = ref('')
    const filtroTipo = ref('')
    const filtroCategoria = ref('')

    const listaHortas = computed(() =>
      Object.values(hortas.value).sort((a, b) => String(a.nome).localeCompare(String(b.nome), 'pt-BR')))
    const nomeHorta = uuid => hortas.value[uuid]?.nome || '—'
    const nomeHortaFiltrada = computed(() => (escopo.value === 'horta' && filtroHorta.value ? nomeHorta(filtroHorta.value) : ''))
    const mostrarColunaHorta = computed(() => escopo.value === 'horta' && !filtroHorta.value && listaHortas.value.length > 1)

    const lancamentosDoEscopo = computed(() =>
      (lancamentos.value[escopo.value] || [])
        .filter(l => !(escopo.value === 'horta' && filtroHorta.value) || l.horta_uuid === filtroHorta.value))

    const anosDisponiveis = computed(() => {
      const anos = new Set([hoje.getFullYear()])
      lancamentosDoEscopo.value.forEach(l => { const a = Number(dataDe(l).substring(0, 4)); if (a) anos.add(a) })
      return [...anos].sort((a, b) => b - a)
    })

    // Período em datas "AAAA-MM-DD" (comparação de texto, sem fuso)
    const periodo = computed(() => {
      if (modoPeriodo.value === 'mes' && mes.value) {
        const [a, m] = mes.value.split('-').map(Number)
        const ultimoDia = new Date(a, m, 0).getDate()
        return { inicio: `${mes.value}-01`, fim: `${mes.value}-${pad(ultimoDia)}` }
      }
      if (modoPeriodo.value === 'ano') return { inicio: `${ano.value}-01-01`, fim: `${ano.value}-12-31` }
      return { inicio: '0000-01-01', fim: '9999-12-31' }
    })
    const rotuloPeriodo = computed(() => {
      if (modoPeriodo.value === 'mes' && mes.value) return rotuloMes(mes.value)
      if (modoPeriodo.value === 'ano') return `Ano de ${ano.value}`
      return 'Todo o período'
    })
    const diaAnterior = iso => {
      const [a, m, d] = iso.split('-').map(Number)
      const data = new Date(a, m - 1, d - 1)
      return `${data.getFullYear()}-${pad(data.getMonth() + 1)}-${pad(data.getDate())}`
    }
    const rotuloMes = aaaaMm => {
      const [a, m] = aaaaMm.split('-').map(Number)
      return `${MESES[m - 1]} de ${a}`.replace(/^./, c => c.toUpperCase())
    }

    const ehEntrada = l => Number(l.tipo) === TIPO.ENTRADA
    const efeito = l => (ehEntrada(l) ? valorDe(l) : -valorDe(l))

    // Ordem cronológica (mais antigo primeiro) para o saldo acumulado
    const cronologica = lista => lista.slice().sort((a, b) =>
      dataDe(a).localeCompare(dataDe(b)) || String(a.data_de_criacao || '').localeCompare(String(b.data_de_criacao || '')))

    const doPeriodo = computed(() => cronologica(lancamentosDoEscopo.value.filter(l => {
      const d = dataDe(l)
      return d >= periodo.value.inicio && d <= periodo.value.fim
    })))

    const resumo = computed(() => {
      const saldoAnterior = lancamentosDoEscopo.value
        .filter(l => dataDe(l) < periodo.value.inicio)
        .reduce((s, l) => s + efeito(l), 0)
      const entradas = doPeriodo.value.filter(ehEntrada)
      const saidas = doPeriodo.value.filter(l => !ehEntrada(l))
      const totalEntradas = entradas.reduce((s, l) => s + valorDe(l), 0)
      const totalSaidas = saidas.reduce((s, l) => s + valorDe(l), 0)
      return {
        saldoAnterior,
        entradas: totalEntradas,
        saidas: totalSaidas,
        qtdEntradas: entradas.length,
        qtdSaidas: saidas.length,
        resultado: totalEntradas - totalSaidas,
        saldoFinal: saldoAnterior + totalEntradas - totalSaidas
      }
    })

    // Saldo depois de cada lançamento do período
    const saldoApos = computed(() => {
      let saldo = resumo.value.saldoAnterior
      const mapa = {}
      doPeriodo.value.forEach(l => { saldo += efeito(l); mapa[l.uuid] = saldo })
      return mapa
    })

    // ---------- Categorias ----------
    const chaveDaCategoria = l => l.categoria_uuid || SEM_CATEGORIA
    const nomeDaCategoria = l => l.categoria?.nome || (l.categoria_uuid ? 'Categoria removida' : 'Sem categoria')
    const corDaCategoria = l => l.categoria?.cor || COR_SEM_CATEGORIA

    const demonstrativo = computed(() => [TIPO.ENTRADA, TIPO.SAIDA].map(tipo => {
      const doTipo = doPeriodo.value.filter(l => Number(l.tipo) === tipo)
      const total = doTipo.reduce((s, l) => s + valorDe(l), 0)
      const grupos = {}
      doTipo.forEach(l => {
        const chave = chaveDaCategoria(l)
        grupos[chave] ||= { chave, nome: nomeDaCategoria(l), cor: corDaCategoria(l), total: 0, qtd: 0 }
        grupos[chave].total += valorDe(l)
        grupos[chave].qtd += 1
      })
      const linhas = Object.values(grupos)
        .map(g => ({ ...g, percentual: total ? (g.total / total) * 100 : 0 }))
        .sort((a, b) => b.total - a.total)
      return { tipo, titulo: tipo === TIPO.ENTRADA ? 'Entradas' : 'Saídas', total, linhas }
    }))

    const categoriasNoPeriodo = computed(() => {
      const mapa = {}
      doPeriodo.value.forEach(l => { mapa[chaveDaCategoria(l)] = { chave: chaveDaCategoria(l), nome: nomeDaCategoria(l) } })
      return Object.values(mapa).sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'))
    })

    const filtrarCategoria = (tipo, chave) => {
      const mesmo = filtroCategoria.value === chave && filtroTipo.value === String(tipo)
      filtroTipo.value = mesmo ? '' : String(tipo)
      filtroCategoria.value = mesmo ? '' : chave
    }

    // ---------- Evolução mensal ----------
    const evolucaoMensal = computed(() => {
      const meses = {}
      doPeriodo.value.forEach(l => {
        const m = dataDe(l).substring(0, 7)
        meses[m] ||= { mes: m, entradas: 0, saidas: 0 }
        if (ehEntrada(l)) meses[m].entradas += valorDe(l)
        else meses[m].saidas += valorDe(l)
      })
      let saldo = resumo.value.saldoAnterior
      return Object.values(meses)
        .sort((a, b) => a.mes.localeCompare(b.mes))
        .map(m => { saldo += m.entradas - m.saidas; return { ...m, saldo } })
    })

    // ---------- Extrato ----------
    const temFiltroExtrato = computed(() => !!(busca.value || filtroTipo.value || filtroCategoria.value))
    const extrato = computed(() => {
      const termo = busca.value.toLocaleLowerCase('pt-BR')
      return doPeriodo.value
        .filter(l => !filtroTipo.value || String(l.tipo) === filtroTipo.value)
        .filter(l => !filtroCategoria.value || chaveDaCategoria(l) === filtroCategoria.value)
        .filter(l => !termo || String(l.descricao_do_lancamento).toLocaleLowerCase('pt-BR').includes(termo))
        .slice()
        .reverse()
    })
    const totaisExtrato = computed(() => ({
      entradas: extrato.value.filter(ehEntrada).reduce((s, l) => s + valorDe(l), 0),
      saidas: extrato.value.filter(l => !ehEntrada(l)).reduce((s, l) => s + valorDe(l), 0)
    }))
    const limparFiltros = () => { busca.value = ''; filtroTipo.value = ''; filtroCategoria.value = '' }

    // ---------- Ações ----------
    const modalLancamento = ref(false)
    const modalCategorias = ref(false)
    const editando = ref(null)
    const tipoNovo = ref(TIPO.ENTRADA)
    const excluindo = ref(null)

    const abrirNovo = tipo => { editando.value = null; tipoNovo.value = tipo; sucesso.value = ''; modalLancamento.value = true }
    const editar = l => { editando.value = l; sucesso.value = ''; modalLancamento.value = true }
    const fecharLancamento = () => { modalLancamento.value = false; editando.value = null }

    const aoSalvar = salvo => {
      sucesso.value = `${ehEntrada(salvo) ? 'Entrada' : 'Saída'} de ${formatarCentavos(salvo.valor_em_centavos)} ${editando.value ? 'atualizada' : 'registrada'}.`
      fecharLancamento()
      carregarLancamentos()
    }

    const excluir = async l => {
      if (!confirm(`Excluir o lançamento "${l.descricao_do_lancamento}" de ${formatarCentavos(l.valor_em_centavos)}?`)) return
      excluindo.value = l.uuid
      erro.value = ''
      sucesso.value = ''
      try {
        await caixaService.excluir(escopo.value, l.uuid)
        sucesso.value = 'Lançamento excluído.'
        await carregarLancamentos()
      } catch (e) {
        erro.value = mensagemDe(e, 'Não foi possível excluir o lançamento.')
      } finally {
        excluindo.value = null
      }
    }

    const imprimir = () => window.print()

    const formatarPercentual = p => `${p.toLocaleString('pt-BR', { maximumFractionDigits: 1 })}%`
    const sinal = v => (v > 0 ? '+ ' : v < 0 ? '− ' : '')

    onMounted(() => {
      carregarLancamentos()
      carregarCategorias()
      carregarHortas()
    })

    return {
      TIPO, cargoSlug,
      escopos, escopo, trocarEscopo, podeLancar, somenteLeitura, titulo, subtitulo,
      carregando, erro, sucesso, categorias, carregarCategorias,
      filtroHorta, listaHortas, nomeHorta, nomeHortaFiltrada, mostrarColunaHorta,
      modoPeriodo, mes, ano, anosDisponiveis, periodo, rotuloPeriodo, diaAnterior, rotuloMes,
      lancamentosDoEscopo, resumo, saldoApos, demonstrativo, evolucaoMensal,
      busca, filtroTipo, filtroCategoria, categoriasNoPeriodo, filtrarCategoria, temFiltroExtrato, limparFiltros,
      extrato, totaisExtrato, ehEntrada, nomeDaCategoria, corDaCategoria,
      modalLancamento, modalCategorias, editando, tipoNovo, excluindo,
      abrirNovo, editar, fecharLancamento, aoSalvar, excluir, imprimir,
      formatarCentavos, formatarDataISO, formatarPercentual, sinal
    }
  }
}
</script>

<style scoped>
.caixa {
  padding: 20px;
}

.filtros {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.filtros .form-select,
.filtros .form-control {
  width: auto;
  min-width: 0;
}

.resumos {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
  gap: 12px;
}

.resumo {
  background: var(--gg-superficie);
  border: 1px solid var(--gg-borda);
  border-radius: var(--gg-raio, 12px);
  padding: 14px 16px;
  display: flex;
  flex-direction: column;
  gap: 2px;
}

.resumo span {
  font-size: 12px;
  color: var(--gg-texto-suave);
  text-transform: uppercase;
  letter-spacing: 0.04em;
  font-weight: 700;
}

.resumo strong {
  font-size: 20px;
  color: var(--gg-texto);
  font-variant-numeric: tabular-nums;
}

.resumo small {
  color: var(--gg-texto-suave);
  font-size: 12px;
}

.resumo.entrada strong {
  color: var(--gg-verde, #198754);
}

.resumo.saida strong {
  color: var(--gg-vermelho, #dc3545);
}

.resumo.destaque {
  background: var(--gg-verde-fundo, #e8f5e9);
  border-color: var(--gg-verde-borda, #c8e6c9);
}

.resumo.destaque.negativo {
  background: var(--gg-vermelho-fundo, #fdecea);
  border-color: var(--gg-vermelho, #dc3545);
}

.resumo.destaque.negativo strong {
  color: var(--gg-vermelho, #dc3545);
}

.painel {
  background: var(--gg-superficie);
  border: 1px solid var(--gg-borda);
  border-radius: var(--gg-raio, 12px);
  overflow: hidden;
}

.painel-topo {
  display: flex;
  justify-content: space-between;
  align-items: center;
  padding: 12px 16px;
  border-bottom: 1px solid var(--gg-borda);
}

.painel-topo .form-control,
.painel-topo .form-select {
  width: auto;
}

.painel-topo .form-select,
.filtros .form-select {
  padding-right: 2.25rem;
}

.painel table {
  font-variant-numeric: tabular-nums;
}

.painel table td:first-child,
.painel table th:first-child {
  padding-left: 16px;
}

.painel table td:last-child,
.painel table th:last-child {
  padding-right: 16px;
}

.cor {
  display: inline-block;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  margin-right: 4px;
}

.barra {
  height: 4px;
  background: var(--gg-borda);
  border-radius: 2px;
  margin-top: 4px;
  overflow: hidden;
}

.barra div {
  height: 100%;
  border-radius: 2px;
}

.linha-categoria {
  cursor: pointer;
}

.linha-categoria:hover td,
.linha-categoria.ativa td {
  background: var(--gg-marca-clara, rgba(25, 135, 84, 0.08));
}

.periodo-impressao {
  display: none;
}

@media print {
  .no-print {
    display: none !important;
  }

  .periodo-impressao {
    display: block;
    font-weight: 600;
  }

  .caixa {
    padding: 0;
  }

  .painel,
  .resumo {
    break-inside: avoid;
  }
}
</style>

<style>
/* Impressão do demonstrativo: só o conteúdo da página */
@media print {
  .gg-sidebar,
  .gg-topbar,
  .gg-rodape,
  .gg-fundo-escuro {
    display: none !important;
  }
}
</style>
