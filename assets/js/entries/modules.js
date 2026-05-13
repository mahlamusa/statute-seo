import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { createPinia } from 'pinia'
import Modules from '../pages/Modules.vue'

const app = createApp(Modules)
app.use(createPinia())
app.use(Antd)
app.mount('#statute-seo-modules')
