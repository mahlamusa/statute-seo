import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { createPinia } from 'pinia'
import StatusTools from '../pages/StatusTools.vue'

const app = createApp(StatusTools)
app.use(createPinia())
app.use(Antd)
app.mount('#statute-seo-status-tools')
