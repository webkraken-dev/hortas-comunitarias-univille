<template>
  <div class="create-notificacao">
    <h2>Nova Notificação</h2>
    
    <form @submit.prevent="handleSubmit" class="form">
      <div class="form-group">
        <label for="tipo">Tipo de Notificação <span class="required">*</span></label>
        <select
          id="tipo"
          v-model="form.tipo"
          @change="handleTipoChange"
          class="form-control"
          :class="{ 'is-invalid': errors.tipo }"
        >
          <option value="">Selecione o tipo</option>
          <option v-if="podeAvisoGeral" value="aviso_geral">Aviso Geral</option>
          <option value="aviso_canteirista">Aviso para Canteirista Específico</option>
          <option value="evento_horta">Evento da Horta</option>
        </select>
        <span v-if="errors.tipo" class="error-message">{{ errors.tipo }}</span>
      </div>

      <div class="form-group">
        <label for="titulo">Título <span class="required">*</span></label>
        <input
          type="text"
          id="titulo"
          v-model="form.titulo"
          placeholder="Ex: Manutenção Programada"
          class="form-control"
          :class="{ 'is-invalid': errors.titulo }"
          maxlength="255"
        />
        <span v-if="errors.titulo" class="error-message">{{ errors.titulo }}</span>
      </div>

      <div class="form-group">
        <label for="mensagem">Mensagem <span class="required">*</span></label>
        <textarea
          id="mensagem"
          v-model="form.mensagem"
          rows="4"
          placeholder="Digite a mensagem da notificação..."
          class="form-control"
          :class="{ 'is-invalid': errors.mensagem }"
        ></textarea>
        <span v-if="errors.mensagem" class="error-message">{{ errors.mensagem }}</span>
      </div>

      <!-- Campo Canteirista (apenas para aviso_canteirista) -->
      <div v-if="form.tipo === 'aviso_canteirista'" class="form-group">
        <label for="canteirista">Canteirista <span class="required">*</span></label>
        <select
          id="canteirista"
          v-model="form.carteirista_uuid"
          class="form-control"
          :class="{ 'is-invalid': errors.carteirista_uuid }"
        >
          <option value="">Selecione um canteirista</option>
          <option 
            v-for="canteirista in canteiristas" 
            :key="canteirista.id" 
            :value="canteirista.id"
          >
            {{ canteirista.nome }}{{ canteirista.telefone ? ` - ${canteirista.telefone}` : '' }}
          </option>
        </select>
        <span v-if="errors.carteirista_uuid" class="error-message">{{ errors.carteirista_uuid }}</span>
      </div>

      <!-- Campo Horta (apenas para evento_horta) -->
      <div v-if="form.tipo === 'evento_horta'" class="form-group">
        <label for="horta">Horta <span class="required">*</span></label>
        <select
          id="horta"
          v-model="form.horta_uuid"
          class="form-control"
          :class="{ 'is-invalid': errors.horta_uuid }"
        >
          <option value="">Selecione uma horta</option>
          <option 
            v-for="horta in hortas" 
            :key="horta.id" 
            :value="horta.id"
          >
            {{ horta.nome }}
          </option>
        </select>
        <span v-if="errors.horta_uuid" class="error-message">{{ errors.horta_uuid }}</span>
      </div>

      <!-- Data do Evento (apenas para evento_horta) -->
      <div v-if="form.tipo === 'evento_horta'" class="form-group">
        <label for="data_evento">Data do Evento</label>
        <input
          type="datetime-local"
          id="data_evento"
          v-model="form.data_evento"
          class="form-control"
        />
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="prioridade">Prioridade <span class="required">*</span></label>
          <select
            id="prioridade"
            v-model="form.prioridade"
            class="form-control"
            :class="{ 'is-invalid': errors.prioridade }"
          >
            <option value="baixa">Baixa</option>
            <option value="media">Média</option>
            <option value="alta">Alta</option>
          </select>
          <span v-if="errors.prioridade" class="error-message">{{ errors.prioridade }}</span>
        </div>

        <div class="form-group">
          <label for="ativa">Status</label>
          <select
            id="ativa"
            v-model="form.ativa"
            class="form-control"
          >
            <option :value="true">Ativa</option>
            <option :value="false">Inativa</option>
          </select>
        </div>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label for="data_inicio">Data de Início <span class="required">*</span></label>
          <input
            type="datetime-local"
            id="data_inicio"
            v-model="form.data_inicio"
            class="form-control"
            :class="{ 'is-invalid': errors.data_inicio }"
          />
          <span v-if="errors.data_inicio" class="error-message">{{ errors.data_inicio }}</span>
        </div>

        <div class="form-group">
          <label for="data_fim">Data de Término (opcional)</label>
          <input
            type="datetime-local"
            id="data_fim"
            v-model="form.data_fim"
            class="form-control"
          />
          <small class="form-text text-muted">Deixe em branco para notificação sem prazo</small>
        </div>
      </div>

      <div class="form-actions">
        <button type="button" @click="handleCancel" class="btn btn-secondary">
          Cancelar
        </button>
        <button type="submit" class="btn btn-primary" :disabled="loading">
          {{ loading ? 'Salvando...' : 'Salvar' }}
        </button>
      </div>
    </form>
  </div>
</template>

<script>
import { ref, reactive, computed, onMounted } from 'vue';
import { useStore } from 'vuex';
import { useRouter } from 'vue-router';

// Data/hora local no formato do campo datetime-local (YYYY-MM-DDTHH:mm), sem converter para UTC
function agoraLocal() {
  const d = new Date();
  return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
}

// "2026-12-12T09:00" -> "2026-12-12 09:00:00" (mantém o horário que a pessoa digitou)
function paraMysql(valor) {
  if (!valor) return null;
  const s = valor.replace('T', ' ');
  return s.length === 16 ? s + ':00' : s;
}

