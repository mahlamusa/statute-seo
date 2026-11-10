/**
 * Shared template-variable resolution for the SEO drawer.
 *
 * Both the General and Social tabs need to turn a %token% template (e.g.
 * "%title% %sep% %sitename%") into the rendered string so the SERP/social
 * preview and the character counter reflect what search engines actually show.
 * Keeping the variable values in one place means the two tabs can never drift.
 * The block editor draft read here is also what the Content AI requests send.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { useDrawerStore } from './store'

/**
 * Read the unsaved post title/content/slug from the block editor when the
 * drawer is open inside it.
 *
 * Returns null elsewhere (posts list, dashboard, classic editor, term and
 * user screens): there is no draft there, so callers use the saved post.
 *
 * @since 1.0.0
 *
 * @returns {{ post_title: string, post_content: string, post_slug: string }|null} The draft, or null without a block editor post.
 */
export function getGutenbergDraft() {
    const data = typeof window !== 'undefined' && window.wp && window.wp.data
    const editor = data && typeof data.select === 'function' ? data.select('core/editor') : null
    if (!editor || typeof editor.getCurrentPostId !== 'function' || !editor.getCurrentPostId()) {
        return null
    }
    return {
        post_title: editor.getEditedPostAttribute('title') || '',
        post_content: editor.getEditedPostAttribute('content') || '',
        post_slug: editor.getEditedPostAttribute('slug') || '',
    }
}

/**
 * Overrides for a Content AI request: the block editor draft when there is
 * one, the drawer's current focus keywords, and `force` to regenerate.
 *
 * Draft keys are left out without a block editor, so the server reads the
 * saved post instead of an empty draft.
 *
 * @since 1.0.0
 *
 * @param {string[]} focusKeywords Focus keywords currently in the drawer.
 * @param {boolean}  force         Ask for fresh suggestions instead of cached ones.
 * @returns {Object} Request overrides.
 */
export function contentAiOverrides(focusKeywords, force) {
    const overrides = { ...(getGutenbergDraft() || {}), focus_keywords: focusKeywords }
    if (force) {
        overrides.force = true
    }
    return overrides
}

/**
 * Provide a `resolveTemplate()` that substitutes the supported %variables% with
 * their current values. Only tokens the frontend actually resolves are mapped;
 * unknown tokens are left intact so nothing silently disappears.
 *
 * @since 1.0.0
 *
 * @returns {{ resolveTemplate: (str: string) => string, resolvedVars: import('vue').ComputedRef<Object> }}
 */
export function useTemplateResolver() {
    const store = useDrawerStore()
    const config = window.statuteSeoDrawer || {}

    const resolvedVars = computed(() => {
        const draft = getGutenbergDraft()
        const title = (draft && draft.post_title) || store.objectLabel || ''
        const excerpt = ((draft && draft.post_content) || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim()
        return {
            '%title%': title,
            '%excerpt%': excerpt,
            '%sitename%': config.siteName || '',
            '%sitedesc%': config.tagline || '',
            '%sep%': config.separator || '-',
            '%term_title%': store.objectLabel || '',
        }
    })

    function resolveTemplate(str) {
        return (str || '').replace(/%[\w-]+%/g, (token) => {
            const value = resolvedVars.value[token]
            return value !== undefined ? value : token
        })
    }

    return { resolveTemplate, resolvedVars }
}
