<template>
  <div class="container-fluid px-4 mt-4">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
      <div>
        <h2 class="fw-bold mb-1">Gestão de Usuários</h2>
        <p class="text-muted mb-0">Consulte, cadastre e altere os usuários, seus vínculos e status de acesso.</p>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <button v-if="podeCriar" type="button" class="btn btn-success" :disabled="isLoading" @click="abrirFormulario('criar')">
          <i class="fas fa-plus me-2" aria-hidden="true"></i>Novo usuário
        </button>
        <button type="button" class="btn btn-outline-success" :disabled="isLoading" @click="carregarDados">
          <i class="fas fa-rotate-right me-2" aria-hidden="true"></i>Atualizar
        </button>
      </div>
    </div>

    <div v-if="aviso" class="alert alert-success d-flex justify-content-between align-items-center" role="status">
      <span>{{ aviso }}</span>
      <button type="button" class="btn-close" aria-label="Fechar aviso" @click="aviso = ''"></button>
    </div>

    <div class="row g-3 mb-4" :aria-busy="isLoading">
      <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-body">
            <p class="text-muted small mb-1">Total de usuários</p>
            <h3 class="fw-bold text-success mb-0">{{ isLoading ? '—' : total }}</h3>
          </div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-body">
            <p class="text-muted small mb-2">Distribuição por cargo</p>
            <span v-if="isLoading" class="text-muted">—</span>
            <ul v-else-if="distribuicaoCargos.length" class="list-unstyled small mb-0">
              <li v-for="cargo in distribuicaoCargos" :key="cargo.uuid" class="d-flex justify-content-between gap-2">
                <span>{{ cargo.nome }}</span><strong>{{ cargo.quantidade }}</strong>
              </li>
            </ul>
            <span v-else class="text-muted small">Nenhum usuário cadastrado.</span>
          </div>
        </div>
      </div>
      <div class="col-md-4">
        <div class="card border-0 shadow-sm h-100">
          <div class="card-body">
            <p class="text-muted small mb-2">Ativos vs. inativos</p>
            <span v-if="isLoading" class="text-muted">—</span>
            <div v-else class="d-flex flex-wrap gap-3">
              <span class="text-success"><strong>{{ totalAtivos }}</strong> ativos</span>
              <span class="text-secondary"><strong>{{ total - totalAtivos }}</strong> inativos</span>
            </div>
            <p class="text-muted small mt-2 mb-0">Inativos incluem bloqueados, suspensos e pendentes.</p>
          </div>
        </div>
      </div>
    </div>

    <div v-if="erroLista" class="alert alert-danger" role="alert">
      {{ erroLista }}
      <button type="button" class="btn btn-sm btn-outline-danger ms-2" :disabled="isLoading" @click="carregarDados">
        Tentar novamente
      </button>
    </div>
    <output v-if="avisoReferencias" class="alert alert-warning">{{ avisoReferencias }}</output>

    <div class="card border-0 shadow-sm mb-3">
      <div class="card-body">
        <div class="row align-items-center g-3">
          <div class="col-md-9">
            <FormInput
              id="usuarios-busca"
              v-model="busca"
              label="Buscar usuários"
              type="search"
              placeholder="Nome, e-mail ou CPF"
              :disabled="isLoading"
            />
          </div>
          <div class="col-md-3">
            <button
              type="button"
              class="btn btn-outline-secondary w-100"
              aria-controls="usuarios-filtros"
              :aria-expanded="mostrarFiltros"
              @click="mostrarFiltros = !mostrarFiltros"
            >
              <i class="fas fa-filter me-2" aria-hidden="true"></i>Filtros
            </button>
          </div>
        </div>
        <div v-if="mostrarFiltros" id="usuarios-filtros" class="row g-3 border-top pt-3">
          <div class="col-md-4">
            <label for="usuarios-cargo" class="form-label">Cargo</label>
            <select id="usuarios-cargo" v-model="filtros.cargo" class="form-select" :disabled="isLoading">
              <option value="">Todos os cargos</option>
              <option v-for="item in opcoesCargos" :key="item.uuid" :value="item.uuid">{{ item.nome }}</option>
            </select>
          </div>
          <div class="col-md-4">
            <label for="usuarios-associacao" class="form-label">Associação</label>
            <select id="usuarios-associacao" v-model="filtros.associacao" class="form-select" :disabled="isLoading">
              <option value="">Todas as associações</option>
              <option v-for="item in opcoesAssociacoes" :key="item.uuid" :value="item.uuid">{{ item.nome }}</option>
            </select>
          </div>
          <div class="col-md-4">
            <label for="usuarios-horta" class="form-label">Horta</label>
            <select id="usuarios-horta" v-model="filtros.horta" class="form-select" :disabled="isLoading">
              <option value="">Todas as hortas</option>
              <option v-for="item in opcoesHortas" :key="item.uuid" :value="item.uuid">{{ item.nome }}</option>
            </select>
          </div>
          <div class="col-12 text-end">
            <button type="button" class="btn btn-sm btn-outline-secondary" @click="limparFiltros">Limpar busca e filtros</button>
          </div>
        </div>
      </div>
    </div>

    <output v-if="isLoading" class="text-center py-5">
      <div class="spinner-border text-success" aria-hidden="true"></div>
      <p class="mt-2">Carregando usuários...</p>
    </output>
    <div v-else-if="!erroLista" class="card border-0 shadow-sm">
      <div class="px-4 py-3 border-bottom">
        <h6 class="mb-0 fw-semibold">Lista de usuários — {{ listaFiltrada.length }} de {{ total }}</h6>
      </div>
      <output v-if="!listaFiltrada.length" class="text-center py-5 text-muted">
        <i class="fas fa-users fa-2x mb-3 d-block opacity-25" aria-hidden="true"></i>
        <p>{{ total ? 'Nenhum usuário corresponde à busca e aos filtros.' : 'Nenhum usuário cadastrado.' }}</p>
        <button v-if="total" type="button" class="btn btn-outline-secondary btn-sm" @click="limparFiltros">Limpar busca e filtros</button>
      </output>
      <div v-else class="table-responsive">
        <table class="table table-hover align-middle mb-0">
          <caption class="visually-hidden">Usuários cadastrados, seus vínculos e status de acesso</caption>
          <thead class="table-light">
            <tr>
              <th scope="col" class="px-4">Nome</th>
              <th scope="col">E-mail</th>
              <th scope="col">CPF</th>
              <th scope="col">Cargo</th>
              <th scope="col">Associação</th>
              <th scope="col">Horta</th>
              <th scope="col">Status</th>
              <th scope="col" class="text-end px-4">Ações</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="usuario in listaFiltrada" :key="usuario.uuid">
              <td class="px-4 fw-semibold">{{ usuario.nome_completo || usuario.apelido || '—' }}</td>
              <td>{{ usuario.email || '—' }}</td>
              <td class="text-nowrap">{{ formatarCpf(usuario.cpf) }}</td>
              <td>{{ nomeVinculo(usuario, 'cargo') }}</td>
              <td>{{ nomeVinculo(usuario, 'associacao') }}</td>
              <td>{{ nomeVinculo(usuario, 'horta') }}</td>
              <td>
                <span class="badge" :class="estaAtivo(usuario) ? 'bg-success' : 'bg-secondary'">{{ nomeStatus(usuario) }}</span>
              </td>
              <td class="text-end px-4 text-nowrap">
                <button type="button" class="btn btn-sm btn-link text-secondary p-1 me-1" title="Visualizar" :aria-label="`Visualizar ${nomeDe(usuario)}`" @click="visualizar(usuario, $event)">
                  <i class="fas fa-eye" aria-hidden="true"></i>
                </button>
                <button v-if="podeEditar(usuario)" type="button" class="btn btn-sm btn-link text-secondary p-1 me-1" title="Editar" :aria-label="`Editar ${nomeDe(usuario)}`" @click="abrirFormulario('editar', usuario)">
                  <i class="fas fa-pen-to-square" aria-hidden="true"></i>
                </button>
                <button v-if="podeExcluir(usuario)" type="button" class="btn btn-sm btn-link text-danger p-1" title="Excluir" :aria-label="`Excluir ${nomeDe(usuario)}`" @click="abrirExclusao(usuario)">
                  <i class="fas fa-trash" aria-hidden="true"></i>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <Teleport to="body">
      <!-- Visualizar: dados do usuário e, para o admin da plataforma, as permissões individuais -->
      <template v-if="usuarioSelecionado">
        <div ref="modalUsuario" class="modal d-block" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="usuario-detalhes-titulo" @click.self="fecharModal" @keydown.esc="fecharModal" @keydown.tab="conterFoco">
          <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
              <div class="modal-header">
                <h5 id="usuario-detalhes-titulo" class="modal-title">Visualizar usuário</h5>
                <button type="button" class="btn-close" aria-label="Fechar" :disabled="salvandoPermissoes" @click="fecharModal"></button>
              </div>
              <div class="modal-body">
                <dl class="row">
                  <dt class="col-sm-3">Nome</dt><dd class="col-sm-9">{{ usuarioSelecionado.nome_completo || '—' }}</dd>
                  <dt class="col-sm-3">Apelido</dt><dd class="col-sm-9">{{ usuarioSelecionado.apelido || '—' }}</dd>
                  <dt class="col-sm-3">E-mail</dt><dd class="col-sm-9">{{ usuarioSelecionado.email || '—' }}</dd>
                  <dt class="col-sm-3">CPF</dt><dd class="col-sm-9">{{ formatarCpf(usuarioSelecionado.cpf) }}</dd>
                  <template v-if="usuarioSelecionado.data_de_nascimento">
                    <dt class="col-sm-3">Data de nascimento</dt><dd class="col-sm-9">{{ formatarData(usuarioSelecionado.data_de_nascimento) }}</dd>
                  </template>
                  <template v-if="usuarioSelecionado.dias_ausente != null">
                    <dt class="col-sm-3">Dias de ausência</dt><dd class="col-sm-9">{{ usuarioSelecionado.dias_ausente }}</dd>
                  </template>
                  <dt class="col-sm-3">Cargo</dt><dd class="col-sm-9">{{ nomeVinculo(usuarioSelecionado, 'cargo') }}</dd>
                  <dt class="col-sm-3">Associação</dt><dd class="col-sm-9">{{ nomeVinculo(usuarioSelecionado, 'associacao') }}</dd>
                  <dt class="col-sm-3">Horta</dt><dd class="col-sm-9">{{ nomeVinculo(usuarioSelecionado, 'horta') }}</dd>
                  <dt class="col-sm-3">Status</dt><dd class="col-sm-9">{{ nomeStatus(usuarioSelecionado) }}</dd>
                </dl>
                <hr />
                <PermissoesUsuario v-if="gerenciaPermissoes" :key="usuarioSelecionado.uuid" :usuario="usuarioSelecionado" @ocupado="salvandoPermissoes = $event" />
                <section v-else><h6>Permissões</h6><p class="text-muted">A gestão de permissões está disponível para o administrador da plataforma.</p></section>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-secondary" :disabled="salvandoPermissoes" @click="fecharModal">Fechar</button>
                <button v-if="podeEditar(usuarioSelecionado)" type="button" class="btn btn-success" :disabled="salvandoPermissoes" @click="editarSelecionado">
                  <i class="fas fa-pen-to-square me-2" aria-hidden="true"></i>Editar
                </button>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-backdrop show"></div>
      </template>

      <!-- Cadastrar e editar usam o mesmo formulário -->
      <template v-if="formulario.aberto">
        <div class="modal d-block" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="usuario-form-titulo" @keydown.esc="fecharFormulario">
          <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <form class="modal-content" novalidate @submit.prevent="salvarFormulario">
              <div class="modal-header">
                <h5 id="usuario-form-titulo" class="modal-title fw-bold">{{ formulario.modo === 'criar' ? 'Cadastrar usuário' : 'Editar usuário' }}</h5>
                <button type="button" class="btn-close" aria-label="Fechar" :disabled="salvando" @click="fecharFormulario"></button>
              </div>
              <div class="modal-body">
                <div v-if="formulario.erro" class="alert alert-danger py-2 small" role="alert">{{ formulario.erro }}</div>
                <div class="row g-1">
                  <div class="col-md-6">
                    <FormInput id="usuario-form-nome" v-model="form.nome_completo" label="Nome completo" :required="true" :error="formulario.erros.nome_completo" />
                  </div>
                  <div class="col-md-6">
                    <FormInput id="usuario-form-apelido" v-model="form.apelido" label="Apelido" :required="true" :error="formulario.erros.apelido" />
                  </div>
                  <div class="col-md-6">
                    <FormInput
                      id="usuario-form-cpf" :model-value="form.cpf" label="CPF" placeholder="000.000.000-00"
                      :required="!formulario.cpfOculto" :disabled="formulario.cpfOculto" :error="formulario.erros.cpf"
                      :hint="formulario.cpfOculto ? 'O CPF completo fica protegido e não é alterado por aqui.' : ''"
                      @update:model-value="form.cpf = mascararCpf($event)"
                    />
                  </div>
                  <div class="col-md-6">
                    <FormInput id="usuario-form-email" v-model="form.email" label="E-mail" type="email" :required="true" :error="formulario.erros.email" />
                  </div>
                  <div class="col-md-6">
                    <FormInput
                      id="usuario-form-senha" v-model="form.senha" type="password"
                      :label="formulario.modo === 'criar' ? 'Senha (mínimo 6 caracteres)' : 'Nova senha (opcional)'"
                      :required="formulario.modo === 'criar'" :error="formulario.erros.senha"
                    />
                  </div>
                  <div class="col-md-6">
                    <FormInput
                      id="usuario-form-data" v-model="form.data_de_nascimento" label="Data de nascimento" type="date"
                      :required="formulario.modo === 'criar'" :error="formulario.erros.data_de_nascimento"
                      :hint="formulario.modo === 'editar' && !formulario.original.data_de_nascimento ? 'Em branco mantém a data já cadastrada.' : ''"
                    />
                  </div>
                  <div class="col-md-6">
                    <FormInput
                      id="usuario-form-ausencia" v-model="form.dias_ausente" label="Dias de ausência permitidos" type="number"
                      :required="formulario.modo === 'criar'" :error="formulario.erros.dias_ausente"
                      :hint="formulario.modo === 'editar' && formulario.original.dias_ausente === '' ? 'Em branco mantém o valor já cadastrado.' : ''"
                    />
                  </div>
                  <div class="col-md-6 mb-3">
                    <label for="usuario-form-cargo" class="form-label">Cargo <span class="text-danger">*</span></label>
                    <select v-if="opcoesCargoForm.length" id="usuario-form-cargo" v-model="form.cargo_uuid" class="form-select" :class="{ 'is-invalid': formulario.erros.cargo_uuid }">
                      <option value="" disabled>Selecione o cargo</option>
                      <option v-for="item in opcoesCargoForm" :key="item.uuid" :value="item.uuid">{{ item.nome || item.slug }}</option>
                    </select>
                    <input v-else id="usuario-form-cargo" class="form-control" :value="formulario.usuario ? nomeVinculo(formulario.usuario, 'cargo') : '—'" disabled />
                    <div v-if="formulario.erros.cargo_uuid" class="invalid-feedback">{{ formulario.erros.cargo_uuid }}</div>
                  </div>
                  <div class="col-md-6 mb-3">
                    <label for="usuario-form-associacao" class="form-label">Associação</label>
                    <select v-if="escolheAssociacao" id="usuario-form-associacao" v-model="form.associacao_uuid" class="form-select" :class="{ 'is-invalid': formulario.erros.associacao_uuid }" @change="form.horta_uuid = ''">
                      <option value="">Sem associação</option>
                      <option v-for="item in referencias.associacao" :key="item.uuid" :value="item.uuid">{{ nomeOpcao(item, 'associacao') }}</option>
                    </select>
                    <input v-else id="usuario-form-associacao" class="form-control" :value="nomeDaMinhaAssociacao" disabled />
                    <div v-if="formulario.erros.associacao_uuid" class="invalid-feedback">{{ formulario.erros.associacao_uuid }}</div>
                  </div>
                  <div class="col-md-6 mb-3">
                    <label for="usuario-form-horta" class="form-label">Horta</label>
                    <select v-if="escolheHorta" id="usuario-form-horta" v-model="form.horta_uuid" class="form-select" :class="{ 'is-invalid': formulario.erros.horta_uuid }">
                      <option value="">Sem horta</option>
                      <option v-for="item in hortasDoForm" :key="item.uuid" :value="item.uuid">{{ nomeOpcao(item, 'horta') }}</option>
                    </select>
                    <input v-else id="usuario-form-horta" class="form-control" :value="nomeDaMinhaHorta" disabled />
                    <div v-if="formulario.erros.horta_uuid" class="invalid-feedback">{{ formulario.erros.horta_uuid }}</div>
                  </div>
                </div>
              </div>
              <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" :disabled="salvando" @click="fecharFormulario">Cancelar</button>
                <button type="submit" class="btn btn-success" :disabled="salvando">
                  <span v-if="salvando" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
                  {{ formulario.modo === 'criar' ? 'Cadastrar' : 'Salvar' }}
                </button>
              </div>
            </form>
          </div>
        </div>
        <div class="modal-backdrop show"></div>
      </template>

      <!-- Excluir -->
      <template v-if="exclusao.usuario">
        <div class="modal d-block" tabindex="-1" role="alertdialog" aria-modal="true" aria-labelledby="usuario-excluir-titulo" @keydown.esc="fecharExclusao">
          <div class="modal-dialog modal-dialog-centered" style="max-width:420px">
            <div class="modal-content border-0 shadow">
              <div class="modal-body text-center py-4 px-4">
                <div class="bg-danger bg-opacity-10 rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width:60px;height:60px">
                  <i class="fas fa-trash-alt text-danger fs-4" aria-hidden="true"></i>
                </div>
                <h5 id="usuario-excluir-titulo" class="fw-bold mb-2">Excluir usuário</h5>
                <p class="text-muted mb-0">Tem certeza que deseja excluir <strong>{{ nomeDe(exclusao.usuario) }}</strong>?</p>
                <p class="text-muted small">O usuário deixa de acessar o sistema.</p>
                <div v-if="exclusao.erro" class="alert alert-danger py-2 small" role="alert">{{ exclusao.erro }}</div>
              </div>
              <div class="modal-footer border-0 pt-0 justify-content-center gap-2">
                <button type="button" class="btn btn-outline-secondary px-4" :disabled="salvando" @click="fecharExclusao">Cancelar</button>
                <button type="button" class="btn btn-danger px-4" :disabled="salvando" @click="confirmarExclusao">
                  <span v-if="salvando" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Excluir
                </button>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-backdrop show"></div>
      </template>
    </Teleport>
  </div>
