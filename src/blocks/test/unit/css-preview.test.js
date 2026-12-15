import { select } from '@wordpress/data';
import { onDeselect } from '../../../css/inject-css';

jest.mock( '@wordpress/data', () => ({ select: jest.fn(), subscribe: jest.fn() }) );
jest.mock( '@wordpress/blocks', () => ({ parse: jest.fn() }) );

it( 'restores saved child combinators in nested block previews', () => {
	const css = '.ticss-saved > p { color: red; } .ticss-saved::before { content: "&lt;tag>&amp;&quot;"; }';
	const block = {
		name: 'core/group',
		attributes: { hasCustomCSS: true, customCSS: css.replace( />/g, '&gt;' ) },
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
