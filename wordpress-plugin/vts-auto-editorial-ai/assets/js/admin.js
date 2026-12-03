/**
 * Admin AJAX & Dynamic Provider Controls for VTS BYOK SEO Writer
 *
 * Uses safe DOM node construction via createElement and textContent.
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

		function clearNode( el ) {
			while ( el.firstChild ) {
				el.removeChild( el.firstChild );
			}
		}

		function setBoxMessage( statusClass, text ) {
			clearNode( box );
			box.className = 'vtsae-live-box ' + statusClass;
			box.textContent = text;
		}

		function appendLabeledLine( container, label, value ) {
			var line = document.createElement( 'div' );
			var strong = document.createElement( 'strong' );
			strong.textContent = label + ': ';
			line.appendChild( strong );
			line.appendChild( document.createTextNode( String( value || '' ) ) );
			container.appendChild( line );
		}

		function appendPostLinks( container, url, editUrl ) {
			var linksRow = document.createElement( 'div' );
			linksRow.style.marginTop = '6px';

			if ( url ) {
				var aView = document.createElement( 'a' );
				aView.href = url;
				aView.target = '_blank';
				aView.rel = 'noopener noreferrer';
				var strongView = document.createElement( 'strong' );
				strongView.textContent = vtsaeAdmin.i18n.viewPost;
				aView.appendChild( strongView );
				linksRow.appendChild( aView );
			}

			if ( editUrl ) {
				if ( url ) {
					linksRow.appendChild( document.createTextNode( '  |  ' ) );
				}
				var aEdit = document.createElement( 'a' );
				aEdit.href = editUrl;
				aEdit.target = '_blank';
				aEdit.rel = 'noopener noreferrer';
				aEdit.textContent = vtsaeAdmin.i18n.editPost;
				linksRow.appendChild( aEdit );
			}

			container.appendChild( linksRow );
		}

		function runGenerate( source, qid, btn ) {
			if ( btn ) {
				btn.disabled = true;
			}
			setBoxMessage( 'wait', vtsaeAdmin.i18n.generating );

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
						clearNode( box );
						box.className = 'vtsae-live-box ok';

						var heading = document.createElement( 'strong' );
						heading.textContent = vtsaeAdmin.i18n.createdSuccess;
						box.appendChild( heading );

						appendLabeledLine( box, vtsaeAdmin.i18n.titleLabel, d.title );
						appendLabeledLine(
							box,
							vtsaeAdmin.i18n.detailsLabel,
							d.source_label + ' | ' + d.blueprint + ' | ' + d.images_info + ' | ' + d.status
						);
						appendPostLinks( box, d.url, d.edit_url );
					} else {
						var errMsg = ( res.data && res.data.message ) ? res.data.message : vtsaeAdmin.i18n.unknownError;
						setBoxMessage( 'err', vtsaeAdmin.i18n.errorPrefix + ' ' + errMsg );
					}
				} )
				.catch( function ( err ) {
					setBoxMessage( 'err', vtsaeAdmin.i18n.networkError + ' ' + err.message );
				} )
				.finally( function () {
					if ( btn ) {
						btn.disabled = false;
					}
				} );
		}

		function runTestApi( btn, includeFormValues ) {
			if ( btn ) {
				btn.disabled = true;
			}
			setBoxMessage( 'wait', vtsaeAdmin.i18n.testingApi );

			var fd = new FormData();
			fd.append( 'action', 'vtsae_test_api' );
			fd.append( 'nonce', vtsaeAdmin.nonce );

			if ( includeFormValues ) {
				var fieldIds = {
					text_provider: 'vtsae-text-provider-select',
					api_key: 'vtsae-api-key-input',
					text_model: 'vtsae-text-model',
					gemini_paid_key: 'vtsae-gemini-paid-key',
					gemini_paid_model: 'vtsae-gemini-paid-model',
					gemini_paid_fast_model: 'vtsae-gemini-paid-fast-model',
					openai_api_key: 'vtsae-openai-api-key',
					openai_model: 'vtsae-openai-model',
					openai_fast_model: 'vtsae-openai-fast-model',
					custom_base_url: 'vtsae-custom-base-url',
					image_provider: 'vtsae-image-provider-select',
					cf_account_id: 'vtsae-cf-account-id',
					cf_api_token: 'vtsae-cf-api-token',
					cf_image_model: 'vtsae-cf-image-model',
					openai_image_model: 'vtsae-openai-image-model'
				};
				Object.keys( fieldIds ).forEach( function ( key ) {
					var el = document.getElementById( fieldIds[ key ] );
					if ( el && el.value && el.value.indexOf( '••••' ) === -1 ) {
						fd.append( key, el.value );
					}
				} );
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
					var msg = ( res.data && res.data.message ) ? res.data.message : vtsaeAdmin.i18n.checked;
					setBoxMessage( res.success ? 'ok' : 'err', msg );
				} )
				.catch( function ( err ) {
					setBoxMessage( 'err', vtsaeAdmin.i18n.networkError + ' ' + err.message );
				} )
				.finally( function () {
					if ( btn ) {
						btn.disabled = false;
					}
				} );
		}

		// Primary generation triggers.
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

		// API connection test buttons.
		var testBtn = document.getElementById( 'vtsae-test-api-btn' );
		if ( testBtn ) {
			testBtn.addEventListener( 'click', function () {
				runTestApi( testBtn, false );
			} );
		}

		var testSettingsBtn = document.getElementById( 'vtsae-test-api-settings-btn' );
		if ( testSettingsBtn ) {
			testSettingsBtn.addEventListener( 'click', function () {
				runTestApi( testSettingsBtn, true );
			} );
		}

		// 1-Click Safe In-Place Post Upgrader.
		document.querySelectorAll( '.vtsae-upgrade-post-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var pid = btn.getAttribute( 'data-pid' );
				if ( ! pid || ! window.confirm( vtsaeAdmin.i18n.upgradeConfirm ) ) {
					return;
				}
				btn.disabled = true;
				setBoxMessage( 'wait', vtsaeAdmin.i18n.upgrading );

				var fd = new FormData();
				fd.append( 'action', 'vtsae_upgrade_post' );
				fd.append( 'nonce', vtsaeAdmin.nonce );
				fd.append( 'post_id', pid );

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
							clearNode( box );
							box.className = 'vtsae-live-box ok';
							var heading = document.createElement( 'strong' );
							heading.textContent = vtsaeAdmin.i18n.upgradedSuccess;
							box.appendChild( heading );
							appendLabeledLine( box, vtsaeAdmin.i18n.titleLabel, d.title );
							appendLabeledLine( box, vtsaeAdmin.i18n.detailsLabel, d.images_info );
							appendPostLinks( box, d.url, d.edit_url );

							var row = document.getElementById( 'vtsae-health-row-' + pid );
							if ( row ) {
								var wcCell = row.querySelector( '.vtsae-cell-wc' );
								var hsCell = row.querySelector( '.vtsae-cell-hs' );
								var verCell = row.querySelector( '.vtsae-cell-ver' );
								if ( wcCell ) {
									clearNode( wcCell );
									var wcBadge = document.createElement( 'span' );
									wcBadge.className = 'vtsae-badge vtsae-badge-green';
									wcBadge.textContent = String( d.word_count ) + ' ' + vtsaeAdmin.i18n.wordsSuffix;
									wcCell.appendChild( wcBadge );
								}
								if ( hsCell ) {
									clearNode( hsCell );
									var hsBadge = document.createElement( 'span' );
									hsBadge.className = 'vtsae-badge vtsae-badge-green';
									hsBadge.textContent = String( d.human_score ) + '/100';
									hsCell.appendChild( hsBadge );
								}
								if ( verCell ) {
									clearNode( verCell );
									var verBadge = document.createElement( 'span' );
									verBadge.className = 'vtsae-badge vtsae-badge-blue';
									verBadge.textContent = vtsaeAdmin.i18n.upgradedVersionTag;
									verCell.appendChild( verBadge );
								}
							}
							btn.textContent = vtsaeAdmin.i18n.upgradedBtnLabel;
						} else {
							var errMsg = ( res.data && res.data.message ) ? res.data.message : vtsaeAdmin.i18n.unknownError;
							setBoxMessage( 'err', vtsaeAdmin.i18n.errorPrefix + ' ' + errMsg );
						}
					} )
					.catch( function ( err ) {
						setBoxMessage( 'err', vtsaeAdmin.i18n.networkError + ' ' + err.message );
					} )
					.finally( function () {
						btn.disabled = false;
					} );
			} );
		} );

		// Dynamic Multi-Provider panel switcher in Settings tab.
		var tpSelect = document.getElementById( 'vtsae-text-provider-select' );
		if ( tpSelect ) {
			var syncProviderPanels = function () {
				var val = tpSelect.value;
				document.querySelectorAll( '.vtsae-tp-box' ).forEach( function ( panel ) {
					var allowed = ( panel.getAttribute( 'data-tp' ) || '' ).split( ' ' );
					panel.style.display = allowed.indexOf( val ) !== -1 ? '' : 'none';
				} );
				var baseRow = document.getElementById( 'vtsae-custom-baseurl-row' );
				if ( baseRow ) {
					baseRow.style.display = ( val === 'custom_openai' ) ? '' : 'none';
				}
			};
			tpSelect.addEventListener( 'change', syncProviderPanels );
			syncProviderPanels();
		}

		// GBP Test Webhook button.
		var gbpTestHookBtn = document.getElementById( 'vtsae-gbp-test-webhook-btn' );
		if ( gbpTestHookBtn ) {
			gbpTestHookBtn.addEventListener( 'click', function () {
				gbpTestHookBtn.disabled = true;
				setBoxMessage( 'wait', vtsaeAdmin.i18n.testingWebhook );

				var fd = new FormData();
				fd.append( 'action', 'vtsae_gbp_test_webhook' );
				fd.append( 'nonce', vtsaeAdmin.nonce );
				var hookInput = document.getElementById( 'vtsae-gbp-webhook-url' );
				if ( hookInput && hookInput.value ) {
					fd.append( 'webhook_url', hookInput.value );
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
						var msg = ( res.data && res.data.message ) ? res.data.message : vtsaeAdmin.i18n.checked;
						setBoxMessage( res.success ? 'ok' : 'err', msg );
					} )
					.catch( function ( err ) {
						setBoxMessage( 'err', vtsaeAdmin.i18n.networkError + ' ' + err.message );
					} )
					.finally( function () {
						gbpTestHookBtn.disabled = false;
					} );
			} );
		}

		// GBP Discover Locations via OAuth.
		var gbpDiscoverBtn = document.getElementById( 'vtsae-gbp-discover-btn' );
		if ( gbpDiscoverBtn ) {
			gbpDiscoverBtn.addEventListener( 'click', function () {
				var locBox = document.getElementById( 'vtsae-gbp-locations-box' );
				gbpDiscoverBtn.disabled = true;
				setBoxMessage( 'wait', vtsaeAdmin.i18n.discoveringGbp );

				var fd = new FormData();
				fd.append( 'action', 'vtsae_gbp_discover_locations' );
				fd.append( 'nonce', vtsaeAdmin.nonce );

				fetch( vtsaeAdmin.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					body: fd
				} )
					.then( function ( r ) {
						return r.json();
					} )
					.then( function ( res ) {
						if ( res.success && res.data && Array.isArray( res.data.locations ) ) {
							if ( locBox ) {
								clearNode( locBox );
								if ( res.data.locations.length === 0 ) {
									locBox.textContent = vtsaeAdmin.i18n.noGbpLocations;
								} else {
									res.data.locations.forEach( function ( loc ) {
										var item = document.createElement( 'div' );
										item.className = 'vtsae-loc-item';

										var info = document.createElement( 'div' );
										var strong = document.createElement( 'strong' );
										strong.textContent = loc.title || loc.location_name;
										info.appendChild( strong );
										var sub = document.createElement( 'div' );
										sub.className = 'vtsae-sub-meta';
										sub.textContent = ( loc.account_name || '' ) + ' / ' + ( loc.location_name || '' );
										info.appendChild( sub );

										var pickBtn = document.createElement( 'button' );
										pickBtn.type = 'button';
										pickBtn.className = 'button button-small';
										pickBtn.textContent = vtsaeAdmin.i18n.selectLocationBtn;
										pickBtn.addEventListener( 'click', function () {
											var accEl = document.getElementById( 'vtsae-gbp-account-name' );
											var locEl = document.getElementById( 'vtsae-gbp-location-name' );
											if ( accEl ) {
												accEl.value = loc.account_name || '';
											}
											if ( locEl ) {
												locEl.value = loc.location_name || '';
											}
										} );

										item.appendChild( info );
										item.appendChild( pickBtn );
										locBox.appendChild( item );
									} );
								}
							}
							setBoxMessage( 'ok', vtsaeAdmin.i18n.checked );
						} else {
							var errMsg = ( res.data && res.data.message ) ? res.data.message : vtsaeAdmin.i18n.unknownError;
							setBoxMessage( 'err', vtsaeAdmin.i18n.errorPrefix + ' ' + errMsg );
						}
					} )
					.catch( function ( err ) {
						setBoxMessage( 'err', vtsaeAdmin.i18n.networkError + ' ' + err.message );
					} )
					.finally( function () {
						gbpDiscoverBtn.disabled = false;
					} );
			} );
		}

		// GBP 1-Click Manual Post Push.
		document.querySelectorAll( '.vtsae-gbp-push-btn' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				var pid = btn.getAttribute( 'data-pid' );
				if ( ! pid ) {
					return;
				}
				btn.disabled = true;
				setBoxMessage( 'wait', vtsaeAdmin.i18n.pushingGbp );

				var fd = new FormData();
				fd.append( 'action', 'vtsae_gbp_push_post' );
				fd.append( 'nonce', vtsaeAdmin.nonce );
				fd.append( 'post_id', pid );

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
							clearNode( box );
							box.className = 'vtsae-live-box ok';
							var heading = document.createElement( 'strong' );
							heading.textContent = vtsaeAdmin.i18n.gbpPushSuccess;
							box.appendChild( heading );
							appendLabeledLine( box, vtsaeAdmin.i18n.titleLabel, d.title );
							appendLabeledLine( box, vtsaeAdmin.i18n.detailsLabel, d.via_label + ' | ' + d.synced_at );

							var row = document.getElementById( 'vtsae-gbp-row-' + pid );
							if ( row ) {
								var cell = row.querySelector( '.vtsae-gbp-status-cell' );
								if ( cell ) {
									clearNode( cell );
									var badge = document.createElement( 'span' );
									badge.className = 'vtsae-badge vtsae-badge-green';
									badge.textContent = vtsaeAdmin.i18n.gbpSyncedBadge + ' (' + d.via + ')';
									cell.appendChild( badge );
								}
							}
						} else {
							var errMsg = ( res.data && res.data.message ) ? res.data.message : vtsaeAdmin.i18n.unknownError;
							setBoxMessage( 'err', vtsaeAdmin.i18n.errorPrefix + ' ' + errMsg );
						}
					} )
					.catch( function ( err ) {
						setBoxMessage( 'err', vtsaeAdmin.i18n.networkError + ' ' + err.message );
					} )
					.finally( function () {
						btn.disabled = false;
					} );
			} );
		} );
	} );
} )();
