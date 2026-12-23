import { act, createElement } from 'react';
import { createRoot } from 'react-dom/client';
import Edit from '../../blocks/button-group/button/edit.js';
import Inspector from '../../blocks/button-group/button/inspector.js';

let mockShowInspector = false;

jest.mock( 'uuid', () => ({ v4: () => 'mocked-uuid' }) );
jest.mock( '@wordpress/i18n', () => ({ __: text => text }) );
jest.mock( '@wordpress/blocks', () => ({ parse: () => [] }) );
jest.mock( '@wordpress/compose', () => ({ useRefEffect: () => {} }) );
jest.mock( '@wordpress/data', () => ({
	select: () => ({ getBlock: () => undefined, getBlockParents: () => [], getSelectedBlockClientId: () => '' }),
	dispatch: () => ({ updateBlockAttributes: () => {} }),
	useSelect: () => undefined
}) );
jest.mock( '@wordpress/block-editor', () => ({
	__experimentalColorGradientControl: () => null,
	InspectorControls: ({ children }) => mockShowInspector ? children : null,
	RichText: () => null,
	useBlockProps: props => props
}) );
jest.mock( '@wordpress/components', () => {
	const Wrapper = ({ children }) => children ?? null;
	return {
		BaseControl: Wrapper,
		Disabled: Wrapper,
		PanelBody: Wrapper,
		RangeControl: () => null,
		SelectControl: () => null,
		TextControl: () => null,
		ToggleControl: () => null,
		__experimentalBoxControl: () => null
	};
});
jest.mock( '../../blocks/button-group/button/controls.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../components/control-panel-control/index.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../components/icon-picker-control/index.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../helpers/themeisle-icons', () => ({ __esModule: true, default: { icons: {}}}) );
jest.mock( '../../components/index.js', () => ({
	ColorDropdownControl: () => null,
	InspectorHeader: ({ onChange }) => <button onClick={ () => onChange( 'style' ) }>Style</button>,
	ToogleGroupControl: () => null,
	SyncControlDropdown: ({ isSynced = [], options, setAttributes }) => options.map( ({ label, value }) => (
		<button key={ value } onClick={ () => setAttributes({ isSynced: isSynced.includes( value ) ? isSynced.filter( x => x !== value ) : [ ...isSynced, value ] }) }>{ `Sync ${ label }` }</button>
	) )
}) );

describe( 'Button sync with Global Defaults', () => {
	const name = 'themeisle-blocks/button';
	const shadow = {
		boxShadow: true,
		boxShadowColorOpacity: 50,
		boxShadowBlur: 5,
		boxShadowSpread: 1,
		boxShadowHorizontal: 9,
		boxShadowVertical: 0,
		hoverBoxShadowColorOpacity: 50,
		hoverBoxShadowBlur: 5,
		hoverBoxShadowSpread: 1,
		hoverBoxShadowHorizontal: 8,
		hoverBoxShadowVertical: 0
	};
	let container;
	let root;

	const render = async( component, props ) => {
		await act( async() => root.render( createElement( component, { name, clientId: '1', setAttributes: () => {}, ...props }) ) );
	};

	const click = async( text ) => {
		const button = [ ...container.querySelectorAll( 'button' ) ].find( el => text === el.textContent );
		await act( async() => button.click() );
	};

	const preview = async( attributes, defaults = {}) => {
		window.themeisleGutenberg.globalDefaults = { [ name ]: defaults };
		await render( Edit, { attributes: { id: 'btn', iconType: 'none', ...attributes }});
		return container.querySelector( 'style' ).textContent;
	};

	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		window.themeisleGutenberg = { blockIDs: [], globalDefaults: {}};
		jest.spyOn( window, 'postMessage' ).mockImplementation( () => {}); // The saved tab state is not needed here.
		mockShowInspector = false;
		container = document.createElement( 'div' );
		root = createRoot( container );
	});

	afterEach( async() => {
		await act( async() => root.unmount() );
		delete global.IS_REACT_ACT_ENVIRONMENT;
		delete window.themeisleGutenberg;
		window.postMessage.mockRestore();
	});

	it.each([
		[ 'Sync Shadow', [ 'boxShadow', 'boxShadowColor' ]],
		[ 'Sync Shadow Hover', [ 'hoverBoxShadowColor' ]]
	])( '%s works on a button without synced settings', async( option, keys ) => {
		const setAttributes = jest.fn();
		mockShowInspector = true;
		await render( Inspector, { attributes: { id: 'btn' }, setAttributes });
		await click( 'Style' );
		await click( option );

		expect( setAttributes ).toHaveBeenCalledWith({ isSynced: expect.arrayContaining( keys ) });
	});

	it.each([
		[ 'Sync Border Width', [ 'color' ], [ 'color', 'borderSize' ]],
		[ 'Sync Border Radius', [ 'color' ], [ 'color', 'borderRadius' ]],
		[ 'Sync Border Width', [ 'color', 'borderSize' ], [ 'color' ]],
		[ 'Sync Shadow Hover', [ 'hoverBoxShadowColor', 'hoverBoxShadowBlur', 'borderSize' ], [ 'borderSize' ]]
	])( '%s changes the saved settings from %j to %j', async( option, isSynced, expected ) => {
		const setAttributes = jest.fn();
		mockShowInspector = true;

		// The Colors dropdown changes the attributes after the first render.
		await render( Inspector, { attributes: { id: 'btn' }, setAttributes });
		await render( Inspector, { attributes: { id: 'btn', isSynced }, setAttributes });
		await click( 'Style' );
		await click( option );

		expect( setAttributes ).toHaveBeenCalledTimes( 1 );
		expect( setAttributes ).toHaveBeenCalledWith({ isSynced: expected });
	});

	it( 'previews the own gradient until a global background exists', async() => {
		const attributes = {
			isSynced: [ 'background', 'hoverBackground' ],
			backgroundGradient: 'linear-gradient(red,blue)',
			hoverBackgroundGradient: 'linear-gradient(blue,red)'
		};

		const own = await preview( attributes );
		expect( own ).toContain( 'background: linear-gradient(red,blue);' );
		expect( own ).toContain( 'background: linear-gradient(blue,red);' );

		const synced = await preview( attributes, { background: '#222222', hoverBackground: '#333333' });
		expect( synced ).toContain( 'background: #222222;' );
		expect( synced ).toContain( 'background: #333333;' );
		expect( synced ).not.toContain( 'linear-gradient' );
	});

	it( 'previews the own shadow until a global shadow exists', async() => {
		const attributes = { ...shadow, isSynced: Object.keys( shadow ) };

		const own = await preview( attributes );
		expect( own ).toContain( 'box-shadow: 9px 0px 5px 1px' );
		expect( own ).toContain( 'box-shadow: 8px 0px 5px 1px' );

		const synced = await preview( attributes, { ...shadow, boxShadowHorizontal: 7, hoverBoxShadowHorizontal: 6 });
		expect( synced ).toContain( 'box-shadow: 7px 0px 5px 1px' );
		expect( synced ).toContain( 'box-shadow: 6px 0px 5px 1px' );

		expect( await preview( attributes, { ...shadow, boxShadowBlur: 0 }) ).toContain( 'box-shadow: 9px 0px 0px 1px' );
	});
});
