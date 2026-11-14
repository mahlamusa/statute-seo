/**
 * Tests for the Elementor editor adapter, its text range helpers and the Elementor wiring.
 *
 * @since 1.0.0
 */
import { describe, expect, it, vi } from 'vitest'
import { assertEditorAdapter } from '@/js/writing/editorAdapter'
import { createElementorAdapter, editedContainer, findPanelEditor, settingKey } from '@/js/writing/elementorAdapter'
import { blocksToLines, countVisible, danglingTags, mapHtmlText, replaceTextRange } from '@/js/writing/elementor/htmlTextRange'
import { describeRange, readWidgetSelection, trackSelectionChanges } from '@/js/writing/elementor/widgetSelection'
import { EVENTS, READY_CLASS, editedPostId, hasElementorApi, installElementorContentAi } from '@/js/writing/elementor/installElementor'
import { pickEditorAdapter } from '@/js/writing/pickEditorAdapter'

/**
 * A fake Elementor container.
 *
 * @param {string} id       Element ID.
 * @param {Object} attrs    `elType`, `widgetType` and `settings`.
 * @param {Object[]} [children] Child containers.
 * @returns {Object} Container.
 */
function fakeContainer(id, { elType = 'widget', widgetType = '', settings = {} } = {}, children = []) {
    const values = { ...settings }
    const container = {
        id,
        model: { get: (key) => ({ elType, widgetType }[key]) },
        settings: { get: (key) => values[key], set: (key, value) => { values[key] = value } },
        children,
        parent: null,
        view: null,
    }
    for (const child of children) child.parent = container
    return container
}

/**
 * A fake Elementor editor: a heading, a text editor and an image in one container.
 *
 * @param {Object} [options]
 * @param {boolean} [options.containers] Whether the site uses containers.
 * @returns {Object} `elementor`, `$e`, `elementorCommon`, the widgets and the command log.
 */
function fakeElementor({ containers = true } = {}) {
    const heading = fakeContainer('h1', { widgetType: 'heading', settings: { title: 'Trail shoes' } })
    const text = fakeContainer('t1', { widgetType: 'text-editor', settings: { editor: '<p>Deep lugs grip mud.</p><p>Pick a rock plate.</p>' } })
    const image = fakeContainer('i1', { widgetType: 'image' })
    const section = fakeContainer('s1', { elType: 'container' }, [heading, text, image])
    const document = fakeContainer('document', { elType: 'document' }, [section])
    const runs = []
    let counter = 0

    const $e = {
        run: vi.fn((command, args) => {
            runs.push([command, args])
            if (command === 'document/elements/settings') {
                for (const [key, value] of Object.entries(args.settings)) args.container.settings.set(key, value)
                return undefined
            }
            // document/elements/create: build containers from the model, as Elementor does.
            const build = (model) => fakeContainer(model.id || '', { elType: model.elType, widgetType: model.widgetType, settings: model.settings }, (model.elements || []).map(build))
            const created = build(args.model)
            const at = args.options && Number.isInteger(args.options.at) ? args.options.at : args.container.children.length
            args.container.children.splice(at, 0, created)
            created.parent = args.container
            return created
        }),
    }
    const elementorCommon = {
        config: { experimentalFeatures: { container: containers } },
        helpers: { getUniqueId: () => `id${++counter}` },
    }
    const elementor = { getPreviewContainer: () => document }
    return { elementor, $e, elementorCommon, heading, text, image, section, document, runs }
}

const same = (html) => html

