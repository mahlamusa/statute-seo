import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import '@/css/design-system.css'
import { createPinia } from 'pinia'
import Monitor404 from '../pages/Monitor404.vue'

const app = createApp(Monitor404)
app.use(createPinia())
app.use(Antd)
app.mount('#seo-maestro-404-monitor')
