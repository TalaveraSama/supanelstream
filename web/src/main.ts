import { createApp } from 'vue'
import { router, pinia } from './router'
import App from './App.vue'
import '@fortawesome/fontawesome-free/css/all.min.css'
import 'admin-lte/dist/css/adminlte.min.css'
import './styles.css'
import { applyTheme, storedTheme } from './theme'

applyTheme(storedTheme())

createApp(App).use(pinia).use(router).mount('#app')
