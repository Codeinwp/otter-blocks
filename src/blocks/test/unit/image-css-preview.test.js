import { Children, isValidElement } from 'react';
import Section from '../../blocks/section/columns/edit';
import Column from '../../blocks/section/column/edit';
import Flip from '../../blocks/flip/edit';

jest.mock( '@wordpress/element', () => ({
	Fragment: jest.requireActual( 'react' ).Fragment,
	useEffect: () => {},
	useState: value => [ value, jest.fn() ],
	useRef: value => ({ current: value })
}) );
jest.mock( '../../blocks/section/columns/controls', () => () => null );
jest.mock( '../../blocks/section/columns/inspector', () => () => null );
jest.mock( '../../blocks/section/column/controls', () => () => null );
jest.mock( '../../blocks/section/column/inspector', () => () => null );
jest.mock( '../../blocks/section/components/separators', () => () => null );
jest.mock( '../../blocks/flip/controls', () => () => null );
jest.mock( '../../blocks/flip/inspector', () => () => null );
jest.mock( '../../helpers/icons', () => ({}) );
jest.mock( '../../helpers/block-utility', () => ({
	blockInit: () => () => {},
	getDefaultValueByField: () => undefined,
	useTabSwitch: () => [ 'style', () => {} ],
	useCSSNode: () => [ 'preview', () => {} ]
}) );
jest.mock( '../../helpers/utility-hooks', () => ({
	useDarkBackground: () => {},
	useColorResolver: () => value => value,
	useResponsiveAttributes: () => ({ responsiveGetAttributes: values => values[0] })
}) );
jest.mock( '@wordpress/blocks', () => ({}) );
jest.mock( '@wordpress/compose', () => ({ useViewportMatch: () => true }) );
jest.mock( '@wordpress/data', () => ({
	useDispatch: () => ({}),
	useSelect: callback => callback( () => ({
		getBlock: () => ({ innerBlocks: [], attributes: {}}),
		getAdjacentBlockClientId: () => undefined,
		getBlockRootClientId: () => undefined,
		getBlockType: () => ({}),
		getBlockVariations: () => [],
		getDefaultBlockVariation: () => undefined,
		getDeviceType: () => 'Desktop'
	}) )
}) );
jest.mock( '@wordpress/block-editor', () => ({
	InnerBlocks: () => null,
	InspectorControls: () => null,
	RichText: () => null,
	useBlockProps: props => props
}) );
jest.mock( '@wordpress/components', () => new Proxy({}, { get: () => () => null }) );
jest.mock( '../../components/index.js', () => new Proxy({}, { get: () => () => null }) );
jest.mock( '../../blocks/section/components/layout-control/index.js', () => () => null );

it.each([
	[ 'Section', Section, 'backgroundImage', 'backgroundType', 'backgroundImage' ],
	[ 'Section overlay', Section, 'backgroundOverlayImage', 'backgroundOverlayType', 'backgroundImage' ],
	[ 'Column', Column, 'backgroundImage', 'backgroundType', '--background' ],
	[ 'Column overlay', Column, 'backgroundOverlayImage', 'backgroundOverlayType', 'backgroundImage' ],
	[ 'Flip front', Flip, 'frontBackgroundImage', 'frontBackgroundType', '--front-background' ],
	[ 'Flip back', Flip, 'backBackgroundImage', 'backBackgroundType', '--back-background' ]
])( '%s previews saved image URLs with decoded query strings', ( label, Edit, imageAttribute, typeAttribute, property ) => {
	const url = 'https://cdn.example/a.jpg?w=1&h=2';
	const attributes = {
		id: 'image-preview',
		columns: 1,
		columnsHTMLTag: 'div',
		columnHTMLTag: 'div',
		columnWidth: '100',
		[imageAttribute]: { url: url.replace( /&/g, '&amp;' ) },
		[typeAttribute]: 'image'
	};
	const originalAttributes = JSON.stringify( attributes );
	const tree = Edit({ attributes, setAttributes: jest.fn(), clientId: 'preview', name: 'themeisle-blocks/advanced-columns' });
	const values = [];
	const visit = element => {
		if ( ! isValidElement( element ) ) {
			return;
		}
		values.push( element.props.style?.[property] || '' );
		Children.forEach( element.props.children, visit );
	};
	visit( tree );
	expect( values.join( '\n' ) ).toContain( url );
	expect( JSON.stringify( attributes ) ).toBe( originalAttributes );
});

it.each([
	[ 'Section', 'columns', 'backgroundImage', 'backgroundType' ],
	[ 'Section overlay', 'columns', 'backgroundOverlayImage', 'backgroundOverlayType' ],
	[ 'Column', 'column', 'backgroundImage', 'backgroundType' ],
	[ 'Column overlay', 'column', 'backgroundOverlayImage', 'backgroundOverlayType' ]
])( '%s swatch shows saved image URLs with decoded query strings', ( label, block, imageAttribute, typeAttribute ) => {
	const Inspector = jest.requireActual( `../../blocks/section/${ block }/inspector` ).default;
	const attributes = {
		id: 'image-swatch',
		[imageAttribute]: { url: 'https://cdn.example/a.jpg?w=1&amp;h=2&amp;q=&quot;x\\' },
		[typeAttribute]: 'image'
	};
	const tree = Inspector({ attributes, setAttributes: jest.fn(), getValue: () => undefined, updateColumnsWidth: jest.fn(), changeColumnsNumbers: jest.fn() });
	const indicators = [];
	const visit = element => {
		if ( ! isValidElement( element ) ) {
			return;
		}
		if ( element.props.indicator ) {
			indicators.push( element.props.indicator );
		}
		Children.forEach( element.props.children, visit );
	};
	visit( tree );
	expect( indicators ).toContain( 'url( "https://cdn.example/a.jpg?w=1&h=2&q=\\"x\\\\" )' );
});