describe('htmlTextRange', () => {
    it('sanitizes the fragment it inserts after reshaping it', () => {
        const clean = vi.fn((html) => html.replace(/<img[^>]*>/g, ''))
        expect(replaceTextRange('<p>Deep lugs.</p>', { text: 'lugs', offset: 4 }, '<p>a<img src=x></p>', clean)).toBe('<p>Deep a.</p>')
        expect(clean).toHaveBeenCalledWith('a<img src=x>')
    })

    it('does not end a tag at a > inside a quoted attribute', () => {
        const html = '<p><a title="a > b" href="#">link</a> text</p>'
        expect(mapHtmlText(html).chars.map((c) => c.ch).join('')).toBe('linktext')
        expect(replaceTextRange(html, { text: 'text', offset: 4 }, 'words', same)).toBe('<p><a title="a > b" href="#">link</a> words</p>')
    })

    it('maps visible characters, skipping tags and whitespace and decoding entities', () => {
        const { chars, blocks } = mapHtmlText('<p>A &amp; b</p>\n<ul><li>c</li></ul>')
        expect(chars.map((c) => c.ch).join('')).toBe('A&bc')
        expect(chars[1]).toEqual({ ch: '&', start: 5, end: 10 })
        expect(blocks.map((b) => b.name)).toEqual(['p', 'ul', 'li'])
        expect(blocks[2].parent).toBe(blocks[1])
    })

    it('counts non-whitespace characters', () => {
        expect(countVisible(' a b\n\tc d ')).toBe(4)
    })

    it('replaces words inside a paragraph without nesting a paragraph', () => {
        const html = '<p>Deep lugs grip mud.</p><p>Pick a rock plate.</p>'
        expect(replaceTextRange(html, { text: 'grip mud', offset: 8 }, '<p>bite into mud</p>', same)).toBe('<p>Deep lugs bite into mud.</p><p>Pick a rock plate.</p>')
    })

    it('finds text across inline tags and entities, and the occurrence nearest the offset', () => {
        const html = '<p>mud &amp; <strong>rock</strong></p><p>mud &amp; rock</p>'
        expect(replaceTextRange(html, { text: 'mud & rock', offset: 8 }, 'x', same)).toBe('<p>mud &amp; <strong>rock</strong></p><p>x</p>')
        expect(replaceTextRange(html, { text: 'mud & rock', offset: 0 }, 'x', same)).toBe('<p>x<strong></strong></p><p>mud &amp; rock</p>')
    })

    it('keeps inline markup balanced when the selection starts or ends inside it', () => {
        const html = '<p>Plain <strong>bold words</strong> tail.</p>'
        expect(replaceTextRange(html, { text: 'words tail', offset: 9 }, 'X', same)).toBe('<p>Plain <strong>bold </strong>X.</p>')
        expect(replaceTextRange(html, { text: 'Plain bold', offset: 0 }, 'X', same)).toBe('<p>X<strong> words</strong> tail.</p>')
        expect(danglingTags('a</em>b<a href="#">c<br>')).toEqual({ closers: '</em>', openers: '<a href="#">', open: ['a'] })
    })

    it('replaces the selected part of blocks and keeps the rest of the first and last', () => {
        const html = '<p>One two.</p><p>Three four.</p><p>Five.</p>'
        expect(replaceTextRange(html, { text: 'two.\n\nThree', offset: 3 }, '<p>New</p>', same)).toBe('<p>One </p><p>New</p><p> four.</p><p>Five.</p>')
        expect(replaceTextRange(html, { text: 'One two. Three four.', offset: 0 }, '<p>New</p>', same)).toBe('<p>New</p><p>Five.</p>')
        const wrapped = '<div><p>a</p><p>b</p><p>c</p></div>'
        expect(replaceTextRange(wrapped, { text: 'a b', offset: 0 }, '<p>X</p>', same)).toBe('<div><p>X</p><p>c</p></div>')
    })

    it('keeps images in the kept parts, and wraps inline output between blocks in a paragraph', () => {
        expect(replaceTextRange('<p>One two</p><p>three <img src="a.png"></p>', { text: 'two three', offset: 3 }, '<p>A</p>', same))
            .toBe('<p>One </p><p>A</p><p> <img src="a.png"></p>')
        expect(replaceTextRange('<p><img src="a.png"> One two</p>', { text: 'One', offset: 0 }, '<p>A</p><p>B</p>', same))
            .toBe('<p><img src="a.png"> </p><p>A</p><p>B</p><p> two</p>')
        expect(replaceTextRange('<p>One two</p><p>three four</p>', { text: 'two three', offset: 3 }, 'plain', same))
            .toBe('<p>One </p><p>plain</p><p> four</p>')
    })

    it('turns a selection across list items into one list item and keeps the others', () => {
        const html = '<ul><li>one</li><li>two</li><li>three</li><li>four</li></ul>'
        expect(replaceTextRange(html, { text: 'wo th', offset: 4 }, '<p>X</p><p>Y</p>', same))
            .toBe('<ul><li>one</li><li>t</li><li>X<br>Y</li><li>ree</li><li>four</li></ul>')
    })

    it('splits a paragraph inside an inline wrapper without stray tags', () => {
        expect(replaceTextRange('<p><strong>abc def</strong></p>', { text: 'abc', offset: 0 }, '<p>X</p><p>Y</p>', same))
            .toBe('<p>X</p><p>Y</p><p><strong> def</strong></p>')
        expect(replaceTextRange('<p><strong>abc def</strong></p>', { text: 'def', offset: 3 }, '<p>X</p><p>Y</p>', same))
            .toBe('<p><strong>abc </strong></p><p>X</p><p>Y</p>')
    })

    it('refuses a selection across table cells', () => {
        expect(() => replaceTextRange('<table><tr><td>a</td><td>b</td></tr></table>', { text: 'a b', offset: 0 }, 'x', same)).toThrow('table cell')
    })

    it('splits a paragraph around new blocks', () => {
        const html = '<p class="a">Before middle after.</p>'
        expect(replaceTextRange(html, { text: 'middle', offset: 6 }, '<p>X</p><p>Y</p>', same))
            .toBe('<p class="a">Before </p><p>X</p><p>Y</p><p class="a"> after.</p>')
        expect(replaceTextRange(html, { text: 'Before middle after.', offset: 0 }, '<p>X</p><p>Y</p>', same)).toBe('<p>X</p><p>Y</p>')
    })

    it('puts new blocks into a list item as lines', () => {
        const html = '<ul><li>Alpha beta</li></ul>'
        expect(replaceTextRange(html, { text: 'beta', offset: 5 }, '<p>X</p><p>Y</p>', same)).toBe('<ul><li>Alpha X<br>Y</li></ul>')
        expect(blocksToLines('<h2>T</h2>\n<p>B</p>')).toBe('T<br>B')
    })

    it('refuses text that is not there', () => {
        expect(() => replaceTextRange('<p>abc</p>', { text: 'zzz', offset: 0 }, 'x', same)).toThrow('not in the widget')
        expect(() => replaceTextRange('<p>abc</p>', { text: '  ', offset: 0 }, 'x', same)).toThrow()
    })
})

