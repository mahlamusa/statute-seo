<?php
namespace SeoMaestro\Admin;

use SeoMaestro\Frontend\RichSnippet;
use WP_Post;

/**
 * Rich Snippet meta box on post edit screen for schema type selection and field entry.
 */
class RichSnippetMetaBox {

    /**
     * Register WordPress hooks.
     */
    public function register_hooks(): void {
        add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
        add_action( 'save_post', array( $this, 'save_meta' ), 10, 2 );
        add_action( 'wp_ajax_seo_maestro_get_schema_fields', array( $this, 'ajax_get_schema_fields' ) );
    }

    /**
     * Add the Rich Snippet meta box.
     *
     * @param string $post_type Current post type.
     */
    public function add_meta_box( $post_type ): void {
        $post_types = $this->get_post_types();
        if ( ! in_array( $post_type, $post_types, true ) ) {
            return;
        }

        add_meta_box(
            'seo_maestro_rich_snippet',
            __( 'Rich Snippet', 'seo-maestro' ),
            array( $this, 'render_meta_box' ),
            $post_type,
            'normal',
            'default'
        );
    }

    /**
     * Get the post types that support rich snippets.
     *
     * @return array<string>
     */
    private function get_post_types(): array {
        $types = array( 'post', 'page' );

        if ( RichSnippet::is_module_enabled() ) {
            $types = apply_filters( 'seo_maestro_rich_snippet_post_types', $types );
        }

        return array_filter( array_map( 'sanitize_key', $types ) );
    }

    /**
     * Render the Rich Snippet meta box.
     *
     * @param WP_Post $post Post object.
     */
    public function render_meta_box( WP_Post $post ): void {
        wp_nonce_field( 'seo_maestro_rich_snippet', 'seo_maestro_rich_snippet_nonce' );

        $schema_type = RichSnippet::get_schema_type( $post->ID );
        $schema_data = RichSnippet::get_schema_data( $post->ID );
        $types       = RichSnippet::get_schema_types();

        ?>
        <div class="seo-maestro-rich-snippet">
            <p>
                <label for="seo_maestro_schema_type"><strong><?php esc_html_e( 'Schema Type', 'seo-maestro' ); ?></strong></label><br />
                <select id="seo_maestro_schema_type" name="seo_maestro_schema_type">
                    <?php foreach ( $types as $value => $label ) : ?>
                        <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $schema_type, $value ); ?>><?php echo esc_html( $label ); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>

            <div id="seo-maestro-schema-fields" style="display:<?php echo RichSnippet::is_complex_type( $schema_type ) ? 'block' : 'none'; ?>;">
                <?php
                if ( RichSnippet::is_complex_type( $schema_type ) ) {
                    $fields = RichSnippet::get_schema_type_fields( $schema_type );
                    foreach ( $fields as $field_key => $field_def ) {
                        $this->render_field( $field_key, $field_def, $schema_data );
                    }
                }
                ?>
            </div>

            <p class="description">
                <?php esc_html_e( 'Select a schema type to enable rich snippet markup for this content. Fields below are used to populate the structured data.', 'seo-maestro' ); ?>
            </p>
        </div>

