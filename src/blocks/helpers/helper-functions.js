import { isEmpty, merge, set, unset, without, omitBy, isObjectLike, isString, isNumber, isNil, cloneDeep } from 'lodash';

import { getSettings } from '@wordpress/date';
import { decodeEntities } from '@wordpress/html-entities';
import { makeBox } from '../plugins/copy-paste/utils';

// Post types to exclude
const excludedTypes = [
	'wp_template',
	'wp_template_part',
	'wp_navigation',
	'nav_menu_item',
	'wp_block',
	'attachment',
	'sfwd-certificates',
	'e-landing-page',
	'piotnetforms-book',
	'piotnetforms',
	'piotnetforms-data',
	'jet-menu',
	'jet-popup',
	'adsforwp-groups',
	'pgc_simply_gallery',
	'editor-story',
	'pafe-form-booking',
	'sfwd-assignment',
	'sfwd-essays',
	'pafe-formabandonment',
	'frm_display',
	'sfwd-transactions',
	'jet-engine',
	'jet-theme-core',
	'reply',
	'jet_options_preset',
	'tutor_assignments',
	'brizy_template',
	'jet-smart-filters',
	'pafe-fonts',
	'pafe-form-database',
	'ct_content_block',
	'adsforwp',
	'iamport_payment',
	'tribe_events',
	'mec_esb',
	'elementor_library',
	'testimonial',
	'zion_template',
	'popup',
	'jet-engine-booking',
	'tutor_quiz',
	'piotnetforms-aban',
	'forum',
	'topic',
	'sfwd-quiz',
	'mec-events',
	'jet-woo-builder',
	'neve_custom_layouts',
	'feedzy_imports',
	'neve_cart_notices',
	'visualizer'
];

/**
 * HTML to Plaintext
 *
 * @param {HTMLElement} value
 * @return {*}
 */
export const unescapeHTML = value => {
	const htmlNode = document.createElement( 'div' );
	htmlNode.innerHTML = value;
	if ( htmlNode.innerText !== undefined ) {
		return htmlNode.innerText;
	}
	return htmlNode.textContent;
};

/**
 * Decode HTML entities.
 * @param  value
 * @return {string}
 */
export const decodeHTMLEntities = value => {
	const textArea = document.createElement( 'textarea' );
	textArea.innerHTML = value;

	return textArea.value;
};

/**
 * Get the swatch value of a background control.
 *
 * @param {string | undefined} type     Background type.
 * @param {string | undefined} color    Background color.
 * @param {string | undefined} image    Stored image URL, HTML-encoded when saved by a user without `unfiltered_html`.
 * @param {string | undefined} gradient Background gradient.
 * @return {string | undefined} CSS background value.
 */
