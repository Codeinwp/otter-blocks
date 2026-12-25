
/**
 * WordPress dependencies.
 */
import {
	debounce,
	flattenDeep,
	isEqual
} from 'lodash';

import { parse } from '@wordpress/blocks';

import {
	select,
	subscribe
} from '@wordpress/data';

import { decodeCustomCSS } from './utils';

const canvasesWithListener = new WeakSet();
let currentStyle = '';

const getCanvas = () => window.parent.document.querySelector( 'iframe[name="editor-canvas"]' );

const addStyle = style => {
	currentStyle = style;
	const canvas = getCanvas();

	// The canvas swaps in a new document whenever it (re)loads, dropping the injected style.
	if ( canvas && ! canvasesWithListener.has( canvas ) ) {
		canvasesWithListener.add( canvas );
		canvas.addEventListener( 'load', () => addStyle( currentStyle ) );
	}

	const anchor = canvas?.contentDocument?.head || document.head;
	let element = anchor.querySelector( '#o-css-editor-styles' );

	if ( null === element ) {
		element = document.createElement( 'style' );
		element.setAttribute( 'type', 'text/css' );
		element.setAttribute( 'id', 'o-css-editor-styles' );
		anchor?.appendChild( element );
	}

	if ( element.textContent === style ) {
		return null;
	}

	return element.textContent = style;
};

/*
	This function will get the `customCss` value from all the blocks and its children
*/
const getCustomCssFromBlocks = ( blocks, reusableBlocks ) => {
	if ( ! blocks ) {
		return '';
	}

	// Return the children of the block. The result is an array deeply nested that match the structure of the block in the editor.
	const getChildrenFromBlock = ( block ) => {
		const children = [];
		if ( 'core/block' === block.name && null !== reusableBlocks ) {
			const reBlocks = reusableBlocks.find( i => block.attributes.ref === i.id );
			if ( reBlocks && reBlocks.content ) {
				const content = reBlocks.content.hasOwnProperty( 'raw' ) ? reBlocks.content.raw : reBlocks.content;
				children.push(  parse( content ).map( ( child ) => [ child, getChildrenFromBlock( child ) ])  );
			}
		}

		if ( undefined !== block.innerBlocks && 0 < ( block.innerBlocks ).length ) {
			children.push( block.innerBlocks.map( ( child ) => [ child, getChildrenFromBlock( child ) ]) );
		}

		return children;
	};

	// Get all the blocks and their children
	const allBlocks = blocks.map( ( block ) => {
		return [ block, getChildrenFromBlock( block ) ];
	});

	// Transform the deply nested array in a simple one and then get the `customCss` value where it is the case
	const extractCustomCss = flattenDeep( allBlocks ).map( ( block ) => {
		if ( block.attributes && block.attributes.hasCustomCSS ) {
			if ( block.attributes.customCSS && ( null !== block.attributes.customCSS ) ) {
				return decodeCustomCSS( block.attributes.customCSS, block.attributes.customCSSEncoding ) + '\n';
			}
		}
		return '';
	});

	// Build the global style
	const style = extractCustomCss.reduce( ( acc, localStyle ) => acc + localStyle, '' );

	return style;
};

let previousBlocks = [];
let previewView = false;
let previousCanvas = null;
let previousReusableBlocks = null;

const hasStyleSourceChanged = ( blocks, reusableBlocks, deviceType, canvas ) => (
	! isEqual( previousBlocks, blocks ) ||
	previousReusableBlocks !== reusableBlocks ||
	previewView !== deviceType ||

	// A new canvas (e.g. after the code editor) lacks the style.
	( null !== canvas && previousCanvas !== canvas )
);

export const onDeselect = () => {
	const { getBlocks } = select( 'core/block-editor' );
	const blocks = getBlocks();
	const reusableBlocks = select( 'core' ).getEntityRecords( 'postType', 'wp_block', { context: 'view' });
	const blocksStyle = getCustomCssFromBlocks( blocks, reusableBlocks );
	addStyle( blocksStyle );
};

// Create a debounced version of the subscription callback
const debouncedSubscription = debounce( () => {
	const {
		getBlocks,
		isTyping
	} = select( 'core/block-editor' );
	const isTypingNow = isTyping();

	if ( isTypingNow ) {
		return;
	}
	
	const editor = select( 'core/editor' );
	const deviceType = editor?.getDeviceType ? editor.getDeviceType() : false;
	const blocks = getBlocks();
	const reusableBlocks = select( 'core' ).getEntityRecords( 'postType', 'wp_block', { context: 'view' });
	const canvas = getCanvas();

	if ( hasStyleSourceChanged( blocks, reusableBlocks, deviceType, canvas ) ) {
		const blocksStyle = getCustomCssFromBlocks( blocks, reusableBlocks );

		if ( blocksStyle ) {
			if ( previewView !== deviceType && 'Desktop' === previewView ) {
				// Let a style computed in the meantime win.
				currentStyle = blocksStyle;
				setTimeout( () => {
					addStyle( currentStyle );
				}, 500 );
			} else {
				addStyle( blocksStyle );
			}
		}

		previousBlocks = blocks;
		previewView = deviceType;
		previousCanvas = canvas;
		previousReusableBlocks = reusableBlocks;
	}
}, 300 ); // Adjust debounce time as necessary

// Use the debounced function in your subscribe call
subscribe( debouncedSubscription );
