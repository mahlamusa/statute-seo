import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { configureMessage } from '../lib/configureMessage'
import { createPinia } from 'pinia'
import Connections from '../pages/Connections.vue'

const app = createApp(Connections, { standalone: true })
app.use(createPinia())
app.use(Antd)
configureMessage()
app.mount('#statute-seo-connections')
