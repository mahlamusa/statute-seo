/**
 * Statute SEO - Editor adapter for Elementor.
 *
 * Works on Elementor's Text Editor and Heading widgets through its command
 * API (`$e.run`), so every change is one step in Elementor's history (undo)
 * and is saved when the author updates the page. The selection is the text
 * selected in the widget (in the preview or the panel's visual editor), or
 * the whole widget when nothing in it is selected. A Heading takes plain
 * text. Insert below adds a new Text Editor widget after the widget, and
 * appending (the article wizard) adds a new section, or a container on sites
 * that use containers, holding one Text Editor that later appends fill.
 * Without a widget being edited, the selection is empty and Insert below
 * appends.
 *
 * This is the only module that knows Elementor's editor API.
 *
 * @since 1.0.0
 */
import { assertEditorAdapter, htmlToText, lastWords } from './editorAdapter'
import { replaceTextRange } from './elementor/htmlTextRange'
import { readWidgetSelection } from './elementor/widgetSelection'
import { sanitizeHtml } from './sanitizeHtml'

// The content setting of each widget the adapter writes into.
export const WIDGET_SETTINGS = { 'text-editor': 'editor', heading: 'title' }

/**
 * The widget the Elementor panel is editing.
 *
 * @since 1.0.0
 *
 * @param {Object} elementor The `elementor` global.
 * @returns {Object|null} Its container, or null when the panel shows no widget.
 */
export function editedContainer(elementor) {
    try {
        const page = elementor.getPanelView().getCurrentPageView()
        const view = page && typeof page.getOption === 'function' ? page.getOption('editedElementView') : null
        const container = view && typeof view.getContainer === 'function' ? view.getContainer() : null
        return container && container.model && container.model.get('elType') === 'widget' ? container : null
    } catch (error) {
        return null
    }
}

/**
 * The visual editor the Elementor panel shows for a Text Editor widget.
 *
 * @since 1.0.0
 *
 * @param {Object} env `window`: `tinymce` and `document`.
 * @returns {Object|null} TinyMCE editor, or null when the panel shows none.
 */
export function findPanelEditor(env) {
    const panel = env.document ? env.document.getElementById('elementor-panel') : null
    const editors = env.tinymce && Array.isArray(env.tinymce.editors) ? env.tinymce.editors : []
    return (panel && editors.find((editor) => !editor.isHidden() && panel.contains(editor.getContainer()))) || null
}

/**
 * The content setting of a widget.
 *
 * @since 1.0.0
 *
 * @param {Object|null} container Elementor container.
 * @returns {string} `editor` or `title`, or an empty string for other elements.
 */
export function settingKey(container) {
    return (container && container.model && WIDGET_SETTINGS[container.model.get('widgetType')]) || ''
}

/**
 * Escape text for HTML.
 *
 * @since 1.0.0
 *
 * @param {string} text Text.
 * @returns {string} Escaped text.
 */
function escapeText(text) {
    return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
}

/**
 * Create the Elementor adapter.
 *
 * @since 1.0.0
 *
 * @param {Object}   deps
 * @param {Object}   deps.elementor       The `elementor` global.
 * @param {Object}   deps.$e              The `$e` global (Elementor's command API).
 * @param {Object}   [deps.elementorCommon] The `elementorCommon` global, for the containers feature flag.
 * @param {function} [deps.getContainer]  Returns the widget to act on; the one the panel is editing by default.
 * @param {function} [deps.getPanelEditor] Returns the panel's TinyMCE editor, or null.
 * @param {function} [deps.sanitize]       HTML sanitizer for the text spliced into a widget, replaceable for tests.
 * @returns {Object} Adapter, see `editorAdapter.js`.
 */