export const getBackgroundIndicator = ( type, color, image, gradient ) => {
	if ( 'color' === type && color ) {
		return color;
	} else if ( 'image' === type && image ) {
		const url = decodeEntities( image ).replace( /["\\]/g, '\\$&' ).replace( /\n/g, '\\a ' );

		return `url( "${ url }" )`;
	} else if ( 'gradient' === type && gradient ) {
		return gradient;
	}

	return undefined;
};

/**
 * Format the date.
 *
 * @param {Date} date
 * @return {string}
 */
export const formatDate = date => {
	const monthNames = [
		'January', 'February', 'March',
		'April', 'May', 'June', 'July',
		'August', 'September', 'October',
		'November', 'December'
	];

	date = new Date( date );
	const day = date.getDate();
	const monthIndex = date.getMonth();
	const year = date.getFullYear();
	return day + ' ' + monthNames[monthIndex] + ', ' + year;
};

/**
 * Get the custom post types from the post.
 *
 * @return {Promise<undefined|*>}
 */
export const getCustomPostTypeSlugs = async() => {
	const dataTypes = window.themeisleGutenberg.postTypes;

	if ( dataTypes ) {
		const allExistingSlugs = Object.keys( dataTypes );
		return without( allExistingSlugs, ...excludedTypes );
	}

	return undefined;
};

/**
 * Convert a word to title case.
 *
 * @param {string} word
 * @return {string}
 */
export const convertToTitleCase = ( word ) => {
	if ( 'string' === typeof word || word instanceof String ) {
		return word[0].toUpperCase() + word.slice( 1 );
	}
	throw 'The parameter must be a string.';
};

/**
 * Insert an item between the element of the array
 *
 * @param {Array} arr
 * @param {any}   item
 * @return An array with the given item inserted between initial elements
 */
export const insertBetweenItems = ( arr, item ) => {
	const _arr = [];
	arr?.forEach( ( listItem, index ) => {
		_arr.push( listItem );

		// Omit to add for the last list item
		if ( index < arr.length - 1 ) {
			_arr.push( item );
		}
	});
	return _arr;
};

/**
 * Get site's timezone.
 *
 * @return {*}
 */
export const getTimezone = () => {
	const settings = getSettings();
	const offsetMinutes = 60 * settings.timezone.offset;
	const sign          = 0 > offsetMinutes ? '-' : '+';
	const absMinutes    = Math.abs( offsetMinutes );
	const hours         = Math.floor( absMinutes / 60 );
	const minutes       = absMinutes % 60;
	const pad           = ( value ) => String( value ).padStart( 2, '0' );
	return `${ sign }${ pad( hours ) }:${ pad( minutes ) }`;
};

/**
 * Check if object has only null values.
 *
 * @param  obj
 * @return {boolean}
 */
export const isNullObject = obj => ! Object.keys( obj ).some( k => null !== obj[ k ]);

/**
 * Check if object has only undefined values.
 *
 * @param  obj
 * @return {this is unknown[]}
 */
export const isUndefinedObject = obj => Object.values( obj ).every( l => l === undefined );

/*
 +-------------------------------- CSS Utility functions --------------------------------+
*/

/**
 * Format the value based on the given unit.
 *
 * @param {number} value
 * @param {string} unit
 * @return {string|undefined}
 */
export const _unit = ( value, unit ) => ( isNumber( value ) ? value + unit : value );

/**
 * Format the value into a `px` unit.
 *
 * @param {any} value The value.
 * @return {string|undefined}
 */
export const _px = value => _unit( value, 'px' );

/**
 * Format the value into a `em` unit.
 *
 * @param {any} value The value.
 * @return {string|undefined}
 */
export const _em = value => _unit( value, 'em' );

/**
 * Format the value into a `%` unit.
 *
 * @param {any} value The value.
 * @return {string|undefined}
 */
export const _percent = value => _unit( value, '%' );

/**
 * Make a box type from a number or an object with Box like props.
 * @param {Object|number|undefined}     value
 * @param {import('./blocks').BoxType?} defaultValue
 * @return {import('./blocks').BoxType}
 */
export const objectOrNumberAsBox = ( value, defaultValue = undefined ) => {
	if ( isNumber( value ) ) {
		return makeBox( _px( value ) );
	}

	if ( value === undefined ) {
		return defaultValue;
	}

	return {
		top: value?.top,
		bottom: value?.bottom,
		right: value?.right,
		left: value?.left
	};
};

const verticalMapping = {
	'top': 'flex-start',
	'left': 'flex-start',
	'center': 'center',
	'bottom': 'flex-end',
	'right': 'flex-end'
};

/**
 * Get the CSS value for the given value position.
 *
 * @param {string} value The position type.
 * @return {string|undefined}
 */
export const _align = value =>{
	return verticalMapping[value];
};

/**
 * Get parameter from the URL.
 * @param queryString
 */
export const getObjectFromQueryString = queryString => {
	if ( -1 < queryString.indexOf( '?' ) ) {
		queryString = queryString.split( '?' )[1];
	}

	const pairs = queryString.split( '&' );
	const result = {};

	pairs.forEach( function( pair ) {
		pair = pair.split( '=' );
		if ( '' !== pair[0]) {
			result[pair[0]] = decodeURIComponent( pair[1] || '' );
		}
	});

	return result;
};

/**
 * Object to Query String.
 * @param params
 */
export const getQueryStringFromObject = params => Object.keys( params ).map( key => key + '=' + params[key]).join( '&' );

/**
 * Return the value of pair [condition, value] which has the first true condition.
 *
 * @param {([bool, any]|[any])[]} arr
 * @return {*}
 */
export const getChoice = arr => {
	const r = arr?.filter( x => x?.[0])?.[0];
	return r?.[1] ?? r?.[0];
};

/**
 * Converts HEX colors to RGBA.
 *
 * @param  color
 * @param  alpha
 * @return {string}
 */
export const hex2rgba = ( color, alpha = 100 ) => {
	if ( ! color ) {
		color = '#000000';
	}

	if ( '#' !== color[0]) {
		return color;
	}

	const [ r, g, b ] = color.match( /\w\w/g ).map( x => parseInt( x, 16 ) );
	return `rgba(${r},${g},${b},${alpha / 100})`;
};

/**
 * Check if color is a dark.
 *
 * @param  color
 * @return {string|boolean}
 */
export const lightnessFromColor = color => {
	// Handle falsy values and non-string types
	if ( ! color || typeof color !== 'string' ) {
		return false;
	}

	let value = color;

	// Handle CSS variables
	if ( color.startsWith( 'var(' ) ) {
		// Check if we're in a browser environment
		if ( typeof document !== 'undefined' && document.documentElement ) {
			value = getComputedStyle( document.documentElement ).getPropertyValue( color.slice( 4, -1 ) ).trim();
		} else {
			// In test/non-browser environment, can't resolve CSS variables
			return false;
		}
	}

	// Convert hex to RGB if necessary
	if ( value.startsWith( '#' ) ) {
		value = hex2rgba( value );
	}

	if ( ! Boolean( value ) ) {
		return false;
	}

	// Extract the red, green, and blue values
	const matches = value.match( /\d+/g );
	if ( ! matches || matches.length < 3 ) {
		// Invalid color format
		return false;
	}
	
	const [ r, g, b ] = matches.map( Number );

	// Calculate the brightness value
	const brightness = ( 0.299 * r ) + ( 0.587 * g ) + ( 0.114 * b );

	// Compare the brightness to a threshold
	return 128 > brightness ? 'dark' : 'light';
};

/**
 * Convert a color slug to a CSS variable reference.
 * WordPress generates CSS variables in the format: --wp--preset--color--{slug}
 *
 * @param {string|undefined} slug The color slug
 * @return {string|undefined} The CSS variable reference
 */
export const getColorCSSVariable = ( slug ) => {
	// Handle all falsy values and non-string types
	if ( ! slug || typeof slug !== 'string' ) {
		return slug;
	}

	// If it's already a color value or CSS variable, return as-is
	if (
		slug.startsWith( '#' ) ||
		slug.startsWith( 'rgb' ) ||
		slug.startsWith( 'hsl' ) ||
		slug.startsWith( 'var(' )
	) {
		return slug;
	}

	// Sanitize slug: WordPress slugs should only contain lowercase alphanumeric, hyphens, and underscores
	// This prevents potential CSS injection if slug comes from untrusted sources
	const sanitizedSlug = slug.toLowerCase().replace( /[^a-z0-9-_]/g, '' );

	// Convert slug to CSS variable
	return `var(--wp--preset--color--${ sanitizedSlug })`;
};

/**
 * Resolve a color value which may be a slug from the color palette.
 * This function converts slugs to CSS variables to preserve the connection to theme.json.
 * If the value is a slug, it returns a CSS variable reference.
 * Otherwise, returns the value as-is (for hex, rgb, hsl values).
 *
 * @deprecated The palette parameter is deprecated and no longer used. Use getColorCSSVariable() directly.
 * @param {string|undefined} value   The color value or slug
 * @param {Array}            palette Optional color palette array (deprecated, no longer used)
 * @return {string|undefined} The CSS variable or color value
 */
export const resolveColorValue = ( value, palette = null ) => {
	// Use CSS variable conversion for slugs
	return getColorCSSVariable( value );
};

/**
 * Return the values from a box type.
 *
 * @param {import('./blocks').BoxType?} box
 * @param {import('./blocks').BoxType?} defaultBox
 * @return {string}
 */
export const boxValues = ( box = {}, defaultBox = {}) => {
	box ??= {};
	return `${ box?.top ?? defaultBox?.top ?? '0px' } ${ box?.right ?? defaultBox?.right ?? '0px' } ${ box?.bottom ?? defaultBox?.bottom ?? '0px' } ${ box?.left ?? defaultBox?.left ?? '0px' }`;
};

/**
 * Remove the default values from Box object.
 *
 * @param {import('./blocks').BoxType} box
 * @param {import('./blocks').BoxType} defaultBox
 * @return {import('./blocks').BoxType}
 */
export const removeBoxDefaultValues = ( box, defaultBox ) => {
	if ( defaultBox === undefined || isEmpty( defaultBox ) ) {
		return box;
	}
	const cleaned = omitBy( box, ( value, key ) => value === defaultBox?.[key]);
	return isEmpty( cleaned ) ? undefined : cleaned;
};

/**
 * Merge the Box objects.
 *
 * @param {import('./blocks').BoxType?} box
 * @param {import('./blocks').BoxType?} defaultBox
 * @return {import('./blocks').BoxType}
 */
export const mergeBoxDefaultValues = ( box, defaultBox ) => {
	return merge(
		{ left: '0px', right: '0px', bottom: '0px', top: '0px' },
		defaultBox,
		box
	);
};

const mapViewToKey = {
	'Desktop': 0,
	'Tablet': 1,
	'Mobile': 2
};

/**
 * Helper function to add proper utm.
 * @param {string} urlAddress Url to add utms.
 * @param {string} linkArea   Descriptive name of the link
 * @param {string} content    Content of the link
 * @return {string}
 */
export const setUtm = ( urlAddress, linkArea, content ) => {
	const urlLink = new URL( urlAddress );
	urlLink.searchParams.set( 'utm_campaign', linkArea );

	if ( content ) {
		urlLink.searchParams.set( 'utm_content', content );
	}

	return urlLink.toString();
};

/**
 * Add the Themeisle UTM parameters to a docs link.
 *
 * Mirrors the SDK's tsdk_utmify() in PHP, so links built in JS report the
 * same utm_source, utm_medium, utm_campaign and utm_content values.
 *
 * @param {string} url         The docs page URL.
 * @param {string} utmCampaign The feature or placement the link belongs to.
 * @param {string} utmMedium   The screen the link is shown on.
 * @return {string} The URL with UTM parameters.
 */
export const docsURL = ( url, utmCampaign, utmMedium ) => {
	const content = [ 'https://', 'themeisle.com', '/themes/', '/plugins/', '/upgrade' ]
		.reduce( ( value, part ) => value.split( part ).join( '' ), url )
		.replace( /^\/+|\/+$/g, '' )
		.toLowerCase()
		.replace( /[^a-z0-9_-]/g, '' );

	const urlLink = new URL( url );
	urlLink.searchParams.set( 'utm_source', 'wpadmin' );
	urlLink.searchParams.set( 'utm_medium', utmMedium );
	urlLink.searchParams.set( 'utm_campaign', utmCampaign );
	urlLink.searchParams.set( 'utm_content', content );

	return urlLink.toString();
};

/**
 * Build a responsive wrapper around `setAttributes`
 *
 * @param {Function}                    setAttributes The function that set the attributes.
 * @param {'Desktop'|'Tablet'|'Mobile'} currentView   The current view.
 * @template T
 * @return {(value: T, keys: string[], oldAttr: Object) => void}) => void}
 */
export const buildResponsiveSetAttributes = ( setAttributes, currentView ) => {
	return ( value, keys, oldAttr = {}) => {

		const attrName = keys[mapViewToKey[currentView] ?? 0]?.split( '.' )[0];
		const attr = { [attrName]: { ...oldAttr }};
		const activePath = keys[mapViewToKey[currentView] ?? 0];

		set( attr, activePath, value );
		if ( value === undefined ) {
			unset( attr, activePath );
		}
		if ( 'object' === typeof attr[attrName] && attr[attrName] !== null ) {
			for ( const key in attr[attrName] ) {
				if ( attr[attrName][key] === undefined ) {
					delete attr[attrName][key];
				}
			}
		}

		setAttributes( 'object' === typeof attr[attrName] && isEmpty( attr[attrName]) ? { [attrName]: undefined } : attr );
	};
};

/**
 * Build a responsive wrapper around current view to choose a value.
 *
 * @param {'Desktop'|'Tablet'|'Mobile'} currentView The current view.
 * @param {'Desktop'|'Tablet'|'Mobile'} defaultView If the value of the current view is undefined or null, fallback to this view.
 * @param {boolean}                     cascade     Inherit from previous view. Mobile from Tablet, Tablet from Desktop.
 * @template T
 * @return { (values: T[]) => T}
 */
export const buildResponsiveGetAttributes = ( currentView, defaultView = 'Desktop', cascade = true ) => {
	return values => {
		if ( cascade && ! values?.[mapViewToKey[currentView]] && currentView !== defaultView ) {
			return values?.[mapViewToKey[currentView] - 1] ?? values?.[mapViewToKey[currentView] - 2];
		}
		return ( values?.[mapViewToKey[currentView]] ?? values?.[mapViewToKey[defaultView]]);
	};
};

/**
 * Get Active Style Name.
 *
 * @param { import('./blocks').BlockStyle[] } styles    Block styles.
 * @param { string | undefined }              className Classes of the block.
 *
 * @return { string }
 */
export const getActiveStyle = ( styles, className ) => {
	const classes = className?.split( ' ' ) || [];
	const styleValues = styles.map( i => i.value );
	const defaultValue = styles.find( i => i.isDefault )?.value || '';

	for ( const style of classes ) {
		if ( -1 === style.indexOf( 'is-style-' ) ) {
			continue;
		}

		const potentialStyleName = style.substring( 9 );

		if ( -1 < styleValues.indexOf( potentialStyleName ) ) {
			return potentialStyleName;
		}
	}

	return defaultValue;
};

/**
 * Replaces the active style in the block's className.
 *
 * @param { string | undefined } className Class name.
 * @param { Object }             styles    Block styles.
 * @param { string | undefined } newStyle  The replacing style.
 *
 * @return { string } The updated className.
 */
export const changeActiveStyle = ( className, styles, newStyle ) =>{
	const classes = className?.split( ' ' ) || [];
	const activeStyle = getActiveStyle( styles, className );
	const defaultValue = styles.find( i => i.isDefault )?.value || '';

	if ( activeStyle && -1 < classes.indexOf( `is-style-${ activeStyle }` ) ) {
		classes.splice( classes.indexOf( `is-style-${ activeStyle }` ), 1 );
	}

	if ( newStyle && newStyle !== defaultValue ) {
		classes.push( `is-style-${ newStyle }` );
	}

	return classes.join( ' ' );
};

/**
 * Create a CSS property declaration.
 * @param {string}                                        prop      The name of the property.
 * @param {string | undefined | null}                     value     The value.
 * @param { ((c: any) => boolean) | boolean | undefined } condition The condition.
 * @return
 */
export const _cssProp = ( prop, value, condition = undefined ) => value !== undefined && null !== value && ( condition === undefined || ( 'function' === typeof condition ? condition( value ) : condition ) ) ? `${prop}: ${value};` : undefined;

/**
 * Create a CSS block declaration.
 * @param {[string, string, ((c: any) => boolean | boolean | undefined) | undefined][]} propsPairs The properties grouped in pairs
 * @return
 */
export const _cssBlock = ( propsPairs ) => `{\n${
	propsPairs
		?.map( pair => _cssProp( pair?.[0], pair?.[1], pair?.[2]) )
		?.filter( x => x !== undefined )
		?.join( '\n' ) ??
	''} \n}`;

/**
 * Wrap a given string in a box object.
 * @param {string|any} s The value.
 * @return {import('./blocks').BoxType|any}
 */
export const stringToBox = ( s ) => {
	if ( ! isString( s ) ) {
		return s;
	}

	return {
		top: s,
		bottom: s,
		right: s,
		left: s
	};
};

/**
 * Make a box intro a CSS string. If it is a string, wrap it into a box.
 * @param {string|import('./blocks').BoxType | undefined} box The box.
 * @return
 */
export const boxToCSS = ( box ) => {
	if ( box === undefined ) {
		return undefined;
	}

	const _box = isString( box ) ? mergeBoxDefaultValues( stringToBox( box ) ) : mergeBoxDefaultValues( box );
	return `${_box.top} ${_box.right} ${_box.bottom} ${_box.left}`;
};

/**
 * Print the given value then return it. Usefull for debugging.
 * @param {any} x
 * @return
 */
export const _i = x => {
	console.log( x );
	return x;
};

/**
 * Helper function to remove empty props objects recursivly in a distructive way.
 * @param {Object} o The object.
 * @return {Object | undefined}
 */
export const _compactObject = ( o ) => {
	if ( ! isObjectLike( o ) ) {
		return o;
	}

	for ( const p in o ) {
		if ( isObjectLike( o[p]) ) {
			o[p] = compactObject( o[p]);
		}
		if ( isNil( o[p]) ) {
			delete o[p];
		}
	}

	if ( isEmpty( o ) ) {
		return undefined;
	}

	return o;
};

/**
 * Remove empty props objects recursivly.
 * @param {Object} o The object.
 * @return {Object | undefined}
 */
export const compactObject = ( o ) => {
	return _compactObject( cloneDeep( o ) );
};

/**
 * Utility function for rendering to CSS legacy value that were numbers before converting it to a box value type.
 * @param {string|import('./blocks').BoxType | number | undefined} box  The box to render.
 * @param {string}                                                 unit The unit to add if the box is a number.
 * @return
 */
export const renderBoxOrNumWithUnit = ( box, unit ) => {
	if ( isNumber( box ) ) {
		return boxToCSS( _unit( box, unit ) );
	}
	return boxToCSS( box );
};

/**
 * If the given value is a number, transform it into a Box Value with the given unit. Otherwise, return the value.
 *
 * @param {number | any} x    The number to convert.
 * @param {string?}      unit The unit to add.
 * @return {import('./blocks').BoxType | any} The box value or given value.
 */
export const numberToBox = ( x, unit = 'px' ) => isNumber( x ) ? stringToBox( _unit( x, unit ) ) : x;

/**
 * Return true if platform is MacOS.
 *
 * @param {Window?} _window window object by default; used for DI testing.
 *
 * @return {boolean} True if MacOS; false otherwise.
 */
export function isAppleOS( _window = null ) {
	if ( ! _window ) {
		if ( 'undefined' === typeof window ) {
			return false;
		}

		_window = window;
	}

	const { platform } = _window.navigator;

	return (
		-1 !== platform.indexOf( 'Mac' ) ||
		[ 'iPad', 'iPhone' ].includes( platform )
	);
}

/**
 * Check if a box value is empty.
 *
 * @param {import('./blocks').BoxType | undefined} box The box.
 * @return {boolean}
 */
export const isEmptyBox = ( box ) => {
	return ! ( box?.top !== undefined && box?.right !== undefined && box?.bottom !== undefined && box?.left !== undefined );
};

/**
 * Get the saved state for the given key from global scope (window).
 *
 * @param {string} key
 * @param {any}    defaultValue
 * @return
 */
export const pullSavedState = ( key, defaultValue ) => {
	if ( key === undefined ) {
		return defaultValue;
	}

	return window.oSavedStates?.[ key ] ?? defaultValue;
};

/**
 * Save a value in global scope (window) for the given key.
 *
 * @param {string} key
 * @param {any}    value
 * @return {void}
 */
export const setSavedState = ( key, value ) => {
	if ( key === undefined ) {
		return;
	}

	window.oSavedStates = window.oSavedStates ?? {};
	window.oSavedStates[ key ] = value;
};

/**
 * Find the blocks that match the given condition.
 *
 * @param {import('./blocks').OtterBlock<unknown>[]}                   innerBlocks      The inner blocks.
 * @param {(block: import('./blocks').OtterBlock<unknown>) => boolean} condition        The condition.
 * @param {(block: import('./blocks').OtterBlock<unknown>) => boolean} nestingCondition The condition that allow to go deeper in the tree.
 * @return {import('./blocks').OtterBlock<unknown>[]} The blocks that match the condition.
 */
export const findInnerBlocks = ( innerBlocks, condition, nestingCondition = x => x ) => {
	if ( innerBlocks === undefined || condition === undefined ) {
		return [];
	}

	let found = [];
	for ( const block of innerBlocks ) {
		if ( condition( block ) ) {
			found.push( block );
		}

		if ( nestingCondition( block ) ) {
			found = found.concat( findInnerBlocks( block?.innerBlocks, condition, nestingCondition ) );
		}
	}
	return found;
};
