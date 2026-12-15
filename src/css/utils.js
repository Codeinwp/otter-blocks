/**
 * Restore KSES-encoded combinators without decoding HTML opening delimiters.
 *
 * @param {string} css Custom CSS.
 * @return {string} Custom CSS with literal greater-than characters.
 */
export const restoreChildCombinators = css => css.replace( /&gt;/g, '>' );
