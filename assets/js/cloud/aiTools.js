/**
 * Statute SEO - AI tools registry.
 *
 * Starts with the tools PHP registered through the `statute_seo_ai_tools`
 * filter (localized as `cloud.tools`) and lets scripts add their own, for
 * example with the component that renders the tool. Empty until a tool
 * registers. The Content AI page lists these; the keyword research, internal
 * link suggestions, OG image, bulk titles and descriptions, bulk alt text,
 * FAQ generator, content brief and rank tracking tools register here.
 *
 * Definition: `{ id, label, description?, action?, icon?, ...extra }` where
 * `action` is the cost key in the cloud `pricing.actions` map.
 *
 * @since 1.0.0
 */
import { markRaw, shallowReactive } from 'vue'
import { cloudConfig } from './cloudContext'

const tools = shallowReactive([])
let seeded = false

/**
 * Add the PHP-registered tools on first use.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function seed() {
    if (seeded) return
    seeded = true
    const fromPhp = (cloudConfig().cloud && cloudConfig().cloud.tools) || []
    fromPhp.forEach((tool) => registerAiTool(tool))
}

/**
 * Register a tool, or extend the one with the same id.
 *
 * @since 1.0.0
 *
 * @param {Object} tool Tool definition.
 * @returns {boolean} False when the definition has no id or label.
 */
export function registerAiTool(tool) {
    seed()
    if (!tool || typeof tool.id !== 'string' || !tool.id || typeof tool.label !== 'string' || !tool.label) {
        return false
    }
    const index = tools.findIndex((existing) => existing.id === tool.id)
    const merged = markRaw({ description: '', action: '', icon: '', ...(index >= 0 ? tools[index] : {}), ...tool })
    if (index >= 0) {
        tools.splice(index, 1, merged)
    } else {
        tools.push(merged)
    }
    return true
}

/**
 * Registered tools.
 *
 * @since 1.0.0
 *
 * @returns {Object[]} Reactive list of tool definitions.
 */
export function getAiTools() {
    seed()
    return tools
}
