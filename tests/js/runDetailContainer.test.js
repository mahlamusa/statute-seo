/**
 * Tests that the Content AI run dialog renders where its app's styles apply.
 *
 * The SEO drawer scopes its tokens and utility classes to its root, and the
 * screens it loads on do not load the admin app design system, so the run
 * dialog of the drawer's post history must render inside the drawer root,
 * not in the body-level dialog layer.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { createApp, defineComponent, h, nextTick, provide } from 'vue'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { DIALOG_CONTAINER } from '@/js/lib/overlayLayer'

vi.mock('@/js/writing/historyApi', async (importOriginal) => ({
    ...(await importOriginal()),
    getRun: vi.fn(async () => ({ id: 7, kind: 'tool', tool: '', status: 'done', tier: 'standard', date: '2026-11-22', words: 3, credits: 1, input: {}, output: 'Hello there.' })),
}))

const { default: RunDetail } = await import('@/js/writing/components/RunDetail.vue')

/**
 * Mount the run dialog open on a run, optionally providing a dialog host.
 *
 * @param {HTMLElement|null} host Host to provide, or null to provide none.
 *
 * @returns {Promise<void>}
 */
async function mountDialog(host) {
    const Parent = defineComponent({
        setup() {
            if (host) provide(DIALOG_CONTAINER, () => host)
            return () => h(RunDetail, { runId: 7 })
        },
    })
    const el = document.createElement('div')
    document.body.appendChild(el)
    createApp(Parent).mount(el)
    await new Promise((resolve) => setTimeout(resolve, 0))
    await nextTick()
}

describe('RunDetail dialog container', () => {
    afterEach(() => {
        document.body.innerHTML = ''
    })

    it('renders into the host the app provides', async () => {
        const root = document.createElement('div')
        root.id = 'statute-seo-drawer-root'
        const host = document.createElement('div')
        root.appendChild(host)
        document.body.appendChild(root)

        await mountDialog(host)

        expect(host.querySelector('.run-detail')).not.toBeNull()
        expect(document.getElementById('statute-seo-layer-dialog')).toBeNull()
    })

    it('renders into the body-level dialog layer without a provided host', async () => {
        await mountDialog(null)

        const layer = document.getElementById('statute-seo-layer-dialog')
        expect(layer).not.toBeNull()
        expect(layer.querySelector('.run-detail')).not.toBeNull()
    })
})
