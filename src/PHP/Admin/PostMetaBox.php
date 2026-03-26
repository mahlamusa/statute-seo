<?php
namespace SeoMaestro\Admin;

use SeoMaestro\Meta\MetaFields;
use SeoMaestro\Settings;
use SeoMaestro\Services\ModuleRegistry;
use SeoMaestro\Frontend\WooCommerce;
use WP_Post;

/**
 * SEO meta box on post edit screen for enabled post types.
 */
class PostMetaBox {

    /**
     * Register add_meta_boxes and save_post hooks.
     */
    public function register_hooks(): void {
        add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
        add_action( 'save_post', array( $this, 'save_meta' ), 10, 2 );
    }

    /**
     * Get enabled post types from settings.
     *
     * @return string[]
     */
    private function get_post_types(): array {
        $post_types = Settings::get_raw( 'optimization', 'post_types', array( 'post', 'page' ) ) ;
        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }

        if ( function_exists( 'is_bbpress' ) ) {
            $post_types = array_unique( array_merge( $post_types, array( 'forum', 'topic', 'reply' ) ) );
        }

        if ( ModuleRegistry::is_enabled( 'web-stories' ) ) {
            $post_types[] = 'web-story';
        }

        if ( WooCommerce::is_module_enabled() ) {
            $post_types[] = 'product';
        }

