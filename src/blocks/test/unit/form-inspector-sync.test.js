import { act, createElement } from 'react';
import { createRoot } from 'react-dom/client';
import Inspector from '../../blocks/form/inspector.js';

let mockDevice = 'Desktop';

jest.mock( 'uuid', () => ({ v4: () => 'mocked-uuid' }) );
jest.mock( '@wordpress/i18n', () => ({ __: text => text }) );
jest.mock( '@wordpress/hooks', () => ({ applyFilters: () => null }) );
jest.mock( '@wordpress/icons', () => ({}) );
jest.mock( '@wordpress/blocks', () => ({ parse: () => [] }) );
jest.mock( '@wordpress/compose', () => ({ useRefEffect: () => {} }) );
jest.mock( '@wordpress/data', () => ({
	select: () => ({}),
	dispatch: () => ({}),
	useSelect: callback => callback( () => ({ getDeviceType: () => mockDevice }) )
}) );
jest.mock( '@wordpress/block-editor', () => ({
	InspectorAdvancedControls: () => null,
	InspectorControls: ({ children }) => children
}) );
jest.mock( '@wordpress/components', () => {
	const Wrapper = ({ children }) => children ?? null;
	return {
		__experimentalBoxControl: () => null,
		__experimentalToolsPanel: () => null,
		__experimentalToolsPanelItem: () => null,
		BaseControl: Wrapper,
		Button: () => null,
		Disabled: Wrapper,
		ExternalLink: () => null,
		FontSizePicker: () => null,
		PanelBody: Wrapper,
		RangeControl: () => null,
		SelectControl: () => null,
		Spinner: () => null,
		TextControl: () => null,
		TextareaControl: () => null,
		ToggleControl: () => null
	};
});
jest.mock( '../../blocks/form/edit.js', () => {
	const { createContext } = jest.requireActual( 'react' );
	return { FormContext: createContext({ children: [], formOptions: {}}) };
});
jest.mock( '../../blocks/form/sortable-input-fields', () => ({ SortableInputField: () => null }) );
jest.mock( '../../components/index.js', () => ({
	ColorDropdownControl: () => null,
	InspectorHeader: ({ onChange }) => <button onClick={ () => onChange( 'style' ) }>Style</button>,
	InspectorExtensions: () => null,
	Notice: () => null,
	ResponsiveControl: ({ children }) => children,
	SortableVerticalList: () => null,
	SyncColorPanel: () => null,
	SyncControlDropdown: ({ options }) => options.map( ({ label, value }) => <i key={ label } data-label={ label }>{ value }</i> ),
	ToogleGroupControl: () => null
}) );

describe( 'Form Inspector sync options', () => {
	let container;
	let root;

	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		window.themeisleGutenberg = { blockIDs: [], globalDefaults: {}};
		jest.spyOn( window, 'postMessage' ).mockImplementation( () => {}); // The saved tab state is not needed here.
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
		[ 'Desktop', 'inputPadding' ],
		[ 'Tablet', 'inputPaddingTablet' ],
		[ 'Mobile', 'inputPaddingMobile' ]
	])( 'stores the %s key of the input padding', async( device, key ) => {
		mockDevice = device;
		await act( async() => root.render( createElement( Inspector, { attributes: { id: 'form' }, setAttributes: () => {} }) ) );
		await act( async() => container.querySelector( 'button' ).click() );

		expect( container.querySelector( '[data-label="Input Padding"]' ).textContent ).toBe( key );
	});
});
