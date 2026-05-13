import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { createPinia } from 'pinia'
import Settings from '../pages/Settings.vue'

const app = createApp(Settings)
app.use(createPinia())
app.use(Antd)
app.mount('#statute-seo-settings')
