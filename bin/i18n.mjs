/**
 * Translation file builder for the plugin.
 *
 *   node bin/i18n.mjs pot   Write languages/statute-seo.pot, including .vue strings.
 *   node bin/i18n.mjs json  Write one JSON file per languages/*.po for the admin scripts.
 *   node bin/i18n.mjs mo    Write one .mo file per languages/*.po for the PHP strings.
 *   node bin/i18n.mjs po    Update every languages/*.po with the strings of the .pot.
 *
 * Translations ship inside the plugin: translate.wordpress.org language packs
 * cannot hold the strings of the built scripts (see below), so a translation
 * is committed as languages/statute-seo-<locale>.po (`npm run i18n:po` keeps
 * it in step with the .pot) and bin/release.sh and bin/wp-org-publish.sh build
 * its .mo and JSON into the release. TextDomain loads the .mo on init and every
 * script handle registers languages/ with wp_set_script_translations().
 *
 * `wp i18n make-pot` cannot parse .vue files, so `pot` first compiles each
 * single-file component into plain JS (its script blocks plus its compiled
 * template) in a temporary tree, extracts that tree, and merges the result
 * into the main extraction with references pointing back at the .vue files.
 *
 * Every plugin script reads strings from the one global `wp.i18n` store, and
 * the shared chunks have no script handle of their own, so `json` maps every
 * JS and Vue source to a single bundle file. WordPress loads that file for
 * every plugin handle through the relative path filter in
 * src/PHP/Admin/ScriptTranslationPath.php, which must name the same bundle.
 *
 * The commands need WP-CLI. They run `wp` from the PATH unless
 * STATUTE_WP_CLI names another binary (bin/release.sh passes the one it
 * selects). They read and write languages/ unless STATUTE_I18N_LANGUAGES names
 * another directory, which lets a release build its translation files in the
 * staged copy without touching the working tree.
 *
 * @since 1.0.0
 */
import { execFileSync } from 'child_process'
import { mkdirSync, mkdtempSync, readFileSync, readdirSync, rmSync, writeFileSync } from 'fs'
import { tmpdir } from 'os'
import path from 'path'
import { fileURLToPath } from 'url'
import { compileTemplate, parse } from 'vue/compiler-sfc'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const languages = path.resolve(process.env.STATUTE_I18N_LANGUAGES || path.join(root, 'languages'))
const pot = path.join(languages, 'statute-seo.pot')
const domain = 'statute-seo'

// Must match ScriptTranslationPath::BUNDLE in PHP.
const bundle = 'assets/dist/js/statute-seo.js'

/**
 * List every .vue file under a directory, relative to the plugin root.
 *
 * @since 1.0.0
 *
 * @param {string} dir Directory relative to the plugin root.
 *
 * @returns {string[]} Relative .vue paths.
 */
function vueFiles(dir) {
    return readdirSync(path.join(root, dir), { recursive: true })
        .filter((file) => file.endsWith('.vue'))
        .map((file) => path.posix.join(dir, file.split(path.sep).join('/')))
}

/**
 * Turn one single-file component into JS that `wp i18n make-pot` can scan.
 *
 * Script blocks keep their source text, translator comments included. The
 * template compiles to render code, where `__()` becomes `_ctx.__()`, a call
 * shape the WP-CLI scanner recognises.
 *
 * @since 1.0.0
 *
 * @param {string} file Relative .vue path.
 *
 * @returns {string} Extractable JS.
 */
function vueToJs(file) {
    const { descriptor } = parse(readFileSync(path.join(root, file), 'utf8'), { filename: file })
    const parts = [descriptor.script, descriptor.scriptSetup]
        .filter(Boolean)
        .map((block) => block.content)

    if (descriptor.template) {
        parts.push(compileTemplate({ source: descriptor.template.content, filename: file, id: file }).code)
    }

    return parts.join('\n')
}

/**
 * Run a WP-CLI i18n command.
 *
 * @since 1.0.0
 *
 * @param {string[]} args Arguments after `wp i18n`.
 *
 * @returns {void}
 */
function wpI18n(args) {
    execFileSync(process.env.STATUTE_WP_CLI || 'wp', ['i18n', ...args], { cwd: root, stdio: 'inherit' })
}

/**
 * Write statute-seo.pot in the languages directory from the PHP, JS and Vue sources.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function makePot() {
    const work = mkdtempSync(path.join(tmpdir(), 'statute-seo-i18n-'))

    try {
        for (const file of vueFiles('assets/js')) {
            const target = path.join(work, 'src', `${file}.js`)
            mkdirSync(path.dirname(target), { recursive: true })
            writeFileSync(target, vueToJs(file))
        }

        const vuePot = path.join(work, 'vue.pot')
        wpI18n(['make-pot', path.join(work, 'src'), vuePot, `--domain=${domain}`, '--skip-php', '--skip-block-json', '--skip-theme-json'])

        // Point the references at the .vue files. Lines in the generated JS
        // do not match the .vue file, so they are dropped rather than left wrong.
        const vueStrings = readFileSync(vuePot, 'utf8').replace(/(\S+\.vue)\.js:\d+/g, '$1')
        writeFileSync(vuePot, vueStrings)

        wpI18n(['make-pot', '.', pot, `--domain=${domain}`, `--slug=${domain}`, '--exclude=node_modules,vendor,assets/dist,tests,specs,.playwright-cli,.release,bin,releases', `--merge=${vuePot}`])
    } finally {
        rmSync(work, { recursive: true, force: true })
    }
}

/**
 * Write the script translation JSON for every .po file in the languages directory.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function makeJson() {
    const sources = new Set(readFileSync(pot, 'utf8').match(/assets\/js\/\S+\.(?:js|vue)/g) || [])
    const map = Object.fromEntries([...sources].map((source) => [source, bundle]))

    wpI18n(['make-json', languages, '--no-purge', `--use-map=${JSON.stringify(map)}`])
}

/**
 * Update every .po file in the languages directory with the strings of the .pot.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function updatePo() {
    wpI18n(['update-po', pot, languages])
}

/**
 * Write the PHP translation .mo for every .po file in the languages directory.
 *
 * @since 1.0.0
 *
 * @returns {void}
 */
function makeMo() {
    wpI18n(['make-mo', languages])
}

const command = process.argv[2]

if ('pot' === command) {
    makePot()
} else if ('json' === command) {
    makeJson()
} else if ('mo' === command) {
    makeMo()
} else if ('po' === command) {
    updatePo()
} else {
    console.error('Usage: node bin/i18n.mjs pot|json|mo|po')
    process.exit(1)
}
