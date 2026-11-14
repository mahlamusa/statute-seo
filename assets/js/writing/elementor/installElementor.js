/**
 * Statute SEO - Wire Content AI into the Elementor editor.
 *
 * Elementor's button controls announce a click on its editor channel with
 * the event name the control was registered with in PHP
 * (`ElementorIntegration`). This listens for those events. The controls are
 * hidden by CSS until the body has {@see READY_CLASS}, which is added only
 * when the API needed here is present.
 *
 * @since 1.0.0
 */
import { createElementorAdapter, findPanelEditor } from '../elementorAdapter'
import { mountInlinePanel } from '../inline/mountInlinePanel'
import { trackSelectionChanges } from './widgetSelection'

export const READY_CLASS = 'statute-seo-elementor-ready'

// Channel events of the button controls, as `ElementorIntegration` registers them.
export const EVENTS = {
    contentAi: 'statuteSeo:contentAi',
    openDrawer: 'statuteSeo:openDrawer',
    writeWithAi: 'statuteSeo:writeWithAi',
}

/**
 * Whether the page has the Elementor editor API this needs.
 *
 * @since 1.0.0
 *
 * @param {Object} env `window`.
 * @returns {boolean} True when the controls can work.
 */
export function hasElementorApi(env) {
    const elementor = env.elementor
    return Boolean(
        elementor
        && elementor.channels && elementor.channels.editor && typeof elementor.channels.editor.on === 'function'
        && typeof elementor.getPreviewContainer === 'function'
        && typeof elementor.getPanelView === 'function'
        && env.$e && typeof env.$e.run === 'function',
    )
}

/**
 * ID of the post the editor is editing.
 *
 * @since 1.0.0
 *
 * @param {Object} elementor The `elementor` global.
 * @returns {number} Post ID, or 0.
 */
export function editedPostId(elementor) {
    const document = elementor.documents && typeof elementor.documents.getCurrent === 'function' ? elementor.documents.getCurrent() : null
    const id = document && document.id ? document.id : elementor.config && elementor.config.document ? elementor.config.document.id : 0
    return Number(id) || 0
}

/**
 * The button of a control view.
 *
 * @since 1.0.0
 *
 * @param {Object} controlView Elementor control view.
 * @returns {HTMLElement|null} Button element.
 */
function buttonOf(controlView) {
    const ui = controlView && controlView.ui && controlView.ui.button
    if (ui && ui[0]) return ui[0]
    return controlView && controlView.el ? controlView.el : null
}

/**
 * Where the panel goes: just below the button.
 *
 * @since 1.0.0
 *
 * @param {HTMLElement|null} button Button.
 * @returns {{top: number, bottom: number, left: number}|null} Viewport pixels.
 */
function anchorOf(button) {
    if (!button) return null
    const rect = button.getBoundingClientRect()
    return { top: rect.top, bottom: rect.bottom, left: rect.left }
}

/**
 * Install the listeners, now or when Elementor has started.
 *
 * @since 1.0.0
 *
 * @param {Object} env `window`.
 * @param {function} [mountPanel] Mounts the inline command panel, replaceable for tests.
 * @returns {void}
 */
export function installElementorContentAi(env, mountPanel = mountInlinePanel) {
    let installed = false

    const install = () => {
        if (installed || !hasElementorApi(env)) return
        installed = true

        const elementor = env.elementor
        const panel = mountPanel()
        const channel = elementor.channels.editor

        channel.on(EVENTS.contentAi, (controlView) => {
            const container = controlView && (controlView.container || (controlView.options && controlView.options.container))
            if (!container) return
            const button = buttonOf(controlView)
            panel.open({
                adapter: createElementorAdapter({
                    elementor,
                    $e: env.$e,
                    elementorCommon: env.elementorCommon || {},
                    getContainer: () => container,
                    getPanelEditor: () => findPanelEditor(env),
                }),
                anchor: anchorOf(button),
                postId: editedPostId(elementor),
                returnFocus: () => button && button.focus(),
            })
        })

        const openDrawer = (tab) => {
            const id = editedPostId(elementor)
            if (id) env.dispatchEvent(new env.CustomEvent('statute-seo:open', { detail: { id, type: 'post', tab } }))
        }
        channel.on(EVENTS.openDrawer, () => openDrawer('general'))
        channel.on(EVENTS.writeWithAi, () => openDrawer('write'))

        // The newest selection wins, so watch the preview's and each panel editor's.
        const trackPreview = () => trackSelectionChanges(elementor.$preview && elementor.$preview[0] ? elementor.$preview[0].contentDocument : null)
        trackPreview()
        if (typeof elementor.on === 'function') elementor.on('preview:loaded', trackPreview)
        if (env.tinymce && typeof env.tinymce.on === 'function') {
            env.tinymce.on('AddEditor', ({ editor }) => editor.on('init', () => trackSelectionChanges(editor.getDoc())))
        }

        env.document.body.classList.add(READY_CLASS)
    }

    install()
    // The script can run before Elementor has set up its channels.
    if (!installed && env.jQuery) env.jQuery(env).on('elementor:init', install)
}
