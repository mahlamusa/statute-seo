import { createApp } from 'vue'
import Antd from 'ant-design-vue'
import 'ant-design-vue/dist/reset.css'
import OnboardingWizard from '../pages/OnboardingWizard.vue'

const app = createApp(OnboardingWizard)
app.use(Antd)
app.mount('#seo-maestro-onboarding')
