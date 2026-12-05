/**
 * Google Analytics 4 bootstrapper (G-CNCN4C4XMP) with Google Consent Mode v2
 * and B2B micro-conversion tracking, gated behind explicit analytics consent
 * (`localStorage.md_consent_analytics === 'granted'`).
 *
 * Served as a first-party external script so script-src keeps 'unsafe-inline'
 * closed under md-site-guards.php. Emits zero network requests before consent,
 * sets Consent Mode v2 (`analytics_storage: 'granted'`, ad signals `'denied'`,
 * `ads_data_redaction`, `url_passthrough`), and honors dynamic revocation via
 * `md:consent-denied`.
 */
( function ( w, d, measurementId ) {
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

	function currentLang() {
		var meta = d.querySelector( 'meta[name="md-i18n-config"]' );
		return ( meta && meta.getAttribute( 'content' ) ) || d.documentElement.getAttribute( 'lang' ) || 'en';
	}

	function pagePath() {
		return w.location ? w.location.pathname : '';
	}

	function emitVerifiedLead() {
		var leadMeta = d.querySelector( 'meta[name="md-inquiry-verified"][content="1"]' );
		if ( ! leadMeta ) {
			return;
		}
		var inquiryId = leadMeta.getAttribute( 'data-inquiry-id' ) || '';
		var patternName = leadMeta.getAttribute( 'data-pattern-name' ) || '';
		var patternCode = leadMeta.getAttribute( 'data-pattern-code' ) || '';
		var dedupeKey = 'md_ga4_lead_' + inquiryId;
		if ( inquiryId ) {
			try {
				if ( w.sessionStorage && w.sessionStorage.getItem( dedupeKey ) ) {
					return;
				}
				if ( w.sessionStorage ) {
					w.sessionStorage.setItem( dedupeKey, '1' );
				}
			} catch ( err ) {
				// Private mode or disabled storage: fall through and emit once.
			}
		}
		w.gtag( 'event', 'lead_submit_success', {
			inquiry_id: inquiryId,
			pattern_name: patternName,
			pattern_code: patternCode,
			language: currentLang()
		} );
	}

	function resolveTarget( event ) {
		var target = event && event.target;
		if ( target && typeof target.closest !== 'function' ) {
			target = target.parentElement || null;
		}
		return target && typeof target.closest === 'function' ? target : null;
	}

	function setupMicroConversions() {
		// 1. Quote modal opens (`open-quote` custom event from md-chrome.js).
		w.addEventListener( 'open-quote', function ( event ) {
			var info = ( event && event.detail ) || {};
			w.gtag( 'event', 'quote_modal_open', {
				quote_source: String( info.source || 'open-quote' ).slice( 0, 80 ),
				source_page: String( info.sourcePage || pagePath() ).slice( 0, 100 ),
				source_module: String( info.sourceModule || '' ).slice( 0, 80 ),
				pattern_code: String( info.patternCode || '' ).slice( 0, 60 ),
				pattern_slug: String( info.patternSlug || '' ).slice( 0, 100 ),
				language: currentLang()
			} );
		} );

		// 2. Delegated click tracking: WhatsApp, email copy/mailto, PDF/CAD download, pattern filters.
		d.addEventListener(
			'click',
			function ( event ) {
				var target = resolveTarget( event );
				if ( ! target ) {
					return;
				}

				var waLink = target.closest(
					'.md-inquiry-whatsapp, .md-inquiry-whatsapp-link, .inquiry-wa, a[href^="https://wa.me/"], a[href^="https://api.whatsapp.com/"]'
				);
				if ( waLink ) {
					var waHref = waLink.getAttribute( 'href' ) || '';
					var isInquiryWa =
						waLink.classList.contains( 'md-inquiry-whatsapp' ) ||
						waLink.classList.contains( 'md-inquiry-whatsapp-link' ) ||
						waLink.classList.contains( 'inquiry-wa' );
					if ( isInquiryWa || /^https:\/\/(?:wa\.me|api\.whatsapp\.com)\//i.test( waHref ) ) {
						w.gtag( 'event', 'whatsapp_click', {
							link_url: waHref,
							link_source: isInquiryWa ? 'inquiry_form' : 'site_link',
							language: currentLang(),
							page_path: pagePath()
						} );
						return;
					}
				}

				var emailEl = target.closest( '[data-md-footer-copy], [data-copy-email], a[href^="mailto:"]' );
				if ( emailEl ) {
					var method = emailEl.tagName === 'A' ? 'mailto_link' : 'clipboard_copy';
					w.gtag( 'event', 'email_copy', {
						method: method,
						language: currentLang(),
						page_path: pagePath()
					} );
					return;
				}

				var specLink = target.closest( 'a[href$=".pdf"], a[href*=".pdf?"], a[download], [data-md-spec-download]' );
				if ( specLink ) {
					var fileUrl = specLink.getAttribute( 'href' ) || specLink.getAttribute( 'data-md-spec-download' ) || '';
					w.gtag( 'event', 'spec_pdf_download', {
						file_url: fileUrl.slice( 0, 200 ),
						language: currentLang(),
						page_path: pagePath()
					} );
					return;
				}

				var filterEl = target.closest(
					'a[href*="open_area="], a[href*="/pattern-category/"], [data-md-faq-filter] button, [data-mfg-spec-switch], [data-mfg-spec-tab]'
				);
				if ( filterEl ) {
					var filterHref = filterEl.getAttribute( 'href' ) || '';
					var filterType = filterHref.indexOf( 'open_area=' ) !== -1
						? 'open_area'
						: filterHref.indexOf( '/pattern-category/' ) !== -1
							? 'series'
							: 'spec_tab';
					var filterValue = ( filterEl.getAttribute( 'data-mfg-spec-switch' ) || filterEl.getAttribute( 'data-mfg-spec-tab' ) || filterHref || filterEl.textContent || '' )
						.replace( /\s+/g, ' ' )
						.trim()
						.slice( 0, 100 );
					w.gtag( 'event', 'pattern_filter', {
						filter_type: filterType,
						filter_value: filterValue,
						language: currentLang(),
						page_path: pagePath()
					} );
				}
			},
			true
		);

		// 3. Pattern search form submission.
		d.addEventListener(
			'submit',
			function ( event ) {
				var form = event && event.target;
				if ( ! form || typeof form.querySelector !== 'function' ) {
					return;
				}
				var input = form.querySelector( 'input[type="search"], input[name="q"], input[name="s"], input[name="pattern_q"]' );
				if ( ! input ) {
					return;
				}
				var term = String( input.value || '' ).trim().slice( 0, 80 );
				if ( ! term ) {
					return;
				}
				w.gtag( 'event', 'pattern_search', {
					search_term: term,
					language: currentLang(),
					page_path: pagePath()
				} );
			},
			true
		);
	}

	function init() {
		if ( initialized ) {
			return;
		}
		initialized = true;

		w.dataLayer = w.dataLayer || [];
		w.gtag =
			w.gtag ||
			function () {
				w.dataLayer.push( arguments );
			};

		// Google Consent Mode v2: analytics granted after explicit opt-in; ad signals strictly denied.
		w.gtag( 'consent', 'default', {
			ad_storage: 'denied',
			ad_user_data: 'denied',
			ad_personalization: 'denied',
			analytics_storage: 'granted',
			functionality_storage: 'granted',
			security_storage: 'granted'
		} );
		w.gtag( 'set', 'ads_data_redaction', true );
		w.gtag( 'set', 'url_passthrough', true );
		w.gtag( 'js', new Date() );
		w.gtag( 'config', measurementId, {
			anonymize_ip: true
		} );

		var s = d.createElement( 'script' );
		s.async = true;
		s.src = 'https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent( measurementId );
		var first = d.getElementsByTagName( 'script' )[ 0 ];
		if ( first && first.parentNode ) {
			first.parentNode.insertBefore( s, first );
		} else if ( d.head ) {
			d.head.appendChild( s );
		}

		w.addEventListener( CONSENT_DENIED_EVENT, function () {
			w.gtag( 'consent', 'update', {
				ad_storage: 'denied',
				ad_user_data: 'denied',
				ad_personalization: 'denied',
				analytics_storage: 'denied'
			} );
		} );
		w.addEventListener( CONSENT_EVENT, function () {
			w.gtag( 'consent', 'update', {
				analytics_storage: 'granted'
			} );
		} );

		if ( d.readyState === 'loading' ) {
			d.addEventListener( 'DOMContentLoaded', emitVerifiedLead, { once: true } );
		} else {
			emitVerifiedLead();
		}
		setupMicroConversions();
	}

	if ( hasConsent() ) {
		init();
	} else {
		w.addEventListener( CONSENT_EVENT, init, { once: true } );
	}
} )( window, document, 'G-CNCN4C4XMP' );