/**
 * A fake DOM range whose text is given.
 *
 * @param {string} text   Selected text.
 * @param {string} before Text before the selection inside the root.
 * @returns {{range: Object, root: Object}} Range and root.
 */
function fakeRange(text, before) {
    const root = {
        ownerDocument: {
            createRange: () => ({ setStart() {}, setEnd() {}, toString: () => before }),
            defaultView: null,
        },
        contains: () => true,
    }
    return { range: { toString: () => text, startContainer: {}, startOffset: 0, commonAncestorContainer: {} }, root }
}

describe('widgetSelection', () => {
    it('describes a range by its text, the text before it and the characters before it', () => {
        const { range, root } = fakeRange('grip mud', 'Deep lugs ')
        expect(describeRange(range, root)).toEqual({ text: 'grip mud', before: 'Deep lugs ', offset: 8 })
        expect(describeRange(fakeRange('  ', '').range, root)).toBeNull()
    })

    it('prefers the panel editor selection, then the preview selection inside the widget', () => {
        const panel = fakeRange('panel text', 'a ')
        const panelEditor = {
            isHidden: () => false,
            selection: { isCollapsed: () => false, getRng: () => panel.range },
            getBody: () => panel.root,
        }
        expect(readWidgetSelection({ container: null, key: 'editor', panelEditor }).text).toBe('panel text')

        const preview = fakeRange('preview text', '')
        preview.root.ownerDocument.defaultView = { getSelection: () => ({ rangeCount: 1, isCollapsed: false, getRangeAt: () => preview.range }) }
        const container = { view: { el: { querySelector: (selector) => (selector === '[data-elementor-setting-key="title"]' ? preview.root : null) } } }
        expect(readWidgetSelection({ container, key: 'title' }).text).toBe('preview text')
        expect(readWidgetSelection({ container, key: 'editor' })).toBeNull()
    })

    it('takes the selection that changed last when the panel and the preview both have one', () => {
        const listeners = new Map()
        const doc = (name) => ({ name, addEventListener: (type, handler) => listeners.set(name, handler) })
        const panelDoc = doc('panel')
        const panel = fakeRange('panel text', '')
        const panelEditor = { isHidden: () => false, selection: { isCollapsed: () => false, getRng: () => panel.range }, getBody: () => panel.root, getDoc: () => panelDoc }
        const preview = fakeRange('preview text', '')
        const previewDoc = preview.root.ownerDocument
        previewDoc.addEventListener = (type, handler) => listeners.set('preview', handler)
        previewDoc.defaultView = { getSelection: () => ({ rangeCount: 1, isCollapsed: false, getRangeAt: () => preview.range }) }
        const container = { view: { el: { querySelector: () => preview.root } } }
        trackSelectionChanges(panelDoc)
        trackSelectionChanges(previewDoc)

        expect(readWidgetSelection({ container, key: 'editor', panelEditor }).text).toBe('panel text')
        listeners.get('panel')()
        listeners.get('preview')()
        expect(readWidgetSelection({ container, key: 'editor', panelEditor }).text).toBe('preview text')
        listeners.get('panel')()
        expect(readWidgetSelection({ container, key: 'editor', panelEditor }).text).toBe('panel text')
    })

    it('ignores a selection outside the widget and survives a broken preview', () => {
        const preview = fakeRange('elsewhere', '')
        preview.root.contains = () => false
        preview.root.ownerDocument.defaultView = { getSelection: () => ({ rangeCount: 1, isCollapsed: false, getRangeAt: () => preview.range }) }
        const container = { view: { el: { querySelector: () => preview.root } } }
        expect(readWidgetSelection({ container, key: 'editor' })).toBeNull()
        expect(readWidgetSelection({ container: { view: { el: { querySelector: () => { throw new Error('gone') } } } }, key: 'editor' })).toBeNull()
    })
})

