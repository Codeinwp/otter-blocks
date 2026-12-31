import { select, subscribe } from '@wordpress/data';
import { parse } from '@wordpress/blocks';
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

const addCanvas = () => {
	const canvas = document.createElement( 'iframe' );
	canvas.setAttribute( 'name', 'editor-canvas' );
	document.body.appendChild( canvas );
	return canvas;
};

const getCanvasStyle = canvas => canvas.contentDocument.head.querySelector( '#o-css-editor-styles' )?.textContent;

const mockEditor = editor => select.mockImplementation( store => ({
	'core/block-editor': { getBlocks: () => editor.blocks, isTyping: () => false },
	'core/editor': { getDeviceType: () => editor.deviceType },
	core: { getEntityRecords: () => editor.reusableBlocks }
})[ store ] );

const runSubscription = ( wait = 300 ) => {
	subscribe.mock.calls[ 0 ][ 0 ]();
	jest.advanceTimersByTime( wait );
};

const syncedPatternCSS = '.ticss-synced p { color: blue; }';
const syncedPatternRecords = [{ id: 7, content: { raw: '<!-- wp:paragraph /-->' }}];

describe( 'editor style subscription', () => {
	let canvas;

	beforeEach( () => {
		jest.useFakeTimers();
		parse.mockReturnValue([{ name: 'core/paragraph', attributes: { hasCustomCSS: true, customCSS: syncedPatternCSS }, innerBlocks: [] }]);
		canvas = addCanvas();
	});

	afterEach( () => {
		canvas.remove();
		parse.mockReset();
		jest.useRealTimers();
	});

	it( 'adds custom CSS to a canvas that replaces the previous one while the blocks stay the same', () => {
		const css = '.ticss-remount p { color: red; }';
		mockEditor({ blocks: [{ name: 'core/group', attributes: { hasCustomCSS: true, customCSS: css }, innerBlocks: [] }], deviceType: 'Desktop', reusableBlocks: [] });

		runSubscription();
		expect( getCanvasStyle( canvas ) ).toBe( `${ css }\n` );

		canvas.remove();
		runSubscription();
		expect( document.head.querySelector( '#o-css-editor-styles' ) ).toBeNull();

		canvas = addCanvas();
		runSubscription();
		expect( getCanvasStyle( canvas ) ).toBe( `${ css }\n` );
	});

	it( 'adds synced pattern CSS once the pattern records load while the blocks stay the same', () => {
		const editor = { blocks: [{ name: 'core/block', attributes: { ref: 7 }, innerBlocks: [] }], deviceType: 'Desktop', reusableBlocks: null };
		mockEditor( editor );

		runSubscription();
		editor.reusableBlocks = syncedPatternRecords;
		runSubscription();

		expect( getCanvasStyle( canvas ) ).toBe( `${ syncedPatternCSS }\n` );
	});

	it( 'keeps a newer style when a delayed device preview injection runs', () => {
		const css = '.ticss-device p { color: green; }';
		const editor = {
			blocks: [
				{ name: 'core/group', attributes: { hasCustomCSS: true, customCSS: css }, innerBlocks: [] },
				{ name: 'core/block', attributes: { ref: 7 }, innerBlocks: [] }
			],
			deviceType: 'Desktop',
			reusableBlocks: null
		};
		mockEditor( editor );
		runSubscription();

		editor.deviceType = 'Mobile';
		runSubscription();
		editor.reusableBlocks = syncedPatternRecords;
		runSubscription();
		jest.advanceTimersByTime( 500 );

		expect( getCanvasStyle( canvas ) ).toBe( `${ css }\n${ syncedPatternCSS }\n` );
	});
});
