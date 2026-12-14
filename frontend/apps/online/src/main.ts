import { createApp } from 'vue'
import App from './App.vue'
import { router } from './router'
import '@fis-draw/ui/src/styles.css'

createApp(App).use(router).mount('#app')
