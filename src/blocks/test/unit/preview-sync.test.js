import { act, createElement } from 'react';
import { createRoot } from 'react-dom/client';
import Section from '../../blocks/section/columns/edit.js';
import Icon from '../../blocks/font-awesome-icons/edit.js';

let mockDevice = 'Desktop';

jest.mock( 'uuid', () => ({ v4: () => 'mocked-uuid' }) );
jest.mock( '@wordpress/i18n', () => ({ __: text => text }) );
jest.mock( '@wordpress/html-entities', () => ({ decodeEntities: text => text }) );
jest.mock( '@wordpress/blocks', () => ({ createBlock: () => ({}), parse: () => [] }) );
jest.mock( '@wordpress/compose', () => ({ useRefEffect: () => {}, useViewportMatch: () => true }) );
jest.mock( '@wordpress/data', () => {
	const store = {
		getBlock: () => ({ innerBlocks: [{ clientId: '2' }] }),
		getBlockParents: () => [],
		getBlockVariations: () => [],
		getBlockType: () => undefined,
		getDefaultBlockVariation: () => undefined,
		getDeviceType: () => mockDevice,
		getSelectedBlockClientId: () => ''
	};
	return {
		select: () => store,
		dispatch: () => ({ updateBlockAttributes: () => {} }),
		useSelect: callback => callback( () => store ),
		useDispatch: () => ({ insertBlock: () => {}, removeBlock: () => {}, updateBlockAttributes: () => {} })
	};
});
jest.mock( '@wordpress/block-editor', () => ({
	__experimentalBlockVariationPicker: () => null,
	InnerBlocks: () => null,
	useBlockProps: props => props
}) );
jest.mock( '../../helpers/icons.js', () => ({}) );
jest.mock( '../../helpers/themeisle-icons', () => ({ __esModule: true, default: { icons: {}}}) );
jest.mock( '../../blocks/section/columns/controls.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../blocks/section/columns/inspector.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../blocks/section/components/separators/index.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../blocks/font-awesome-icons/controls.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../blocks/font-awesome-icons/inspector.js', () => ({ __esModule: true, default: () => null }) );

describe( 'Editor preview of a synced block without an own value', () => {
	let container;
	let root;

	const preview = async( component, name, attributes, defaults ) => {
		window.themeisleGutenberg.globalDefaults = { [ name ]: defaults };
		await act( async() => root.render( createElement( component, { name, clientId: '1', setAttributes: () => {}, attributes: { id: 'block', ...attributes }}) ) );
		return container.querySelector( '#block' );
	};

	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		window.themeisleGutenberg = { blockIDs: [], globalDefaults: {}};
		mockDevice = 'Desktop';
		container = document.createElement( 'div' );
		root = createRoot( container );
	});

	afterEach( async() => {
		await act( async() => root.unmount() );
		delete global.IS_REACT_ACT_ENVIRONMENT;
		delete window.themeisleGutenberg;
	});

	it( 'shows the global width of the Section', async() => {
		const maxWidth = async( attributes ) => ( await preview( Section, 'themeisle-blocks/advanced-columns', { columns: 1, columnsHTMLTag: 'div', ...attributes }, { columnsWidth: '700px' }) )
			.querySelector( '.innerblocks-wrap' ).style.maxWidth;

		expect( await maxWidth({ isSynced: [ 'columnsWidth' ] }) ).toBe( '700px' );
		expect( await maxWidth({}) ).toBe( '' );
	});

	it( 'shows the global padding and font size of the Icon', async() => {
		const name = 'themeisle-blocks/font-awesome-icons';
		const defaults = { padding: { top: '1px', right: '2px', bottom: '3px', left: '4px' }, fontSize: '40px' };
		const value = ( element, property ) => element.style.getPropertyValue( property );

		const synced = await preview( Icon, name, { isSynced: [ 'padding', 'fontSize' ] }, defaults );
		expect( value( synced, '--padding' ) ).toBe( '1px 2px 3px 4px' );
		expect( value( synced, '--font-size' ) ).toBe( '40px' );

		const own = await preview( Icon, name, {}, defaults );
		expect( value( own, '--padding' ) ).not.toContain( '1px' );
		expect( value( own, '--font-size' ) ).not.toContain( '40px' );
	});
});
