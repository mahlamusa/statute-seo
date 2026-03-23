import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import { createPinia } from 'pinia'
import ContentOptimizer from '../pages/ContentOptimizer.vue'

const app = createApp(ContentOptimizer)
app.use(createPinia())
app.use(Antd)
app.mount('#seo-maestro-optimizer')
