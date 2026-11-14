/**
 * Statute SEO - Content AI buttons on the WooCommerce product screen.
 *
 * Mounts a {@see ProductAiBar} above the product description and the short
 * description. In the classic product editor the description bar goes just
 * above the editor; when products are edited with the block editor it goes
 * in a "Content AI" panel of the document sidebar. The short description
 * bar goes at the top of its meta box, which the block editor adds after it
 * loads. The SEO drawer on the same screen supplies the REST address, nonce,
 * cloud context and the Connect and credits dialogs.
 *
 * @since 1.0.0
 */
import { createApp } from 'vue'
import { __ } from '@wordpress/i18n'
import ProductAiBar from '../writing/product/ProductAiBar.vue'
import { createBlockFieldTarget, createClassicFieldTarget, currentProductName } from '../writing/product/productFields'
import { buildLibrary } from '../writing/toolLibrary'
import { listTools, productFacts } from '../writing/toolsApi'

const postId = Number((document.getElementById('post_ID') || {}).value) || 0
const isBlockEditor = document.body.classList.contains('block-editor-page')

/**
 * A field target, made when it is first used, once the editors have loaded.
 *
 * @param {function(): Object} make Creates the target.
 * @returns {Object} Target with `getText`, `replaceAll` and `append`.
 */
function lazyTarget(make) {
    let target = null
    const get = () => target || (target = make())
    return {
        getText: () => get().getText(),
        replaceAll: (html) => get().replaceAll(html),
        append: (html) => get().append(html),
    }
}

const targets = {
    description: lazyTarget(() => (isBlockEditor && window.wp && window.wp.data && window.wp.blocks
        ? createBlockFieldTarget({ data: window.wp.data, blocks: window.wp.blocks })
        : createClassicFieldTarget({ tinymce: window.tinymce, textarea: document.getElementById('content'), editorId: 'content' }))),
    short_description: lazyTarget(() => createClassicFieldTarget({ tinymce: window.tinymce, textarea: document.getElementById('excerpt'), editorId: 'excerpt' })),
}

let saved = null

/**
 * The library and the product facts, with the name and descriptions as they are in the editors now.
 *
 * The library and the saved facts are fetched once.
 *
 * @returns {Promise<{facts: Object, library: Object[]}>} Facts and the flattened library entries.
 */
async function load() {
    if (!saved) {
        saved = Promise.all([listTools(), postId > 0 ? productFacts(postId) : Promise.resolve({ product: null })])
            .then(([catalogue, product]) => ({
                library: buildLibrary(catalogue).flatMap((category) => category.entries),
                facts: product.product || {},
            }))
            .catch((error) => {
                saved = null
                throw error
            })
    }
    const { library, facts } = await saved

    return {
        library,
        facts: {
            ...facts,
            product_name: currentProductName() || facts.product_name || '',
            description: targets.description.getText(),
            short_description: targets.short_description.getText(),
        },
    }
}

/**
 * Mount a bar for a field into an element.
 *
 * @param {Element} element Mount point.
 * @param {string}  field   `description` or `short_description`.
 * @returns {void}
 */
function mount(element, field) {
    createApp(ProductAiBar, { field, target: targets[field], load, postId }).mount(element)
}

/**
 * Run a callback once an element is on the page, for meta boxes the block editor adds late.
 *
 * @param {string}   selector CSS selector.
 * @param {function(Element): void} callback Called with the element.
 * @returns {void}
 */
function whenPresent(selector, callback) {
    const found = document.querySelector(selector)
    if (found) {
        callback(found)
        return
    }
    const observer = new MutationObserver(() => {
        const element = document.querySelector(selector)
        if (element) {
            observer.disconnect()
            callback(element)
        }
    })
    observer.observe(document.body, { childList: true, subtree: true })
    // Stop looking if the meta box never appears (for example when it is turned off in Preferences).
    setTimeout(() => observer.disconnect(), 30000)
}

/**
 * A mount point placed before or at the start of an element.
 *
 * @param {Element} element Reference element.
 * @param {string}  where   `before` or `prepend`.
 * @returns {Element} The mount point.
 */
function mountPoint(element, where) {
    const point = document.createElement('div')
    point.className = 'statute-product-ai-mount'
    if (where === 'before') element.parentNode.insertBefore(point, element)
    else element.insertBefore(point, element.firstChild)
    return point
}

/**
 * The description bar in a document sidebar panel of the block editor.
 *
 * @returns {void}
 */
function registerBlockEditorPanel() {
    const wp = window.wp || {}
    const Panel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || (wp.editPost && wp.editPost.PluginDocumentSettingPanel)
    if (!wp.plugins || !wp.element || !Panel) return
    const { createElement, useEffect, useRef } = wp.element

    /**
     * The panel's body: an element the Vue bar mounts into.
     *
     * @returns {Object} React element.
     */
    function Host() {
        const ref = useRef(null)
        useEffect(() => {
            const app = createApp(ProductAiBar, { field: 'description', target: targets.description, load, postId })
            app.mount(ref.current)
            return () => app.unmount()
        }, [])
        return createElement('div', { ref })
    }

    wp.plugins.registerPlugin('statute-seo-product-ai', {
        render: () => createElement(Panel, { name: 'statute-seo-product-ai', title: __( 'Content AI: description', 'statute-seo' ) }, createElement(Host)),
    })
}

if (isBlockEditor) {
    registerBlockEditorPanel()
} else {
    const description = document.getElementById('postdivrich')
    if (description) mount(mountPoint(description, 'before'), 'description')
}
whenPresent('#postexcerpt .inside', (inside) => mount(mountPoint(inside, 'prepend'), 'short_description'))
