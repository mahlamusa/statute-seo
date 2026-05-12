/**
 * SEO Maestro - Schema Tab component.
 *
 * Schema type selector and JSON-LD preview.
 */
import { useMemo, useCallback } from '@wordpress/element';
import { SelectControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { SCHEMA_TYPE_OPTIONS } from '../../constants/options';

/**
 * SchemaTab component.
 *
 * @param {Object} props - Component props
 */
function SchemaTab( {
	postTitle,
	metaDescription,
	snippetUrl,
	meta,
	updateMeta,
	getMeta,
} ) {
	const schemaType = getMeta( '_seo_maestro_schema_type', '' );

	// Generate JSON-LD preview
	const jsonLdPreview = useMemo( () => {
		if ( ! schemaType ) {
			return '';
		}

		const obj = {
			'@context': 'https://schema.org',
			'@type': schemaType,
			name: postTitle || '',
			description: metaDescription || '',
		};

		if ( snippetUrl ) {
			obj.url = snippetUrl;
		}

		return JSON.stringify( obj, null, 2 );
	}, [ schemaType, postTitle, metaDescription, snippetUrl ] );

	return (
		<div className="seo-maestro-schema-tab">
			<SelectControl
				label={ __( 'Schema Type', 'seo-maestro' ) }
				value={ schemaType }
				options={ SCHEMA_TYPE_OPTIONS }
				onChange={ useCallback(
					( value ) => updateMeta( '_seo_maestro_schema_type', value ),
					[ updateMeta ]
				) }
				help={ __( 'Select the structured data type for this content.', 'seo-maestro' ) }
			/>

			{ schemaType ? (
				<div className="seo-maestro-schema-preview">
					<div className="seo-maestro-schema-preview-label">
						{ __( 'JSON-LD Preview', 'seo-maestro' ) }
					</div>
					<pre className="seo-maestro-schema-preview-code">
						{ jsonLdPreview }
					</pre>
				</div>
			) : (
				<p className="seo-maestro-schema-empty">
					{ __( 'Select a schema type to see the JSON-LD preview.', 'seo-maestro' ) }
				</p>
			) }
		</div>
	);
}

export default SchemaTab;
