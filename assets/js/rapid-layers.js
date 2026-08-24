( function () {
	'use strict';

	const ARRIVAL_KEY = 'crlt:arrival:v1';
	const ACTIVE_CLASS = 'crlt-active';
	const LINK_PROTOCOLS = new Set( [ 'http:', 'https:' ] );
	let busy = false;
	let activeOverlay = null;

	const clamp = ( value, min, max ) => Math.max( min, Math.min( max, Number( value ) || min ) );
	const wait = ( ms ) => new Promise( ( resolve ) => window.setTimeout( resolve, ms ) );
	const prefersReducedMotion = () => window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches;

	function normaliseConfig( rawConfig ) {
		const config = rawConfig && typeof rawConfig === 'object' ? rawConfig : {};
		const images = Array.isArray( config.images ) ? config.images.filter( Boolean ).slice( 0, 24 ) : [];

		return {
			images,
			holdImage: config.holdImage || images[ images.length - 1 ] || '',
			staggerMs: clamp( config.staggerMs, 60, 400 ),
			slideMs: clamp( config.slideMs, 350, 1200 ),
			holdMs: clamp( config.holdMs, 400, 1800 ),
			background: /^#[0-9a-f]{3,8}$/i.test( config.background || '' ) ? config.background : '#111214',
			destinationReveal: config.destinationReveal !== false,
		};
	}

	function parseConfig( host ) {
		try {
			return normaliseConfig( JSON.parse( host.getAttribute( 'data-crlt' ) || '{}' ) );
		} catch ( error ) {
			return null;
		}
	}

	function preloadImages() {
		const urls = new Set();
		document.querySelectorAll( '.crlt-enabled[data-crlt]' ).forEach( ( host ) => {
			const config = parseConfig( host );
			if ( config ) {
				config.images.forEach( ( url ) => urls.add( url ) );
			}
		} );

		urls.forEach( ( url ) => {
			const image = new Image();
			image.decoding = 'async';
			image.src = url;
		} );
	}

	function createOverlay( config ) {
		const overlay = document.createElement( 'div' );
		overlay.className = 'crlt-overlay';
		overlay.setAttribute( 'aria-hidden', 'true' );
		overlay.style.setProperty( '--crlt-background', config.background );
		document.body.appendChild( overlay );
		activeOverlay = overlay;
		return overlay;
	}

	function createLayer( config, imageUrl, layerIndex ) {
		const layer = document.createElement( 'div' );
		layer.className = 'crlt-layer';
		layer.dataset.layer = String( layerIndex );
		layer.style.zIndex = String( layerIndex + 1 );

		const media = document.createElement( 'div' );
		media.className = 'crlt-layer-media';
		media.style.backgroundImage = `url("${ String( imageUrl ).replace( /["\\]/g, '\\$&' ) }")`;

		layer.appendChild( media );
		return layer;
	}

	function animateElement( element, keyframes, options ) {
		if ( typeof element.animate === 'function' ) {
			return element.animate( keyframes, options ).finished.catch( () => {} );
		}

		return wait( Number( options.delay || 0 ) + Number( options.duration || 0 ) ).then( () => {
			Object.assign( element.style, keyframes[ keyframes.length - 1 ] );
		} );
	}

	function animateLayerIn( layer, config, delay ) {
		const media = layer.querySelector( '.crlt-layer-media' );
		const options = {
			duration: config.slideMs,
			delay,
			easing: 'cubic-bezier(0.65,0,0.35,1)',
			fill: 'forwards',
		};

		return Promise.all( [
			animateElement(
				layer,
				[
					{ transform: 'translate3d(0,101%,0)' },
					{ transform: 'translate3d(0,0,0)' },
				],
				options
			),
			animateElement(
				media,
				[
					{ transform: 'translate3d(0,-101%,0)' },
					{ transform: 'translate3d(0,0,0)' },
				],
				options
			),
		] );
	}

	function setLayerCovered( layer ) {
		if ( ! layer ) {
			return;
		}
		layer.style.transform = 'translate3d(0,0,0)';
		const media = layer.querySelector( '.crlt-layer-media' );
		if ( media ) {
			media.style.transform = 'translate3d(0,0,0)';
		}
	}

	function animateLayerOut( layer ) {
		const media = layer.querySelector( '.crlt-layer-media' );
		const options = {
			duration: 760,
			easing: 'cubic-bezier(0.76,0,0.24,1)',
			fill: 'forwards',
		};

		return Promise.all( [
			animateElement(
				layer,
				[
					{ transform: 'translate3d(0,0,0)' },
					{ transform: 'translate3d(0,-101%,0)' },
				],
				options
			),
			animateElement(
				media,
				[
					{ transform: 'translate3d(0,0,0)' },
					{ transform: 'translate3d(0,101%,0)' },
				],
				options
			),
		] );
	}

	function cleanupOverlay() {
		if ( activeOverlay && activeOverlay.parentNode ) {
			activeOverlay.parentNode.removeChild( activeOverlay );
		}
		activeOverlay = null;
		busy = false;
		document.body.classList.remove( 'crlt-locked' );
		document.documentElement.classList.remove( ACTIVE_CLASS, 'crlt-arriving' );
	}

	function storeArrival( config ) {
		try {
			sessionStorage.setItem(
				ARRIVAL_KEY,
				JSON.stringify( {
					timestamp: Date.now(),
					config,
				} )
			);
		} catch ( error ) {
			// Navigation still proceeds when session storage is unavailable.
		}
	}

	async function playReducedTransition( config, destination, sameOrigin ) {
		busy = true;
		const overlay = createOverlay( config );
		overlay.classList.add( 'crlt-overlay--reduced' );
		requestAnimationFrame( () => overlay.classList.add( 'crlt-overlay--visible' ) );
		await wait( 210 );
		if ( sameOrigin && config.destinationReveal ) {
			storeArrival( config );
		}
		window.location.assign( destination.href );
	}

	async function playOutgoing( config, destination, sameOrigin ) {
		busy = true;
		document.documentElement.classList.add( ACTIVE_CLASS );
		document.body.classList.add( 'crlt-locked' );

		if ( prefersReducedMotion() ) {
			await playReducedTransition( config, destination, sameOrigin );
			return;
		}

		const overlay = createOverlay( config );
		const layers = config.images.map( ( imageUrl, index ) => {
			const layer = createLayer( config, imageUrl, index );
			overlay.appendChild( layer );
			return layer;
		} );

		const animations = layers.map( ( layer, index ) => animateLayerIn( layer, config, config.staggerMs * index ) );
		await Promise.all( animations );

		const lastLayer = layers[ layers.length - 1 ];
		layers.slice( 0, -1 ).forEach( ( layer ) => {
			layer.style.opacity = '0';
		} );
		setLayerCovered( lastLayer );
		await wait( config.holdMs );

		if ( sameOrigin && config.destinationReveal ) {
			storeArrival( config );
		}

		window.location.assign( destination.href );
	}

	function isEditor() {
		return document.body.classList.contains( 'elementor-editor-active' ) || document.documentElement.classList.contains( 'elementor-html' );
	}

	function shouldIgnoreClick( event, anchor, destination ) {
		if ( busy || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return true;
		}
		if ( isEditor() || anchor.hasAttribute( 'download' ) || ( anchor.target || '' ).toLowerCase() === '_blank' ) {
			return true;
		}
		if ( ! LINK_PROTOCOLS.has( destination.protocol ) || destination.href === window.location.href ) {
			return true;
		}
		if ( destination.origin === window.location.origin && destination.pathname === window.location.pathname && destination.search === window.location.search && destination.hash ) {
			return true;
		}
		return false;
	}

	function handleClick( event ) {
		const anchor = event.target instanceof Element ? event.target.closest( 'a[href]' ) : null;
		if ( ! anchor ) {
			return;
		}

		const host = anchor.closest( '.crlt-enabled[data-crlt]' );
		if ( ! host ) {
			return;
		}

		let destination;
		try {
			destination = new URL( anchor.href, window.location.href );
		} catch ( error ) {
			return;
		}

		if ( shouldIgnoreClick( event, anchor, destination ) ) {
			return;
		}

		const config = parseConfig( host );
		if ( ! config || config.images.length < 2 ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();
		playOutgoing( config, destination, destination.origin === window.location.origin ).catch( () => window.location.assign( destination.href ) );
	}

	async function playArrivalIfNeeded() {
		let payload = null;
		try {
			payload = JSON.parse( sessionStorage.getItem( ARRIVAL_KEY ) || 'null' );
			sessionStorage.removeItem( ARRIVAL_KEY );
		} catch ( error ) {
			payload = null;
		}

		if ( ! payload || ! payload.timestamp || Date.now() - payload.timestamp > 15000 || ! payload.config ) {
			document.documentElement.classList.remove( 'crlt-arriving' );
			return;
		}

		const config = normaliseConfig( payload.config );
		if ( ! config.images.length ) {
			document.documentElement.classList.remove( 'crlt-arriving' );
			return;
		}

		if ( prefersReducedMotion() ) {
			document.documentElement.classList.remove( 'crlt-arriving' );
			return;
		}

		busy = true;
		document.body.classList.add( 'crlt-locked' );
		const overlay = createOverlay( config );
		const layer = createLayer( config, config.images[ config.images.length - 1 ], 0 );
		overlay.appendChild( layer );
		setLayerCovered( layer );
		document.documentElement.classList.remove( 'crlt-arriving' );

		await wait( 70 );
		await animateLayerOut( layer );
		await wait( 45 );
		cleanupOverlay();
	}

	function init() {
		document.addEventListener( 'click', handleClick, true );
		if ( 'requestIdleCallback' in window ) {
			window.requestIdleCallback( preloadImages, { timeout: 1200 } );
		} else {
			window.setTimeout( preloadImages, 300 );
		}
		playArrivalIfNeeded();
	}

	window.addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) {
			cleanupOverlay();
		}
	} );

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init, { once: true } );
	} else {
		init();
	}
}() );