describe('Elementor adapter', () => {
    it('implements the contract and knows the widgets it writes into', () => {
        const env = fakeElementor()
        expect(() => assertEditorAdapter(createElementorAdapter(env))).not.toThrow()
        expect(createElementorAdapter(env).kind).toBe('elementor')
        expect(settingKey(env.text)).toBe('editor')
        expect(settingKey(env.heading)).toBe('title')
        expect(settingKey(env.image)).toBe('')
        expect(settingKey(null)).toBe('')
    })

    it('reads the whole widget as the selection when nothing in it is selected', () => {
        const env = fakeElementor()
        const adapter = createElementorAdapter({ ...env, getContainer: () => env.text })
        expect(adapter.getSelection()).toBe('Deep lugs grip mud.\nPick a rock plate.')
        expect(adapter.getContent()).toBe('Trail shoes\n\nDeep lugs grip mud.\nPick a rock plate.')
        expect(adapter.getTextBefore(5)).toBe('mud. Pick a rock plate.')
        expect(createElementorAdapter({ ...env, getContainer: () => null }).getSelection()).toBe('')
    })

    it('replaces a whole Text Editor with one settings command', () => {
        const env = fakeElementor()
        createElementorAdapter({ ...env, getContainer: () => env.text }).replaceSelection('<p>New</p>')
        expect(env.runs).toHaveLength(1)
        expect(env.runs[0][0]).toBe('document/elements/settings')
        expect(env.runs[0][1].settings).toEqual({ editor: '<p>New</p>' })
        expect(env.runs[0][1].options).toEqual({ external: true })
    })

    it('gives a Heading plain, escaped text on one line', () => {
        const env = fakeElementor()
        createElementorAdapter({ ...env, getContainer: () => env.heading }).replaceSelection('<p>Shoes &amp; <em>socks</em></p>\n<p>for <b>trails</b></p>')
        expect(env.heading.settings.get('title')).toBe('Shoes &amp; socks for trails')
    })

    it('replaces only the captured selection, and refuses when the widget changed or was removed', () => {
        const env = fakeElementor()
        const { range, root } = fakeRange('grip mud', 'Deep lugs ')
        root.ownerDocument.defaultView = { getSelection: () => ({ rangeCount: 1, isCollapsed: false, getRangeAt: () => range }) }
        env.text.view = { el: { querySelector: () => root } }
        const adapter = createElementorAdapter({ ...env, getContainer: () => env.text, sanitize: same })

        const captured = adapter.captureSelection()
        expect(captured.text).toBe('grip mud')
        expect(captured.textBefore(10)).toBe('Trail shoes Deep lugs')
        captured.replaceSelection('<p>bite into mud</p>')
        expect(env.text.settings.get('editor')).toBe('<p>Deep lugs bite into mud.</p><p>Pick a rock plate.</p>')

        const stale = adapter.captureSelection()
        env.text.settings.set('editor', '<p>Edited meanwhile.</p>')
        expect(() => stale.replaceSelection('<p>x</p>')).toThrow('changed')

        const removed = adapter.captureSelection()
        env.section.children.splice(1, 1)
        expect(() => removed.replaceSelection('<p>x</p>')).toThrow('removed')
        expect(() => removed.insertBelow('<p>x</p>')).toThrow('removed')
    })

    it('inserts a new Text Editor after the widget, in the same parent', () => {
        const env = fakeElementor()
        createElementorAdapter({ ...env, getContainer: () => env.heading }).insertBelow('<p>Below</p>')
        const [command, args] = env.runs[0]
        expect(command).toBe('document/elements/create')
        expect(args.container).toBe(env.section)
        expect(args.options).toEqual({ at: 1 })
        expect(args.model).toEqual({ id: 'id1', elType: 'widget', widgetType: 'text-editor', settings: { editor: '<p>Below</p>' } })
    })

    it('inserts after any edited element, but only replaces in a text widget', () => {
        const env = fakeElementor()
        const adapter = createElementorAdapter({ ...env, getContainer: () => env.image })
        expect(() => adapter.replaceSelection('<p>x</p>')).toThrow('Nothing is selected.')
        adapter.insertBelow('<p>After the image</p>')
        expect(env.section.children[3].settings.get('editor')).toBe('<p>After the image</p>')
    })

    it('appends a container holding a Text Editor, and later appends fill it', () => {
        const env = fakeElementor()
        const adapter = createElementorAdapter({ ...env, getContainer: () => null })
        adapter.appendBlocks('<h2>One</h2>')
        adapter.appendBlocks('<p>Two</p>')

        expect(env.runs.map(([command]) => command)).toEqual(['document/elements/create', 'document/elements/settings'])
        const created = env.document.children[1]
        expect(created.model.get('elType')).toBe('container')
        expect(created.id).toBe('id1')
        expect(created.children[0].id).toBe('id2')
        expect(created.children[0].settings.get('editor')).toBe('<h2>One</h2><p>Two</p>')

        // Insert below without an edited widget appends too.
        adapter.insertBelow('<p>Three</p>')
        expect(created.children[0].settings.get('editor')).toBe('<h2>One</h2><p>Two</p><p>Three</p>')
    })

    it('appends a section with a column on sites without containers, and a new one once the last is removed', () => {
        const env = fakeElementor({ containers: false })
        const adapter = createElementorAdapter({ ...env, getContainer: () => null })
        adapter.appendBlocks('<p>One</p>')
        const section = env.document.children[1]
        expect(section.model.get('elType')).toBe('section')
        expect(section.children[0].model.get('elType')).toBe('column')
        expect(section.children[0].children[0].settings.get('editor')).toBe('<p>One</p>')

        env.document.children.splice(1, 1)
        adapter.appendBlocks('<p>Two</p>')
        expect(env.document.children[1].children[0].children[0].settings.get('editor')).toBe('<p>Two</p>')
    })

    it('finds the widget the panel edits, and the panel editor', () => {
        const env = fakeElementor()
        const page = { getOption: (key) => (key === 'editedElementView' ? { getContainer: () => env.text } : null) }
        expect(editedContainer({ getPanelView: () => ({ getCurrentPageView: () => page }) })).toBe(env.text)
        expect(editedContainer({ getPanelView: () => ({ getCurrentPageView: () => null }) })).toBeNull()
        expect(editedContainer({ getPanelView: () => { throw new Error('no panel') } })).toBeNull()
        const section = { getOption: () => ({ getContainer: () => env.section }) }
        expect(editedContainer({ getPanelView: () => ({ getCurrentPageView: () => section }) })).toBeNull()

        const inPanel = { isHidden: () => false, getContainer: () => 'in' }
        const outside = { isHidden: () => false, getContainer: () => 'out' }
        const document = { getElementById: () => ({ contains: (node) => node === 'in' }) }
        expect(findPanelEditor({ document, tinymce: { editors: [outside, inPanel] } })).toBe(inPanel)
        expect(findPanelEditor({ document, tinymce: { editors: [outside] } })).toBeNull()
        expect(findPanelEditor({ document: { getElementById: () => null }, tinymce: { editors: [inPanel] } })).toBeNull()
    })

    it('is what pickEditorAdapter returns in the Elementor editor', () => {
        const env = fakeElementor()
        expect(pickEditorAdapter({ elementor: env.elementor, $e: env.$e, wp: {}, document: { getElementById: () => null } }).kind).toBe('elementor')
        expect(pickEditorAdapter({ elementor: {}, $e: env.$e, wp: {}, document: { getElementById: () => null } })).toBeNull()
    })
})

