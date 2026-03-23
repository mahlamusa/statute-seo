import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import '@/css/design-system.css'
import { createPinia } from 'pinia'
import Dashboard from '../pages/Dashboard.vue'

const app = createApp(Dashboard)
app.use(createPinia())
app.use(Antd)
app.mount('#seo-maestro-dashboard')
