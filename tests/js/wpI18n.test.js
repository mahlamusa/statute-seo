/**
 * Tests for the build alias that points @wordpress/i18n at the global wp.i18n.
 *
 * @since 1.0.0
 */
import { afterEach, describe, expect, it, vi } from 'vitest'
import { __, _n, _x, _nx, sprintf, isRTL } from '@/js/lib/wpI18n'

/**
 * Install a window.wp.i18n stub whose functions tag their output.
 *
 * @since 1.0.0
 *
 * @param {string} tag Prefix every stubbed function adds to its result.
 *
 * @returns {object} The stubbed i18n object.
 */
function stubI18n(tag) {
    const i18n = {
        __: vi.fn((text) => `${tag}:${text}`),
        _n: vi.fn((single, plural, count) => `${tag}:${1 === count ? single : plural}`),
        _x: vi.fn((text) => `${tag}:${text}`),
        _nx: vi.fn((single, plural, count) => `${tag}:${1 === count ? single : plural}`),
        sprintf: vi.fn((format, ...args) => `${tag}:${format}|${args.join(',')}`),
        isRTL: vi.fn(() => true),
    }
    vi.stubGlobal('window', { wp: { i18n } })
    return i18n
}

describe('wpI18n shim', () => {
    afterEach(() => {
        vi.unstubAllGlobals()
    })

    it('forwards every call and its arguments to window.wp.i18n', () => {
        const i18n = stubI18n('wp')

        expect(__('Credits', 'statute-seo')).toBe('wp:Credits')
        expect(i18n.__).toHaveBeenCalledWith('Credits', 'statute-seo')

        expect(_n('%d post', '%d posts', 2, 'statute-seo')).toBe('wp:%d posts')
        expect(i18n._n).toHaveBeenCalledWith('%d post', '%d posts', 2, 'statute-seo')

        expect(_x('Post', 'noun', 'statute-seo')).toBe('wp:Post')
        expect(i18n._x).toHaveBeenCalledWith('Post', 'noun', 'statute-seo')

        expect(_nx('%d run', '%d runs', 1, 'count', 'statute-seo')).toBe('wp:%d run')
        expect(i18n._nx).toHaveBeenCalledWith('%d run', '%d runs', 1, 'count', 'statute-seo')

        expect(sprintf('%s of %s', 1, 2)).toBe('wp:%s of %s|1,2')
        expect(i18n.sprintf).toHaveBeenCalledWith('%s of %s', 1, 2)

        expect(isRTL()).toBe(true)
    })

    it('reads window.wp.i18n at call time so locale data set later applies', () => {
        stubI18n('first')
        expect(__('Credits', 'statute-seo')).toBe('first:Credits')

        stubI18n('second')
        expect(__('Credits', 'statute-seo')).toBe('second:Credits')
    })
})
