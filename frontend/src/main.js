import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import store from './store'
import { iniciarTema } from './composables/useTema'

// Bootstrap (CSS e JS)
import 'bootstrap/dist/css/bootstrap.min.css'
import 'bootstrap/dist/js/bootstrap.bundle.min.js'

// Ícones (Font Awesome), empacotados junto com o site
import '@fortawesome/fontawesome-free/css/all.min.css'

// Visual do sistema: cores (claro e escuro) e ajustes nos componentes do Bootstrap
import './assets/styles/tema.css'
import './assets/styles/base.css'

iniciarTema()

const app = createApp(App)

app.use(router)
app.use(store)

app.mount('#app')
