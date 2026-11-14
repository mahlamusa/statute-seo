/**
 * Statute SEO - Content AI in the Elementor editor.
 *
 * The Content AI control of the Text Editor and Heading widgets opens the
 * inline command panel on the widget's selected text (or all of it), and
 * the Statute SEO section of the page settings opens the SEO drawer, on its
 * Write tab for Write with AI. The controls are hidden until this script
 * has found the Elementor editor API it needs, so a missing or changed API
 * leaves no dead buttons.
 *
 * @since 1.0.0
 */
import { installElementorContentAi } from '@/js/writing/elementor/installElementor'

installElementorContentAi(window)
