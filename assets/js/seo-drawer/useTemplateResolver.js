/**
 * Shared template-variable resolution for the SEO drawer.
 *
 * Both the General and Social tabs need to turn a %token% template (e.g.
 * "%title% %sep% %sitename%") into the rendered string so the SERP/social
 * preview and the character counter reflect what search engines actually show.
 * Keeping the variable values in one place means the two tabs can never drift.
 * The block or classic editor draft read here is also what the Content AI
 * requests send.
 *
 * @since 1.0.0
 */
import { computed } from 'vue'
import { useDrawerStore } from './store'

/**
 * Read the unsaved post title/content/slug from the block editor when the
 * drawer is open inside it.
 *
 * @since 1.0.0
 *
 * @returns {{ post_title: string, post_content: string, post_slug: string }|null} The draft, or null without a block editor post.
 */
function getBlockEditorDraft() {
    const data = window.wp && window.wp.data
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
 * Read the unsaved post title/content/slug from the classic edit screen.
 *
 * Content comes from TinyMCE while the Visual tab is showing, because the
 * textarea is only synced on save or tab switch; otherwise from the textarea.
 *
 * @since 1.0.0
 *
 * @returns {{ post_title: string, post_content: string, post_slug: string }|null} The draft, or null without the classic title field.
 */
function getClassicEditorDraft() {
    const doc = window.document
    const title = doc && typeof doc.getElementById === 'function' ? doc.getElementById('title') : null
    if (!title) {
        return null
    }
    const visual = window.tinymce && typeof window.tinymce.get === 'function' ? window.tinymce.get('content') : null
    const textarea = doc.getElementById('content')
    const slug = doc.getElementById('post_name')
    let content = textarea ? textarea.value : ''
    if (visual && !visual.isHidden()) {
        content = visual.getContent()
    }
    return {
        post_title: title.value || '',
        post_content: content || '',
        post_slug: (slug && slug.value) || '',
    }
}

/**
 * Read the unsaved post title/content/slug from the block or classic editor
 * the drawer is open in.
 *
 * Returns null elsewhere (posts list, dashboard, term and user screens):
 * there is no draft there, so callers use the saved post.
 *
 * @since 1.0.0
 *
 * @returns {{ post_title: string, post_content: string, post_slug: string }|null} The draft, or null outside a post editor.
 */
export function getEditorDraft() {
    if (typeof window === 'undefined') {
        return null
    }
    return getBlockEditorDraft() || getClassicEditorDraft()
}

/**
 * Overrides for a Content AI request: the editor draft when there is one,
 * the drawer's current focus keywords, and `force` to regenerate.
 *
 * Draft keys are left out outside a post editor, so the server reads the
 * saved post instead of an empty draft.
 *
 * @since 1.0.0
 *
 * @param {string[]} focusKeywords Focus keywords currently in the drawer.
 * @param {boolean}  force         Ask for fresh suggestions instead of cached ones.
 * @returns {Object} Request overrides.
 */
export function contentAiOverrides(focusKeywords, force) {
    const overrides = { ...(getEditorDraft() || {}), focus_keywords: focusKeywords }
    if (force) {
        overrides.force = true
    }
    return overrides
}

/**
 * Name of the post's primary category, as %primary_category% resolves it.
 *
 * The chosen primary category when it is among the saved categories,
 * otherwise the first saved category, like the server does.
 *
 * @since 1.0.0
 *
 * @param {Array<{id: number, name: string}>} categories Saved categories of the post.
 * @param {number|string}                     primaryId  Chosen primary category ID, 0 for none.
 * @returns {string} Category name, or an empty string without categories.
 */
export function primaryCategoryName(categories, primaryId) {
    const list = Array.isArray(categories) ? categories : []
    const primary = list.find((category) => category.id === Number(primaryId))
    const category = primary || list[0]
    return category ? category.name : ''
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
        const draft = getEditorDraft()
        const title = (draft && draft.post_title) || store.objectLabel || ''
        const excerpt = ((draft && draft.post_content) || '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim()
        return {
            '%title%': title,
            '%excerpt%': excerpt,
            '%sitename%': config.siteName || '',
            '%sitedesc%': config.tagline || '',
            '%sep%': config.separator || '-',
            '%term_title%': store.objectLabel || '',
            '%primary_category%': primaryCategoryName(store.categories, store.fields._statute_seo_primary_term_category),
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
