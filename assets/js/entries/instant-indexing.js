import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import '@/css/design-system.css'
import { createPinia } from 'pinia'
import InstantIndexing from '../pages/InstantIndexing.vue'

const app = createApp(InstantIndexing)
app.use(createPinia())
app.use(Antd)
app.mount('#seo-maestro-instant-indexing')
