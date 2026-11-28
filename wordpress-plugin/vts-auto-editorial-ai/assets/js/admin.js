/**
 * Admin AJAX Controls for VTS Auto Editorial AI
 *
 * @package VTS_Auto_Editorial_AI
 */
/* global vtsaeAdmin */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var box = document.getElementById( 'vtsae-live-result' );
		if ( ! box || typeof vtsaeAdmin === 'undefined' ) {
			return;
		}

		function escapeHtml( str ) {
			var div = document.createElement( 'div' );
			div.appendChild( document.createTextNode( String( str || '' ) ) );
			return div.innerHTML;
		}

		function runGenerate( source, qid, btn ) {
			if ( btn ) {
				btn.disabled = true;
			}
			box.className = 'vtsae-live-box wait';
			box.textContent = vtsaeAdmin.i18n.generating;

			var fd = new FormData();
			fd.append( 'action', 'vtsae_run_now' );
			fd.append( 'nonce', vtsaeAdmin.nonce );
			fd.append( 'source', source || 'auto' );
			if ( qid ) {
				fd.append( 'queue_id', qid );
			}

			fetch( vtsaeAdmin.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				body: fd
			} )
				.then( function ( r ) {
					return r.json();
				} )
				.then( function ( res ) {
					if ( res.success && res.data ) {
						var d = res.data;
						box.className = 'vtsae-live-box ok';
						box.innerHTML =
							'<strong>' + escapeHtml( vtsaeAdmin.i18n.createdSuccess ) + '</strong><br>' +
							'&bull; <strong>' + escapeHtml( vtsaeAdmin.i18n.titleLabel ) + ':</strong> ' + escapeHtml( d.title ) + '<br>' +
							'&bull; <strong>' + escapeHtml( vtsaeAdmin.i18n.detailsLabel ) + ':</strong> ' +
							escapeHtml( d.source_label + ' | ' + d.blueprint + ' | ' + d.images_info + ' | ' + d.status ) + '<br>' +
							'<a href="' + encodeURI( d.url ) + '" target="_blank" rel="noopener noreferrer"><strong>' +
							escapeHtml( vtsaeAdmin.i18n.viewPost ) + ' &rarr;</strong></a> &nbsp;|&nbsp; ' +
							'<a href="' + encodeURI( d.edit_url ) + '" target="_blank" rel="noopener noreferrer">' +
							escapeHtml( vtsaeAdmin.i18n.editPost ) + '</a>';
					} else {
						var errMsg = ( res.data && res.data.message ) ? res.data.message : vtsaeAdmin.i18n.unknownError;
						box.className = 'vtsae-live-box err';
						box.textContent = vtsaeAdmin.i18n.errorPrefix + ' ' + errMsg;
					}
				} )
				.catch( function ( err ) {
					box.className = 'vtsae-live-box err';
					box.textContent = vtsaeAdmin.i18n.networkError + ' ' + err.message;
				} )
				.finally( function () {
					if ( btn ) {
						btn.disabled = false;
					}
				} );
		}

		var mainBtn = document.getElementById( 'vtsae-run-now-btn' );
		if ( mainBtn ) {
			mainBtn.addEventListener( 'click', function () {
				runGenerate( 'auto', '', mainBtn );
			} );
		}

		document.querySelectorAll( '.vtsae-trigger-btn' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				runGenerate( b.getAttribute( 'data-source' ), '', b );
			} );
		} );

		document.querySelectorAll( '.vtsae-write-kw-btn' ).forEach( function ( b ) {
			b.addEventListener( 'click', function () {
				runGenerate( 'queue', b.getAttribute( 'data-qid' ), b );
			} );
		} );

		var testBtn = document.getElementById( 'vtsae-test-api-btn' );
		if ( testBtn ) {
			testBtn.addEventListener( 'click', function () {
				testBtn.disabled = true;
				box.className = 'vtsae-live-box wait';
				box.textContent = vtsaeAdmin.i18n.testingApi;

				var fd = new FormData();
				fd.append( 'action', 'vtsae_test_api' );
				fd.append( 'nonce', vtsaeAdmin.nonce );

				var keyInput = document.getElementById( 'vtsae-api-key-input' );
				if ( keyInput && keyInput.value && keyInput.value.indexOf( '••••' ) === -1 ) {
					fd.append( 'api_key', keyInput.value );
				}

				fetch( vtsaeAdmin.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: fd
				} )
					.then( function ( r ) {
						return r.json();
					} )
					.then( function ( res ) {
						box.className = 'vtsae-live-box ' + ( res.success ? 'ok' : 'err' );
						box.textContent = ( res.data && res.data.message ) ? res.data.message : vtsaeAdmin.i18n.checked;
					} )
					.catch( function ( err ) {
						box.className = 'vtsae-live-box err';
						box.textContent = vtsaeAdmin.i18n.networkError + ' ' + err.message;
					} )
					.finally( function () {
						testBtn.disabled = false;
					} );
			} );
		}
	} );
} )();
