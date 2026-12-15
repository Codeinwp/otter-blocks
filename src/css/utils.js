import { decodeEntities } from '@wordpress/html-entities';

/**
 * Decode saved CSS while keeping HTML opening delimiters in CSS escape form.
 *
 * @param {string}            css      Custom CSS.
 * @param {'uri' | undefined} encoding Storage encoding; unset for legacy HTML entities.
 * @return {string} CSS safe for style text.
 */
export const decodeCustomCSS = ( css, encoding ) => {
	let decoded;
	if ( 'uri' === encoding ) {
		try {
			decoded = decodeURIComponent( css );
		} catch {
			decoded = css;
		}
	} else {
		decoded = decodeEntities( css );
	}

	return decoded.replace( /</g, '\\3c ' );
};
