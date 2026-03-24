import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import '@/css/design-system.css'
import { createPinia } from 'pinia'
import RoleManager from '../pages/RoleManager.vue'

const app = createApp(RoleManager)
app.use(createPinia())
app.use(Antd)
app.mount('#seo-maestro-role-manager')
