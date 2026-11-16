<?php
/**
 * The post's Facebook and Twitter image fields, as the social image generator sees them.
 *
 * @package StatuteSeo\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\OgImage;

defined( 'ABSPATH' ) || exit;

/**
 * Tells a generated social image from one the owner set, and swaps in a new render or a used preview.
 *
 * A field holds a generated image when its attachment was imported from
 * Statute Cloud by {@see OgImageMediaImporter} (it carries the source URL
 * meta). An uploaded or picked image, or a pasted URL, was set manually and
 * is never replaced.
 *
 * @since 1.0.0
 */
final class OgImageFields {

    /**
     * URL and attachment ID meta of each network's image field.
     *
     * @since 1.0.0
     *
     * @var array<string, array{url: string, id: string}>
     */
    public const FIELDS = array(
        'facebook' => array(
            'url' => '_statute_seo_facebook_image',
            'id'  => '_statute_seo_facebook_image_id',
        ),
        'twitter'  => array(
            'url' => '_statute_seo_twitter_image',
            'id'  => '_statute_seo_twitter_image_id',
        ),
    );

    /**
     * Whether any image field of the post holds a generated social image.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when a re-render would replace something.
     */
    public function uses_generated( int $post_id ): bool {
        return array() !== $this->generated_networks( $post_id );
    }

    /**
     * Put a new render in every field that holds a generated social image.
     *
     * @since 1.0.0
     *
     * @param int    $post_id       Post ID.
     * @param int    $attachment_id Attachment ID of the new render.
     * @param string $url           Its URL.
     *
     * @return string[] Networks whose field now holds the new render (`facebook`, `twitter`).
     */
    public function replace_generated( int $post_id, int $attachment_id, string $url ): array {
        $networks = $this->generated_networks( $post_id );
        foreach ( $networks as $network ) {
            update_post_meta( $post_id, self::FIELDS[ $network ]['url'], $url );
            update_post_meta( $post_id, self::FIELDS[ $network ]['id'], (string) $attachment_id );
        }

        return $networks;
    }

    /**
     * Put an image in the Facebook and Twitter image fields.
     *
     * Used when the author chooses to use a social image they previewed.
     *
     * @since 1.0.0
     *
     * @param int    $post_id       Post ID.
     * @param int    $attachment_id Attachment ID of the image.
     * @param string $url           Its URL.
     *
     * @return string[] Networks whose field now holds the image (`facebook`, `twitter`).
     */
    public function set_all( int $post_id, int $attachment_id, string $url ): array {
        foreach ( self::FIELDS as $field ) {
            update_post_meta( $post_id, $field['url'], $url );
            update_post_meta( $post_id, $field['id'], (string) $attachment_id );
        }

        return array_keys( self::FIELDS );
    }

    /**
     * Networks whose image field holds an image the owner set: uploaded, picked or pasted.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string[] `facebook` and or `twitter`.
     */
    public function chosen_networks( int $post_id ): array {
        $generated = $this->generated_networks( $post_id );
        $networks  = array();
        foreach ( self::FIELDS as $network => $field ) {
            if ( '' !== (string) get_post_meta( $post_id, $field['url'], true ) && ! in_array( $network, $generated, true ) ) {
                $networks[] = $network;
            }
        }

        return $networks;
    }

    /**
     * Networks whose image field holds a generated social image.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string[] `facebook` and or `twitter`.
     */
    private function generated_networks( int $post_id ): array {
        $networks = array();
        foreach ( self::FIELDS as $network => $field ) {
            $id = (int) get_post_meta( $post_id, $field['id'], true );
            if ( $id > 0 && '' !== (string) get_post_meta( $id, OgImageMediaImporter::SOURCE_META, true ) ) {
                $networks[] = $network;
            }
        }

        return $networks;
    }
}
