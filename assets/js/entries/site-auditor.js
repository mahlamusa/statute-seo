import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import '@/css/design-system.css'
import { createPinia } from 'pinia'
import SiteAuditor from '../pages/SiteAuditor.vue'

const app = createApp(SiteAuditor)
app.use(createPinia())
app.use(Antd)
app.mount('#seo-maestro-site-auditor')