        <script type="text/javascript">
        jQuery(function($) {
            var $select = $('#seo_maestro_schema_type');
            var $fields = $('#seo-maestro-schema-fields');
            var complexTypes = <?php echo wp_json_encode( RichSnippet::$complex_types ); ?>;
            var loading = false;

            $select.on('change', function() {
                var type = $(this).val();

                if ($.inArray(type, complexTypes) === -1) {
                    $fields.hide();
                    return;
                }

                $fields.show();
                if (loading) return;
                loading = true;
                $fields.html('<p><em><?php esc_html_e( 'Loading fields...', 'seo-maestro' ); ?></em></p>');

                $.post(ajaxurl, {
                    action: 'seo_maestro_get_schema_fields',
                    schema_type: type,
                    post_id: $('#post_ID').val(),
                    nonce: '<?php echo esc_js( wp_create_nonce( 'seo_maestro_rich_snippet' ) ); ?>'
                }, function(response) {
                    if (response.success) {
                        $fields.html(response.data);
                    } else {
                        $fields.html('<p><em><?php esc_html_e( 'Could not load fields.', 'seo-maestro' ); ?></em></p>');
                    }
                    loading = false;
                });
            });
        });
        </script>
        <?php
    }

    /**
     * Render a single schema field.
     *
     * @param string $key     Field key.
     * @param array  $def     Field definition.
     * @param array  $data    Current schema data.
     * @param int    $index   Index for repeater items.
     */
    private function render_field( $key, $def, $data, $index = 0 ): void {
        $value   = isset( $data[ $key ] ) ? $data[ $key ] : '';
        $label   = isset( $def['label'] ) ? $def['label'] : $key;
        $type    = isset( $def['type'] ) ? $def['type'] : 'text';
        $req     = ! empty( $def['required'] ) ? ' <span class="required">*</span>' : '';
        $base_id = 'seo_maestro_schema_' . ( 0 === $index ? '' : $index . '_' ) . $key;

        switch ( $type ) {
            case 'textarea':
                ?>
                <p>
                    <label for="<?php echo esc_attr( $base_id ); ?>"><strong><?php echo esc_html( $label ); ?></strong><?php echo $req; ?></label><br />
                    <textarea id="<?php echo esc_attr( $base_id ); ?>" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>]" rows="3" class="widefat"><?php echo esc_textarea( is_string( $value ) ? $value : '' ); ?></textarea>
                </p>
                <?php
                break;

            case 'number':
                $min = isset( $def['min'] ) ? floatval( $def['min'] ) : '';
                $max = isset( $def['max'] ) ? floatval( $def['max'] ) : '';
                ?>
                <p>
                    <label for="<?php echo esc_attr( $base_id ); ?>"><strong><?php echo esc_html( $label ); ?></strong><?php echo $req; ?></label><br />
                    <input type="number" id="<?php echo esc_attr( $base_id ); ?>" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $value ); ?>" step="0.1" <?php if ( '' !== $min ) : ?>min="<?php echo esc_attr( $min ); ?>"<?php endif; ?> <?php if ( '' !== $max ) : ?>max="<?php echo esc_attr( $max ); ?>"<?php endif; ?> class="widefat" />
                </p>
                <?php
                break;

            case 'url':
                ?>
                <p>
                    <label for="<?php echo esc_attr( $base_id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label><br />
                    <input type="url" id="<?php echo esc_attr( $base_id ); ?>" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_url( is_string( $value ) ? $value : '' ); ?>" class="widefat" />
                </p>
                <?php
                break;

            case 'date':
            case 'datetime':
                ?>
                <p>
                    <label for="<?php echo esc_attr( $base_id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label><br />
                    <input type="<?php echo 'datetime' === $type ? 'datetime-local' : 'date'; ?>" id="<?php echo esc_attr( $base_id ); ?>" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( is_string( $value ) ? $value : '' ); ?>" class="widefat" />
                </p>
                <?php
                break;

            case 'duration':
                ?>
                <p>
                    <label for="<?php echo esc_attr( $base_id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label><br />
                    <input type="text" id="<?php echo esc_attr( $base_id ); ?>" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( is_string( $value ) ? $value : '' ); ?>" placeholder="e.g. PT30M, 1H30M" class="widefat" />
                    <span class="description"><?php esc_html_e( 'ISO 8601 duration (e.g. PT30M, PT1H30M, P1DT2H).', 'seo-maestro' ); ?></span>
                </p>
                <?php
                break;

            case 'image':
                $image_id   = intval( $value );
                $image_url  = $image_id ? wp_get_attachment_url( $image_id ) : '';
                ?>
                <p>
                    <label for="<?php echo esc_attr( $base_id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label><br />
                    <input type="hidden" id="<?php echo esc_attr( $base_id ); ?>" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $image_id ); ?>" />
                    <button type="button" class="button seo-maestro-image-select" data-target="<?php echo esc_attr( $base_id ); ?>"><?php esc_html_e( 'Select Image', 'seo-maestro' ); ?></button>
                    <?php if ( $image_url ) : ?>
                        <button type="button" class="button seo-maestro-image-remove" data-target="<?php echo esc_attr( $base_id ); ?>"><?php esc_html_e( 'Remove', 'seo-maestro' ); ?></button>
                        <br /><img src="<?php echo esc_url( $image_url ); ?>" alt="" style="max-width:200px;margin-top:8px;" />
                    <?php endif; ?>
                </p>
                <?php
                break;

            case 'select':
                $options = isset( $def['options'] ) ? $def['options'] : array();
                ?>
                <p>
                    <label for="<?php echo esc_attr( $base_id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label><br />
                    <select id="<?php echo esc_attr( $base_id ); ?>" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>]">
                        <option value=""><?php esc_html_e( '— Select —', 'seo-maestro' ); ?></option>
                        <?php foreach ( $options as $opt ) : ?>
                            <option value="<?php echo esc_attr( $opt ); ?>" <?php selected( $value, $opt ); ?>><?php echo esc_html( $opt ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>
                <?php
                break;

            case 'repeater_text':
                $items = is_array( $value ) ? $value : ( '' !== $value ? array( $value ) : array() );
                ?>
                <p>
                    <strong><?php echo esc_html( $label ); ?></strong>
                    <button type="button" class="button seo-maestro-add-item" data-repeater="<?php echo esc_attr( $key ); ?>">+ <?php esc_html_e( 'Add', 'seo-maestro' ); ?></button>
                </p>
                <div class="seo-maestro-repeater" data-repeater="<?php echo esc_attr( $key ); ?>">
                    <?php foreach ( $items as $i => $item ) : ?>
                        <p class="seo-maestro-repeater-item">
                            <input type="text" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>][]" value="<?php echo esc_attr( is_string( $item ) ? $item : '' ); ?>" class="widefat" />
                            <button type="button" class="button seo-maestro-remove-item">&times;</button>
                        </p>
                    <?php endforeach; ?>
                </div>
                <?php
                break;

            case 'repeater_step':
                $steps = is_array( $value ) ? $value : array();
                ?>
                <p>
                    <strong><?php echo esc_html( $label ); ?></strong>
                    <button type="button" class="button seo-maestro-add-step" data-repeater="<?php echo esc_attr( $key ); ?>">+ <?php esc_html_e( 'Add Step', 'seo-maestro' ); ?></button>
                </p>
                <div class="seo-maestro-repeater" data-repeater="<?php echo esc_attr( $key ); ?>">
                    <?php foreach ( $steps as $i => $step ) : ?>
                        <div class="seo-maestro-step-item" style="border:1px solid #ccd0d4;padding:10px;margin-bottom:8px;background:#fff;">
                            <p>
                                <label><strong><?php esc_html_e( 'Step Name', 'seo-maestro' ); ?></strong></label><br />
                                <input type="text" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>][<?php echo $i; ?>][name]" value="<?php echo esc_attr( isset( $step['name'] ) ? $step['name'] : '' ); ?>" class="widefat" />
                            </p>
                            <p>
                                <label><strong><?php esc_html_e( 'Step Text', 'seo-maestro' ); ?></strong></label><br />
                                <textarea name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>][<?php echo $i; ?>][text]" rows="2" class="widefat"><?php echo esc_textarea( isset( $step['text'] ) ? $step['text'] : '' ); ?></textarea>
                            </p>
                            <button type="button" class="button seo-maestro-remove-item">&times; <?php esc_html_e( 'Remove Step', 'seo-maestro' ); ?></button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php
                break;

            case 'repeater_faq':
                $items = is_array( $value ) ? $value : array();
                ?>
                <p>
                    <strong><?php echo esc_html( $label ); ?></strong>
                    <button type="button" class="button seo-maestro-add-faq" data-repeater="<?php echo esc_attr( $key ); ?>">+ <?php esc_html_e( 'Add Question', 'seo-maestro' ); ?></button>
                </p>
                <div class="seo-maestro-repeater" data-repeater="<?php echo esc_attr( $key ); ?>">
                    <?php foreach ( $items as $i => $item ) : ?>
                        <div class="seo-maestro-faq-item" style="border:1px solid #ccd0d4;padding:10px;margin-bottom:8px;background:#fff;">
                            <p>
                                <label><strong><?php esc_html_e( 'Question', 'seo-maestro' ); ?></strong></label><br />
                                <input type="text" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>][<?php echo $i; ?>][name]" value="<?php echo esc_attr( isset( $item['name'] ) ? $item['name'] : '' ); ?>" class="widefat" />
                            </p>
                            <p>
                                <label><strong><?php esc_html_e( 'Answer', 'seo-maestro' ); ?></strong></label><br />
                                <textarea name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>][<?php echo $i; ?>][acceptedAnswer]" rows="2" class="widefat"><?php echo esc_textarea( isset( $item['acceptedAnswer'] ) ? $item['acceptedAnswer'] : '' ); ?></textarea>
                            </p>
                            <button type="button" class="button seo-maestro-remove-item">&times; <?php esc_html_e( 'Remove', 'seo-maestro' ); ?></button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php
                break;

            case 'nutrition':
                $nutrition = is_array( $value ) ? $value : array();
                $nutrition_fields = array(
                    'calories'             => __( 'Calories', 'seo-maestro' ),
                    'fatContent'           => __( 'Fat', 'seo-maestro' ),
                    'saturatedFatContent'  => __( 'Saturated Fat', 'seo-maestro' ),
                    'carbohydrateContent'  => __( 'Carbohydrates', 'seo-maestro' ),
                    'fiberContent'         => __( 'Fiber', 'seo-maestro' ),
                    'proteinContent'       => __( 'Protein', 'seo-maestro' ),
                    'sodiumContent'        => __( 'Sodium', 'seo-maestro' ),
                    'sugarContent'         => __( 'Sugar', 'seo-maestro' ),
                );
                ?>
                <p><strong><?php echo esc_html( $label ); ?></strong></p>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                    <?php foreach ( $nutrition_fields as $nf_key => $nf_label ) : ?>
                        <p>
                            <label for="<?php echo esc_attr( $base_id . '_' . $nf_key ); ?>"><?php echo esc_html( $nf_label ); ?></label><br />
                            <input type="text" id="<?php echo esc_attr( $base_id . '_' . $nf_key ); ?>" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>][<?php echo esc_attr( $nf_key ); ?>]" value="<?php echo esc_attr( isset( $nutrition[ $nf_key ] ) ? $nutrition[ $nf_key ] : '' ); ?>" class="widefat" />
                        </p>
                    <?php endforeach; ?>
                </div>
                <?php
                break;

            case 'offer':
                $offer = is_array( $value ) ? $value : array();
                $offer_defaults = array(
                    'price'        => isset( $offer['price'] ) ? $offer['price'] : '',
                    'currency'     => isset( $offer['currency'] ) ? $offer['currency'] : 'USD',
                    'availability' => isset( $offer['availability'] ) ? $offer['availability'] : 'https://schema.org/InStock',
                );
                ?>
                <p><strong><?php echo esc_html( $label ); ?></strong></p>
                <p>
                    <label><?php esc_html_e( 'Price', 'seo-maestro' ); ?></label><br />
                    <input type="text" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>][price]" value="<?php echo esc_attr( $offer_defaults['price'] ); ?>" class="widefat" />
                </p>
                <p>
                    <label><?php esc_html_e( 'Currency', 'seo-maestro' ); ?></label><br />
                    <input type="text" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>][currency]" value="<?php echo esc_attr( $offer_defaults['currency'] ); ?>" class="widefat" />
                </p>
                <p>
                    <label><?php esc_html_e( 'Availability', 'seo-maestro' ); ?></label><br />
                    <select name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>][availability]">
                        <option value="https://schema.org/InStock" <?php selected( $offer_defaults['availability'], 'https://schema.org/InStock' ); ?>><?php esc_html_e( 'In Stock', 'seo-maestro' ); ?></option>
                        <option value="https://schema.org/OutOfStock" <?php selected( $offer_defaults['availability'], 'https://schema.org/OutOfStock' ); ?>><?php esc_html_e( 'Out of Stock', 'seo-maestro' ); ?></option>
                        <option value="https://schema.org/PreOrder" <?php selected( $offer_defaults['availability'], 'https://schema.org/PreOrder' ); ?>><?php esc_html_e( 'Pre-Order', 'seo-maestro' ); ?></option>
                    </select>
                </p>
                <?php
                break;

            default:
                ?>
                <p>
                    <label for="<?php echo esc_attr( $base_id ); ?>"><strong><?php echo esc_html( $label ); ?></strong><?php echo $req; ?></label><br />
                    <input type="text" id="<?php echo esc_attr( $base_id ); ?>" name="seo_maestro_schema[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( is_string( $value ) ? $value : '' ); ?>" class="widefat" />
                </p>
                <?php
                break;
        }
    }

    /**
     * Save the Rich Snippet meta box fields.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public function save_meta( $post_id, WP_Post $post ): void {
        if ( ! isset( $_POST['seo_maestro_rich_snippet_nonce'] ) ) {
            return;
        }
        if ( ! wp_verify_nonce( $_POST['seo_maestro_rich_snippet_nonce'], 'seo_maestro_rich_snippet' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        // Save schema type.
        if ( isset( $_POST['seo_maestro_schema_type'] ) ) {
            $type = sanitize_text_field( wp_unslash( $_POST['seo_maestro_schema_type'] ) );
            $allowed = array_keys( RichSnippet::get_schema_types() );
            if ( in_array( $type, $allowed, true ) ) {
                update_post_meta( $post_id, '_seo_maestro_schema_type', $type );
            }
        }

        // Save schema data.
        if ( isset( $_POST['seo_maestro_schema'] ) && is_array( $_POST['seo_maestro_schema'] ) ) {
            $raw_data = wp_unslash( $_POST['seo_maestro_schema'] );
            $clean    = $this->sanitize_schema_data( $raw_data );
            update_post_meta( $post_id, '_seo_maestro_schema_data', wp_json_encode( $clean, JSON_UNESCAPED_SLASHES ) );
        }
    }

    /**
     * Recursively sanitize schema data.
     *
     * @param mixed $data Raw schema data.
     * @return mixed
     */
    private function sanitize_schema_data( $data ) {
        if ( ! is_array( $data ) ) {
            return sanitize_text_field( $data );
        }

        $clean = array();
        foreach ( $data as $key => $value ) {
            if ( is_array( $value ) ) {
                // Check if associative (step, faq, offer, nutrition objects).
                if ( $this->is_associative( $value ) ) {
                    $clean[ $key ] = $this->sanitize_schema_data( $value );
                } else {
                    // Indexed array (repeater_text items).
                    $clean[ $key ] = array_map( 'sanitize_text_field', array_filter( $value ) );
                }
            } else {
                $clean[ $key ] = sanitize_text_field( $value );
            }
        }

        return $clean;
    }

    /**
     * Check if an array is associative (object-like) vs indexed (list-like).
     *
     * @param array $arr Array to check.
     * @return bool
     */
    private function is_associative( array $arr ): bool {
        if ( empty( $arr ) ) {
            return false;
        }
        return array_keys( $arr ) !== range( 0, count( $arr ) - 1 );
    }

    /**
     * AJAX handler for loading schema fields when type changes.
     */
    public function ajax_get_schema_fields(): void {
        check_ajax_referer( 'seo_maestro_rich_snippet', 'nonce' );

        $type     = isset( $_POST['schema_type'] ) ? sanitize_text_field( wp_unslash( $_POST['schema_type'] ) ) : '';
        $post_id  = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;

        if ( ! RichSnippet::is_complex_type( $type ) ) {
            wp_send_json_error();
        }

        $data   = $post_id ? RichSnippet::get_schema_data( $post_id ) : array();
        $fields = RichSnippet::get_schema_type_fields( $type );

        ob_start();
        foreach ( $fields as $field_key => $field_def ) {
            $this->render_field( $field_key, $field_def, $data );
        }
        $html = ob_get_clean();

        wp_send_json_success( $html );
    }
}
