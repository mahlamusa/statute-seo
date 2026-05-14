import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { configureMessage } from '../lib/configureMessage'
import { createPinia } from 'pinia'
import SiteAuditor from '../pages/SiteAuditor.vue'

const app = createApp(SiteAuditor, { standalone: true })
app.use(createPinia())
app.use(Antd)
configureMessage()
app.mount('#statute-seo-site-auditor')
