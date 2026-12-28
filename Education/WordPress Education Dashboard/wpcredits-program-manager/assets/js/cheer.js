/**
 * Confetti on the Student Report Card (owner, 14 December 2026): the `wpcpm/cheer` Interactivity API store.
 *
 * Three moments. Clicking the current step's dot on the climb shows the wapuu standing on it for three
 * seconds. Clicking the flag throws a little confetti above it. And the first time a graduate
 * opens their own card after their status becomes Graduated (the server prints that marker once for each
 * enrollment), confetti fills the window. The confetti draws on one canvas laid over the window only while a piece
 * is in the air; it takes no pointer and screen readers never meet it, as they never meet the wapuu. With less motion
 * asked for, there is no confetti and the wapuu comes and goes without moving. The colours are WordPress.org's
 * illustration palette: Blueberry, Pomegrade, Acid Green, Lemon and Purple.
 */
import { store } from '@wordpress/interactivity';

const COLOURS = [ '#3858e9', '#9fb1ff', '#e26f56', '#33f078', '#fff972', '#7a00df' ];

// Pixels a second, every second.
const GRAVITY = 1100;

// How long the wapuu stays, in milliseconds.
const WAPUU_STAYS = 3000;

// The canvas while pieces are in the air, or null.
let layer = null;

const still = () =>
	!! ( window.matchMedia && window.matchMedia( '(prefers-reduced-motion: reduce)' ).matches );

const between = ( low, high ) => low + Math.random() * ( high - low );

function fit() {
	if ( ! layer ) {
		return;
	}

	layer.ratio = Math.min( window.devicePixelRatio || 1, 2 );
	layer.canvas.width = Math.round( window.innerWidth * layer.ratio );
	layer.canvas.height = Math.round( window.innerHeight * layer.ratio );
}

function open() {
	if ( layer ) {
		return layer;
	}

	const canvas = document.createElement( 'canvas' );

	canvas.className = 'wpcpm-cheer__layer';
	canvas.setAttribute( 'aria-hidden', 'true' );
	Object.assign( canvas.style, {
		position: 'fixed',
		top: '0',
		left: '0',
		width: '100vw',
		height: '100vh',
		pointerEvents: 'none',
		zIndex: '100000',
	} );
	document.body.appendChild( canvas );

	layer = { canvas, context: canvas.getContext( '2d' ), pieces: [], last: 0, ratio: 1, running: false };
	fit();
	window.addEventListener( 'resize', fit );

	return layer;
}

function close() {
	window.removeEventListener( 'resize', fit );
	layer.canvas.remove();
	layer = null;
}

function frame( now ) {
	if ( ! layer ) {
		return;
	}

	const step = layer.last ? Math.min( ( now - layer.last ) / 1000, 0.05 ) : 1 / 60;
	const { context, ratio } = layer;
	const floor = window.innerHeight + 40;

	layer.last = now;
	context.setTransform( 1, 0, 0, 1, 0, 0 );
	context.clearRect( 0, 0, layer.canvas.width, layer.canvas.height );

	layer.pieces = layer.pieces.filter( ( piece ) => {
		const slow = Math.pow( piece.drag, step * 60 );

		piece.age += step;
		piece.vx *= slow;
		piece.vy = Math.min( piece.vy * slow + GRAVITY * step, piece.fall );
		piece.x += ( piece.vx + Math.sin( piece.age * piece.swaySpeed + piece.phase ) * piece.sway ) * step;
		piece.y += piece.vy * step;
		piece.turn += piece.spin * step;
		piece.flip += piece.flipSpeed * step;

		if ( piece.age >= piece.life || piece.y > floor ) {
			return false;
		}

		context.globalAlpha = Math.min( 1, ( piece.life - piece.age ) / 0.5 );
		context.setTransform( ratio, 0, 0, ratio, piece.x * ratio, piece.y * ratio );
		context.rotate( piece.turn );
		context.scale( 1, Math.cos( piece.flip ) );
		context.fillStyle = piece.colour;
		context.fillRect( -piece.width / 2, -piece.height / 2, piece.width, piece.height );

		return true;
	} );

	if ( layer.pieces.length ) {
		window.requestAnimationFrame( frame );
	} else {
		close();
	}
}

/**
 * Throws pieces from a point.
 *
 * @param {Object}   from        Where and how.
 * @param {number}   from.x      Left, in pixels of the window.
 * @param {number}   from.y      Top, in pixels of the window.
 * @param {number}   from.angle  The middle of the throw, in degrees: 0 to the right, -90 straight up.
 * @param {number}   from.spread How wide the throw is, in degrees.
 * @param {number[]} from.speed  The slowest and fastest piece, in pixels a second.
 * @param {number}   from.count  How many pieces.
 * @param {number[]} from.size   The narrowest and widest piece, in pixels.
 * @param {number[]} from.life   The shortest and longest time in the air, in seconds.
 * @param {number}   from.drag   What a piece keeps of its speed each sixtieth of a second, below 1.
 * @param {number}   from.fall   The fastest a piece falls, in pixels a second: paper flutters down.
 * @param {number}   from.width  How far apart the pieces start, across, in pixels.
 */
