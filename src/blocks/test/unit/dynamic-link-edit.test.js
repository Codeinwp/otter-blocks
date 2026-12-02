import { act, createElement } from 'react';
import { createRoot } from 'react-dom/client';
import { useSelect } from '@wordpress/data';
import { toggleFormat } from '@wordpress/rich-text';
import { format, supportedBlocks } from '../../plugins/dynamic-content/link/index.js';

jest.mock( '@wordpress/data', () => ({ useSelect: jest.fn() }) );
jest.mock( '@wordpress/icons', () => ({ link: null }) );
jest.mock( '@wordpress/i18n', () => ({ __: text => text }) );
jest.mock( '@wordpress/block-editor', () => ({
	BlockControls: ({ children }) => children
}) );
jest.mock( '@wordpress/components', () => ({
	Modal: ({ children }) => children,
	ToolbarGroup: ({ children }) => children,
	DropdownMenu: ({ children }) => children({ onClose: jest.fn() }),
	MenuItem: ({ children, onClick }) => <button onClick={ onClick }>{ children }</button>
}) );
jest.mock( '@wordpress/rich-text', () => ({
	registerFormatType: jest.fn(),
	toggleFormat: jest.fn( ( value, settings ) => ({ ...value, settings }) )
}) );
jest.mock( '@wordpress/compose', () => ({
	createHigherOrderComponent: callback => callback
}) );
jest.mock( '@wordpress/hooks', () => ({ addFilter: jest.fn() }) );
jest.mock( '../../plugins/dynamic-content/index.js', () => ({
	OtterDynamicContentSlot: () => null
}) );
jest.mock( '../../plugins/dynamic-content/link/fields.js', () => ({
	__esModule: true,
	default: ({ onChange }) => <button onClick={ onChange }>Apply link</button>
}) );
jest.mock( '../../plugins/dynamic-content/components/inline-controls.js', () => ({
	__esModule: true,
	default: () => <button>Edit active link</button>
}) );

describe( 'Dynamic link selection', () => {
	let container;
	let root;
	let currentBlock;
	let parents;
	let onChange;
	const value = { text: 'Example' };

	const render = async( isActive = false ) => {
		await act( async() => {
			root.render( createElement( format.edit, {
				isActive,
				value,
				onChange,
				activeAttributes: {},
				contentRef: { current: null }
			}) );
		});
	};

	beforeAll( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
	});

	afterAll( () => {
		delete global.IS_REACT_ACT_ENVIRONMENT;
	});

	beforeEach( () => {
		currentBlock = { name: 'core/paragraph', clientId: 'paragraph' };
		parents = [];
		onChange = jest.fn();
		window.themeisleGutenberg = { hasModule: { dynamicContent: true }};
		useSelect.mockImplementation( callback => callback( () => ({
			getSelectedBlock: () => currentBlock,
			getBlockParentsByBlockName: () => parents
		}) ) );
		container = document.createElement( 'div' );
		root = createRoot( container );
	});

	afterEach( async() => {
		await act( async() => root.unmount() );
		delete window.themeisleGutenberg;
		jest.clearAllMocks();
	});

	it.each( [ false, true ] )( 'renders with no selected block and active format %s', async( isActive ) => {
		currentBlock = null;
		await render( isActive );
		expect( container.textContent ).toContain( 'Dynamic Link' );
		expect( container.textContent.includes( 'Edit active link' ) ).toBe( isActive );
	});

	it( 'keeps active link controls through selection changes', async() => {
		await render( true );
		currentBlock = null;
		await render( true );
		expect( container.textContent ).toContain( 'Edit active link' );
		currentBlock = { name: 'core/paragraph', clientId: 'another-paragraph' };
		await render( true );
		expect( container.textContent ).toContain( 'Dynamic Link' );
	});

	it.each( Object.keys( supportedBlocks ) )( 'avoids duplicate controls for %s', async( name ) => {
		currentBlock = { name, clientId: 'button' };
		await render();
		expect( container.textContent ).toBe( '' );
	});

	it.each( [ false, undefined ] )( 'hides the toolbar when the module setting is %s', async( enabled ) => {
		window.themeisleGutenberg.hasModule.dynamicContent = enabled;
		currentBlock = null;
		await render();
		expect( container.textContent ).toBe( '' );
	});

	it.each( [ false, true ] )( 'applies links with Query Loop context %s', async( inQuery ) => {
		parents = inQuery ? [ 'query' ] : [];
		await render();
		await act( async() => container.querySelector( 'button' ).click() );
		await act( async() => {
			Array.from( container.querySelectorAll( 'button' ) ).find( button => 'Apply link' === button.textContent ).click();
		});
		expect( toggleFormat ).toHaveBeenCalledWith( value, {
			type: 'themeisle-blocks/dynamic-link',
			attributes: inQuery ? { context: 'query' } : {}
		});
		expect( onChange ).toHaveBeenCalledWith( toggleFormat.mock.results[0].value );
	});
});
