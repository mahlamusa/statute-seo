import { describe, it, expect } from 'vitest'
import { pluginDisplayName, pluginInitial } from '@/js/composables/usePluginNames'

describe('usePluginNames', () => {
  it('prefers the name the entry carries', () => {
    expect(pluginDisplayName({ plugin_name: 'Yoast SEO Premium', plugin_key: 'yoast' })).toBe('Yoast SEO Premium')
    expect(pluginDisplayName({ name: 'Rank Math', key: 'rankmath' })).toBe('Rank Math')
  })

  it('falls back to the known name for a key, then to the key', () => {
    expect(pluginDisplayName({ plugin_key: 'aio' })).toBe('All in One SEO')
    expect(pluginDisplayName({ key: 'unknown-seo' })).toBe('unknown-seo')
    expect(pluginDisplayName(null)).toBe('')
  })

  it('builds the badge initial', () => {
    expect(pluginInitial('seopress')).toBe('S')
    expect(pluginInitial('')).toBe('')
  })
})
