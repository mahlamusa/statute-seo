import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { configureMessage } from '../lib/configureMessage'
import { createPinia } from 'pinia'
import Dashboard from '../pages/Dashboard.vue'

const app = createApp(Dashboard)
app.use(createPinia())
app.use(Antd)
configureMessage()
app.mount('#statute-seo-dashboard')
