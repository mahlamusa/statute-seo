import { describe, it, expect } from 'vitest'
import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join } from 'node:path'

/**
 * List every .vue file under a folder.
 *
 * @param {string} dir Folder to scan.
 * @return {string[]} File paths.
 */
function vueFiles( dir ) {
	return readdirSync( dir ).flatMap( ( name ) => {
		const path = join( dir, name )
		if ( statSync( path ).isDirectory() ) {
			return vueFiles( path )
		}
		return path.endsWith( '.vue' ) ? [ path ] : []
	} )
}

describe( 'Vue translation helpers', () => {
	it( 'imports every @wordpress/i18n helper a component uses', () => {
		const missing = []
		for ( const file of vueFiles( 'assets/js' ) ) {
			const source = readFileSync( file, 'utf8' )
			for ( const helper of [ '__', '_n', '_x', 'sprintf' ] ) {
				const used = new RegExp( `(^|[^\\w.$])${ helper }\\(` ).test( source )
				if ( ! used ) {
					continue
				}
				const imported = new RegExp( `import\\s*\\{[^}]*\\b${ helper }\\b[^}]*\\}\\s*from\\s*['"]@wordpress/i18n['"]` ).test( source )
				const local = new RegExp( `(const|let|function)\\s*\\{?[^=;]*\\b${ helper }\\b` ).test( source )
				if ( ! imported && ! local ) {
					missing.push( `${ file }: ${ helper }` )
				}
			}
		}
		expect( missing ).toEqual( [] )
	} )
} )
