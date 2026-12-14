import { createStore } from 'vuex'
import auth from './modules/auth'
import associacoes from './modules/associacoes'
import hortas from './modules/hortas'
import canteiros from './modules/canteiros'
import canteiristas from './modules/canteiristas'
import usuarios from './modules/usuarios'
import mensalidades from './modules/mensalidades'
import dependentes from './modules/dependentes'
import notificacoes from './modules/notificacoes'
import inventario from './modules/inventario'

export default createStore({
  modules: {
    auth,
    associacoes,
    hortas,
    canteiros,
    canteiristas,
    usuarios,
    mensalidades,
    dependentes,
    notificacoes,
    inventario
  }
})
