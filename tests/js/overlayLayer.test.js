/**
 * Tests for the body-level overlay layer hosts.
 *
 * @vitest-environment jsdom
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it } from 'vitest'
import { overlayLayer } from '@/js/lib/overlayLayer'

describe('overlayLayer', () => {
    afterEach(() => {
        document.body.innerHTML = ''
    })

    it('appends a host for the layer to the body with the layer class', () => {
        const layer = overlayLayer('toast')

        expect(layer.parentElement).toBe(document.body)
        expect(layer.id).toBe('statute-seo-layer-toast')
        expect(layer.classList.contains('statute-seo-layer')).toBe(true)
        expect(layer.classList.contains('statute-seo-layer--toast')).toBe(true)
    })

    it('reuses the host on later calls', () => {
        const first = overlayLayer('dialog')
        const second = overlayLayer('dialog')

        expect(second).toBe(first)
        expect(document.querySelectorAll('#statute-seo-layer-dialog')).toHaveLength(1)
    })

    it('keeps one host per layer', () => {
        expect(overlayLayer('dialog')).not.toBe(overlayLayer('toast'))
    })
})
