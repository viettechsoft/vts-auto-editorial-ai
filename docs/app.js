( function () {
	'use strict';

	var PALETTES = [
		{ bg1: '#0f172a', bg2: '#1e40af', bg3: '#2563eb', accent: '#fbbf24' },
		{ bg1: '#064e3b', bg2: '#059669', bg3: '#10b981', accent: '#fde047' },
		{ bg1: '#1e1b4b', bg2: '#4338ca', bg3: '#6366f1', accent: '#38bdf8' },
		{ bg1: '#0c4a6e', bg2: '#0284c7', bg3: '#0ea5e9', accent: '#fbbf24' },
		{ bg1: '#451a03', bg2: '#b45309', bg3: '#f59e0b', accent: '#fef08a' }
	];

	function roundRect( ctx, x, y, w, h, r ) {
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

	function wrapText( ctx, text, maxW, maxLines ) {
		var words = String( text || '' ).trim().split( /\s+/ );
		var lines = [];
		var cur = '';
		for ( var i = 0; i < words.length; i++ ) {
			var test = cur ? cur + ' ' + words[ i ] : words[ i ];
			if ( ctx.measureText( test ).width > maxW && cur && lines.length < maxLines - 1 ) {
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

	function val( id ) {
		var el = document.getElementById( id );
		return el ? el.value : '';
	}

	function render() {
		var canvas = document.getElementById( 'studio-canvas' );
		if ( ! canvas ) {
			return;
		}
		var ctx = canvas.getContext( '2d' );
		var w = 1200;
		var h = 750;
		var pIdx = parseInt( val( 'inp-palette' ), 10 ) || 0;
		var pal = PALETTES[ pIdx % PALETTES.length ];

		var grad = ctx.createLinearGradient( 0, 0, w, h );
		grad.addColorStop( 0, pal.bg1 );
		grad.addColorStop( 0.58, pal.bg2 );
		grad.addColorStop( 1, pal.bg3 );
		ctx.fillStyle = grad;
		ctx.fillRect( 0, 0, w, h );

		ctx.fillStyle = 'rgba(255,255,255,0.07)';
		ctx.beginPath();
		ctx.arc( 1030, 140, 260, 0, Math.PI * 2 );
		ctx.fill();
		ctx.beginPath();
		ctx.arc( 170, 660, 220, 0, Math.PI * 2 );
		ctx.fill();

		var badge = val( 'inp-badge' ).toUpperCase().slice( 0, 28 ) || 'EDITORIAL GUIDE';
		roundRect( ctx, 68, 72, Math.max( 280, badge.length * 12 + 70 ), 44, 22 );
		ctx.fillStyle = 'rgba(255,255,255,0.16)';
		ctx.fill();

		ctx.beginPath();
		ctx.arc( 94, 94, 6, 0, Math.PI * 2 );
		ctx.fillStyle = pal.accent;
		ctx.fill();

		ctx.fillStyle = '#ffffff';
		ctx.font = 'bold 16px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( badge, 112, 100 );

		ctx.font = 'bold 42px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		var lines = wrapText( ctx, val( 'inp-headline' ) || 'SEO Architecture Guide', 465, 4 );
		var ty = 196;
		lines.forEach( function ( ln ) {
			ctx.fillStyle = '#ffffff';
			ctx.fillText( ln, 68, ty );
			ty += 54;
		} );

		ctx.font = '600 20px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillStyle = 'rgba(255,255,255,0.85)';
		ctx.fillText( val( 'inp-sub' ).slice( 0, 40 ), 68, ty + 14 );

		var brand = val( 'inp-brand' ).toUpperCase().slice( 0, 24 ) || 'VIETTECHSOFT';
		roundRect( ctx, 68, 610, 390, 56, 28 );
		ctx.fillStyle = 'rgba(255,255,255,0.16)';
		ctx.fill();
		ctx.fillStyle = '#ffffff';
		ctx.font = 'bold 18px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( brand, 96, 645 );

		// Right SaaS window
		roundRect( ctx, 588, 126, 550, 506, 26 );
		ctx.fillStyle = 'rgba(8,15,35,0.28)';
		ctx.fill();

		roundRect( ctx, 572, 110, 550, 506, 26 );
		ctx.fillStyle = '#ffffff';
		ctx.fill();

		roundRect( ctx, 572, 110, 550, 54, 26 );
		ctx.fillStyle = '#f1f5f9';
		ctx.fill();
		ctx.fillRect( 572, 140, 550, 24 );

		[ [ 606, '#f87171' ], [ 628, '#fbbf24' ], [ 650, '#34d399' ] ].forEach( function ( d ) {
			ctx.beginPath();
			ctx.arc( d[ 0 ], 137, 6.5, 0, Math.PI * 2 );
			ctx.fillStyle = d[ 1 ];
			ctx.fill();
		} );

		roundRect( ctx, 890, 124, 212, 26, 13 );
		ctx.fillStyle = '#ffffff';
		ctx.fill();
		ctx.fillStyle = '#64748b';
		ctx.font = 'bold 12px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( ( val( 'inp-domain' ) || 'viettechsoft.com' ).slice( 0, 24 ), 906, 142 );

		roundRect( ctx, 604, 190, 232, 98, 16 );
		ctx.fillStyle = '#f1f5f9';
		ctx.fill();
		ctx.fillStyle = '#64748b';
		ctx.font = 'bold 13px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( val( 'inp-k1-l' ).toUpperCase().slice( 0, 16 ), 622, 220 );
		ctx.fillStyle = pal.bg2;
		ctx.font = 'bold 22px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( val( 'inp-k1-v' ).slice( 0, 15 ), 622, 260 );

		roundRect( ctx, 858, 190, 232, 98, 16 );
		ctx.fillStyle = '#f1f5f9';
		ctx.fill();
		ctx.fillStyle = '#64748b';
		ctx.font = 'bold 13px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( val( 'inp-k2-l' ).toUpperCase().slice( 0, 16 ), 876, 220 );
		ctx.fillStyle = '#0f172a';
		ctx.font = 'bold 22px -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif';
		ctx.fillText( val( 'inp-k2-v' ).slice( 0, 15 ), 876, 260 );

		roundRect( ctx, 604, 312, 486, 272, 18 );
		ctx.fillStyle = '#f1f5f9';
		ctx.fill();

		var bars = [ 74, 108, 98, 145, 182, 218 ];
		var bx = 638;
		bars.forEach( function ( bh, i ) {
			roundRect( ctx, bx, 554 - bh, 52, bh, 11 );
			ctx.fillStyle = i === 5 ? pal.accent : ( i >= 3 ? pal.bg2 : pal.bg3 );
			ctx.fill();
			bx += 72;
		} );

		// Update SERP preview
		var domainClean = ( val( 'inp-domain' ) || 'viettechsoft.com' ).replace( /^https?:\/\//, '' );
		var slug = ( val( 'inp-headline' ) || 'seo-guide' ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' ).slice( 0, 36 );
		document.getElementById( 'serp-domain' ).textContent = 'https://' + domainClean + ' › ' + slug;
		document.getElementById( 'serp-title' ).textContent = ( val( 'inp-headline' ) || 'Editorial Guide' ) + ' | ' + brand;
		var desc = val( 'inp-desc' );
		document.getElementById( 'serp-desc' ).textContent = desc;
		var dLen = desc.length;
		var counter = document.getElementById( 'desc-counter' );
		counter.textContent = dLen + ' / 158 characters ' + ( dLen >= 120 && dLen <= 160 ? '(Optimal)' : '(Adjust length)' );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		[ 'inp-badge', 'inp-headline', 'inp-sub', 'inp-brand', 'inp-domain', 'inp-k1-l', 'inp-k1-v', 'inp-k2-l', 'inp-k2-v', 'inp-palette', 'inp-desc' ].forEach( function ( id ) {
			var el = document.getElementById( id );
			if ( el ) {
				el.addEventListener( 'input', render );
				el.addEventListener( 'change', render );
			}
		} );

		document.getElementById( 'btn-download' ).addEventListener( 'click', function () {
			var canvas = document.getElementById( 'studio-canvas' );
			var slug = ( val( 'inp-headline' ) || 'infographic' ).toLowerCase().replace( /[^a-z0-9]+/g, '-' ).replace( /^-|-$/g, '' ).slice( 0, 45 );
			var a = document.createElement( 'a' );
			a.download = slug + '-1200x750.webp';
			a.href = canvas.toDataURL( 'image/webp', 0.9 );
			a.click();
		} );

		document.getElementById( 'btn-copy-meta' ).addEventListener( 'click', function () {
			var title = document.getElementById( 'serp-title' ).textContent;
			var desc = val( 'inp-desc' );
			var tags = '<title>' + title + '</title>\n<meta name="description" content="' + desc.replace( /"/g, '&quot;' ) + '">';
			navigator.clipboard.writeText( tags );
			var btn = document.getElementById( 'btn-copy-meta' );
			btn.textContent = 'Copied!';
			setTimeout( function () { btn.textContent = 'Copy HTML Meta Tags'; }, 1600 );
		} );

		render();
	} );
} )();
