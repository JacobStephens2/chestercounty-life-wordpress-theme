/* eslint-env es6 */
/* global test, expect, jest, afterEach */
/**
 * External dependencies
 */

/**
 * Internal dependencies
 */
import { serve, server } from '../../browserSync';
import { getThemeConfig } from '../../utils';

const config = getThemeConfig();
const originalLive = config.dev.browserSync.live;

afterEach( () => {
	config.dev.browserSync.live = originalLive;
	if ( server.init && server.init.mockRestore ) {
		server.init.mockRestore();
	}
} );

function stubInit() {
	return jest.spyOn( server, 'init' ).mockImplementation( () => {} );
}

test( 'serve does not start BrowserSync when live is false', () => {
	config.dev.browserSync.live = false;
	const init = stubInit();
	const done = jest.fn();

	serve( done );

	expect( done ).toHaveBeenCalledTimes( 1 );
	expect( init ).not.toHaveBeenCalled();
} );

test( 'serve listens on loopback when it starts BrowserSync', () => {
	config.dev.browserSync.live = true;
	const init = stubInit();
	const done = jest.fn();

	serve( done );

	expect( done ).toHaveBeenCalledTimes( 1 );
	expect( init ).toHaveBeenCalledTimes( 1 );
	expect( init.mock.calls[ 0 ][ 0 ].listen ).toBe( '127.0.0.1' );
} );
