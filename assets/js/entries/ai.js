import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { configureMessage } from '../lib/configureMessage'
import AiPage from '../pages/AiPage.vue'

const app = createApp(AiPage)
app.use(Antd)
configureMessage()
app.mount('#statute-seo-ai')
