/**
 * Statute SEO - Content AI in the block editor.
 *
 * Adds the Content AI dropdown to the block toolbars and mounts the inline
 * panel. The dropdown shows each command's estimate on the current selection.
 * A command captures the selection the block editor holds, opens the
 * panel next to it and, when the panel closes, puts focus back in the block.
 * Adds the Generate with AI tab to the media modal.
 *
 * @since 1.0.0
 */
import { createBlockEditorAdapter } from '@/js/writing/blockEditorAdapter'
import { blockAnchor, focusBlock } from '@/js/writing/block-editor/blockDom'
import { registerBlockToolbar } from '@/js/writing/block-editor/blockToolbar'
import { registerMediaTab } from '@/js/writing/images/mediaTab'
import { mountInlinePanel } from '@/js/writing/inline/mountInlinePanel'

const wp = window.wp
const panel = mountInlinePanel()
const currentPostId = () => Number(wp.data.select('core/editor').getCurrentPostId()) || 0
const adapter = createBlockEditorAdapter({ data: wp.data, blocks: wp.blocks, richText: wp.richText })

registerBlockToolbar(wp, (commandId, clientId) => {
    panel.open({
        adapter,
        commandId,
        anchor: blockAnchor(clientId),
        postId: currentPostId(),
        // Replace may swap the block for new ones; the editor then selects those.
        returnFocus: () => focusBlock(wp.data.select('core/block-editor').getSelectedBlockClientId() || clientId),
    })
}, () => panel.estimates(adapter))

// AI images go into the Media Library, so only users who may upload get the tab.
if ((window.statuteSeoDrawer || {}).canUploadFiles) registerMediaTab(wp, currentPostId)
