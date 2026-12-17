import { select, subscribe } from '@wordpress/data';
import { onDeselect } from '../../../css/inject-css';

jest.mock( '@wordpress/data', () => ({ select: jest.fn(), subscribe: jest.fn() }) );
jest.mock( '@wordpress/blocks', () => ({ parse: jest.fn() }) );

it( 'restores saved child combinators in nested block previews', () => {
	const css = '.ticss-saved > p { color: red; } .ticss-saved::before { content: "Tom & Jerry"; }';
	const block = {
		name: 'core/group',
		attributes: { hasCustomCSS: true, customCSS: css.replace( /&/g, '&amp;' ).replace( />/g, '&gt;' ) },
		innerBlocks: []
	};
	select.mockImplementation( store => 'core/block-editor' === store ? {
		getBlocks: () => [
			{ name: 'core/group', attributes: {}, innerBlocks: [ block ] },
			{ ...block, attributes: { hasCustomCSS: true, customCSS: css }}
		]
	} : {
		getEntityRecords: () => []
	} );

	onDeselect();

	const style = document.head.querySelector( '#o-css-editor-styles' );
	try {
		expect( style.textContent ).toBe( `${ css }\n${ css }\n` );
	} finally {
		style.remove();
	}
});

it( 'preserves explicitly encoded literal entities in the preview', () => {
	const css = '.ticss-literal::after { content: "&gt; &amp; &lt; <"; }';
	select.mockImplementation( store => 'core/block-editor' === store ? {
		getBlocks: () => [{
			name: 'core/group',
			attributes: { hasCustomCSS: true, customCSS: encodeURIComponent( css ), customCSSEncoding: 'uri' },
			innerBlocks: []
		}]
	} : { getEntityRecords: () => [] } );
	onDeselect();
	const style = document.head.querySelector( '#o-css-editor-styles' );
	try {
		expect( style.textContent ).toBe( `${ css.replace( /</g, '\\3c ' ) }\n` );
	} finally {
		style.remove();
	}
});

it( 'adds custom CSS to the editor canvas and again after the canvas reloads', () => {
	const css = '.ticss-canvas p { color: red; }';
	const canvas = document.createElement( 'iframe' );
	canvas.setAttribute( 'name', 'editor-canvas' );
	document.body.appendChild( canvas );
	select.mockImplementation( store => 'core/block-editor' === store ? {
		getBlocks: () => [{ name: 'core/group', attributes: { hasCustomCSS: true, customCSS: css }, innerBlocks: [] }]
	} : {
		getEntityRecords: () => []
	} );

	try {
		onDeselect();
		const getStyle = () => canvas.contentDocument.head.querySelector( '#o-css-editor-styles' );
		expect( getStyle().textContent ).toBe( `${ css }\n` );

		getStyle().remove();
		canvas.dispatchEvent( new Event( 'load' ) );
		expect( getStyle().textContent ).toBe( `${ css }\n` );
		expect( document.head.querySelector( '#o-css-editor-styles' ) ).toBeNull();
	} finally {
		canvas.remove();
	}
});

it( 'adds custom CSS to a canvas that replaces the previous one while the blocks stay the same', () => {
	jest.useFakeTimers();
	const css = '.ticss-remount p { color: red; }';
	const blocks = [{ name: 'core/group', attributes: { hasCustomCSS: true, customCSS: css }, innerBlocks: [] }];
	select.mockImplementation( store => ({
		'core/block-editor': { getBlocks: () => blocks, isTyping: () => false },
		'core/editor': { getDeviceType: () => 'Desktop' }
	})[ store ] ?? { getEntityRecords: () => [] } );
	const runSubscription = () => {
		subscribe.mock.calls[ 0 ][ 0 ]();
		jest.runOnlyPendingTimers();
	};
	const addCanvas = () => {
		const canvas = document.createElement( 'iframe' );
		canvas.setAttribute( 'name', 'editor-canvas' );
		document.body.appendChild( canvas );
		return canvas;
	};
	const getStyle = canvas => canvas.contentDocument.head.querySelector( '#o-css-editor-styles' );
	let canvas = addCanvas();

	try {
		runSubscription();
		expect( getStyle( canvas ).textContent ).toBe( `${ css }\n` );

		canvas.remove();
		runSubscription();
		expect( document.head.querySelector( '#o-css-editor-styles' ) ).toBeNull();

		canvas = addCanvas();
		runSubscription();
		expect( getStyle( canvas )?.textContent ).toBe( `${ css }\n` );
	} finally {
		canvas.remove();
		jest.useRealTimers();
	}
});
