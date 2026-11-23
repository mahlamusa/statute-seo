/**
 * Tests that the Content AI preview card offers Replace and Insert below only
 * when there is text to apply.
 *
 * A run that failed, was stopped or finished before writing anything leaves
 * the preview empty; the card then offers only Try again and Discard.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { createApp, h, nextTick, reactive } from 'vue'
import { afterEach, describe, expect, it } from 'vitest'
import PreviewPopover from '@/js/writing/components/PreviewPopover.vue'

let app = null

/**
 * Mount the preview card with reactive props.
 *
 * @param {Object} props Initial props.
 *
 * @returns {{ el: HTMLElement, props: Object }} The mount point and the props to change.
 */
function mountPopover(props) {
    const state = reactive(props)
    const el = document.createElement('div')
    document.body.appendChild(el)
    app = createApp({ render: () => h(PreviewPopover, { ...state }) })
    app.mount(el)
    return { el, props: state }
}

/**
 * The card's action buttons, in order.
 *
 * @param {HTMLElement} el Mount point.
 *
 * @returns {HTMLButtonElement[]}
 */
function buttons(el) {
    return [...el.querySelectorAll('.preview-popover__actions button')]
}

/**
 * Labels of the card's action buttons, in order.
 *
 * @param {HTMLElement} el Mount point.
 *
 * @returns {string[]}
 */
function buttonLabels(el) {
    return buttons(el).map((button) => button.textContent.trim())
}

afterEach(() => {
    if (app) app.unmount()
    app = null
    document.body.innerHTML = ''
})

describe('PreviewPopover apply buttons', () => {
    it.each([
        ['a run that failed or was stopped before the first chunk', { text: '', streaming: false }],
        ['a run that is waiting for the first chunk', { text: '', streaming: true }],
        ['a run that finished with only whitespace', { text: '  \n ', streaming: false }],
    ])('shows only Try again and Discard for %s', (label, props) => {
        const { el } = mountPopover(props)

        expect(buttonLabels(el)).toEqual(['Try again', 'Discard'])
        expect(buttons(el)[0].disabled).toBe(props.streaming)
    })

    it('shows Replace and Insert below, enabled, with full text', () => {
        const { el } = mountPopover({ text: 'A better sentence.', streaming: false })

        expect(buttonLabels(el)).toEqual(['Replace', 'Insert below', 'Try again', 'Discard'])
        expect(buttons(el)[0].disabled).toBe(false)
        expect(buttons(el)[1].disabled).toBe(false)
    })

    it('shows Replace and Insert below, disabled, with partial text still streaming', () => {
        const { el } = mountPopover({ text: 'A better', streaming: true })

        expect(buttonLabels(el)).toEqual(['Replace', 'Insert below', 'Try again', 'Discard'])
        expect(buttons(el)[0].disabled).toBe(true)
        expect(buttons(el)[1].disabled).toBe(true)
    })

    it('shows only Insert below for an additive command with text', () => {
        const { el } = mountPopover({ text: 'More text.', replaceable: false })

        expect(buttonLabels(el)).toEqual(['Insert below', 'Try again', 'Discard'])
    })

    it('adds the apply buttons once the first chunk arrives and drops them when the text is cleared', async () => {
        const { el, props } = mountPopover({ text: '', streaming: true })
        expect(buttonLabels(el)).toEqual(['Try again', 'Discard'])

        props.text = 'First words'
        await nextTick()
        expect(buttonLabels(el)).toEqual(['Replace', 'Insert below', 'Try again', 'Discard'])

        props.text = ''
        props.streaming = false
        await nextTick()
        expect(buttonLabels(el)).toEqual(['Try again', 'Discard'])
    })
})
