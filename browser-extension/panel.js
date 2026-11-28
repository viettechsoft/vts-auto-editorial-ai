/**
 * VTS Auto Editorial AI — Cross-Browser Side Panel & Sidebar Engine
 * Compatible with Chrome, Microsoft Edge, and Mozilla Firefox (Manifest V3).
 * Strict DOMParser allowlist rendering with zero dynamic HTML string injection.
 */
( function () {
	'use strict';

	var ext = typeof browser !== 'undefined' ? browser : chrome;

	var BLUEPRINTS = {
		step_guide: {
			label: 'Step-by-Step Actionable Guide',
			guide: 'Structure as a practical step-by-step tutorial (Step 1, Step 2, Step 3...) with an HTML summary table and concrete pro tips.'
		},
		data_comparison: {
			label: 'Data & ROI Comparison Analysis',
			guide: 'Focus on cost-benefit benchmarks and include a structured HTML <table> comparing legacy workflows versus optimized approaches.'
		},
		mistakes_fixes: {
			label: 'Common Mistakes & Proven Fixes',
			guide: 'Analyze 5 to 7 costly real-world mistakes, root causes, and exact step-by-step fixes.'
		},
		audit_checklist: {
			label: 'Comprehensive Audit Checklist',
			guide: 'Present a complete quality audit rubric with pass/fail criteria table and priority action items.'
		},
		case_strategy: {
			label: 'Strategic Growth Framework',
			guide: 'Write from a senior consultant perspective covering user intent, conversion optimization, and measurable KPIs.'
		}
	};

	var PALETTES = [
		{ bg1: '#0f172a', bg2: '#1e40af', bg3: '#2563eb', accent: '#fbbf24' },
		{ bg1: '#064e3b', bg2: '#059669', bg3: '#10b981', accent: '#fde047' },
		{ bg1: '#1e1b4b', bg2: '#4338ca', bg3: '#6366f1', accent: '#38bdf8' },
		{ bg1: '#0c4a6e', bg2: '#0284c7', bg3: '#0ea5e9', accent: '#fbbf24' }
	];

	var STARTER_TOPICS = [
		'how to optimize core web vitals for mobile page speed',
		'topical authority and internal linking silo architecture',
		'technical seo audit checklist for modern websites',
		'helpful content structure aligned with google e-e-a-t',
		'landing page conversion rate optimization best practices'
	];

	var state = {
		settings: {
			consent: false,
			apiKey: '',
			model: 'gemini-2.5-flash',
			brandName: 'Editorial Insights',
			brandCtx: 'Web Engineering, Digital Marketing & SEO Strategy',
			ctaNote: 'Contact our team for tailored strategy guidance.'
		},
		wp: {
			url: '',
			user: '',
			appPass: '',
			status: 'draft'
		},
		queue: [],
		currentArticle: null,
		paletteIdx: 0,
		activeQueueId: ''
	};

	/* Storage Helpers (Promise-wrapped for universal Chrome/Edge/Firefox support) */
	function storageGet( keys ) {
		return new Promise( function ( resolve ) {
			ext.storage.local.get( keys, function ( items ) {
				resolve( items || {} );
			} );
		} );
	}

	function storageSet( obj ) {
		return new Promise( function ( resolve ) {
			ext.storage.local.set( obj, function () {
				resolve();
			} );
		} );
	}

	/* Safe HTML Sanitizer & DOM Builder */
	var ALLOWED_TAGS = {
		P: true, H2: true, H3: true, H4: true,
		UL: true, OL: true, LI: true,
		STRONG: true, B: true, EM: true, I: true, CODE: true,
		DIV: true, SPAN: true, BR: true, HR: true,
		TABLE: true, THEAD: true, TBODY: true, TR: true, TH: true, TD: true,
		DETAILS: true, SUMMARY: true, A: true
	};

	function sanitizeNode( srcNode ) {
		if ( srcNode.nodeType === Node.TEXT_NODE ) {
			return document.createTextNode( srcNode.nodeValue || '' );
		}
		if ( srcNode.nodeType !== Node.ELEMENT_NODE ) {
			return null;
		}
		var tag = srcNode.tagName.toUpperCase();
		if ( ! ALLOWED_TAGS[ tag ] ) {
			var frag = document.createDocumentFragment();
			Array.prototype.forEach.call( srcNode.childNodes, function ( child ) {
				var cleanChild = sanitizeNode( child );
				if ( cleanChild ) {
					frag.appendChild( cleanChild );
				}
			} );
			return frag;
		}

		var el = document.createElement( tag.toLowerCase() );
		if ( tag === 'A' ) {
			var href = srcNode.getAttribute( 'href' ) || '';
			if ( /^https?:\/\//i.test( href ) ) {
				el.setAttribute( 'href', href );
				el.setAttribute( 'target', '_blank' );
				el.setAttribute( 'rel', 'noopener noreferrer' );
			}
		}
		if ( tag === 'DIV' && srcNode.className ) {
			el.className = srcNode.className.replace( /[^a-zA-Z0-9_-]/g, '' );
		}
		if ( tag === 'DETAILS' && srcNode.hasAttribute( 'open' ) ) {
			el.setAttribute( 'open', 'open' );
		}

		Array.prototype.forEach.call( srcNode.childNodes, function ( child ) {
			var cleanChild = sanitizeNode( child );
			if ( cleanChild ) {
				el.appendChild( cleanChild );
			}
		} );
		return el;
	}

	function renderSafeHtml( container, rawHtml ) {
		while ( container.firstChild ) {
			container.removeChild( container.firstChild );
		}
		var parser = new DOMParser();
		var doc = parser.parseFromString( String( rawHtml || '' ), 'text/html' );
		Array.prototype.forEach.call( doc.body.childNodes, function ( node ) {
			var clean = sanitizeNode( node );
			if ( clean ) {
				container.appendChild( clean );
			}
		} );
	}

	function showStatus( type, msg ) {
		var box = document.getElementById( 'vts-status-box' );
		if ( ! box ) {
			return;
		}
		box.hidden = false;
		box.className = 'vts-status-box ' + type;
		box.textContent = msg;
	}

	function updateConsentPill() {
		var pill = document.getElementById( 'vts-consent-pill' );
		if ( ! pill ) {
			return;
		}
		if ( state.settings.consent && state.settings.apiKey ) {
			pill.className = 'vts-pill is-ready';
			pill.textContent = 'API Ready';
		} else {
			pill.className = 'vts-pill is-paused';
			pill.textContent = 'Opt-In Mode';
		}
	}

	/* Localize Footer Attribution via WebExtensions i18n */
	function applyLocalizedFooter() {
		if ( ! ext.i18n || ! ext.i18n.getMessage ) {
			return;
		}
		var prefix = ext.i18n.getMessage( 'footerCreditPrefix' );
		var anchor = ext.i18n.getMessage( 'footerAnchor' );
		var pEl = document.getElementById( 'vts-footer-prefix' );
		var aEl = document.getElementById( 'vts-footer-link' );
		if ( prefix && pEl ) {
			pEl.textContent = prefix;
		}
		if ( anchor && aEl ) {
			aEl.textContent = anchor;
		}
	}

	/* Tab Switching */
	function switchTab( tabName ) {
		document.querySelectorAll( '.vts-tab' ).forEach( function ( btn ) {
			btn.classList.toggle( 'is-active', btn.getAttribute( 'data-tab' ) === tabName );
		} );
		[ 'write', 'queue', 'wp', 'settings' ].forEach( function ( id ) {
			var pane = document.getElementById( 'tab-' + id );
			if ( pane ) {
				pane.hidden = ( id !== tabName );
			}
		} );
	}

	/* Render Queue List */
	function renderQueue() {
		var list = document.getElementById( 'vts-queue-list' );
		var countEl = document.getElementById( 'vts-q-count' );
		var pendingCount = state.queue.filter( function ( q ) { return q.status !== 'done'; } ).length;
		if ( countEl ) {
			countEl.textContent = String( pendingCount );
		}
		if ( ! list ) {
			return;
		}
		while ( list.firstChild ) {
			list.removeChild( list.firstChild );
		}

		if ( state.queue.length === 0 ) {
			var emptyLi = document.createElement( 'li' );
			emptyLi.className = 'vts-muted';
			emptyLi.textContent = 'Queue is empty. Add keywords above or click "Load Starter Topics".';
			list.appendChild( emptyLi );
			return;
		}

		state.queue.forEach( function ( item ) {
			var li = document.createElement( 'li' );
			li.className = 'vts-queue-item';

			var span = document.createElement( 'span' );
			span.className = 'vts-queue-kw' + ( item.status === 'done' ? ' is-done' : '' );
			span.textContent = item.keyword;

			var actions = document.createElement( 'div' );
			actions.className = 'vts-queue-btns';

			if ( item.status !== 'done' ) {
				var writeBtn = document.createElement( 'button' );
				writeBtn.type = 'button';
				writeBtn.className = 'vts-btn vts-btn-sec vts-btn-sm';
				writeBtn.textContent = 'Write';
				writeBtn.addEventListener( 'click', function () {
					document.getElementById( 'vts-topic-input' ).value = item.keyword;
					state.activeQueueId = item.id;
					switchTab( 'write' );
				} );
				actions.appendChild( writeBtn );
			}

			var delBtn = document.createElement( 'button' );
			delBtn.type = 'button';
			delBtn.className = 'vts-btn vts-btn-ghost vts-btn-sm';
			delBtn.textContent = '×';
			delBtn.addEventListener( 'click', function () {
				state.queue = state.queue.filter( function ( x ) { return x.id !== item.id; } );
				storageSet( { vtsQueue: state.queue } );
				renderQueue();
			} );
			actions.appendChild( delBtn );

			li.appendChild( span );
			li.appendChild( actions );
			list.appendChild( li );
		} );
	}

	/* HTML5 Canvas 1200x750 Editorial SaaS Infographic Generator */
	function roundRectPath( ctx, x, y, w, h, r ) {
		ctx.beginPath();
		ctx.moveTo( x + r, y );
		ctx.lineTo( x + w - r, y );
		ctx.quadraticCurveTo( x + w, y, x + w, y + r );
		ctx.lineTo( x + w, y + h - r );
		ctx.quadraticCurveTo( x + w, y + h, x + w - r, y + h );
		ctx.lineTo( x + r, y + h );
		ctx.quadraticCurveTo( x, y + h, x, y + h - r );
		ctx.lineTo( x, y + r );
		ctx.quadraticCurveTo( x, y, x + r, y );
		ctx.closePath();
	}

	function wrapLines( ctx, text, maxWidth, maxLines ) {
		var words = String( text || '' ).split( /\s+/ );
		var lines = [];
		var cur = '';
		for ( var i = 0; i < words.length; i++ ) {
			var test = cur ? ( cur + ' ' + words[ i ] ) : words[ i ];
			if ( ctx.measureText( test ).width > maxWidth && cur && lines.length < maxLines - 1 ) {
				lines.push( cur );
				cur = words[ i ];
			} else {
				cur = test;
			}
		}
		if ( cur ) {
			lines.push( cur );
		}
		return lines.slice( 0, maxLines );
	}

	function drawInfographic( article ) {
		var canvas = document.getElementById( 'vts-infographic-canvas' );
		if ( ! canvas || ! article ) {
			return;
		}
		var ctx = canvas.getContext( '2d' );
		var w = 1200;
		var h = 750;
		var pal = PALETTES[ state.paletteIdx % PALETTES.length ];

		var grad = ctx.createLinearGradient( 0, 0, w, h );
		grad.addColorStop( 0, pal.bg1 );
		grad.addColorStop( 0.58, pal.bg2 );
		grad.addColorStop( 1, pal.bg3 );
		ctx.fillStyle = grad;
		ctx.fillRect( 0, 0, w, h );

		// Subtle ambient circles
		ctx.fillStyle = 'rgba(255, 255, 255, 0.07)';
		ctx.beginPath();
		ctx.arc( 1030, 130, 260, 0, Math.PI * 2 );
		ctx.fill();
		ctx.beginPath();
		ctx.arc( 170, 660, 220, 0, Math.PI * 2 );
		ctx.fill();

		// Badge pill
		roundRectPath( ctx, 68, 74, 340, 44, 22 );
		ctx.fillStyle = 'rgba(255, 255, 255, 0.16)';
		ctx.fill();

		ctx.beginPath();
		ctx.arc( 94, 96, 6, 0, Math.PI * 2 );
		ctx.fillStyle = pal.accent;
		ctx.fill();

		var badge = String( article.badge_tag || 'EDITORIAL STRATEGY' ).toUpperCase().slice( 0, 24 );
		ctx.fillStyle = '#ffffff';
		ctx.font = 'bold 16px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( badge, 112, 102 );

		// Headline
		ctx.font = 'bold 42px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		var headlineText = article.visual_headline || article.title || 'E-E-A-T Editorial Guide';
		var lines = wrapLines( ctx, headlineText, 465, 4 );
		var ty = 195;
		lines.forEach( function ( ln ) {
			ctx.fillStyle = '#ffffff';
			ctx.fillText( ln, 68, ty );
			ty += 54;
		} );

		// Subtitle
		ctx.font = '600 20px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillStyle = 'rgba(255, 255, 255, 0.82)';
		ctx.fillText( ( article.focus_keyword || 'SEO & Growth Insights' ).slice( 0, 36 ), 68, ty + 14 );

		// Brand bar bottom-left
		var brandLabel = ( state.settings.brandName || 'Editorial Studio' ).toUpperCase().slice( 0, 24 );
		roundRectPath( ctx, 68, 612, 390, 56, 28 );
		ctx.fillStyle = 'rgba(255, 255, 255, 0.16)';
		ctx.fill();
		ctx.fillStyle = '#ffffff';
		ctx.font = 'bold 18px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( brandLabel, 96, 646 );

		// Right SaaS Dashboard Card
		roundRectPath( ctx, 588, 126, 550, 506, 26 );
		ctx.fillStyle = 'rgba(8, 15, 35, 0.28)';
		ctx.fill();

		roundRectPath( ctx, 572, 110, 550, 506, 26 );
		ctx.fillStyle = '#ffffff';
		ctx.fill();

		// Browser top chrome
		roundRectPath( ctx, 572, 110, 550, 54, 26 );
		ctx.fillStyle = '#f1f5f9';
		ctx.fill();
		ctx.fillRect( 572, 140, 550, 24 );

		[ [ 606, '#f87171' ], [ 628, '#fbbf24' ], [ 650, '#34d399' ] ].forEach( function ( dot ) {
			ctx.beginPath();
			ctx.arc( dot[ 0 ], 137, 6.5, 0, Math.PI * 2 );
			ctx.fillStyle = dot[ 1 ];
			ctx.fill();
		} );

		// KPI Cards
		var k1Label = String( article.kpi1_label || 'SEARCH INTENT' ).toUpperCase().slice( 0, 16 );
		var k1Val = String( article.kpi1_val || 'E-E-A-T Verified' ).slice( 0, 15 );
		var k2Label = String( article.kpi2_label || 'WEB VITALS' ).toUpperCase().slice( 0, 16 );
		var k2Val = String( article.kpi2_val || 'Mobile First' ).slice( 0, 15 );

		roundRectPath( ctx, 604, 190, 232, 98, 16 );
		ctx.fillStyle = '#f1f5f9';
		ctx.fill();
		ctx.fillStyle = '#64748b';
		ctx.font = 'bold 13px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( k1Label, 622, 220 );
		ctx.fillStyle = pal.bg2;
		ctx.font = 'bold 22px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( k1Val, 622, 260 );

		roundRectPath( ctx, 858, 190, 232, 98, 16 );
		ctx.fillStyle = '#f1f5f9';
		ctx.fill();
		ctx.fillStyle = '#64748b';
		ctx.font = 'bold 13px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( k2Label, 876, 220 );
		ctx.fillStyle = '#0f172a';
		ctx.font = 'bold 22px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( k2Val, 876, 260 );

		// Growth bar chart panel
		roundRectPath( ctx, 604, 312, 486, 272, 18 );
		ctx.fillStyle = '#f1f5f9';
		ctx.fill();

		var heights = [ 74, 108, 98, 145, 182, 218 ];
		var bx = 638;
		heights.forEach( function ( bh, i ) {
			roundRectPath( ctx, bx, 554 - bh, 52, bh, 11 );
			ctx.fillStyle = ( i === 5 ) ? pal.accent : ( i >= 3 ? pal.bg2 : pal.bg3 );
			ctx.fill();
			bx += 72;
		} );
	}

	/* Assemble Full Semantic Article HTML */
	function buildFullArticleHtml( a ) {
		var parts = [];
		if ( a.intro_html ) {
			parts.push( a.intro_html );
		}
		if ( a.direct_answer_html ) {
			parts.push( '<div class="vts-direct-box">' + a.direct_answer_html + '</div>' );
		}
		if ( a.body_html_part1 ) {
			parts.push( a.body_html_part1 );
		}
		if ( a.expert_box_html ) {
			parts.push( '<div class="vts-pro-box">' + a.expert_box_html + '</div>' );
		}
		if ( a.body_html_part2 ) {
			parts.push( a.body_html_part2 );
		}
		if ( Array.isArray( a.faqs ) && a.faqs.length > 0 ) {
			var faqHtml = '<h2>Frequently Asked Questions</h2>\n';
			a.faqs.forEach( function ( fq, idx ) {
				if ( fq && fq.q && fq.a ) {
					var openAttr = idx === 0 ? ' open' : '';
					faqHtml += '<details' + openAttr + '><summary>' + ( idx + 1 ) + '. ' + fq.q + '</summary><p>' + fq.a + '</p></details>\n';
				}
			} );
			parts.push( faqHtml );
		}
		return parts.join( '\n\n' );
	}

	/* Convert Article JSON to Clean Markdown */
	function buildMarkdown( a ) {
		var tmp = document.createElement( 'div' );
		renderSafeHtml( tmp, buildFullArticleHtml( a ) );
		var md = '# ' + ( a.title || '' ) + '\n\n';
		md += '> **SEO Title:** ' + ( a.seo_title || '' ) + '\n';
		md += '> **Meta Description:** ' + ( a.seo_desc || '' ) + '\n';
		md += '> **Focus Keywords:** ' + ( a.focus_keywords || a.focus_keyword || '' ) + '\n\n';
		md += tmp.textContent || '';
		return md;
	}

	/* Display Generated Article in Workspace */
	function presentArticle( a ) {
		state.currentArticle = a;
		var card = document.getElementById( 'vts-output-card' );
		card.hidden = false;

		document.getElementById( 'vts-out-title' ).textContent = a.title || 'Untitled Draft';
		document.getElementById( 'vts-out-kw' ).textContent = a.focus_keyword || 'seo';
		document.getElementById( 'vts-out-seo-title' ).textContent = a.seo_title || a.title || '';
		document.getElementById( 'vts-out-slug' ).textContent = a.slug || 'editorial-draft';
		document.getElementById( 'vts-out-seo-desc' ).textContent = a.seo_desc || a.excerpt || '';

		var fullHtml = buildFullArticleHtml( a );
		var previewEl = document.getElementById( 'vts-out-preview' );
		renderSafeHtml( previewEl, fullHtml );

		var wordCount = ( previewEl.textContent || '' ).trim().split( /\s+/ ).filter( Boolean ).length;
		document.getElementById( 'vts-out-words' ).textContent = wordCount + ' words';

		drawInfographic( a );
	}

	/* Call Google Gemini API with Cascade */
	function callGeminiJson( apiKey, preferredModel, promptText ) {
		var models = [ preferredModel, 'gemini-2.5-flash', 'gemini-2.5-flash-lite' ].filter( function ( v, i, arr ) {
			return v && arr.indexOf( v ) === i;
		} );

		function tryModel( idx ) {
			if ( idx >= models.length ) {
				return Promise.reject( new Error( 'All Gemini models returned an error. Check your API key or quota.' ) );
			}
			var model = models[ idx ];
			var url = 'https://generativelanguage.googleapis.com/v1beta/models/' + encodeURIComponent( model ) + ':generateContent';

			return fetch( url, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'x-goog-api-key': apiKey
				},
				body: JSON.stringify( {
					contents: [ { parts: [ { text: promptText } ] } ],
					generationConfig: {
						temperature: 0.65,
						responseMimeType: 'application/json'
					}
				} )
			} )
				.then( function ( resp ) {
					return resp.json().then( function ( data ) {
						if ( ! resp.ok ) {
							var msg = ( data && data.error && data.error.message ) ? data.error.message : ( 'HTTP ' + resp.status );
							throw new Error( msg );
						}
						return data;
					} );
				} )
				.then( function ( data ) {
					var raw = '';
					var parts = ( data.candidates && data.candidates[ 0 ] && data.candidates[ 0 ].content && data.candidates[ 0 ].content.parts ) || [];
					parts.forEach( function ( p ) {
						if ( p.text && ! p.thought ) {
							raw += p.text;
						}
					} );
					raw = raw.trim().replace( /^```(?:json)?\s*/i, '' ).replace( /\s*```$/, '' );
					var parsed = JSON.parse( raw );
					if ( ! parsed || ! parsed.title ) {
						throw new Error( 'Incomplete JSON payload' );
					}
					return parsed;
				} )
				.catch( function ( err ) {
					if ( idx + 1 < models.length ) {
						return tryModel( idx + 1 );
					}
					throw err;
				} );
		}

		return tryModel( 0 );
	}

	/* Read Active Browser Tab Content Safely via activeTab + scripting */
	function readActiveTabContext() {
		if ( ! ext.tabs || ! ext.scripting ) {
			showStatus( 'err', 'Active tab scripting is unavailable on this page.' );
			return;
		}
		ext.tabs.query( { active: true, currentWindow: true }, function ( tabs ) {
			var tab = tabs && tabs[ 0 ];
			if ( ! tab || ! tab.id || ! tab.url || ! /^https?:/i.test( tab.url ) ) {
				showStatus( 'err', 'Please open a standard http/https web page first to extract reference context.' );
				return;
			}
			ext.scripting.executeScript(
				{
					target: { tabId: tab.id },
					func: function () {
						var title = document.title || '';
						var root = document.querySelector( 'article, main, [role="main"]' ) || document.body;
						var text = ( root ? root.innerText : '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 2600 );
						return { title: title, url: location.href, excerpt: text };
					}
				},
				function ( results ) {
					if ( ext.runtime.lastError || ! results || ! results[ 0 ] || ! results[ 0 ].result ) {
						showStatus( 'err', 'Could not read active tab (restricted browser page).' );
						return;
					}
					var r = results[ 0 ].result;
					var ctxArea = document.getElementById( 'vts-tab-context' );
					ctxArea.hidden = false;
					ctxArea.value = 'Source Title: ' + r.title + '\nURL: ' + r.url + '\nSummary:\n' + r.excerpt;
					document.getElementById( 'vts-clear-ctx-btn' ).hidden = false;

					var topicInput = document.getElementById( 'vts-topic-input' );
					if ( ! topicInput.value.trim() ) {
						topicInput.value = r.title;
					}
					showStatus( 'ok', 'Extracted reference context from active tab.' );
				}
			);
		} );
	}

	/* Offline Sample Preview (Zero API Key Needed — Ideal for Store Reviewers & Instant Demo) */
	function loadOfflineDemo() {
		var kw = document.getElementById( 'vts-topic-input' ).value.trim() || 'core web vitals optimization checklist';
		var brand = state.settings.brandName || 'Viettechsoft';
		var sample = {
			focus_keyword: kw.toLowerCase(),
			focus_keywords: kw.toLowerCase() + ', mobile page speed, technical seo audit',
			title: 'Complete Guide to ' + kw.replace( /\b\w/g, function ( c ) { return c.toUpperCase(); } ) + ' (' + new Date().getFullYear() + ')',
			slug: kw.toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' ).slice( 0, 52 ),
			seo_title: kw.slice( 0, 42 ) + ' | ' + brand,
			seo_desc: 'Actionable E-E-A-T guide to ' + kw + ' with real-world benchmarks, comparison metrics, and step-by-step implementation.',
			excerpt: 'Discover proven technical steps to master ' + kw + ' and improve both search visibility and mobile conversion rates.',
			badge_tag: 'E-E-A-T BLUEPRINT',
			visual_headline: 'Core Web Vitals & SEO Architecture',
			kpi1_label: 'LCP TARGET',
			kpi1_val: '< 1.2 Seconds',
			kpi2_label: 'SEO SCORE',
			kpi2_val: '100/100 Ready',
			intro_html: '<p>Publishing thin, unstructured content rarely earns sustainable rankings in modern search. Organizations focusing on <strong>' + kw + '</strong> need clear architecture, measurable benchmarks, and genuine first-hand insights.</p>',
			direct_answer_html: '<p><strong>' + kw + '</strong> is a structured optimization workflow that aligns technical performance, semantic HTML hierarchy, and user-first content depth to satisfy search intent and AI answer engines.</p>',
			body_html_part1: '<h2>1. Benchmark Current Performance Metrics</h2><p>Start by auditing real user field metrics before changing templates or scripts. Prioritize Largest Contentful Paint (LCP), Interaction to Next Paint (INP), and Cumulative Layout Shift (CLS).</p><table><thead><tr><th>Metric</th><th>Legacy Threshold</th><th>Recommended Target</th></tr></thead><tbody><tr><td>Largest Contentful Paint (LCP)</td><td>&gt; 3.5s</td><td>&le; 1.8s</td></tr><tr><td>Interaction to Next Paint (INP)</td><td>&gt; 300ms</td><td>&le; 120ms</td></tr><tr><td>Image Delivery Format</td><td>Uncompressed PNG/JPG</td><td>1200x750 WebP</td></tr></tbody></table>',
			expert_box_html: '<p><strong>Editorial Pro Tip (' + brand + '):</strong></p><ul><li>Eliminate render-blocking stylesheets and serve pre-sized WebP figures with explicit width and height attributes.</li><li>Weave 2 to 3 verified contextual internal links per guide to reinforce topical authority.</li></ul>',
			body_html_part2: '<h2>2. Align Content Structure with Search Intent</h2><p>Break complex tutorials into scannable H2 and H3 milestones, concise 3-line mobile paragraphs, and concise summary tables so readers find answers immediately.</p><h2>Conclusion</h2><p>Consistent technical execution compounds organic growth over time. ' + ( state.settings.ctaNote || '' ) + '</p>',
			faqs: [
				{ q: 'How often should we audit technical SEO performance?', a: 'Run a lightweight check monthly and after major theme or plugin updates to catch regressions early.' },
				{ q: 'Why use 1200x750 WebP visuals for editorial articles?', a: 'WebP delivers crisp high-DPI clarity at a fraction of PNG file weight while matching Google Discover landscape aspect ratios.' }
			]
		};
		presentArticle( sample );
		showStatus( 'ok', 'Loaded interactive sample preview & 1200x750 WebP infographic.' );
	}

	/* Push Current Article + Canvas WebP to WordPress via Application Password */
	function pushToWordPress() {
		if ( ! state.currentArticle ) {
			showStatus( 'err', 'Please generate or preview an article in the Write tab first.' );
			return;
		}
		var siteUrl = document.getElementById( 'vts-wp-url' ).value.trim().replace( /\/+$/, '' );
		var user = document.getElementById( 'vts-wp-user' ).value.trim();
		var appPass = document.getElementById( 'vts-wp-app-pass' ).value.trim();
		var postStatus = document.getElementById( 'vts-wp-status' ).value;

		if ( ! /^https?:\/\//i.test( siteUrl ) || ! user || ! appPass ) {
			showStatus( 'err', 'Please enter your WordPress Site URL, Username, and Application Password.' );
			return;
		}

		var originPattern;
		try {
			var parsedUrl = new URL( siteUrl );
			originPattern = parsedUrl.origin + '/*';
		} catch ( e ) {
			showStatus( 'err', 'Invalid WordPress Site URL.' );
			return;
		}

		var btn = document.getElementById( 'vts-push-wp-btn' );
		btn.disabled = true;
		showStatus( 'wait', 'Requesting host permission & uploading 1200x750 WebP to WordPress...' );

		function executePush() {
			var authHeader = 'Basic ' + btoa( user + ':' + appPass );
			var canvas = document.getElementById( 'vts-infographic-canvas' );
			var a = state.currentArticle;

			canvas.toBlob( function ( blob ) {
				var slug = ( a.slug || 'editorial-draft' ) + '.webp';
				fetch( siteUrl + '/wp-json/wp/v2/media', {
					method: 'POST',
					headers: {
						'Authorization': authHeader,
						'Content-Disposition': 'attachment; filename="' + slug + '"',
						'Content-Type': 'image/webp'
					},
					body: blob
				} )
					.then( function ( r ) { return r.ok ? r.json() : { id: 0 }; } )
					.catch( function () { return { id: 0 }; } )
					.then( function ( media ) {
						var mediaId = media && media.id ? media.id : 0;
						var payload = {
							title: a.title,
							slug: a.slug,
							status: postStatus,
							excerpt: a.excerpt || '',
							content: buildFullArticleHtml( a ),
							meta: {
								rank_math_title: a.seo_title || a.title,
								rank_math_description: a.seo_desc || a.excerpt || '',
								rank_math_focus_keyword: a.focus_keywords || a.focus_keyword || ''
							}
						};
						if ( mediaId ) {
							payload.featured_media = mediaId;
						}
						return fetch( siteUrl + '/wp-json/wp/v2/posts', {
							method: 'POST',
							headers: {
								'Authorization': authHeader,
								'Content-Type': 'application/json'
							},
							body: JSON.stringify( payload )
						} );
					} )
					.then( function ( r ) {
						return r.json().then( function ( d ) {
							if ( ! r.ok ) {
								throw new Error( d && d.message ? d.message : ( 'HTTP ' + r.status ) );
							}
							return d;
						} );
					} )
					.then( function ( post ) {
						showStatus( 'ok', 'Published to WordPress (Post #' + post.id + ' - ' + postStatus + ')!' );
					} )
					.catch( function ( err ) {
						showStatus( 'err', 'WordPress REST error: ' + err.message );
					} )
					.finally( function () {
						btn.disabled = false;
					} );
			}, 'image/webp', 0.88 );
		}

		if ( ext.permissions && ext.permissions.request ) {
			ext.permissions.request( { origins: [ originPattern ] }, function ( granted ) {
				if ( ! granted ) {
					btn.disabled = false;
					showStatus( 'err', 'Host permission was declined.' );
					return;
				}
				executePush();
			} );
		} else {
			executePush();
		}
	}

	/* Initialize UI & Event Listeners */
	document.addEventListener( 'DOMContentLoaded', function () {
		applyLocalizedFooter();

		storageGet( [ 'vtsSettings', 'vtsQueue', 'vtsWp' ] ).then( function ( data ) {
			if ( data.vtsSettings ) {
				state.settings = Object.assign( state.settings, data.vtsSettings );
			}
			if ( Array.isArray( data.vtsQueue ) ) {
				state.queue = data.vtsQueue;
			}
			if ( data.vtsWp ) {
				state.wp = Object.assign( state.wp, data.vtsWp );
			}

			document.getElementById( 'vts-consent-chk' ).checked = !! state.settings.consent;
			document.getElementById( 'vts-api-key' ).value = state.settings.apiKey || '';
			document.getElementById( 'vts-model' ).value = state.settings.model || 'gemini-2.5-flash';
			document.getElementById( 'vts-brand-name' ).value = state.settings.brandName || '';
			document.getElementById( 'vts-brand-ctx' ).value = state.settings.brandCtx || '';
			document.getElementById( 'vts-cta-note' ).value = state.settings.ctaNote || '';

			document.getElementById( 'vts-wp-url' ).value = state.wp.url || '';
			document.getElementById( 'vts-wp-user' ).value = state.wp.user || '';
			document.getElementById( 'vts-wp-app-pass' ).value = state.wp.appPass || '';
			document.getElementById( 'vts-wp-status' ).value = state.wp.status || 'draft';

			updateConsentPill();
			renderQueue();
		} );

		document.querySelectorAll( '.vts-tab' ).forEach( function ( btn ) {
			btn.addEventListener( 'click', function () {
				switchTab( btn.getAttribute( 'data-tab' ) );
			} );
		} );

		document.getElementById( 'vts-read-tab-btn' ).addEventListener( 'click', readActiveTabContext );
		document.getElementById( 'vts-clear-ctx-btn' ).addEventListener( 'click', function () {
			var ctxArea = document.getElementById( 'vts-tab-context' );
			ctxArea.value = '';
			ctxArea.hidden = true;
			document.getElementById( 'vts-clear-ctx-btn' ).hidden = true;
		} );

		document.getElementById( 'vts-demo-btn' ).addEventListener( 'click', loadOfflineDemo );

		document.getElementById( 'vts-generate-btn' ).addEventListener( 'click', function () {
			if ( ! state.settings.consent ) {
				switchTab( 'settings' );
				showStatus( 'err', 'Please enable External API Data Consent and save Settings first.' );
				return;
			}
			if ( ! state.settings.apiKey ) {
				switchTab( 'settings' );
				showStatus( 'err', 'Please enter your Google Gemini API Key in Settings.' );
				return;
			}

			var topic = document.getElementById( 'vts-topic-input' ).value.trim();
			var tabCtx = document.getElementById( 'vts-tab-context' ).value.trim();
			if ( ! topic && ! tabCtx ) {
				showStatus( 'err', 'Please enter a target keyword/topic or click "Read Active Tab Context".' );
				return;
			}

			var bpKey = document.getElementById( 'vts-blueprint' ).value;
			var bp = BLUEPRINTS[ bpKey ] || BLUEPRINTS.step_guide;
			var lang = document.getElementById( 'vts-lang' ).value || 'English';
			var year = new Date().getFullYear();

			var promptLines = [
				'You are the Managing Editorial Director for "' + ( state.settings.brandName || 'Editorial Studio' ) + '" (' + ( state.settings.brandCtx || 'Digital Growth & SEO' ) + ').',
				'TARGET OUTPUT LANGUAGE: ' + lang + ' (except badge_tag which stays English). Current Year: ' + year + '.',
				'Mandatory Blueprint: ' + bp.label + ' — ' + bp.guide,
				topic ? ( 'PRIMARY TARGET KEYWORD / TOPIC: "' + topic + '"' ) : '',
				tabCtx ? ( 'REFERENCE SOURCE TO SYNTHESIZE INTO AN ORIGINAL IN-DEPTH GUIDE (do not copy verbatim):\n' + tabCtx ) : '',
				'Return ONLY a single valid JSON object with these exact keys:',
				'focus_keyword, focus_keywords, title, slug, seo_title, seo_desc, excerpt, badge_tag, visual_headline, kpi1_label, kpi1_val, kpi2_label, kpi2_val, intro_html, direct_answer_html, body_html_part1 (include 1 HTML <table>), expert_box_html, body_html_part2 (conclude naturally with "' + ( state.settings.ctaNote || '' ) + '"), and faqs (array of 4 {"q","a"} pairs). Length: 1200-1600 words.'
			];

			var genBtn = document.getElementById( 'vts-generate-btn' );
			genBtn.disabled = true;
			showStatus( 'wait', 'Generating E-E-A-T article via Google Gemini (~15-30s)...' );

			callGeminiJson( state.settings.apiKey, state.settings.model, promptLines.filter( Boolean ).join( '\n\n' ) )
				.then( function ( article ) {
					presentArticle( article );
					if ( state.activeQueueId ) {
						state.queue.forEach( function ( q ) {
							if ( q.id === state.activeQueueId ) {
								q.status = 'done';
							}
						} );
						state.activeQueueId = '';
						storageSet( { vtsQueue: state.queue } );
						renderQueue();
					}
					showStatus( 'ok', 'Article & 1200x750 WebP infographic generated!' );
				} )
				.catch( function ( err ) {
					showStatus( 'err', 'Gemini API Error: ' + err.message );
				} )
				.finally( function () {
					genBtn.disabled = false;
				} );
		} );

		document.getElementById( 'vts-next-palette-btn' ).addEventListener( 'click', function () {
			state.paletteIdx = ( state.paletteIdx + 1 ) % PALETTES.length;
			drawInfographic( state.currentArticle );
		} );

		document.getElementById( 'vts-download-webp-btn' ).addEventListener( 'click', function () {
			var canvas = document.getElementById( 'vts-infographic-canvas' );
			var slug = ( state.currentArticle && state.currentArticle.slug ) ? state.currentArticle.slug : 'editorial-infographic';
			var link = document.createElement( 'a' );
			link.download = slug + '-1200x750.webp';
			link.href = canvas.toDataURL( 'image/webp', 0.9 );
			link.click();
		} );

		document.getElementById( 'vts-copy-html-btn' ).addEventListener( 'click', function () {
			if ( state.currentArticle ) {
				navigator.clipboard.writeText( buildFullArticleHtml( state.currentArticle ) );
				showStatus( 'ok', 'Clean semantic HTML copied to clipboard.' );
			}
		} );

		document.getElementById( 'vts-copy-md-btn' ).addEventListener( 'click', function () {
			if ( state.currentArticle ) {
				navigator.clipboard.writeText( buildMarkdown( state.currentArticle ) );
				showStatus( 'ok', 'Markdown copied to clipboard.' );
			}
		} );

		document.getElementById( 'vts-copy-meta-btn' ).addEventListener( 'click', function () {
			if ( state.currentArticle ) {
				var a = state.currentArticle;
				var metaTxt = 'SEO Title: ' + ( a.seo_title || '' ) + '\nSlug: ' + ( a.slug || '' ) + '\nMeta Description: ' + ( a.seo_desc || '' ) + '\nFocus Keywords: ' + ( a.focus_keywords || a.focus_keyword || '' );
				navigator.clipboard.writeText( metaTxt );
				showStatus( 'ok', 'SEO Metadata copied to clipboard.' );
			}
		} );

		document.getElementById( 'vts-add-queue-btn' ).addEventListener( 'click', function () {
			var raw = document.getElementById( 'vts-queue-raw' ).value;
			var lines = raw.split( /\r?\n/ ).map( function ( s ) { return s.trim(); } ).filter( function ( s ) { return s.length >= 3; } );
			if ( lines.length === 0 ) {
				return;
			}
			var items = lines.map( function ( kw, idx ) {
				return { id: 'q_' + Date.now() + '_' + idx, keyword: kw, status: 'pending' };
			} );
			state.queue = items.concat( state.queue );
			document.getElementById( 'vts-queue-raw' ).value = '';
			storageSet( { vtsQueue: state.queue } );
			renderQueue();
			showStatus( 'ok', 'Added ' + items.length + ' topic(s) to queue.' );
		} );

		document.getElementById( 'vts-seed-queue-btn' ).addEventListener( 'click', function () {
			var seeded = STARTER_TOPICS.map( function ( kw, idx ) {
				return { id: 'seed_' + Date.now() + '_' + idx, keyword: kw, status: 'pending' };
			} );
			state.queue = state.queue.concat( seeded );
			storageSet( { vtsQueue: state.queue } );
			renderQueue();
		} );

		document.getElementById( 'vts-save-wp-btn' ).addEventListener( 'click', function () {
			state.wp = {
				url: document.getElementById( 'vts-wp-url' ).value.trim(),
				user: document.getElementById( 'vts-wp-user' ).value.trim(),
				appPass: document.getElementById( 'vts-wp-app-pass' ).value.trim(),
				status: document.getElementById( 'vts-wp-status' ).value
			};
			storageSet( { vtsWp: state.wp } ).then( function () {
				showStatus( 'ok', 'WordPress connection saved locally.' );
			} );
		} );

		document.getElementById( 'vts-push-wp-btn' ).addEventListener( 'click', pushToWordPress );

		document.getElementById( 'vts-save-settings-btn' ).addEventListener( 'click', function () {
			state.settings = {
				consent: document.getElementById( 'vts-consent-chk' ).checked,
				apiKey: document.getElementById( 'vts-api-key' ).value.trim(),
				model: document.getElementById( 'vts-model' ).value,
				brandName: document.getElementById( 'vts-brand-name' ).value.trim() || 'Editorial Insights',
				brandCtx: document.getElementById( 'vts-brand-ctx' ).value.trim(),
				ctaNote: document.getElementById( 'vts-cta-note' ).value.trim()
			};
			storageSet( { vtsSettings: state.settings } ).then( function () {
				updateConsentPill();
				showStatus( 'ok', 'Settings saved locally in browser storage.' );
			} );
		} );

		document.getElementById( 'vts-test-api-btn' ).addEventListener( 'click', function () {
			var consent = document.getElementById( 'vts-consent-chk' ).checked;
			var key = document.getElementById( 'vts-api-key' ).value.trim();
			if ( ! consent ) {
				showStatus( 'err', 'Please check External API Data Consent first.' );
				return;
			}
			if ( ! key ) {
				showStatus( 'err', 'Please enter a Google Gemini API Key.' );
				return;
			}
			showStatus( 'wait', 'Testing Google Gemini API connection...' );
			fetch( 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent', {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'x-goog-api-key': key
				},
				body: JSON.stringify( {
					contents: [ { parts: [ { text: 'Reply with two words: Connection OK' } ] } ]
				} )
			} )
				.then( function ( r ) {
					if ( ! r.ok ) {
						throw new Error( 'HTTP ' + r.status );
					}
					showStatus( 'ok', 'Gemini 2.5 Flash API connection verified!' );
				} )
				.catch( function ( err ) {
					showStatus( 'err', 'API test failed: ' + err.message );
				} );
		} );
	} );
} )();
