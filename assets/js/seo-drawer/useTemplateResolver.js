/**
 * Shared template-variable resolution for the SEO drawer.
 *
 * Both the General and Social tabs need to turn a %token% template (e.g.
 * "%title% %sep% %sitename%") into the rendered string so the SERP/social
 * preview and the character counter reflect what search engines actually show.
 * Keeping the variable values in one place means the two tabs can never drift.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { useDrawerStore } from './store'

/**
 * Read the live post title/content/slug from the Gutenberg editor when the
 * drawer is open inside it. Falls back to empty strings elsewhere (list table,
 * term/user screens), where the store's objectLabel stands in for the title.
 *
 * @since 1.0.0
 *
 * @returns {{ post_title: string, post_content: string, post_slug: string }}
 */
export function getGutenbergDraft() {
    if (typeof window.wp !== 'undefined' && window.wp.data && typeof window.wp.data.select === 'function') {
        const select = window.wp.data.select('core/editor')
        if (select) {
            return {
                post_title: select.getCurrentPostAttribute('title') || '',
                post_content: select.getCurrentPostAttribute('content') || '',
                post_slug: select.getCurrentPostAttribute('slug') || '',
            }
        }
    }
    return { post_title: '', post_content: '', post_slug: '' }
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
        const title = draft.post_title || store.objectLabel || ''
        const excerpt = (draft.post_content || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim()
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