export function createElementorAdapter({ elementor, $e, elementorCommon = {}, getContainer = () => editedContainer(elementor), getPanelEditor = () => null, sanitize = sanitizeHtml }) {
    // The Text Editor the last append created, which later appends fill.
    let appended = null

    /**
     * The supported widgets of the page, in order.
     *
     * @since 1.0.0
     *
     * @returns {Object[]} Containers.
     */
    function textWidgets() {
        const found = []
        const walk = (container) => {
            if (settingKey(container)) found.push(container)
            for (const child of container.children || []) walk(child)
        }
        walk(elementor.getPreviewContainer())
        return found
    }

    /**
     * Text of each supported widget of the page, in order.
     *
     * @since 1.0.0
     *
     * @returns {string[]} Plain text.
     */
    function widgetTexts() {
        return textWidgets().map((widget) => htmlToText(contentOf(widget)))
    }

    /**
     * The widget with a container's ID, as the page holds it now.
     *
     * @since 1.0.0
     *
     * @param {Object} container Container captured earlier.
     * @returns {Object|null} The current container, or null when the widget was removed.
     */
    function current(container) {
        return textWidgets().find((widget) => widget.id === container.id) || null
    }

    /**
     * The stored content of a widget.
     *
     * @since 1.0.0
     *
     * @param {Object} container Container.
     * @returns {string} HTML (a Heading's title may hold inline HTML).
     */
    function contentOf(container) {
        return String(container.settings.get(settingKey(container)) || '')
    }

    /**
     * Text of the widgets before one.
     *
     * @since 1.0.0
     *
     * @param {Object} container Container.
     * @returns {string[]} Text of each earlier widget.
     */
    function textsBefore(container) {
        const all = textWidgets()
        const index = all.findIndex((widget) => widget.id === container.id)
        return (index === -1 ? [] : all.slice(0, index)).map((widget) => htmlToText(contentOf(widget)))
    }

    /**
     * Set a widget's content, as one history step.
     *
     * @since 1.0.0
     *
     * @param {Object} container Container.
     * @param {string} value     New content.
     * @returns {void}
     */
    function setContent(container, value) {
        // `external` makes the panel control show the new value.
        $e.run('document/elements/settings', { container, settings: { [settingKey(container)]: value }, options: { external: true } })
    }

    /**
     * A new element ID.
     *
     * Elementor gives an ID only to the element a create command names, not
     * to the elements nested in it, so every model carries its own.
     *
     * @since 1.0.0
     *
     * @returns {string} ID.
     */
    function newId() {
        const helpers = elementorCommon.helpers
        if (helpers && typeof helpers.getUniqueId === 'function') return String(helpers.getUniqueId())
        return Math.random().toString(16).slice(2, 9).padEnd(7, '0')
    }

    /**
     * The model of a Text Editor widget.
     *
     * @since 1.0.0
     *
     * @param {string} html Content.
     * @returns {Object} Element model.
     */
    function textEditorModel(html) {
        return { id: newId(), elType: 'widget', widgetType: 'text-editor', settings: { editor: html } }
    }

    /**
     * Add a Text Editor widget after an element, in the same parent.
     *
     * @since 1.0.0
     *
     * @param {Object} container Element to follow.
     * @param {string} html      Content.
     * @returns {void}
     */
    function insertAfter(container, html) {
        const parent = container.parent
        $e.run('document/elements/create', { container: parent, model: textEditorModel(html), options: { at: parent.children.indexOf(container) + 1 } })
    }

    /**
     * Add HTML at the end of the page: into the Text Editor of the last append, or a new section.
     *
     * @since 1.0.0
     *
     * @param {string} html Content.
     * @returns {void}
     */
    function append(html) {
        const last = appended ? current(appended) : null
        if (last) {
            setContent(last, contentOf(last) + html)
            return
        }

        const usesContainers = Boolean(elementorCommon.config && elementorCommon.config.experimentalFeatures && elementorCommon.config.experimentalFeatures.container)
        const model = usesContainers
            ? { id: newId(), elType: 'container', elements: [textEditorModel(html)] }
            : { id: newId(), elType: 'section', elements: [{ id: newId(), elType: 'column', settings: { _column_size: 100 }, elements: [textEditorModel(html)] }] }
        const created = $e.run('document/elements/create', { container: elementor.getPreviewContainer(), model })
        const holder = created && created.children ? (usesContainers ? created : created.children[0]) : null
        appended = holder && holder.children ? holder.children[0] || null : null
    }

    /**
     * Capture the selection in a widget.
     *
     * @since 1.0.0
     *
     * @param {Object|null} container The widget, or null when no widget is edited.
     * @returns {Object} See `captureSelection()` in `editorAdapter.js`.
     */
    function capture(container) {
        const key = settingKey(container)
        if (!key) {
            return {
                text: '',
                textBefore: (maxWords) => lastWords((container ? textsBefore(container) : widgetTexts()).join('\n\n'), maxWords),
                replaceSelection() {
                    throw new Error('Nothing is selected.')
                },
                insertBelow: (html) => (container ? insertAfter(container, html) : append(html)),
            }
        }

        const original = contentOf(container)
        const selection = readWidgetSelection({ container, key, panelEditor: key === 'editor' ? getPanelEditor() : null })
        const before = selection ? selection.before : htmlToText(original)

        return {
            text: selection ? selection.text.trim() : htmlToText(original),
            textBefore: (maxWords) => lastWords([...textsBefore(container), before].join('\n\n'), maxWords),
            replaceSelection(html) {
                const now = current(container)
                if (!now) throw new Error('The widget was removed.')
                if (contentOf(now) !== original) throw new Error('The widget changed since the command started.')
                const value = key === 'title' ? escapeText(htmlToText(html).replace(/\s+/g, ' ')) : html
                setContent(now, selection ? replaceTextRange(original, selection, value, sanitize) : value)
            },
            insertBelow(html) {
                const now = current(container)
                if (!now) throw new Error('The widget was removed.')
                insertAfter(now, html)
            },
        }
    }

    return assertEditorAdapter({
        kind: 'elementor',

        getSelection() {
            return capture(getContainer()).text
        },

        getTextBefore(maxWords) {
            return capture(getContainer()).textBefore(maxWords)
        },

        getContent() {
            return widgetTexts().join('\n\n').trim()
        },

        replaceSelection(html) {
            capture(getContainer()).replaceSelection(html)
        },

        insertBelow(html) {
            capture(getContainer()).insertBelow(html)
        },

        appendBlocks(html) {
            append(html)
        },

        captureSelection() {
            return capture(getContainer())
        },
    })
}
