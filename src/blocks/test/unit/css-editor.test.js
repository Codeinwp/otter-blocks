import { act, createElement } from 'react';
import { createRoot } from 'react-dom/client';
import CSSEditor from '../../../css/editor';

jest.mock( '@wordpress/components', () => ({
	Button: ({ children, onClick }) => <button onClick={ onClick }>{ children }</button>,
	Notice: () => null
}) );
jest.mock( '@wordpress/data', () => ({ select: () => undefined }) );

const savedCSS = css => ({ customCSS: encodeURIComponent( css ), customCSSEncoding: 'uri' });

describe( 'Custom CSS persistence', () => {
	let roots;
	let editors;

	const mountEditor = ( attributes = {}, clientId = '12345678-block' ) => {
		const container = document.createElement( 'div' );
		document.body.appendChild( container );
		const root = createRoot( container );
		roots.push( root );
		const setAttributes = jest.fn();
		const render = nextAttributes => act( () => root.render( createElement( CSSEditor, {
			attributes: nextAttributes,
			setAttributes,
			clientId
		}) ) );
		render( attributes );
		return { root, container, setAttributes, render, editor: editors[ editors.length - 1 ] };
	};

	beforeEach( () => {
		jest.useFakeTimers();
		global.IS_REACT_ACT_ENVIRONMENT = true;
		roots = [];
		editors = [];
		window.wp = {
			CodeMirror: jest.fn( ( container, options ) => {
				let { value } = options;
				const listeners = new Map();
				const wrapper = document.createElement( 'div' );
				wrapper.className = 'CodeMirror';
				container.appendChild( wrapper );
				const editor = {
					state: { lint: { marked: [] }},
					getValue: () => value,
					getWrapperElement: () => wrapper,
					on: ( event, callback ) => listeners.set( event, callback ),
					off: jest.fn( event => listeners.delete( event ) ),
					performLint: jest.fn( () => {
						editor.state.lint.marked = value.includes( 'invalid' ) ? [{
							__annotation: { severity: 'error', message: 'Invalid CSS' }
						}] : [];
					}),
					setValue: nextValue => {
						value = nextValue;
						listeners.get( 'change' )?.();
					}
				};
				editors.push( editor );
				return editor;
			})
		};
	});

	afterEach( () => {
		act( () => roots.forEach( root => root.unmount() ) );
		jest.clearAllTimers();
		jest.useRealTimers();
		document.body.innerHTML = '';
		delete window.wp;
		delete global.IS_REACT_ACT_ENVIRONMENT;
	});

	it( 'restores saved child combinators when reopening and editing CSS', () => {
		const { editor, setAttributes } = mountEditor({
			customCSS: encodeURIComponent( '.ticss-12345678 > p { color: red; }' ),
			customCSSEncoding: 'uri',
			className: 'ticss-12345678',
			hasCustomCSS: true
		});
		expect( editor.getValue() ).toBe( 'selector > p { color: red; }' );
		act( () => editor.setValue( editor.getValue().replace( 'red', 'blue' ) ) );
		expect( setAttributes ).toHaveBeenLastCalledWith( expect.objectContaining({
			customCSS: encodeURIComponent( '.ticss-12345678 > p { color: blue; }' ),
			customCSSEncoding: 'uri'
		}) );
	});

	it( 'keeps intentionally typed entities when reopening and saving unfiltered CSS', () => {
		const css = '.ticss-12345678::after { content: "&gt; &amp; &lt;"; }';
		const { editor, setAttributes } = mountEditor({
			customCSS: encodeURIComponent( css ),
			customCSSEncoding: 'uri',
			className: 'ticss-12345678',
			hasCustomCSS: true
		});
		expect( editor.getValue() ).toBe( 'selector::after { content: "&gt; &amp; &lt;"; }' );
		act( () => editor.setValue( editor.getValue() ) );
		expect( setAttributes ).toHaveBeenLastCalledWith( expect.objectContaining({
			customCSS: encodeURIComponent( css ),
			customCSSEncoding: 'uri'
		}) );
	});

	it.each([
		[ 'new CSS', {}],
		[ 'replacement CSS', { customCSS: '.ticss-12345678 { color: blue; }', className: 'ticss-12345678', hasCustomCSS: true }]
	])( 'retains %s when deselected before the debounce expires', ( label, attributes ) => {
		const { editor, root, container, setAttributes } = mountEditor( attributes );
		act( () => editor.setValue( 'selector { color: red; }' ) );
		act( () => root.unmount() );
		expect( setAttributes ).toHaveBeenLastCalledWith({
			...savedCSS( '.ticss-12345678 { color: red; }' ),
			hasCustomCSS: true,
			className: 'ticss-12345678'
		});
		expect( editor.off ).toHaveBeenCalledWith( 'change', expect.any( Function ) );
		expect( container.querySelector( '.CodeMirror' ) ).toBeNull();
	});

	it( 'keeps the latest block classes when saving a rapid edit', () => {
		const { editor, render, setAttributes } = mountEditor();
		render({ className: 'gallery-layout ticss-existing' });
		act( () => editor.setValue( 'selector { color: red; }' ) );
		expect( setAttributes ).toHaveBeenLastCalledWith({
			...savedCSS( '.ticss-existing { color: red; }' ),
			hasCustomCSS: true,
			className: 'gallery-layout ticss-existing'
		});
	});

	it( 'keeps rapid edits isolated between block editors', () => {
		const first = mountEditor();
		const second = mountEditor({}, 'abcdefgh-block' );
		act( () => {
			first.editor.setValue( 'selector { color: red; }' );
			second.editor.setValue( 'selector { color: blue; }' );
			first.root.unmount();
			second.root.unmount();
		});
		expect( first.setAttributes ).toHaveBeenLastCalledWith( expect.objectContaining( savedCSS( '.ticss-12345678 { color: red; }' ) ) );
		expect( second.setAttributes ).toHaveBeenLastCalledWith( expect.objectContaining( savedCSS( '.ticss-abcdefgh { color: blue; }' ) ) );
	});

	it( 'clears CSS without losing unrelated classes on immediate deselection', () => {
		const { editor, root, setAttributes } = mountEditor({
			customCSS: '.ticss-12345678 { color: red; }',
			className: 'gallery-layout ticss-12345678',
			hasCustomCSS: true
		});
		act( () => editor.setValue( 'selector {\n}\n' ) );
		act( () => root.unmount() );
		expect( setAttributes ).toHaveBeenLastCalledWith({ customCSS: undefined, customCSSEncoding: undefined, className: 'gallery-layout' });
	});

	it( 'validates the current text before retaining a rapid edit and allows Override', () => {
		const { editor, setAttributes, container } = mountEditor();
		act( () => editor.setValue( 'selector { color: red; }' ) );
		expect( setAttributes ).toHaveBeenLastCalledWith( expect.objectContaining( savedCSS( '.ticss-12345678 { color: red; }' ) ) );
		setAttributes.mockClear();
		act( () => editor.setValue( 'selector { invalid }' ) );
		expect( setAttributes ).not.toHaveBeenCalled();
		act( () => container.querySelector( 'button' ).click() );
		expect( setAttributes ).toHaveBeenLastCalledWith( expect.objectContaining( savedCSS( '.ticss-12345678 { invalid }' ) ) );
		setAttributes.mockClear();
		act( () => editor.setValue( 'selector { color: blue; }' ) );
		expect( setAttributes ).toHaveBeenLastCalledWith( expect.objectContaining( savedCSS( '.ticss-12345678 { color: blue; }' ) ) );
	});

	it( 'does not restore a rapid edit after the tool is explicitly reset', () => {
		const { editor, render, root, setAttributes } = mountEditor();
		act( () => editor.setValue( 'selector { color: red; }' ) );
		expect( setAttributes ).toHaveBeenLastCalledWith( expect.objectContaining( savedCSS( '.ticss-12345678 { color: red; }' ) ) );
		setAttributes.mockClear();
		render({ customCSS: undefined, hasCustomCSS: false });
		act( () => root.unmount() );
		act( () => jest.runOnlyPendingTimers() );
		expect( setAttributes ).not.toHaveBeenCalled();
	});
});
