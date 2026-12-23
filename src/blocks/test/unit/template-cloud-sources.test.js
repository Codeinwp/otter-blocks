import { act } from 'react';
import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import Sources from '../../../dashboard/components/template-cloud/Sources.js';

jest.mock( '@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }), { virtual: true } );
jest.mock( '@wordpress/data', () => ({ useDispatch: () => ({ createNotice: jest.fn() }) }) );
jest.mock( '@wordpress/icons', () => ({ trash: null }) );
jest.mock( '@wordpress/i18n', () => ({ __: text => text }) );
jest.mock( '@wordpress/components', () => ({
	Button: ({ text, onClick }) => <button onClick={ onClick }>{ text }</button>,
	Notice: ({ children }) => children
}) );

describe( 'Template Cloud sources', () => {
	let container;
	let root;

	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		jest.spyOn( window, 'confirm' ).mockReturnValue( true );
		container = document.createElement( 'div' );
		root = createRoot( container );
	});

	afterEach( async() => {
		await act( async() => root.unmount() );
		delete global.IS_REACT_ACT_ENVIRONMENT;
		window.confirm.mockRestore();
	});

	it( 'lists every stored source with its Remove action, whatever its URL', async() => {
		await act( async() => root.render(
			<Sources
				setSources={ jest.fn() }
				sourcesData={ [
					{ key: 'a', name: 'Valid', url: 'https://example.com/wp-json' },
					{ key: 'b', name: 'Refused', url: '' },
					{ key: 'c', name: 'Broken', url: 'https://example.com@' }
				] }
			/>
		) );

		const rows = [ ...container.querySelectorAll( 'tbody tr' ) ].map(
			row => [ ...row.querySelectorAll( 'td' ) ].map( cell => cell.textContent )
		);

		expect( rows ).toEqual([
			[ 'Valid', 'example.com', 'Remove' ],
			[ 'Refused', '', 'Remove' ],
			[ 'Broken', 'https://example.com@', 'Remove' ]
		]);
	});

	it( 'sends the stored key unchanged when a source is removed', async() => {
		const setSources = jest.fn();
		apiFetch.mockResolvedValue({ sources: [] });

		await act( async() => root.render(
			<Sources
				setSources={ setSources }
				sourcesData={ [{ key: 'k<b>1</b>/2', name: 'Legacy', url: 'https://example.com' }] }
			/>
		) );
		await act( async() => container.querySelector( 'button' ).click() );

		expect( apiFetch ).toHaveBeenCalledWith( expect.objectContaining({
			path: 'otter/v1/template-cloud/delete-source',
			method: 'DELETE',
			data: { key: 'k<b>1</b>/2' }
		}) );
		expect( setSources ).toHaveBeenCalledWith( [] );
	});
});
