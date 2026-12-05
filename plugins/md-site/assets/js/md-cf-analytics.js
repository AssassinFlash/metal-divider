/**
 * Cloudflare Web Analytics cookieless RUM & traffic beacon loader.
 *
 * Reads the validated 32-char hexadecimal site token from `<meta name="md-cf-beacon">`
 * and loads `https://static.cloudflareinsights.com/beacon.min.js` without inline
 * scripts (CSP-safe). Cloudflare Web Analytics sets zero cookies and performs no
 * cross-site tracking; DNS remains natively on Hostinger.
 */
( function ( d ) {
	'use strict';

	var meta = d.querySelector( 'meta[name="md-cf-beacon"]' );
	var token = meta ? String( meta.getAttribute( 'content' ) || '' ).trim() : '';
	if ( ! /^[0-9a-f]{32}$/i.test( token ) ) {
		return;
	}

	var script = d.createElement( 'script' );
	script.defer = true;
	script.src = 'https://static.cloudflareinsights.com/beacon.min.js';
	script.setAttribute( 'data-cf-beacon', JSON.stringify( { token: token } ) );
	if ( d.head ) {
		d.head.appendChild( script );
	} else if ( d.body ) {
		d.body.appendChild( script );
	}
} )( document );
