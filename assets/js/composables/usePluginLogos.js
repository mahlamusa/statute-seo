/**
 * usePluginLogos — shared logo map for the importer UI.
 *
 * Both the Status & Tools migration page and the onboarding wizard render the
 * same set of competitor SEO plugin logos. This composable keeps that mapping
 * in one place so the two views can't drift.
 *
 * @since 1.0.0
 */
import yoastLogo from '@/images/migration/yoast.svg'
import aioseoLogo from '@/images/migration/aioseo.svg'
import surerankLogo from '@/images/migration/surerank.png'
import seopressLogo from '@/images/migration/seopress.svg'
import rankmathLogo from '@/images/migration/rankmath.svg'

const logoMap = {
  yoast: yoastLogo,
  aio: aioseoLogo,
  surerank: surerankLogo,
  seopress: seopressLogo,
  rankmath: rankmathLogo,
}

const pluginNameMap = {
  yoast: 'Yoast SEO',
  aio: 'All in One SEO',
  surerank: 'SureRank',
  seopress: 'SEOPress',
  rankmath: 'Rank Math',
}

export function usePluginLogos() {
  function pluginLogo(key) {
    return logoMap[key] || ''
  }

  function pluginDisplayName(entry) {
    if (entry && entry.plugin_name) return entry.plugin_name
    if (entry && entry.name) return entry.name
    const key = entry && (entry.key || entry.plugin_key)
    return pluginNameMap[key] || key || ''
  }

  return { logoMap, pluginNameMap, pluginLogo, pluginDisplayName }
}
