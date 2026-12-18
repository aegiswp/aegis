/**
 * Remove webpack/build artifacts (cross-platform).
 *
 * Usage: node tools/clean-build.js
 * For a full reset, also delete node_modules/
 */

const fs = require( 'fs' );
const path = require( 'path' );

const root = path.resolve( __dirname, '..' );

const rm = ( target ) => {
	const full = path.join( root, target );
	try {
		fs.rmSync( full, { recursive: true, force: true } );
	} catch ( error ) {
		// Ignore missing paths.
	}
};

[
	'build',
	'dist',
	'aegis',
	'.eslintcache',
	'.stylelintcache',
].forEach( rm );

console.log( 'Build artifacts cleaned.' );
