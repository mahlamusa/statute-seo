import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { createPinia } from 'pinia'
import Redirections from '../pages/Redirections.vue'

const app = createApp(Redirections)
app.use(createPinia())
app.use(Antd)
app.mount('#statute-seo-redirections')
