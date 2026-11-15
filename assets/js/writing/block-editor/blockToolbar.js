/**
 * Statute SEO - The Content AI dropdown in the block toolbar.
 *
 * An `editor.BlockEdit` filter adds a **Content AI** dropdown with the inline
 * commands to the toolbar of paragraph, heading, list, list item, quote and
 * table blocks, and to the toolbar shown for several selected blocks when
 * the first is one of them. It sits in the block toolbar, so the block toolbar shortcut
 * reaches it and the arrow keys move through it like every other toolbar
 * control. The menu is built when it opens, so each command shows what it
 * may cost on the selection as it is then, in the tier the next command
 * runs in. Built with the `wp.*` globals WordPress loads (never a bundled
 * copy of React), passed in so the filter can be tested.
 *
 * @since 1.0.0
 */
import { __, sprintf } from '@wordpress/i18n'
import { inlineCommands, tierLabel } from '../commands'
import { creditRangeLabel } from '../estimate'

export const FILTER_NAMESPACE = 'statute-seo/content-ai-toolbar'

// Blocks whose toolbar gets the dropdown.
export const SUPPORTED_BLOCKS = ['core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote', 'core/table']

// A four-point sparkle, the Content AI mark.
const SPARKLE_PATH = 'M12 2.5l1.9 5.6 5.6 1.9-5.6 1.9L12 17.5l-1.9-5.6L4.5 10l5.6-1.9L12 2.5zm6.5 11l.9 2.6 2.6.9-2.6.9-.9 2.6-.9-2.6-2.6-.9 2.6-.9.9-2.6z'

/**
 * Create the higher-order component that adds the dropdown.
 *
 * @since 1.0.0
 *
 * @param {Object}   wp        The `wp` global: `element`, `compose`, `blockEditor`, `components` and `data`.
 * @param {function} onCommand Called with the command ID and the block's client ID when a command is picked.
 * @param {function} estimates Called when the menu opens; returns `{ tier, credits }`, the tier the next command runs
 *                             in and each command's credit range by ID (null when unknown).
 * @returns {function} The `editor.BlockEdit` filter callback.
 */
export function createToolbarFilter(wp, onCommand, estimates) {
    const { createElement: el, Fragment } = wp.element
    const { BlockControls } = wp.blockEditor
    const { ToolbarGroup, ToolbarDropdownMenu, MenuGroup, MenuItem, SVG, Path } = wp.components
    const icon = el(SVG, { xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24' }, el(Path, { d: SPARKLE_PATH }))

    return wp.compose.createHigherOrderComponent((BlockEdit) => (props) => {
        const edit = el(BlockEdit, { key: 'edit', ...props })
        // Several selected blocks show the first one's toolbar, so the dropdown is there too.
        const shown = props.isSelected || wp.data.select('core/block-editor').isFirstMultiSelectedBlock(props.clientId)
        if (!shown || !SUPPORTED_BLOCKS.includes(props.name)) return edit

        // Rendered each time the menu opens, so the estimates follow the selection and the tier.
        const menu = ({ onClose }) => {
            const { tier, credits } = estimates()
            /* translators: %s: quality tier, such as Standard (fast) */
            const label = sprintf( __( 'Quality: %s', 'statute-seo' ), tierLabel( tier ) )
            return el(MenuGroup, { label }, inlineCommands().map((command) => el(MenuItem, {
                key: command.id,
                info: creditRangeLabel(credits[command.id] || null),
                onClick: () => {
                    onClose()
                    onCommand(command.id, props.clientId)
                },
            }, command.label)))
        }

        return el(
            Fragment,
            null,
            edit,
            el(
                BlockControls,
                { key: 'statute-seo-content-ai', group: 'other' },
                el(ToolbarGroup, null, el(ToolbarDropdownMenu, { icon, label: __( 'Content AI', 'statute-seo' ) }, menu)),
            ),
        )
    }, 'withStatuteSeoContentAi')
}

/**
 * Add the dropdown to the block toolbars.
 *
 * @since 1.0.0
 *
 * @param {Object}   wp        The `wp` global, with `hooks` as well.
 * @param {function} onCommand Called with the command ID and the block's client ID.
 * @param {function} estimates Gives the tier and each command's credit range, as for {@see createToolbarFilter}.
 * @returns {void}
 */
export function registerBlockToolbar(wp, onCommand, estimates) {
    wp.hooks.addFilter('editor.BlockEdit', FILTER_NAMESPACE, createToolbarFilter(wp, onCommand, estimates))
}
