/**
 * Statute SEO - FAQ generator entry in the AI tools registry.
 *
 * The FAQ generator works on one post from the AI tab of the SEO drawer, so
 * on the AI page its card links to the Posts list, where the user opens a
 * post. PHP lists the tool (label, description, cost key and capability)
 * through the `statute_seo_ai_tools` filter; this adds the link. Skipped when
 * PHP left the tool out for this user. Registers itself on import.
 *
 * @since 1.0.0
 */
import { getAiTools, registerAiTool } from '../aiTools'
import { postsListUrl } from '../cloudContext'

/**
 * Tool ID, shared with the PHP registration.
 *
 * @since 1.0.0
 *
 * @type {string}
 */
export const FAQ_TOOL_ID = 'faq'

const tool = getAiTools().find((existing) => existing.id === FAQ_TOOL_ID)
if (tool) {
    registerAiTool({ ...tool, url: postsListUrl() })
}