</template>

<script>
import { computed, nextTick, onMounted, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useStore } from 'vuex'
import FormInput from '@/components/common/FormInput.vue'
import PermissoesUsuario from '@/components/usuarios/PermissoesUsuario.vue'
import { CARGOS_ATRIBUIVEIS, dadosDoToken } from '@/utils/permissoes'
import associacoesService from '@/services/associacoes.service'
import cargosService from '@/services/cargos.service'
import hortasService from '@/services/hortas.service'
import { cpfCorresponde, formatarCpf } from '@/utils/format'

const formVazio = () => ({
  nome_completo: '', apelido: '', cpf: '', email: '', senha: '', data_de_nascimento: '',
  dias_ausente: '', cargo_uuid: '', associacao_uuid: '', horta_uuid: ''
})

export default {
  name: 'UsuariosList',
  components: { FormInput, PermissoesUsuario },
  setup() {
    const store = useStore()
    const eu = dadosDoToken()
    const cargoLogado = eu.cargo_slug || null
    const ehPlataforma = cargoLogado === 'admin_plataforma'

    // ---------- Lista ----------
    const busca = ref('')
    const mostrarFiltros = ref(false)
    const filtros = reactive({ cargo: '', associacao: '', horta: '' })
    const referencias = reactive({ cargo: [], associacao: [], horta: [] })
    const carregandoReferencias = ref(false)
    const avisoReferencias = ref('')
    const erroLista = ref('')
    const aviso = ref('')
    const usuarios = computed(() => store.getters['usuarios/allUsuarios'])
    const isLoading = computed(() => store.getters['usuarios/isLoading'] || carregandoReferencias.value)
    const total = computed(() => usuarios.value.length)
    const normalizar = value => String(value ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim()
    const status = usuario => normalizar(usuario.status_de_acesso)
    const estaAtivo = usuario => ['1', 'ativo', 'true'].includes(status(usuario))
    const totalAtivos = computed(() => usuarios.value.filter(estaAtivo).length)
    const semVinculo = '__sem_vinculo__'
    const uuidVinculo = (usuario, tipo) => usuario[`${tipo}_uuid`] || usuario[tipo]?.uuid || semVinculo
    const camposNome = { cargo: ['nome', 'slug'], associacao: ['nome_fantasia', 'razao_social', 'nome'], horta: ['nome_da_horta', 'nome'] }
    const nomeDe = usuario => usuario?.nome_completo || usuario?.apelido || usuario?.email || 'usuário'

    function nomeVinculo(usuario, tipo) {
      const uuid = uuidVinculo(usuario, tipo)
      if (uuid === semVinculo) return `Sem ${tipo === 'associacao' ? 'associação' : tipo}`
      const vinculo = usuario[tipo] || referencias[tipo].find(item => item.uuid === uuid)
      return camposNome[tipo].map(campo => vinculo?.[campo]).find(Boolean) || uuid
    }

    function nomeOpcao(item, tipo) {
      return camposNome[tipo].map(campo => item[campo]).find(Boolean) || item.uuid
    }

    function opcoes(tipo) {
      const itens = new Map()
      usuarios.value.forEach(usuario => {
        const uuid = uuidVinculo(usuario, tipo)
        itens.set(uuid, { uuid, nome: nomeVinculo(usuario, tipo) })
      })
      return [...itens.values()].sort((a, b) => a.nome.localeCompare(b.nome, 'pt-BR'))
    }

    const opcoesCargos = computed(() => opcoes('cargo'))
    const opcoesAssociacoes = computed(() => opcoes('associacao'))
    const opcoesHortas = computed(() => opcoes('horta'))
    const distribuicaoCargos = computed(() => opcoesCargos.value.map(cargo => ({
      ...cargo,
      quantidade: usuarios.value.filter(usuario => uuidVinculo(usuario, 'cargo') === cargo.uuid).length
    })))

    const listaFiltrada = computed(() => {
      const termo = normalizar(busca.value)
      return usuarios.value.filter(usuario => {
        const correspondeBusca = !termo || [usuario.nome_completo, usuario.apelido, usuario.email]
          .some(value => normalizar(value).includes(termo)) ||
          cpfCorresponde(usuario.cpf, termo)
        return correspondeBusca && Object.entries(filtros)
          .every(([tipo, uuid]) => !uuid || uuidVinculo(usuario, tipo) === uuid)
      })
    })

    function limparFiltros() {
      busca.value = ''
      Object.assign(filtros, { cargo: '', associacao: '', horta: '' })
    }

    function nomeStatus(usuario) {
      if (estaAtivo(usuario)) return 'Ativo'
      const nomes = { '0': 'Bloqueado', '2': 'Suspenso', '3': 'Pendente de aprovação', inativo: 'Inativo', bloqueado: 'Bloqueado', suspenso: 'Suspenso', pendente: 'Pendente de aprovação', false: 'Inativo' }
      return nomes[status(usuario)] || 'Não informado'
    }

    function formatarData(data) {
      if (!data) return '—'
      const valor = String(data).slice(0, 10)
      const dataLocal = new Date(`${valor}T00:00:00`)
      return Number.isNaN(dataLocal.getTime()) ? valor : dataLocal.toLocaleDateString('pt-BR')
    }

    async function carregarReferencias() {
      carregandoReferencias.value = true
      avisoReferencias.value = ''
      try {
        const tipos = ['cargo', 'associacao', 'horta']
        const resultados = await Promise.allSettled([
          cargosService.getAll(), associacoesService.getAll(), hortasService.getAll()
        ])
        resultados.forEach((resultado, index) => {
          const lista = resultado.status === 'fulfilled' && Array.isArray(resultado.value.data) ? resultado.value.data : []
          // A API de associações devolve o identificador no campo "id"
          referencias[tipos[index]] = lista.map(item => ({ ...item, uuid: item.uuid || item.id }))
        })
        if (resultados.some(resultado => resultado.status === 'rejected' || !Array.isArray(resultado.value.data))) {
          avisoReferencias.value = 'Alguns nomes de cargos, associações ou hortas não puderam ser carregados. Seus identificadores serão exibidos quando necessário.'
        }
      } finally {
        carregandoReferencias.value = false
      }
    }

    async function carregarUsuarios() {
      const resultado = await store.dispatch('usuarios/fetchUsuarios')
      erroLista.value = resultado.success ? '' : resultado.message
    }

    async function carregarDados() {
      await Promise.all([carregarUsuarios(), carregarReferencias()])
    }

    onMounted(carregarDados)

    // ---------- Quem pode o quê (a API confere de novo) ----------
    const podeCriar = !!CARGOS_ATRIBUIVEIS[cargoLogado]
    const slugDoCargo = usuario => referencias.cargo.find(cargo => cargo.uuid === usuario?.cargo_uuid)?.slug

    function podeEditar(usuario) {
      if (!usuario) return false
      if (ehPlataforma || usuario.uuid === eu.usuario_uuid) return true
      // Associação gerencia admins de associação/horta e canteiristas; horta gerencia só canteiristas
      return (CARGOS_ATRIBUIVEIS[cargoLogado] || []).includes(slugDoCargo(usuario))
    }

    // Canteirista nunca é excluído: só inativado, na tela de Canteiristas
    const podeExcluir = usuario => !!usuario && usuario.uuid !== eu.usuario_uuid && podeEditar(usuario) && slugDoCargo(usuario) !== 'canteirista'

    // ---------- Visualizar (modal com as permissões individuais) ----------
    const usuarioSelecionado = ref(null)
    const salvandoPermissoes = ref(false)
    const modalUsuario = ref(null)
    const gerenciaPermissoes = ehPlataforma
    let acionadorModal
    let overflowAnterior

    async function visualizar(usuario, evento) {
      acionadorModal = evento?.currentTarget
      overflowAnterior = document.body.style.overflow
      document.body.style.overflow = 'hidden'
      usuarioSelecionado.value = usuario
      await nextTick()
      modalUsuario.value?.focus()
    }

    function fecharModal() {
      if (salvandoPermissoes.value) return
      usuarioSelecionado.value = null
      document.body.style.overflow = overflowAnterior || ''
      acionadorModal?.focus()
    }

    function conterFoco(evento) {
      const elementos = [...modalUsuario.value.querySelectorAll('button:not(:disabled), input:not(:disabled), [tabindex="0"]')]
      const primeiro = elementos[0]
      const ultimo = elementos[elementos.length - 1]
      if (evento.shiftKey && (document.activeElement === primeiro || document.activeElement === modalUsuario.value)) {
        evento.preventDefault()
        ultimo?.focus()
      } else if (!evento.shiftKey && (document.activeElement === ultimo || document.activeElement === modalUsuario.value)) {
        evento.preventDefault()
        primeiro?.focus()
      }
    }

    function editarSelecionado() {
      const usuario = usuarioSelecionado.value
      fecharModal()
      if (usuario) abrirFormulario('editar', usuario)
    }

    // ---------- Cadastrar / editar ----------
    const salvando = ref(false)
    const form = ref(formVazio())
    const formulario = reactive({ aberto: false, modo: 'criar', usuario: null, cpfOculto: false, original: {}, erro: '', erros: {} })

    const escolheAssociacao = computed(() => ehPlataforma)
    const escolheHorta = computed(() => ehPlataforma || cargoLogado === 'admin_associacao_geral')
    const nomeDaMinhaAssociacao = computed(() => nomeOpcao(referencias.associacao.find(item => item.uuid === eu.associacao_uuid) || { uuid: '—' }, 'associacao'))
    const nomeDaMinhaHorta = computed(() => {
      const uuid = formulario.usuario?.horta_uuid || eu.horta_uuid
      const horta = referencias.horta.find(item => item.uuid === uuid)
      return horta ? nomeOpcao(horta, 'horta') : 'Sem horta'
    })

    const opcoesCargoForm = computed(() => {
      const permitidos = CARGOS_ATRIBUIVEIS[cargoLogado] || []
      const lista = referencias.cargo.filter(cargo => !Number(cargo.excluido) && permitidos.includes(cargo.slug))
      // Na edição, mantém o cargo atual na lista mesmo que este perfil não possa atribuí-lo
      const atual = referencias.cargo.find(cargo => cargo.uuid === formulario.original.cargo_uuid)
      if (atual && !lista.includes(atual)) lista.unshift(atual)
      return lista
    })

    const hortasDoForm = computed(() => {
      if (!ehPlataforma || !form.value.associacao_uuid) return referencias.horta
      return referencias.horta.filter(horta => horta.associacao_vinculada_uuid === form.value.associacao_uuid)
    })

    function mascararCpf(valor) {
      return String(valor ?? '').replace(/\D/g, '').slice(0, 11)
        .replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})(\d{1,2})$/, '$1-$2')
    }

    function abrirFormulario(modo, usuario = null) {
      formulario.original = {}
      const dados = formVazio()
      // A API pode devolver o CPF mascarado (***.123.456-**) conforme o perfil de quem consulta
      const cpfOculto = String(usuario?.cpf || '').includes('*')
      if (usuario) {
        Object.assign(dados, {
          nome_completo: usuario.nome_completo || '',
          apelido: usuario.apelido || '',
          cpf: cpfOculto ? usuario.cpf : mascararCpf(usuario.cpf),
          email: usuario.email || '',
          data_de_nascimento: String(usuario.data_de_nascimento || '').slice(0, 10),
          dias_ausente: usuario.dias_ausente ?? '',
          cargo_uuid: usuario.cargo_uuid || '',
          associacao_uuid: usuario.associacao_uuid || '',
          horta_uuid: usuario.horta_uuid || ''
        })
      } else {
        // Quem não escolhe associação/horta cadastra na própria
        if (!ehPlataforma) dados.associacao_uuid = eu.associacao_uuid || ''
        if (cargoLogado === 'admin_horta_geral') dados.horta_uuid = eu.horta_uuid || ''
        // Se só há um cargo possível (admin de horta: canteirista), já vem marcado
        if (opcoesCargoForm.value.length === 1) dados.cargo_uuid = opcoesCargoForm.value[0].uuid
      }
      form.value = dados
      Object.assign(formulario, { aberto: true, modo, usuario, cpfOculto, original: { ...dados }, erro: '', erros: {} })
    }

    function fecharFormulario() {
      if (!salvando.value) formulario.aberto = false
    }

    // Na edição só se valida e se envia o que mudou: a lista da API não traz todos os campos para todo perfil
    const mudou = campo => formulario.modo === 'criar' || String(form.value[campo] ?? '') !== String(formulario.original[campo] ?? '')

    function validar() {
      const dados = form.value
      const criar = formulario.modo === 'criar'
      const erros = {}
      if (mudou('nome_completo') && !dados.nome_completo.trim()) erros.nome_completo = 'Informe o nome completo.'
      if (mudou('apelido') && !dados.apelido.trim()) erros.apelido = 'Informe o apelido.'
      if (mudou('cpf') && dados.cpf.replace(/\D/g, '').length !== 11) erros.cpf = 'Informe um CPF com 11 dígitos.'
      if (mudou('email') && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(dados.email.trim())) erros.email = 'Informe um e-mail válido.'
      if ((criar || dados.senha) && dados.senha.length < 6) erros.senha = 'A senha deve ter pelo menos 6 caracteres.'
      if (mudou('data_de_nascimento') && !dados.data_de_nascimento) erros.data_de_nascimento = 'Informe a data de nascimento.'
      if (mudou('dias_ausente') && (!Number.isInteger(Number(dados.dias_ausente)) || Number(dados.dias_ausente) < 1)) {
        erros.dias_ausente = 'Informe um número inteiro maior que zero.'
      }
      if (criar && !dados.cargo_uuid) erros.cargo_uuid = 'Selecione o cargo.'
      return erros
    }

    function montarPayload() {
      const dados = form.value
      const campos = {
        nome_completo: dados.nome_completo.trim(),
        apelido: dados.apelido.trim(),
        cpf: dados.cpf.replace(/\D/g, ''),
        email: dados.email.trim(),
        data_de_nascimento: dados.data_de_nascimento,
        dias_ausente: dados.dias_ausente === '' ? '' : Number(dados.dias_ausente),
        cargo_uuid: dados.cargo_uuid,
        associacao_uuid: dados.associacao_uuid,
        horta_uuid: dados.horta_uuid
      }
      const payload = {}
      Object.entries(campos).forEach(([campo, valor]) => {
        if (valor !== '' && valor != null && mudou(campo)) payload[campo] = valor
      })
      if (dados.senha) payload.senha = dados.senha
      return payload
    }

    function errosDaApi(details) {
      const erros = {}
      if (details && typeof details === 'object') {
        Object.entries(details).forEach(([campo, mensagem]) => {
          erros[campo] = Array.isArray(mensagem) ? mensagem.join('; ') : String(mensagem)
        })
      }
      return erros
    }

    async function salvarFormulario() {
      formulario.erros = validar()
      formulario.erro = ''
      if (Object.keys(formulario.erros).length) return
      const payload = montarPayload()
      if (formulario.modo === 'editar' && !Object.keys(payload).length) {
        formulario.aberto = false
        return
      }
      salvando.value = true
      try {
        const resultado = formulario.modo === 'criar'
          ? await store.dispatch('usuarios/createUsuario', payload)
          : await store.dispatch('usuarios/updateUsuario', { uuid: formulario.usuario.uuid, data: payload })
        if (resultado.success) {
          aviso.value = formulario.modo === 'criar' ? `Usuário ${payload.nome_completo} cadastrado.` : 'Usuário atualizado.'
          formulario.aberto = false
          await carregarUsuarios()
        } else {
          formulario.erro = resultado.message
          formulario.erros = errosDaApi(resultado.details)
        }
      } finally {
        salvando.value = false
      }
    }

    // ---------- Excluir ----------
    const exclusao = reactive({ usuario: null, erro: '' })

    function abrirExclusao(usuario) {
      Object.assign(exclusao, { usuario, erro: '' })
    }

    function fecharExclusao() {
      if (!salvando.value) exclusao.usuario = null
    }

    async function confirmarExclusao() {
      salvando.value = true
      try {
        const nome = nomeDe(exclusao.usuario)
        const resultado = await store.dispatch('usuarios/deleteUsuario', exclusao.usuario.uuid)
        if (resultado.success) {
          aviso.value = `Usuário ${nome} excluído.`
          exclusao.usuario = null
          await carregarUsuarios()
        } else {
          exclusao.erro = resultado.message
        }
      } finally {
        salvando.value = false
      }
    }

    // Trava a rolagem da página enquanto o formulário ou a exclusão estão abertos
    watch(() => formulario.aberto || !!exclusao.usuario, aberto => {
      if (!usuarioSelecionado.value) document.body.style.overflow = aberto ? 'hidden' : ''
    })

    onBeforeUnmount(() => {
      if (usuarioSelecionado.value || formulario.aberto || exclusao.usuario) document.body.style.overflow = overflowAnterior || ''
    })

    return {
      cargoLogado, busca, mostrarFiltros, filtros, referencias, isLoading, erroLista, aviso, total, totalAtivos,
      distribuicaoCargos, opcoesCargos, opcoesAssociacoes, opcoesHortas, listaFiltrada, avisoReferencias,
      nomeVinculo, nomeOpcao, nomeDe, estaAtivo, nomeStatus, formatarCpf, formatarData, limparFiltros, carregarDados,
      podeCriar, podeEditar, podeExcluir,
      usuarioSelecionado, salvandoPermissoes, modalUsuario, gerenciaPermissoes, visualizar, fecharModal, conterFoco, editarSelecionado,
      salvando, form, formulario, escolheAssociacao, escolheHorta, nomeDaMinhaAssociacao, nomeDaMinhaHorta,
      opcoesCargoForm, hortasDoForm, mascararCpf, abrirFormulario, fecharFormulario, salvarFormulario,
      exclusao, abrirExclusao, fecharExclusao, confirmarExclusao
    }
  }
}
</script>

<style scoped>
.btn-link { text-decoration: none; }
</style>
