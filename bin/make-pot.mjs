#!/usr/bin/env node
/**
 * Adds the text domain to the gettext calls and generates languages/no-unsafe-inline.pot
 * (replaces the Grunt task i18n: addtextdomain + makepot).
 *
 *   npm run i18n
 *
 * It uses node-wp-i18n, the library used by grunt-wp-i18n, with the same options; php-cli
 * has to be in the path.
 */

import { readdirSync } from 'node:fs';
import { join } from 'node:path';
import { createRequire } from 'node:module';

const require = createRequire( import.meta.url );
const wpi18n = require( 'node-wp-i18n' );
const { version } = require( 'node-wp-i18n/package.json' );

const EXCLUDED = [ '.git', 'bin', 'node_modules', 'vendor', 'tests' ];

/**
 * The PHP files of the plugin, out of the excluded directories.
 *
 * @param {string} dir Directory to look in.
 * @return {string[]}
 */
function phpFiles( dir ) {
	const files = [];
	for ( const entry of readdirSync( dir, { withFileTypes: true } ) ) {
		const path = '.' === dir ? entry.name : join( dir, entry.name );
		if ( entry.isDirectory() ) {
			if ( ! ( '.' === dir && EXCLUDED.includes( entry.name ) ) ) {
				files.push( ...phpFiles( path ) );
			}
		} else if ( entry.name.endsWith( '.php' ) ) {
			files.push( path );
		}
	}
	return files.sort();
}

await wpi18n.addtextdomain( phpFiles( '.' ), {
	textdomain: 'no-unsafe-inline',
	updateDomains: true,
} );

const wpPackage = await wpi18n.makepot( {
	domainPath: '/languages',
	exclude: [ '.git/*', 'bin/*', 'node_modules/*', 'vendor/*', 'tests/*' ],
	mainFile: 'no-unsafe-inline.php',
	potFile: 'no-unsafe-inline.pot',
	potHeaders: {
		poedit: true,
		'x-poedit-keywordslist': true,
		'x-generator': 'node-wp-i18n ' + version,
	},
	type: 'wp-plugin',
	updateTimestamp: true,
} );
console.log( 'POT file saved to ' + wpPackage.getPotFilename() );
