/**
 * Statute SEO - Content AI in the block editor.
 *
 * Adds the Content AI dropdown to the block toolbars and mounts the inline
 * panel. A command captures the selection the block editor holds, opens the
 * panel next to it and, when the panel closes, puts focus back in the block.
 *
 * @since 1.0.0
 */
import { createBlockEditorAdapter } from '@/js/writing/blockEditorAdapter'
import { blockAnchor, focusBlock } from '@/js/writing/block-editor/blockDom'
import { registerBlockToolbar } from '@/js/writing/block-editor/blockToolbar'
import { mountInlinePanel } from '@/js/writing/inline/mountInlinePanel'

const wp = window.wp
const panel = mountInlinePanel()
const adapter = createBlockEditorAdapter({ data: wp.data, blocks: wp.blocks, richText: wp.richText })

registerBlockToolbar(wp, (commandId, clientId) => {
    panel.open({
        adapter,
        commandId,
        anchor: blockAnchor(clientId),
        postId: Number(wp.data.select('core/editor').getCurrentPostId()) || 0,
        // Replace may swap the block for new ones; the editor then selects those.
        returnFocus: () => focusBlock(wp.data.select('core/block-editor').getSelectedBlockClientId() || clientId),
    })
})
