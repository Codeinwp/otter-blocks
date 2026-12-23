import { act, createElement } from 'react';
import { createRoot } from 'react-dom/client';
import api from '@wordpress/api';
import Edit from '../../../pro/blocks/file/edit.js';

jest.mock( '@wordpress/api', () => ({ models: { Settings: jest.fn() }}), { virtual: true });
jest.mock( '@wordpress/i18n', () => ({ __: text => text }) );
jest.mock( '@wordpress/block-editor', () => ({
	RichText: () => null,
	useBlockProps: () => ({})
}) );
jest.mock( '@wordpress/data', () => {
	const stores = {
		'core/editor': {
			isSavingPost: () => true,
			isPublishingPost: () => false,
			isAutosavingPost: () => false
		},
		'core/block-editor': { getBlockParentsByBlockName: () => [] }
	};
	const select = store => stores[ store ];

	return {
		select,
		useSelect: mapSelect => mapSelect( select ),
		dispatch: () => ({ createNotice: () => {} })
	};
});
jest.mock( '../../../pro/blocks/file/inspector.js', () => () => null );
jest.mock( '../../helpers/block-utility', () => ({ blockInit: () => () => {} }) );
jest.mock( '../../helpers/helper-functions', () => ({ _cssBlock: () => '' }) );
jest.mock( '../../helpers/use-settings', () => () => [] );

describe( 'File field options saved with the post', () => {
	let root;
	let savedFields;

	/**
	 * Save a post that has one File field, and return the options that the server receives for it.
	 *
	 * @param {Object} attributes      The block attributes set by the site owner.
	 * @param {Object} previousOptions The options that the server has from an earlier save.
	 * @return {Object} The options of the field.
	 */
	const saveField = ( attributes, previousOptions = {}) => {
		api.models.Settings.mockImplementation( data => ({
			fetch: () => ({
				done: callback => callback({
					'themeisle_blocks_form_fields_option': [{ fieldOptionName: 'cv', fieldOptionType: 'file', options: previousOptions }]
				})
			}),
			save: () => {
				savedFields = JSON.parse( JSON.stringify( data[ 'themeisle_blocks_form_fields_option' ]) );
				return Promise.resolve( data );
			}
		}) );

		act( () => root.render( createElement( Edit, {
			attributes: { id: 'wp-block-themeisle-blocks-form-file-12345678', fieldOptionName: 'cv', ...attributes },
			setAttributes: () => {},
			clientId: 'client-id',
			name: 'themeisle-blocks/form-file'
		}) ) );
		jest.runAllTimers();

		expect( savedFields ).toHaveLength( 1 );
		return savedFields[0].options;
	};

	beforeEach( () => {
		global.IS_REACT_ACT_ENVIRONMENT = true;
		jest.useFakeTimers();
		savedFields = undefined;
		root = createRoot( document.createElement( 'div' ) );
	});

	afterEach( () => {
		act( () => root.unmount() );
		jest.useRealTimers();
		delete window.deferredWpOptionsSave;
		delete global.IS_REACT_ACT_ENVIRONMENT;
	});

	it( 'sends the size limit and a limit of one file for a single-file field', () => {
		expect( saveField({ maxFileSize: '2' }) ).toEqual({ maxFileSize: '2', maxFilesNumber: 1 });
	});

	it( 'sends no size limit for a single-file field without one, and drops a cleared limit', () => {
		expect( saveField({ saveFiles: 'media-library' }, { maxFileSize: '2' }) ).toEqual({ saveFiles: 'media-library', maxFilesNumber: 1 });
	});

	it( 'sends the default limits of a multiple-file field without configured ones', () => {
		expect( saveField({ multipleFiles: true }) ).toEqual({ maxFileSize: 10, maxFilesNumber: 10 });
	});

	it( 'sends the configured limits of a multiple-file field', () => {
		expect( saveField({ multipleFiles: true, maxFileSize: '2', maxFilesNumber: '3' }) ).toEqual({ maxFileSize: '2', maxFilesNumber: '3' });
	});
});
