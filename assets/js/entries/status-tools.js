import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import '@/css/design-system.css'
import { createPinia } from 'pinia'
import StatusTools from '../pages/StatusTools.vue'

const app = createApp(StatusTools)
app.use(createPinia())
app.use(Antd)
app.mount('#seo-maestro-status-tools')
