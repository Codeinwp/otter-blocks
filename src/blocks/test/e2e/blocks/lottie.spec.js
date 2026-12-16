/**
 * WordPress dependencies
 */
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import fs from 'fs';
import os from 'os';
import path from 'path';

/**
 * Lottie animation whose position property carries an After Effects expression.
 *
 * @param {string} route Name the expression records when it runs.
 * @return {string} Animation JSON.
 */
const animationWithExpression = ( route ) => JSON.stringify({
	v: '5.7.4',
	fr: 30,
	ip: 0,
	op: 60,
	w: 100,
	h: 100,
	nm: route,
	ddd: 0,
	assets: [],
	layers: [{
		ddd: 0,
		ind: 1,
		ty: 4,
		nm: route,
		sr: 1,
		ks: {
			o: { a: 0, k: 100 },
			r: { a: 0, k: 0 },
			p: { a: 0, k: [ 50, 50, 0 ], x: `var $bm_rt; $bm_rt = [ 50, 50, 0 ]; self.otterLottieExpressions = ( self.otterLottieExpressions || [] ).concat( '${ route }' );` },
			a: { a: 0, k: [ 0, 0, 0 ] },
			s: { a: 0, k: [ 100, 100, 100 ] }
		},
		ao: 0,
		shapes: [
			{ ty: 'rc', d: 1, s: { a: 0, k: [ 100, 100 ] }, p: { a: 0, k: [ 0, 0 ] }, r: { a: 0, k: 0 }},
			{ ty: 'fl', c: { a: 0, k: [ 1, 0, 0, 1 ] }, o: { a: 0, k: 100 }, r: 1, nm: 'fill' }
		],
		ip: 0,
		op: 60,
		st: 0,
		bm: 0
	}],
	markers: []
});

const attr = ( value ) => value.replace( /&/g, '&amp;' ).replace( /"/g, '&quot;' );

/**
 * Whether each element has drawn its animation.
 *
 * @param {import('@playwright/test').Page} page      Page.
 * @param {string[]}                        selectors Element selectors.
 * @return {Promise<boolean[]>} Drawn state per selector.
 */
const getRendered = ( page, selectors ) => page.evaluate( ( list ) => list.map( ( selector ) => {
	const element = document.querySelector( selector );

	return Boolean( element && ( element.shadowRoot || element ).querySelector( 'svg g, canvas' ) );
}), selectors );

/**
 * Upload an animation with an expression, publish a post that uses it, run the checks, then remove both.
 *
 * @param {import('@wordpress/e2e-test-utils-playwright').RequestUtils} requestUtils Request utils.
 * @param {string}                                                      route        Name the expression records when it runs.
 * @param {(url: string) => string}                                     getContent   Post content for the uploaded animation URL.
 * @param {(post: {id: number}, url: string) => Promise<void>}          run          Checks against the published post.
 * @return {Promise<void>}
 */
const withAnimationPost = async( requestUtils, route, getContent, run ) => {
	const directory = fs.mkdtempSync( path.join( os.tmpdir(), 'otter-lottie-' ) );
	const file = path.join( directory, `otter-lottie-${ route }.json` );
	let media;
	let post;

	try {
		fs.writeFileSync( file, animationWithExpression( route ) );
		media = await requestUtils.uploadMedia( file );

		post = await requestUtils.createPost({
			title: `Lottie ${ route } ${ Date.now() }`,
			status: 'publish',
			content: getContent( media.source_url )
		});

		await run( post, media.source_url );
	} finally {
		if ( post ) {
			await requestUtils.rest({
				method: 'DELETE',
				path: `/wp/v2/posts/${ post.id }`,
				params: { force: true }
			});
		}

		if ( media ) {
			await requestUtils.deleteMedia( media.id );
		}

		fs.rmSync( directory, { recursive: true, force: true });
	}
};

test( 'rejects inline animation data and never evaluates expressions', async({ page, requestUtils }) => {
	const markup = ( url ) => [
		`<lottie-player src="${ attr( animationWithExpression( 'lottie-player' ) ) }" autoplay loop></lottie-player>`,
		`<div class="lottie" data-bm-path="${ attr( 'data:application/json,' + animationWithExpression( 'lottie-web' ) ) }"></div>`,
		`<dotlottie-player id="dotlottie-data-src" class="wp-block-themeisle-blocks-lottie" data-src="${ attr( animationWithExpression( 'dotlottie-player' ) ) }" autoplay loop></dotlottie-player>`,
		`<dotlottie-player id="dotlottie-src" src="${ attr( animationWithExpression( 'dotlottie-player-src' ) ) }" autoplay loop></dotlottie-player>`,
		`<dotlottie-player id="dotlottie-url" class="wp-block-themeisle-blocks-lottie" data-src="${ attr( url ) }" autoplay loop></dotlottie-player>`,
		`<dotlottie-player id="dotlottie-relative" class="wp-block-themeisle-blocks-lottie" data-src="${ attr( new URL( url ).pathname ) }" autoplay loop></dotlottie-player>`
	].join( '' );

	await withAnimationPost(
		requestUtils,
		'dotlottie-player-url',
		( url ) => `<!-- wp:themeisle-blocks/lottie {"file":{"url":"https://example.org/a.json"}} /--><!-- wp:html -->${ markup( url ) }<!-- /wp:html -->`,
		async( post ) => {
			await page.goto( `/?p=${ post.id }` );

			// lottie-web loads data-bm-path itself; its expression must stay inert.
			await expect.poll( () => getRendered( page, [ 'div.lottie' ]) ).toEqual([ true ]);

			// Absolute and root-relative data-src still load, and play once on screen.
			for ( const selector of [ '#dotlottie-url', '#dotlottie-relative' ]) {
				await expect.poll( () => getRendered( page, [ selector ]) ).toEqual([ true ]);
				await page.locator( selector ).scrollIntoViewIfNeeded();
				await expect.poll( () => page.evaluate( ( target ) => document.querySelector( target ).getLottie()?.isPaused, selector ) ).toBe( false );
			}

			await expect.poll( () => page.evaluate( () => document.querySelector( 'lottie-player:not(.wp-block-themeisle-blocks-lottie)' ).currentState ) ).toBe( 'error' );

			expect( await getRendered( page, [ 'lottie-player:not(.wp-block-themeisle-blocks-lottie)', '#dotlottie-data-src', '#dotlottie-src' ]) ).toEqual([ false, false, false ]);
			expect( await page.evaluate( () => window.otterLottieExpressions ) ).toBeUndefined();
		}
	);
});

test( 'plays an uploaded animation without evaluating its expressions', async({ page, requestUtils }) => {
	await withAnimationPost(
		requestUtils,
		'lottie-block',
		( url ) => `<!-- wp:themeisle-blocks/lottie ${ JSON.stringify({ file: { url }}) } /-->`,
		async( post, url ) => {
			await page.goto( `/?p=${ post.id }` );

			await expect( page.locator( 'lottie-player.wp-block-themeisle-blocks-lottie' ) ).toHaveAttribute( 'src', url );
			await expect.poll( () => getRendered( page, [ 'lottie-player.wp-block-themeisle-blocks-lottie' ]) ).toEqual([ true ]);
			expect( await page.evaluate( () => window.otterLottieExpressions ) ).toBeUndefined();
		}
	);
});
