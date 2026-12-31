
/**
 * External dependencies
 */

import classnames from 'classnames';
import hexToRgba from 'hex-rgba';

/**
 * WordPress dependencies.
 */
import { __ } from '@wordpress/i18n';

import {
	RichText,
	useBlockProps
} from '@wordpress/block-editor';

import {
	Fragment,
	useEffect
} from '@wordpress/element';

/**
 * Internal dependencies
 */
import metadata from './block.json';
import Controls from './controls.js';
import Inspector from './inspector.js';
import themeIsleIcons from './../../../helpers/themeisle-icons';
import {
	blockInit,
	buildGetSyncValue,
	getDefaultValue
} from '../../../helpers/block-utility.js';
import { boxToCSS, objectOrNumberAsBox, _cssBlock, _px } from '../../../helpers/helper-functions';
import { useColorResolver } from '../../../helpers/utility-hooks.js';

const { attributes: defaultAttributes } = metadata;

/**
 * Button component
 * @param {import('./types').ButtonGroupButtonProps} props
 * @return
 */
const Edit = ( props ) => {
	const {
		attributes,
		setAttributes,
		isSelected,
		clientId,
		name
	} = props;

	const getSyncValue = buildGetSyncValue( name, attributes, defaultAttributes );

	// Like the CSS on the site, a synced gradient or shadow keeps the own value until the Global Defaults have one.
	// The sync option stores the background key for the color and the gradient.
	const getGradient = ( backgroundField, gradientField ) => {
		const globalGradient = getDefaultValue( name, gradientField, defaultAttributes );
		const hasGlobal = globalGradient || getDefaultValue( name, backgroundField, defaultAttributes );

		return hasGlobal && attributes.isSynced?.includes( backgroundField ) ? globalGradient : attributes[ gradientField ];
	};

	const getShadowValue = field => getDefaultValue( name, 'boxShadow', defaultAttributes ) ? getSyncValue( field ) : attributes[ field ];

	// Get color resolver to handle theme color slugs
	const resolveColor = useColorResolver();

	useEffect( () => {
		const unsubscribe = blockInit( clientId, defaultAttributes );
		return () => unsubscribe( attributes.id );
	}, []);

	const Icon = themeIsleIcons.icons[ attributes.icon ];

	const blockProps = useBlockProps({
		id: attributes.id,
		className: classnames( 'wp-block-button' )
	});

	return (
		<Fragment>
			<Controls
				attributes={ attributes }
				setAttributes={ setAttributes }
				isSelected={ isSelected }
			/>

			<Inspector
				attributes={ attributes }
				setAttributes={ setAttributes }
			/>

			<div { ...blockProps }>
				<style>
					{
						(() => {
							const boxShadowColor = resolveColor( getShadowValue( 'boxShadowColor' ) );
							const hoverBoxShadowColor = resolveColor( getShadowValue( 'hoverBoxShadowColor' ) );
							
							return (
								<>
									{`.wp-block-themeisle-blocks-button-group #block-${clientId}.wp-block-button :is(div, a, span).wp-block-button__link` + _cssBlock([
										[ 'border-color', resolveColor( getSyncValue( 'border' ) ) ],
										[ 'border-width', boxToCSS( objectOrNumberAsBox( getSyncValue( 'borderSize' ) ) ), Boolean( getSyncValue( 'borderSize' ) ) ],
										[ 'border-radius', boxToCSS( objectOrNumberAsBox( getSyncValue( 'borderRadius' ) ) ), Boolean( getSyncValue( 'borderRadius' ) ) ],
										[ 'border-style', 'solid', Boolean( getSyncValue( 'borderSize' ) ) ]
									])}
									{`.wp-block-themeisle-blocks-button-group #block-${clientId}.wp-block-button :is(div, a, span).wp-block-button__link:not(:hover)` + _cssBlock([
										[ 'background', resolveColor( getSyncValue( 'background' ) ) ],
										[ 'background', getGradient( 'background', 'backgroundGradient' ) ],
										[ 'box-shadow', `${ getShadowValue( 'boxShadowHorizontal' ) }px ${ getShadowValue( 'boxShadowVertical' ) }px ${ getShadowValue( 'boxShadowBlur' ) }px ${ getShadowValue( 'boxShadowSpread' ) }px ${ hexToRgba( ( boxShadowColor || '#000000' ), getShadowValue( 'boxShadowColorOpacity' ) ) }`, Boolean(  getShadowValue( 'boxShadow' ) ) ],
										[ 'color', resolveColor( getSyncValue( 'color' ) ) ]
									])}
									{`.wp-block-themeisle-blocks-button-group #block-${clientId}.wp-block-button .wp-block-button__link:hover` + _cssBlock([
										[ 'background', resolveColor( getSyncValue( 'hoverBackground' ) ) ],
										[ 'background', getGradient( 'hoverBackground', 'hoverBackgroundGradient' ) ],
										[ 'border-color', resolveColor( getSyncValue( 'hoverBorder' ) ) ],
										[ 'box-shadow', `${ getShadowValue( 'hoverBoxShadowHorizontal' ) }px ${ getShadowValue( 'hoverBoxShadowVertical' ) }px ${ getShadowValue( 'hoverBoxShadowBlur' ) }px ${ getShadowValue( 'hoverBoxShadowSpread' ) }px ${ hexToRgba( ( hoverBoxShadowColor || '#000000' ), Boolean( getShadowValue( 'hoverBoxShadowColorOpacity' ) ) ) }`, Boolean( getShadowValue( 'boxShadow' ) ) ],
										[ 'color', resolveColor( getSyncValue( 'hoverColor' ) ) ]
									])}
									{`.wp-block-themeisle-blocks-button-group #block-${clientId}.wp-block-button .wp-block-button__link :is(svg, i, div)` + _cssBlock([
										[ 'color', resolveColor( getSyncValue( 'color' ) ) ],
										[ 'fill', resolveColor( getSyncValue( 'color' ) ) ]
									])}
									{`.wp-block-themeisle-blocks-button-group #block-${clientId}.wp-block-button .wp-block-button__link:hover :is(svg, i, div, a)` + _cssBlock([
										[ 'fill', resolveColor( getSyncValue( 'hoverColor' ) ) ]
									])}
								</>
							);
						})()
					}
				</style>
				{ 'none' !== attributes.iconType ? (
					<div className="wp-block-button__link">
						{ ( 'left' === attributes.iconType || 'only' === attributes.iconType ) && (
							'themeisle-icons' === attributes.library && attributes.icon ? (
								<Icon
									className={ classnames(
										{ 'margin-right': 'left' === attributes.iconType }
									) }
								/>
							) : (
								<i
									className={ classnames(
										attributes.prefix,
										'fa-fw',
										`fa-${ attributes.icon }`,
										{ 'margin-right': 'left' === attributes.iconType }
									) }
								>
								</i>
							)
						) }

						{ 'only' !== attributes.iconType && (
							<RichText
								placeholder={ __( 'Add text…', 'otter-blocks' ) }
								value={ attributes.text }
								onChange={ value => setAttributes({ text: value }) }
								tagName="span"
								withoutInteractiveFormatting
							/>
						) }

						{ 'right' === attributes.iconType && (
							'themeisle-icons' === attributes.library && attributes.icon ? (
								<Icon
									className="margin-left"
								/>
							) : (
								<i className={ `${ attributes.prefix } fa-fw fa-${ attributes.icon } margin-left` }></i>
							)
						) }
					</div>
				) : (
					<div className="wp-block-button__link">
						<RichText
							placeholder={ __( 'Add text…', 'otter-blocks' ) }
							value={ attributes.text }
							onChange={ value => setAttributes({ text: value }) }
							tagName="span"
							withoutInteractiveFormatting
						/>
					</div>
				) }
			</div>
		</Fragment>
	);
};

export default Edit;
