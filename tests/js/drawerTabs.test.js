/**
 * Tests for the SEO drawer tabs.
 *
 * @since 1.0.0
 */
import { describe, expect, it } from 'vitest'
import { drawerTabs } from '@/js/seo-drawer/drawerTabs'

const ids = (type, canWrite) => drawerTabs(type, canWrite).map((tab) => tab.id)

describe('drawerTabs', () => {
    it('gives posts every tab, with Write and Chat only for writers', () => {
        expect(ids('post', true)).toEqual(['general', 'social', 'advanced', 'schema', 'links', 'ai', 'write', 'chat'])
        expect(ids('post', false)).toEqual(['general', 'social', 'advanced', 'schema', 'links', 'ai'])
    })

    it('gives terms General, Social and Advanced', () => {
        expect(ids('term', true)).toEqual(['general', 'social', 'advanced'])
    })

    it('leaves the Social tab out for users, whose social values are not stored', () => {
        expect(ids('user', true)).toEqual(['general', 'advanced'])
    })
})
