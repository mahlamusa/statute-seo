import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { createPinia } from 'pinia'
import OnboardingWizard from '../pages/OnboardingWizard.vue'

const app = createApp(OnboardingWizard)
app.use(createPinia())
app.use(Antd)
app.mount('#seo-maestro-onboarding')