/**
 * A fake window with the Elementor editor API.
 *
 * @returns {Object} Window, the channel handlers and the dispatched events.
 */
function fakeWindow() {
    const env = fakeElementor()
    const handlers = {}
    const dispatched = []
    const classes = new Set()
    const win = {
        elementor: {
            ...env.elementor,
            channels: { editor: { on: (name, handler) => { handlers[name] = handler } } },
            getPanelView: () => ({ getCurrentPageView: () => null }),
            documents: { getCurrent: () => ({ id: 42 }) },
            config: { document: { id: 7 } },
        },
        $e: env.$e,
        elementorCommon: env.elementorCommon,
        document: { body: { classList: { add: (name) => classes.add(name) } }, getElementById: () => null },
        CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init.detail } },
        dispatchEvent: (event) => dispatched.push(event),
    }
    return { win, env, handlers, dispatched, classes }
}

describe('installElementorContentAi', () => {
    it('needs the channel, the preview, the panel and the command API', () => {
        expect(hasElementorApi(fakeWindow().win)).toBe(true)
        expect(hasElementorApi({})).toBe(false)
        expect(hasElementorApi({ elementor: { channels: {} }, $e: { run() {} } })).toBe(false)
    })

    it('reads the edited post ID from the current document, then the config', () => {
        expect(editedPostId({ documents: { getCurrent: () => ({ id: 42 }) }, config: { document: { id: 7 } } })).toBe(42)
        expect(editedPostId({ config: { document: { id: 7 } } })).toBe(7)
        expect(editedPostId({})).toBe(0)
    })

    it('opens the inline panel on the control widget and the drawer from the page settings, and shows the controls', () => {
        const { win, env, handlers, dispatched, classes } = fakeWindow()
        const panel = { open: vi.fn() }
        installElementorContentAi(win, () => panel)

        expect(classes.has(READY_CLASS)).toBe(true)
        const button = { focus: vi.fn(), getBoundingClientRect: () => ({ top: 10, bottom: 30, left: 5 }) }
        handlers[EVENTS.contentAi]({ container: env.heading, ui: { button: [button] } })
        const options = panel.open.mock.calls[0][0]
        expect(options.anchor).toEqual({ top: 10, bottom: 30, left: 5 })
        expect(options.postId).toBe(42)
        expect(options.adapter.captureSelection().text).toBe('Trail shoes')
        options.returnFocus()
        expect(button.focus).toHaveBeenCalled()

        handlers[EVENTS.writeWithAi]()
        handlers[EVENTS.openDrawer]()
        expect(dispatched.map((event) => [event.type, event.detail])).toEqual([
            ['statute-seo:open', { id: 42, type: 'post', tab: 'write' }],
            ['statute-seo:open', { id: 42, type: 'post', tab: 'general' }],
        ])
    })

    it('leaves the controls hidden without the API, and installs once Elementor starts', () => {
        const { win, classes } = fakeWindow()
        const elementor = win.elementor
        delete win.elementor
        let onInit = null
        win.jQuery = () => ({ on: (name, handler) => { if (name === 'elementor:init') onInit = handler } })
        const mount = vi.fn(() => ({ open() {} }))

        installElementorContentAi(win, mount)
        expect(classes.size).toBe(0)
        expect(mount).not.toHaveBeenCalled()

        win.elementor = elementor
        onInit()
        expect(classes.has(READY_CLASS)).toBe(true)
        onInit()
        expect(mount).toHaveBeenCalledOnce()
    })
})
