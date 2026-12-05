/**
 * First-party analytics consent banner controller (zero-CLS, CSP-safe).
 *
 * Reads and persists `localStorage.md_consent_analytics` ('granted' | 'denied').
 * Keeps `#md-consent-banner` hidden in initial HTML so LiteSpeed / edge caches
 * serve one static document; reveals the fixed overlay only when no preference
 * has been stored yet, or when a visitor reopens preferences via
 * `[data-md-consent-open]`. Dispatches `md:consent-granted` on accept and
 * `md:consent-denied` on reject so Google Consent Mode v2 and Clarity Consent v2
 * update dynamically without reloading the page.
 */
( function ( w, d ) {
	'use strict';

	var CONSENT_KEY = 'md_consent_analytics';
	var CONSENT_EVENT = 'md:consent-granted';
	var CONSENT_DENIED_EVENT = 'md:consent-denied';
	var memoryState = null;

	function readConsent() {
		try {
			if ( w.localStorage ) {
				var stored = w.localStorage.getItem( CONSENT_KEY );
				if ( stored === 'granted' || stored === 'denied' ) {
					memoryState = stored;
					return stored;
				}
			}
		} catch ( err ) {
			// Private browsing or disabled storage: fall back to in-memory state.
		}
		return memoryState;
	}

	function writeConsent( value ) {
		memoryState = value;
		try {
			if ( w.localStorage ) {
				w.localStorage.setItem( CONSENT_KEY, value );
			}
		} catch ( err ) {
			// Private browsing or disabled storage: keep in-memory state for this view.
		}
	}

	function dispatchConsentEvent( eventName ) {
		try {
			w.dispatchEvent( new w.CustomEvent( eventName ) );
		} catch ( err ) {
			var fallback = d.createEvent( 'Event' );
			fallback.initEvent( eventName, false, false );
			w.dispatchEvent( fallback );
		}
	}

	function setup() {
		var banner = d.getElementById( 'md-consent-banner' );
		if ( ! banner ) {
			return;
		}

		var lastTrigger = null;

		function showBanner( moveFocus ) {
			banner.hidden = false;
			banner.removeAttribute( 'hidden' );
			if ( moveFocus ) {
				var target =
					banner.querySelector( '[data-md-consent-accept]' ) ||
					banner.querySelector( '[data-md-consent-reject]' ) ||
					banner;
				if ( target === banner && ! banner.hasAttribute( 'tabindex' ) ) {
					banner.setAttribute( 'tabindex', '-1' );
				}
				if ( target && typeof target.focus === 'function' ) {
					target.focus();
				}
			}
		}

		function hideBanner( restoreFocus ) {
			banner.hidden = true;
			banner.setAttribute( 'hidden', '' );
			if ( restoreFocus && lastTrigger && typeof lastTrigger.focus === 'function' && d.contains( lastTrigger ) ) {
				lastTrigger.focus();
			}
			lastTrigger = null;
		}

		var initial = readConsent();
		if ( initial !== 'granted' && initial !== 'denied' ) {
			showBanner( false );
		} else {
			banner.hidden = true;
			banner.setAttribute( 'hidden', '' );
		}

		banner.addEventListener( 'click', function ( event ) {
			var target = event && event.target;
			if ( target && typeof target.closest !== 'function' ) {
				target = target.parentElement || null;
			}
			if ( ! target || typeof target.closest !== 'function' ) {
				return;
			}
			if ( target.closest( '[data-md-consent-accept]' ) ) {
				writeConsent( 'granted' );
				hideBanner( true );
				dispatchConsentEvent( CONSENT_EVENT );
				return;
			}
			if ( target.closest( '[data-md-consent-reject]' ) ) {
				writeConsent( 'denied' );
				hideBanner( true );
				dispatchConsentEvent( CONSENT_DENIED_EVENT );
			}
		} );

		d.addEventListener( 'click', function ( event ) {
			var target = event && event.target;
			if ( target && typeof target.closest !== 'function' ) {
				target = target.parentElement || null;
			}
			if ( ! target || typeof target.closest !== 'function' ) {
				return;
			}
			var opener = target.closest( '[data-md-consent-open]' );
			if ( ! opener ) {
				return;
			}
			event.preventDefault();
			lastTrigger = opener;
			showBanner( true );
		} );

		d.addEventListener( 'keydown', function ( event ) {
			if ( event.key !== 'Escape' || banner.hidden ) {
				return;
			}
			var current = readConsent();
			if ( current === 'granted' || current === 'denied' ) {
				hideBanner( true );
			}
		} );
	}

	if ( d.readyState === 'loading' ) {
		d.addEventListener( 'DOMContentLoaded', setup, { once: true } );
	} else {
		setup();
	}
} )( window, document );
