import { act, createElement } from 'react';
import { createRoot } from 'react-dom/client';
import Edit from '../../blocks/tabs/group/edit.js';

jest.mock( 'uuid', () => ({ v4: () => 'mocked-uuid' }) );
jest.mock( '@wordpress/i18n', () => ({ __: text => text, sprintf: text => text }) );
jest.mock( '@wordpress/blocks', () => ({ createBlock: () => ({}), parse: () => [] }) );
jest.mock( '@wordpress/compose', () => ({ useRefEffect: () => {} }) );
jest.mock( '@wordpress/data', () => {
	const store = { getBlock: () => ({ innerBlocks: [] }), getBlockParents: () => [], getSelectedBlockClientId: () => '' };
	return {
		select: () => store,
		dispatch: () => ({ updateBlockAttributes: () => {} }),
		useSelect: callback => callback( () => store ),
		useDispatch: () => ({})
	};
});
jest.mock( '@wordpress/block-editor', () => ({
	InnerBlocks: () => null,
	RichText: () => null,
	useBlockProps: props => props
}) );
jest.mock( '../../blocks/tabs/group/inspector.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../blocks/tabs/group/controls.js', () => ({ __esModule: true, default: () => null }) );
jest.mock( '../../components/block-appender-button', () => ({ __esModule: true, default: () => null }) );

describe( 'Tabs sync with Global Defaults', () => {
	const name = 'themeisle-blocks/tabs';
	let container;
	let root;

	const previewFontSize = async( attributes, defaults = {}) => {
		window.themeisleGutenberg.globalDefaults = { [ name ]: defaults };
		await act( async() => root.render( createElement( Edit, { name, clientId: '1', setAttributes: () => {}, attributes: { id: 'tabs', ...attributes }}) ) );
		return container.querySelector( '#tabs' ).style.getPropertyValue( '--font-size' );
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

	it( 'previews the own title font size until a global one exists', async() => {
		const attributes = { isSynced: [ 'titleFontSize' ], titleFontSize: '11px' };

		expect( await previewFontSize( attributes ) ).toBe( '11px' );
		expect( await previewFontSize( attributes, { titleFontSize: '22px' }) ).toBe( '22px' );
		expect( await previewFontSize({ titleFontSize: '11px' }, { titleFontSize: '22px' }) ).toBe( '11px' );
	});
});
