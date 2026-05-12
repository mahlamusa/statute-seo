/**
 * SEO Maestro - List-table trigger installer.
 *
 * Delegated click handler: any element with .seo-maestro-trigger and
 * data-id/data-type opens the drawer for that object.
 *
 * @since 1.0.0
 */
import { OBJECT_TYPES, OBJECT_TYPE_VALUES } from '../constants'

export function installListTrigger() {
    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('.seo-maestro-trigger')
        if (!trigger) return
        const id = parseInt(trigger.getAttribute('data-id'), 10)
        if (!id) return
        const rawType = trigger.getAttribute('data-type') || OBJECT_TYPES.POST
        const type = OBJECT_TYPE_VALUES.includes(rawType) ? rawType : OBJECT_TYPES.POST
        event.preventDefault()
        window.dispatchEvent(new CustomEvent('seo-maestro:open', {
            detail: { id, type },
        }))
    })
}
