import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { createPinia } from 'pinia'
import SearchConsole from '../pages/SearchConsole.vue'

const app = createApp(SearchConsole, { standalone: true })
app.use(createPinia())
app.use(Antd)
app.mount('#statute-seo-search-console')
