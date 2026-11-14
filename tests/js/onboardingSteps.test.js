/**
 * Tests that the setup wizard steps leave navigation to the wizard footer.
 *
 * @since 1.0.0
 */
import { createSSRApp, h } from 'vue'
import { renderToString } from 'vue/server-renderer'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@/js/api', () => ({ default: { post: vi.fn(async () => ({ data: { plugins: [] } })) } }))
vi.mock('ant-design-vue', () => ({ message: { error: vi.fn(), success: vi.fn() } }))

const { default: PostTypesStep } = await import('@/js/pages/onboarding/PostTypesStep.vue')
const { default: MigrationStep } = await import('@/js/pages/onboarding/MigrationStep.vue')

/**
 * Render a component to HTML on the server.
 *
 * @param {object} component Component to render.
 * @param {object} props     Props to pass.
 * @returns {Promise<string>} Rendered HTML.
 */
function render(component, props) {
    return renderToString(createSSRApp({ render: () => h(component, props) }))
}

/**
 * Assert the rendered step has none of the wizard navigation buttons.
 *
 * @param {string} html Rendered HTML.
 * @returns {void}
 */
function expectNoNavButtons(html) {
    expect(html).not.toContain('Continue')
    expect(html).not.toContain('Skip for now')
    expect(html).not.toContain('>Back<')
}

describe('setup wizard steps', () => {
    it('Post Types step renders no Back, Skip or Continue buttons of its own', async () => {
        const html = await render(PostTypesStep, {
            postTypes: ['post'],
            options: [{ label: 'Posts', value: 'post' }],
            stepNumber: 2,
            stepCount: 4,
        })
        expect(html).toContain('Step 2 of 4')
        expectNoNavButtons(html)
    })

    it('Migration step renders no Back, Skip or Continue buttons of its own', async () => {
        const html = await render(MigrationStep, { stepNumber: 3, stepCount: 4 })
        expect(html).toContain('Step 3 of 4')
        expectNoNavButtons(html)
    })
})
