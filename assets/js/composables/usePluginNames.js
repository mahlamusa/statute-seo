/**
 * usePluginNames — shared importer names for the migration UI.
 *
 * Both the Status & Tools migration page and the onboarding wizard show the
 * SEO plugins Statute SEO imports from. Each is shown by name with a neutral
 * initial badge: the plugin bundles no third-party logos.
 *
 * @since 1.0.0
 */

const pluginNameMap = {
  yoast: 'Yoast SEO',
  aio: 'All in One SEO',
  surerank: 'SureRank',
  seopress: 'SEOPress',
  rankmath: 'Rank Math',
}

/**
 * The display name of an importer entry.
 *
 * @since 1.0.0
 *
 * @param {Object} entry Detected plugin or history entry: `plugin_name`, `name`, `key` or `plugin_key`.
 * @returns {string} The plugin name, or its key when unknown.
 */
export function pluginDisplayName(entry) {
  if (entry && entry.plugin_name) return entry.plugin_name
  if (entry && entry.name) return entry.name
  const key = entry && (entry.key || entry.plugin_key)
  return pluginNameMap[key] || key || ''
}

/**
 * The initial shown in an importer's neutral badge.
 *
 * @since 1.0.0
 *
 * @param {string} name The plugin name.
 * @returns {string} The first character, upper-cased, or an empty string.
 */
export function pluginInitial(name) {
  return name ? String(name).charAt(0).toUpperCase() : ''
}

export function usePluginNames() {
  return { pluginNameMap, pluginDisplayName, pluginInitial }
}
