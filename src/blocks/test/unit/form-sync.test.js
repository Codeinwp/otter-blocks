import { act, createElement } from 'react';
import { createRoot } from 'react-dom/client';
import Edit from '../../blocks/form/edit.js';

jest.mock( 'uuid', () => ({ v4: () => 'mocked-uuid' }) );
jest.mock( 'object-hash', () => () => 'hash' );
jest.mock( '@wordpress/i18n', () => ({ __: text => text, sprintf: text => text }) );
jest.mock( '@wordpress/api', () => ({ __esModule: true, default: { loadPromise: { then: () => {} }}}), { virtual: true });
jest.mock( '@wordpress/api-fetch', () => ({ __esModule: true, default: () => new Promise( () => {}) }), { virtual: true });
jest.mock( '@wordpress/icons', () => ({ Icon: () => null }) );
jest.mock( '@wordpress/blocks', () => ({ createBlock: () => ({}), parse: () => [] }) );
jest.mock( '@wordpress/compose', () => ({ useRefEffect: () => {} }) );
jest.mock( '@wordpress/data', () => {
	const innerBlocks = [{ name: 'themeisle-blocks/form-nonce', clientId: '2', attributes: {}, innerBlocks: [] }];
	const stores = {
		'core/block-editor': {
			getBlock: () => ({ innerBlocks }),
			getBlocks: () => innerBlocks,
			getBlockOrder: () => [],
			getBlockParents: () => [],
			getBlockParentsByBlockName: () => [],
			getSelectedBlockClientId: () => ''
		},
		'core/blocks': {
			getBlockVariations: () => [],
			getBlockType: () => undefined,
			getDefaultBlockVariation: () => undefined
		},
		'themeisle-gutenberg/data': { getView: () => 'Desktop' }
	};
	const select = store => stores[ store ];
	return {
		select,
		dispatch: () => ({ updateBlockAttributes: () => {} }),
		useSelect: callback => callback( select ),
		useDispatch: () => ({ insertBlock: () => {}, removeBlock: () => {}, createNotice: () => {} })
	};
});
jest.mock( '@wordpress/block-editor', () => ({
	__experimentalBlockVariationPicker: () => null,
	BlockControls: () => null,
	InnerBlocks: () => null,
	RichText: () => null,
	useBlockProps: props => props
}) );
jest.mock( '@wordpress/components', () => ({ Button: () => null, Notice: () => null, ToolbarButton: () => null, ToolbarGroup: () => null }) );
jest.mock( '../../blocks/form/inspector.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../blocks/form/placeholder.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../components/prompt', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../helpers/prompt', () => ({}) );
jest.mock( '../../helpers/icons', () => ({}) );
jest.mock( '../../helpers/defered-wp-options-save', () => ({ __esModule: true, default: class {} }) );

describe( 'Form sync with Global Defaults', () => {
	const name = 'themeisle-blocks/form';
	const own = {
		submitColor: '#111111',
		submitBackgroundColor: '#111112',
		submitColorHover: '#111113',
		submitBackgroundColorHover: '#111114'
	};
	let container;
	let root;

	const preview = async( attributes, defaults = {}) => {
		window.themeisleGutenberg.globalDefaults = { [ name ]: defaults };
		await act( async() => root.render( createElement( Edit, { name, clientId: '1', isSelected: true, setAttributes: () => {}, attributes: { id: 'form', optionName: 'form', ...attributes }}) ) );
		return container.querySelector( 'style' ).textContent.replace( /\s+/g, ' ' );
	};

	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		window.themeisleGutenberg = { blockIDs: [], globalDefaults: {}};
		container = document.createElement( 'div' );
		root = createRoot( container );
	});

	afterEach( async() => {
		await act( async() => root.unmount() );
		delete global.IS_REACT_ACT_ENVIRONMENT;
		delete window.themeisleGutenberg;
	});

	it( 'previews the own button colors until global ones exist', async() => {
		const attributes = { ...own, isSynced: Object.keys( own ) };

		const withoutGlobal = await preview( attributes );
		expect( withoutGlobal ).toContain( ':not(:hover) { color: #111111; background-color: #111112; }' );
		expect( withoutGlobal ).toContain( ':hover { color: #111113; background-color: #111114; }' );

		const withGlobal = await preview( attributes, {
			submitColor: '#222221',
			submitBackgroundColor: '#222222',
			submitColorHover: '#222223',
			submitBackgroundColorHover: '#222224'
		});
		expect( withGlobal ).toContain( ':not(:hover) { color: #222221; background-color: #222222; }' );
		expect( withGlobal ).toContain( ':hover { color: #222223; background-color: #222224; }' );
	});

	it( 'previews the global colors of the success and error messages', async() => {
		const messageColors = () => [ '.o-success', '.o-error' ].map( selector => container.querySelector( selector ).style.color );
		const messages = { submitMessageColor: 'red', submitMessageErrorColor: 'blue' };
		const defaults = { submitMessageColor: 'green', submitMessageErrorColor: 'black' };

		await preview( messages, defaults );
		expect( messageColors() ).toEqual([ 'red', 'blue' ]);

		await preview({ ...messages, isSynced: Object.keys( messages ) }, defaults );
		expect( messageColors() ).toEqual([ 'green', 'black' ]);

		// Without a global color: the own color, then the color of the stylesheet.
		await preview({ ...messages, isSynced: Object.keys( messages ) });
		expect( messageColors() ).toEqual([ 'red', 'blue' ]);

		await preview({ isSynced: Object.keys( messages ) });
		expect( messageColors() ).toEqual([ '', '' ]);
	});
});