export default {
  name: 'CreateNotificacao',
  setup() {
    const store = useStore();
    const router = useRouter();

    const form = reactive({
      tipo: '',
      titulo: '',
      mensagem: '',
      carteirista_uuid: '',
      horta_uuid: '',
      data_evento: '',
      prioridade: 'media',
      ativa: true,
      data_inicio: agoraLocal(),
      data_fim: ''
    });

    const errors = reactive({
      tipo: '',
      titulo: '',
      mensagem: '',
      carteirista_uuid: '',
      horta_uuid: '',
      prioridade: '',
      data_inicio: ''
    });

    const loading = ref(false);

    const canteiristas = computed(() => store.getters['canteiristas/allCanteiristas']);
    const hortas = computed(() => store.getters['hortas/allHortas']);
    // Aviso Geral é só do administrador da plataforma
    const podeAvisoGeral = computed(() => store.getters['auth/cargoSlug'] === 'admin_plataforma');

    onMounted(async () => {
      await store.dispatch('canteiristas/fetchCanteiristas');
      await store.dispatch('hortas/fetchHortas');
    });

    const handleTipoChange = () => {
      // Limpar campos específicos ao mudar o tipo
      if (form.tipo !== 'aviso_canteirista') {
        form.carteirista_uuid = '';
      }
      if (form.tipo !== 'evento_horta') {
        form.horta_uuid = '';
        form.data_evento = '';
      }
    };

    const validateForm = () => {
      let isValid = true;
      
      // Reset errors
      Object.keys(errors).forEach(key => errors[key] = '');

      if (!form.tipo) {
        errors.tipo = 'Selecione o tipo de notificação';
        isValid = false;
      }

      if (!form.titulo) {
        errors.titulo = 'Título é obrigatório';
        isValid = false;
      }

      if (!form.mensagem) {
        errors.mensagem = 'Mensagem é obrigatória';
        isValid = false;
      }

      if (form.tipo === 'aviso_canteirista' && !form.carteirista_uuid) {
        errors.carteirista_uuid = 'Selecione um canteirista';
        isValid = false;
      }

      if (form.tipo === 'evento_horta' && !form.horta_uuid) {
        errors.horta_uuid = 'Selecione uma horta';
        isValid = false;
      }

      if (!form.data_inicio) {
        errors.data_inicio = 'Data de início é obrigatória';
        isValid = false;
      }

      return isValid;
    };

    const handleSubmit = async () => {
      
      if (!validateForm()) {
        return;
      }

      loading.value = true;
      
      try {
        const payload = {
          tipo: form.tipo,
          titulo: form.titulo,
          mensagem: form.mensagem,
          prioridade: form.prioridade,
          ativa: form.ativa ? 1 : 0,
          data_inicio: paraMysql(form.data_inicio),
          data_fim: paraMysql(form.data_fim),
        };

        if (form.tipo === 'aviso_canteirista') {
          payload.carteirista_uuid = form.carteirista_uuid;
        }

        if (form.tipo === 'evento_horta') {
          payload.horta_uuid = form.horta_uuid;
          if (form.data_evento) {
            payload.data_evento = paraMysql(form.data_evento);
          }
        }

        
        await store.dispatch('notificacoes/createNotificacao', payload);

        alert('Notificação criada com sucesso!');
        router.push('/notificacoes');
      } catch (error) {
        console.error('Erro ao criar notificação:', error);
        alert('Erro ao criar notificação: ' + (error.message || 'Erro desconhecido'));
      } finally {
        loading.value = false;
      }
    };

    const handleCancel = () => {
      router.push('/notificacoes');
    };

    return {
      podeAvisoGeral,
      form,
      errors,
      loading,
      canteiristas,
      hortas,
      handleTipoChange,
      handleSubmit,
      handleCancel
    };
  }
};
</script>

<style scoped>
.create-notificacao {
  max-width: 800px;
  margin: 0 auto;
  padding: 20px;
}

h2 {
  margin-bottom: 24px;
  color: var(--gg-texto);
}

.form {
  background: var(--gg-superficie);
  padding: 24px;
  border-radius: 8px;
  box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.form-group {
  margin-bottom: 20px;
}

.form-row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 20px;
}

.form-group label {
  display: block;
  margin-bottom: 8px;
  font-weight: 500;
  color: var(--gg-texto-suave);
}

.required {
  color: #e74c3c;
}

.form-control {
  width: 100%;
  padding: 10px 12px;
  border: 1px solid var(--gg-borda);
  border-radius: 4px;
  font-size: 14px;
  transition: border-color 0.2s;
}

.form-control:focus {
  outline: none;
  border-color: var(--gg-verde);
}

.form-control.is-invalid {
  border-color: #e74c3c;
}

.error-message {
  display: block;
  margin-top: 6px;
  color: #e74c3c;
  font-size: 13px;
}

.form-text {
  display: block;
  margin-top: 6px;
  font-size: 12px;
}

.form-actions {
  display: flex;
  gap: 12px;
  justify-content: flex-end;
  margin-top: 24px;
}

.btn {
  padding: 10px 20px;
  border: none;
  border-radius: 4px;
  font-size: 14px;
  font-weight: 500;
  cursor: pointer;
  transition: background-color 0.2s;
}

.btn:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.btn-primary {
  background-color: var(--gg-verde);
  color: white;
}

.btn-primary:hover:not(:disabled) {
  background-color: #067d38;
}

.btn-secondary {
  background-color: #95a5a6;
  color: white;
}

.btn-secondary:hover {
  background-color: #7f8c8d;
}

textarea.form-control {
  resize: vertical;
  font-family: inherit;
}
</style>