function throwFrom( from ) {
	const target = open();

	for ( let i = 0; i < from.count; i++ ) {
		const angle = ( ( from.angle + between( -from.spread / 2, from.spread / 2 ) ) * Math.PI ) / 180;
		const speed = between( from.speed[ 0 ], from.speed[ 1 ] );
		const width = between( from.size[ 0 ], from.size[ 1 ] );

		target.pieces.push( {
			x: from.x + between( -( from.width || 0 ) / 2, ( from.width || 0 ) / 2 ),
			y: from.y,
			vx: Math.cos( angle ) * speed,
			vy: Math.sin( angle ) * speed,
			width,
			height: width * between( 0.4, 0.6 ),
			colour: COLOURS[ Math.floor( Math.random() * COLOURS.length ) ],
			turn: between( 0, Math.PI * 2 ),
			spin: between( -6, 6 ),
			flip: between( 0, Math.PI * 2 ),
			flipSpeed: between( 4, 10 ),
			sway: between( 10, 40 ),
			swaySpeed: between( 2, 5 ),
			phase: between( 0, Math.PI * 2 ),
			age: 0,
			life: between( from.life[ 0 ], from.life[ 1 ] ),
			drag: from.drag,
			fall: from.fall * between( 0.8, 1.2 ),
		} );
	}

	if ( ! target.running ) {
		target.running = true;
		window.requestAnimationFrame( frame );
	}
}

/**
 * The little burst above the flag: pieces thrown up from the flag's top, falling back past it.
 *
 * @param {number} x The flag's middle, in pixels of the window.
 * @param {number} y The flag's top, in pixels of the window.
 */
function burst( x, y ) {
	throwFrom( {
		x,
		y,
		angle: -90,
		spread: 70,
		speed: [ 260, 520 ],
		count: 42,
		size: [ 5, 9 ],
		life: [ 1.4, 2.1 ],
		drag: 0.94,
		fall: 110,
		width: 16,
	} );
}

/**
 * The graduate's celebration over the whole window: two cannons from the bottom corners, a shower from the top,
 * then the cannons once more; about six seconds in all.
 */
function celebrate() {
	const wide = window.innerWidth;
	const high = window.innerHeight;
	const power = Math.sqrt( high / 800 );
	const cannons = ( count ) => {
		[
			[ 0, -62 ],
			[ wide, -118 ],
		].forEach( ( [ x, angle ] ) =>
			throwFrom( {
				x,
				y: high + 10,
				angle,
				spread: 34,
				speed: [ 1100 * power, 1900 * power ],
				count,
				size: [ 8, 14 ],
				life: [ 3.6, 5 ],
				drag: 0.965,
				fall: 230,
				width: 0,
			} )
		);
	};

	cannons( 120 );
	window.setTimeout( () => {
		throwFrom( {
			x: wide / 2,
			y: -20,
			angle: 90,
			spread: 40,
			speed: [ 60, 220 ],
			count: Math.min( 220, Math.round( wide / 7 ) ),
			size: [ 7, 12 ],
			life: [ 4, 5.5 ],
			drag: 0.97,
			fall: 200,
			width: wide,
		} );
	}, 500 );
	window.setTimeout( () => cannons( 70 ), 1300 );
}

/**
 * The wapuu on the dot: standing on it with the W on its chest straight above it, and gone after three seconds.
 * Another click while it is there starts the three seconds again.
 *
 * @param {Element} climb The climb's box.
 * @param {Element} dot   The current step's dot.
 */
function cheerOn( climb, dot ) {
	const wapuu = climb.querySelector( '.wpcpm-climb__wapuu' );

	if ( ! wapuu ) {
		return;
	}

	const box = climb.getBoundingClientRect();
	const at = dot.getBoundingClientRect();
	const x = Math.round( at.left + at.width / 2 - box.left );

	wapuu.style.setProperty( '--wpcpm-wapuu-x', `${ x }px` );
	wapuu.style.setProperty( '--wpcpm-wapuu-y', `${ Math.round( at.top + at.height / 2 - box.top ) }px` );
	window.clearTimeout( wapuu.wpcpmLeaves );
	window.clearTimeout( wapuu.wpcpmGone );
	wapuu.classList.remove( 'wpcpm-climb__wapuu--in', 'wpcpm-climb__wapuu--out' );
	wapuu.hidden = false;

	wapuu.classList.add( 'wpcpm-climb__wapuu--in' );
	wapuu.wpcpmLeaves = window.setTimeout( () => {
		wapuu.classList.add( 'wpcpm-climb__wapuu--out' );
		wapuu.wpcpmGone = window.setTimeout(
			() => {
				wapuu.hidden = true;
				wapuu.classList.remove( 'wpcpm-climb__wapuu--in', 'wpcpm-climb__wapuu--out' );
			},
			still() ? 0 : 240
		);
	}, WAPUU_STAYS );
}

store( 'wpcpm/cheer', {
	actions: {
		tap( event ) {
			const target = event && event.target instanceof Element ? event.target : null;
			const goal = target ? target.closest( '.wpcpm-climb__goal' ) : null;
			const dot = target && ! goal ? target.closest( '.wpcpm-climb__node--current' ) : null;

			if ( dot ) {
				cheerOn( dot.closest( '.wpcpm-climb' ), dot.querySelector( 'circle:not(.wpcpm-climb__pulse)' ) || dot );
				return;
			}

			if ( ! goal || still() ) {
				return;
			}

			const flag = goal.querySelector( '.wpcpm-climb__flag' ) || goal;
			const box = flag.getBoundingClientRect();

			burst( box.left + box.width / 2, box.top );
		},
	},
	callbacks: {
		graduated() {
			if ( still() ) {
				return;
			}

			window.setTimeout( celebrate, 400 );
		},
	},
} );
