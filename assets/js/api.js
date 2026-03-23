import axios from 'axios'

const api = axios.create({
  baseURL: (typeof window !== 'undefined' && window.seoMaestroConfig?.restUrl) || '/wp-json/seo-maestro/v1/',
  headers: {
    'X-WP-Nonce': (typeof window !== 'undefined' && window.seoMaestroConfig?.nonce) || '',
    'Content-Type': 'application/json',
  },
})

api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      const home = (typeof window !== 'undefined' && window.seoMaestroConfig?.homeUrl) || ''
      if (home) {
        window.location.href = home + (home.indexOf('?') >= 0 ? '&' : '') + '/wp-login.php?redirect_to=' + encodeURIComponent(window.location.href)
      }
    }
    return Promise.reject(error)
  }
)

export default api