        return array_filter( array_map( 'sanitize_key', $post_types ) );
    }

    /**
     * Add SEO Maestro meta box to enabled post types.
     *
     * @param string $post_type Current post type.
     */
    public function add_meta_box( string $post_type ): void {
        $post_types = $this->get_post_types();
        if ( ! in_array( $post_type, $post_types, true ) ) {
            return;
        }

        add_meta_box(
            'seo_maestro',
            __( 'SEO Maestro', 'seo-maestro' ),
            array( $this, 'render_meta_box' ),
            $post_type,
            'normal',
            'default'
        );
    }

    /**
     * Render meta box content.
     *
     * @param WP_Post $post Post object.
     */
    public function render_meta_box( WP_Post $post ): void {
        wp_nonce_field( 'seo_maestro_meta_box', 'seo_maestro_meta_box_nonce' );

        $title            = get_post_meta( $post->ID, '_seo_maestro_title', true );
        $meta_description = get_post_meta( $post->ID, '_seo_maestro_meta_description', true );
        $focus_keywords   = get_post_meta( $post->ID, '_seo_maestro_focus_keywords', true );
        $h1_tag           = get_post_meta( $post->ID, '_seo_maestro_h1_tag', true );
        $geo_target       = get_post_meta( $post->ID, '_seo_maestro_geo_target', true );
        $pillar_content   = (bool) get_post_meta( $post->ID, '_seo_maestro_pillar_content', true );

        // WooCommerce product-specific fields.
        $wc_brand = '';
        $wc_gtin  = '';
        $wc_mpn   = '';
        if ( 'product' === $post->post_type ) {
            $wc_brand = get_post_meta( $post->ID, '_seo_maestro_brand', true );
            $wc_gtin  = get_post_meta( $post->ID, '_seo_maestro_gtin', true );
            $wc_mpn   = get_post_meta( $post->ID, '_seo_maestro_mpn', true );
        }

        if ( is_array( $focus_keywords ) ) {
            $focus_keywords = implode( ', ', $focus_keywords );
        }
        $focus_keywords = is_string( $focus_keywords ) ? $focus_keywords : '';

        ?>
        <div class="seo-maestro-meta-box">
            <p>
                <label>
                    <input type="checkbox" name="seo_maestro_pillar_content" value="1" <?php checked( $pillar_content ); ?> />
                    <?php esc_html_e( 'This post is Pillar Content', 'seo-maestro' ); ?>
                </label>
            </p>
            <p>
                <label for="seo_maestro_title"><strong><?php esc_html_e( 'SEO Title', 'seo-maestro' ); ?></strong></label>
                <input type="text" id="seo_maestro_title" name="seo_maestro_title" value="<?php echo esc_attr( $title ); ?>" class="widefat" />
            </p>
            <p>
                <label for="seo_maestro_meta_description"><strong><?php esc_html_e( 'Meta Description', 'seo-maestro' ); ?></strong></label>
                <textarea id="seo_maestro_meta_description" name="seo_maestro_meta_description" rows="3" class="widefat"><?php echo esc_textarea( $meta_description ); ?></textarea>
            </p>
            <p>
                <label for="seo_maestro_focus_keywords"><strong><?php esc_html_e( 'Focus Keywords', 'seo-maestro' ); ?></strong></label>
                <input type="text" id="seo_maestro_focus_keywords" name="seo_maestro_focus_keywords" value="<?php echo esc_attr( $focus_keywords ); ?>" class="widefat" placeholder="<?php esc_attr_e( 'Comma-separated, max 5', 'seo-maestro' ); ?>" />
            </p>
            <p>
                <label for="seo_maestro_h1_tag"><strong><?php esc_html_e( 'H1 Tag', 'seo-maestro' ); ?></strong></label>
                <input type="text" id="seo_maestro_h1_tag" name="seo_maestro_h1_tag" value="<?php echo esc_attr( $h1_tag ); ?>" class="widefat" />
            </p>
            <p>
                <label for="seo_maestro_geo_target"><strong><?php esc_html_e( 'Geo Target', 'seo-maestro' ); ?></strong></label>
                <input type="text" id="seo_maestro_geo_target" name="seo_maestro_geo_target" value="<?php echo esc_attr( $geo_target ); ?>" class="widefat" />
            </p>
            <?php if ( 'product' === $post->post_type ) : ?>
            <hr />
            <p>
                <strong><?php esc_html_e( 'WooCommerce Product Data', 'seo-maestro' ); ?></strong>
            </p>
            <p>
                <label for="seo_maestro_brand"><strong><?php esc_html_e( 'Brand', 'seo-maestro' ); ?></strong></label>
                <input type="text" id="seo_maestro_brand" name="seo_maestro_brand" value="<?php echo esc_attr( is_string( $wc_brand ) ? $wc_brand : '' ); ?>" class="widefat" />
            </p>
            <p>
                <label for="seo_maestro_gtin"><strong><?php esc_html_e( 'GTIN (Global Trade Item Number)', 'seo-maestro' ); ?></strong></label>
                <input type="text" id="seo_maestro_gtin" name="seo_maestro_gtin" value="<?php echo esc_attr( is_string( $wc_gtin ) ? $wc_gtin : '' ); ?>" class="widefat" />
            </p>
            <p>
                <label for="seo_maestro_mpn"><strong><?php esc_html_e( 'MPN (Manufacturer Part Number)', 'seo-maestro' ); ?></strong></label>
                <input type="text" id="seo_maestro_mpn" name="seo_maestro_mpn" value="<?php echo esc_attr( is_string( $wc_mpn ) ? $wc_mpn : '' ); ?>" class="widefat" />
            </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Save meta box fields.
     *
     * @param int      $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public function save_meta( int $post_id, WP_Post $post ): void {
        if ( ! isset( $_POST['seo_maestro_meta_box_nonce'] ) ||
            ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['seo_maestro_meta_box_nonce'] ) ), 'seo_maestro_meta_box' ) ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $post_types = $this->get_post_types();
        if ( ! in_array( $post->post_type, $post_types, true ) ) {
            return;
        }

        if ( isset( $_POST['seo_maestro_title'] ) ) {
            update_post_meta( $post_id, '_seo_maestro_title', sanitize_text_field( wp_unslash( $_POST['seo_maestro_title'] ) ) );
        }
        if ( isset( $_POST['seo_maestro_meta_description'] ) ) {
            update_post_meta( $post_id, '_seo_maestro_meta_description', sanitize_textarea_field( wp_unslash( $_POST['seo_maestro_meta_description'] ) ) );
        }
        if ( isset( $_POST['seo_maestro_focus_keywords'] ) ) {
            $keywords = MetaFields::sanitize_keywords( wp_unslash( $_POST['seo_maestro_focus_keywords'] ) );
            update_post_meta( $post_id, '_seo_maestro_focus_keywords', $keywords );
        }
        if ( isset( $_POST['seo_maestro_h1_tag'] ) ) {
            update_post_meta( $post_id, '_seo_maestro_h1_tag', sanitize_text_field( wp_unslash( $_POST['seo_maestro_h1_tag'] ) ) );
        }
        if ( isset( $_POST['seo_maestro_geo_target'] ) ) {
            update_post_meta( $post_id, '_seo_maestro_geo_target', sanitize_text_field( wp_unslash( $_POST['seo_maestro_geo_target'] ) ) );
        }
        update_post_meta( $post_id, '_seo_maestro_pillar_content', ! empty( $_POST['seo_maestro_pillar_content'] ) ? '1' : '0' );

        // WooCommerce product-specific fields.
        if ( 'product' === $post->post_type ) {
            if ( isset( $_POST['seo_maestro_brand'] ) ) {
                update_post_meta( $post_id, '_seo_maestro_brand', sanitize_text_field( wp_unslash( $_POST['seo_maestro_brand'] ) ) );
            }
            if ( isset( $_POST['seo_maestro_gtin'] ) ) {
                update_post_meta( $post_id, '_seo_maestro_gtin', sanitize_text_field( wp_unslash( $_POST['seo_maestro_gtin'] ) ) );
            }
            if ( isset( $_POST['seo_maestro_mpn'] ) ) {
                update_post_meta( $post_id, '_seo_maestro_mpn', sanitize_text_field( wp_unslash( $_POST['seo_maestro_mpn'] ) ) );
            }
        }
    }
}
