#!/usr/bin/env node
/**
 * Minifies the JavaScript and CSS files of the plugin (replaces the Grunt tasks uglify:dist,
 * cssmin and watch).
 *
 *   npm run build   minifies every file
 *   npm run watch   minifies every file, then each file again when it changes
 *
 * The libraries are the ones used by grunt-contrib-uglify and grunt-contrib-cssmin, with the
 * same options, so that the minified files do not change.
 */

import { readFileSync, writeFileSync, readdirSync, watch } from 'node:fs';
import { join } from 'node:path';
import UglifyJS from 'uglify-js';
import CleanCSS from 'clean-css';

const pkg = JSON.parse( readFileSync( 'package.json', 'utf8' ) );
const banner = `/*! ${ pkg.name } ${ pkg.version } */\n`;

const JS_DIRS = [ 'includes/js', 'admin/js' ];
const CSS_FILES = {
	'admin/css/no-unsafe-inline-admin.css': 'admin/css/no-unsafe-inline-admin.min.css',
	'public/css/no-unsafe-inline-public.css': 'public/css/no-unsafe-inline-public.min.css',
};

/**
 * True for a source JavaScript file (not already minified).
 *
 * @param {string} name File name.
 * @return {boolean}
 */
const isSourceJs = ( name ) => name.endsWith( '.js' ) && ! name.endsWith( '.min.js' );

/**
 * Minifies a JavaScript file in file.min.js, with the banner.
 *
 * @param {string} src Path of the source file.
 * @return {boolean} False on error.
 */
function minifyJs( src ) {
	const dest = src.replace( '.js', '.min.js' );
	const result = UglifyJS.minify(
		{ [ src ]: readFileSync( src, 'utf8' ) },
		{
			compress: {},
			ie8: false,
			mangle: { reserved: [] },
			output: { preamble: banner },
			parse: {},
		}
	);
	if ( result.error ) {
		console.error( `${ src }: ${ result.error.message } (line ${ result.error.line })` );
		return false;
	}
	writeFileSync( dest, result.code );
	console.log( `${ dest }` );
	return true;
}

/**
 * Minifies the CSS files.
 *
 * @return {boolean} False on error.
 */
function minifyCss() {
	let ok = true;
	for ( const [ src, dest ] of Object.entries( CSS_FILES ) ) {
		const result = new CleanCSS( { report: 'min', sourceMap: false } ).minify( [ src ] );
		if ( result.errors.length ) {
			console.error( `${ src }: ${ result.errors.join( ', ' ) }` );
			ok = false;
			continue;
		}
		result.warnings.forEach( ( warning ) => console.warn( `${ src }: ${ warning }` ) );
		writeFileSync( dest, result.styles );
		console.log( dest );
	}
	return ok;
}

/**
 * Minifies every file.
 *
 * @return {boolean} False on error.
 */
function buildAll() {
	let ok = true;
	for ( const dir of JS_DIRS ) {
		for ( const name of readdirSync( dir ).filter( isSourceJs ).sort() ) {
			ok = minifyJs( join( dir, name ) ) && ok;
		}
	}
	return minifyCss() && ok;
}

const ok = buildAll();

if ( ! process.argv.includes( '--watch' ) ) {
	process.exit( ok ? 0 : 1 );
}

// Editors often write a file more than once: a change is handled after 100 ms of quiet.
const timers = new Map();
const later = ( key, task ) => {
	clearTimeout( timers.get( key ) );
	timers.set( key, setTimeout( task, 100 ) );
};

for ( const dir of JS_DIRS ) {
	watch( dir, ( event, name ) => {
		if ( name && isSourceJs( name ) ) {
			later( join( dir, name ), () => minifyJs( join( dir, name ) ) );
		}
	} );
}
watch( 'admin/css', ( event, name ) => {
	if ( name && name.endsWith( '.css' ) && ! name.endsWith( '.min.css' ) ) {
		later( 'css', minifyCss );
	}
} );
console.log( `Watching ${ JS_DIRS.join( ', ' ) } and admin/css (Ctrl+C to stop)` );
