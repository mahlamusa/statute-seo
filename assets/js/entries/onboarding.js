import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import { configureMessage } from '../lib/configureMessage'
import { createPinia } from 'pinia'
import OnboardingWizard from '../pages/OnboardingWizard.vue'

const app = createApp(OnboardingWizard)
app.use(createPinia())
app.use(Antd)
configureMessage()
app.mount('#statute-seo-onboarding')
