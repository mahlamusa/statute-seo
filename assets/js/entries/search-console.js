import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { configureMessage } from '../lib/configureMessage'
import { createPinia } from 'pinia'
import SearchConsole from '../pages/SearchConsole.vue'

const app = createApp(SearchConsole, { standalone: true })
app.use(createPinia())
app.use(Antd)
configureMessage()
app.mount('#statute-seo-search-console')
