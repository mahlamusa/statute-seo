import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import '@/css/design-system.css'
import { createPinia } from 'pinia'
import Settings from '../pages/Settings.vue'

const app = createApp(Settings)
app.use(createPinia())
app.use(Antd)
app.mount('#seo-maestro-settings')
