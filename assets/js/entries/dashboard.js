import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { createPinia } from 'pinia'
import Dashboard from '../pages/Dashboard.vue'

const app = createApp(Dashboard)
app.use(createPinia())
app.use(Antd)
app.mount('#statute-seo-dashboard')
