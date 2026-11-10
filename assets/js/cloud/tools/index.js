/**
 * Statute SEO - Load every AI tool in this folder.
 *
 * Each AI tool adds one file to `cloud/tools` that registers itself with
 * `registerAiTool()`. This loader imports all of them, so a new tool needs no
 * edit to any entry. The AI page entry and the editor drawer entry import
 * this loader once, so the registered tool components are available in both.
 *
 * @since 1.0.0
 */
import.meta.glob(['./*.js', '!./index.js'], { eager: true })
