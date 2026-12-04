/**
 * Microsoft Clarity bootstrapper (project zccyz0dp2k) with Clarity Consent API v2,
 * gated behind explicit analytics consent (`localStorage.md_consent_analytics === 'granted'`).
 *
 * Served as a first-party external script so script-src keeps 'unsafe-inline'
 * closed under md-site-guards.php. Emits zero network requests before consent
 * and updates `consentv2` dynamically if preferences are later revoked.
 */
( function ( w, d, projectId ) {
	'use strict';

	var CONSENT_KEY = 'md_consent_analytics';
	var CONSENT_EVENT = 'md:consent-granted';
	var CONSENT_DENIED_EVENT = 'md:consent-denied';
	var initialized = false;

	function hasConsent() {
		try {
			return Boolean( w.localStorage && w.localStorage.getItem( CONSENT_KEY ) === 'granted' );
		} catch ( err ) {
			return false;
		}
	}

	function init() {
		if ( initialized ) {
			return;
		}
		initialized = true;

		w.clarity =
			w.clarity ||
			function () {
				( w.clarity.q = w.clarity.q || [] ).push( arguments );
			};

		w.clarity( 'consentv2', {
			ad_Storage: 'denied',
			analytics_Storage: 'granted'
		} );

		var t = d.createElement( 'script' );
		t.async = true;
		t.src = 'https://www.clarity.ms/tag/' + encodeURIComponent( projectId );
		var y = d.getElementsByTagName( 'script' )[ 0 ];
		if ( y && y.parentNode ) {
			y.parentNode.insertBefore( t, y );
		} else if ( d.head ) {
			d.head.appendChild( t );
		}

		w.addEventListener( CONSENT_DENIED_EVENT, function () {
			w.clarity( 'consentv2', {
				ad_Storage: 'denied',
				analytics_Storage: 'denied'
			} );
		} );
		w.addEventListener( CONSENT_EVENT, function () {
			w.clarity( 'consentv2', {
				ad_Storage: 'denied',
				analytics_Storage: 'granted'
			} );
		} );
	}

	if ( hasConsent() ) {
		init();
	} else {
		w.addEventListener( CONSENT_EVENT, init, { once: true } );
	}
} )( window, document, 'zccyz0dp2k' );
