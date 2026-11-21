/**
 * Tests for the block editor score chip installer.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { installGutenbergTrigger } from '@/js/seo-drawer/triggers/gutenberg'

describe('installGutenbergTrigger', () => {
    beforeEach(() => {
        document.body.className = 'block-editor-page'
        document.body.innerHTML = '<div class="interface-pinned-items"></div>'
    })

    afterEach(() => {
        delete window.statuteSeoDrawer
        document.body.className = ''
        document.body.innerHTML = ''
    })

    it('mounts the chip for a user who may use the drawer', () => {
        window.statuteSeoDrawer = { canOptimize: true }

        installGutenbergTrigger()

        expect(document.getElementById('statute-seo-gutenberg-trigger')).not.toBeNull()
    })

    it('mounts nothing without the Content Optimizer capability, whose routes the chip needs', () => {
        window.statuteSeoDrawer = { canOptimize: false }

        installGutenbergTrigger()

        expect(document.getElementById('statute-seo-gutenberg-trigger')).toBeNull()
        expect(document.querySelector('.statute-seo-trigger')).toBeNull()
    })
})
