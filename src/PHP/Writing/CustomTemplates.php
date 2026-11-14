<?php
/**
 * Custom writing templates store.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the site's custom writing templates.
 *
 * Templates are site-wide and kept as posts of the private post type
 * `statute_seo_ai_tpl` (not public, not in the REST API on its own): the
 * name is the title, the instructions the content, the description the
 * excerpt, and the rest (category, form fields, default voice and tier, and
 * a stable `uid` that settings import matches on) one post meta array.
 * Every write goes through {@see CustomTemplateSanitizer}. Used by the
 * templates REST routes, the tool runs that start from a template, and the
 * settings export and import.
 *
 * @since 1.0.0
 */
class CustomTemplates {

    /**
     * Post type of a template.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const POST_TYPE = 'statute_seo_ai_tpl';

    /**
     * Post meta key of the template settings.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const META = '_statute_seo_tpl';

    /**
     * Most templates a site may have.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_TEMPLATES = 100;

    /**
     * Template validator.
     *
     * @since 1.0.0
     *
     * @var CustomTemplateSanitizer
     */
    private CustomTemplateSanitizer $sanitizer;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CustomTemplateSanitizer $sanitizer Template validator.
     */
    public function __construct( CustomTemplateSanitizer $sanitizer ) {
        $this->sanitizer = $sanitizer;
    }

    /**
     * Register the template post type.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function register_post_type(): void {
        register_post_type(
            self::POST_TYPE,
            array(
                'label'               => __( 'AI templates', 'statute-seo' ),
                'public'              => false,
                'publicly_queryable'  => false,
                'exclude_from_search' => true,
                'show_ui'             => false,
                'show_in_nav_menus'   => false,
                'show_in_rest'        => false,
                'rewrite'             => false,
                'query_var'           => false,
                'can_export'          => false,
                'supports'            => array( 'title', 'editor', 'excerpt' ),
            )
        );
    }

    /**
     * Every template, by name.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>> Templates, see {@see self::to_array()}.
     */
    public function all(): array {
        $posts = get_posts(
            array(
                'post_type'        => self::POST_TYPE,
                'post_status'      => 'publish',
                'numberposts'      => self::MAX_TEMPLATES,
                'orderby'          => 'title',
                'order'            => 'ASC',
                'suppress_filters' => true,
            )
        );

        return array_map( array( $this, 'to_array' ), $posts );
    }

    /**
     * One template.
     *
     * @since 1.0.0
     *
     * @param int $id Template ID.
     *
     * @return array<string, mixed>|null The template, or null when there is none with this ID.
     */
    public function get( int $id ): ?array {
        $post = $id > 0 ? get_post( $id ) : null;

        return $post instanceof WP_Post && self::POST_TYPE === $post->post_type && 'publish' === $post->post_status ? $this->to_array( $post ) : null;
    }

    /**
     * Create a template.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $fields Raw template fields.
     *
     * @return array<string, mixed>|WP_Error The saved template, or the validation error, `too_many_templates` (400) or `template_not_saved` (500).
     */
    public function create( array $fields ): array|WP_Error {
        if ( $this->count() >= self::MAX_TEMPLATES ) {
            /* translators: %d: most templates a site can have */
            return new WP_Error( 'too_many_templates', sprintf( __( 'A site can have up to %d templates. Delete one first.', 'statute-seo' ), self::MAX_TEMPLATES ), array( 'status' => 400 ) );
        }

        $clean = $this->sanitizer->clean( $fields );
        if ( is_wp_error( $clean ) ) {
            return $clean;
        }

        return $this->save( 0, $clean, wp_generate_uuid4() );
    }

    /**
     * Update a template.
     *
     * @since 1.0.0
     *
     * @param int                  $id     Template ID.
     * @param array<string, mixed> $fields Raw template fields.
     *
     * @return array<string, mixed>|WP_Error The saved template, or `template_not_found` (404), the validation error or `template_not_saved` (500).
     */
    public function update( int $id, array $fields ): array|WP_Error {
        $current = $this->get( $id );
        if ( null === $current ) {
            return $this->not_found();
        }

        $clean = $this->sanitizer->clean( $fields );
        if ( is_wp_error( $clean ) ) {
            return $clean;
        }

        return $this->save( $id, $clean, $current['uid'] );
    }

    /**
     * Delete a template.
     *
     * @since 1.0.0
     *
     * @param int $id Template ID.
     *
     * @return true|WP_Error True, or `template_not_found` (404).
     */
    public function delete( int $id ): bool|WP_Error {
        if ( null === $this->get( $id ) ) {
            return $this->not_found();
        }
        wp_delete_post( $id, true );

        return true;
    }

    /**
     * The templates for a settings export, without site-specific IDs.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>> Templates.
     */
    public function export(): array {
        return array_map(
            static function ( array $template ): array {
                unset( $template['id'], $template['custom'] );
                return $template;
            },
            $this->all()
        );
    }

    /**
     * Import templates from a settings export.
     *
     * A template whose `uid` the site already has replaces it; any other is
     * added. A default voice this site does not have is dropped, so the
     * template uses the site's default voice.
     *
     * @since 1.0.0
     *
     * @param mixed $templates Templates from an export file.
     *
     * @return array{imported: int, skipped: string[]} How many were saved, and the names (or positions) of those that were not, with the reason.
     */
    public function import( $templates ): array {
        $existing = array();
        foreach ( $this->all() as $template ) {
            $existing[ $template['uid'] ] = $template['id'];
        }

        $imported = 0;
        $skipped  = array();
        foreach ( is_array( $templates ) ? array_values( $templates ) : array() as $index => $template ) {
            $label = is_array( $template ) && isset( $template['name'] ) && is_string( $template['name'] ) ? sanitize_text_field( $template['name'] ) : '#' . ( $index + 1 );
            if ( ! is_array( $template ) ) {
                $skipped[] = $label;
                continue;
            }

            if ( isset( $template['voice_id'] ) && is_string( $template['voice_id'] ) && '' !== $template['voice_id'] && ! $this->sanitizer->has_voice( $template['voice_id'] ) ) {
                $template['voice_id'] = '';
            }

            $uid = isset( $template['uid'] ) && is_string( $template['uid'] ) ? substr( sanitize_key( $template['uid'] ), 0, 64 ) : '';
            $id  = '' !== $uid && isset( $existing[ $uid ] ) ? $existing[ $uid ] : 0;
            if ( 0 === $id && $this->count() >= self::MAX_TEMPLATES ) {
                $skipped[] = $label . ': ' . __( 'the site has the most templates it can have', 'statute-seo' );
                continue;
            }

            $clean = $this->sanitizer->clean( $template );
            if ( is_wp_error( $clean ) ) {
                $skipped[] = $label . ': ' . $clean->get_error_message();
                continue;
            }

            $saved = $this->save( $id, $clean, '' === $uid ? wp_generate_uuid4() : $uid );
            if ( is_wp_error( $saved ) ) {
                $skipped[] = $label . ': ' . $saved->get_error_message();
                continue;
            }
            $existing[ $saved['uid'] ] = $saved['id'];
            ++$imported;
        }

        return array(
            'imported' => $imported,
            'skipped'  => $skipped,
        );
    }

    /**
     * Save a clean template.
     *
     * @since 1.0.0
     *
     * @param int                  $id    Template ID, or 0 for a new one.
     * @param array<string, mixed> $clean Clean template.
     * @param string               $uid   Stable template ID.
     *
     * @return array<string, mixed>|WP_Error The saved template, or `template_not_saved` (500).
     */
    private function save( int $id, array $clean, string $uid ): array|WP_Error {
        $post = array(
            'post_type'    => self::POST_TYPE,
            'post_status'  => 'publish',
            'post_title'   => $clean['name'],
            'post_content' => $clean['instructions'],
            'post_excerpt' => $clean['description'],
        );
        if ( $id > 0 ) {
            $post['ID'] = $id;
        }

        // The fields are already plain text. Without unfiltered_html, the kses save filters would encode entities again (Q&A becoming Q&amp;A), which the AI and the editor would then show.
        $kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
        if ( $kses ) {
            kses_remove_filters();
        }
        $saved = $id > 0 ? wp_update_post( wp_slash( $post ), true, false ) : wp_insert_post( wp_slash( $post ), true, false );
        if ( $kses ) {
            kses_init_filters();
        }
        if ( is_wp_error( $saved ) || 0 === (int) $saved ) {
            return new WP_Error( 'template_not_saved', __( 'The template could not be saved. Try again.', 'statute-seo' ), array( 'status' => 500 ) );
        }

        update_post_meta(
            (int) $saved,
            self::META,
            wp_slash(
                array(
                    'uid'      => $uid,
                    'category' => $clean['category'],
                    'fields'   => $clean['fields'],
                    'voice_id' => $clean['voice_id'],
                    'tier'     => $clean['tier'],
                )
            )
        );

        return $this->get( (int) $saved ) ?? new WP_Error( 'template_not_saved', __( 'The template could not be saved. Try again.', 'statute-seo' ), array( 'status' => 500 ) );
    }

    /**
     * A template post as an array.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Template post.
     *
     * @return array{id: int, uid: string, name: string, category: string, description: string, fields: array<int, array<string, mixed>>, instructions: string, voice_id: string, tier: string, custom: bool} Template.
     */
    private function to_array( WP_Post $post ): array {
        $meta = get_post_meta( $post->ID, self::META, true );
        $meta = is_array( $meta ) ? $meta : array();

        return array(
            'id'           => (int) $post->ID,
            'uid'          => isset( $meta['uid'] ) && is_string( $meta['uid'] ) ? $meta['uid'] : '',
            'name'         => (string) $post->post_title,
            'category'     => isset( $meta['category'] ) && is_string( $meta['category'] ) ? $meta['category'] : 'other',
            'description'  => (string) $post->post_excerpt,
            'fields'       => ToolFieldSchema::clean_all( $meta['fields'] ?? array(), CustomTemplateSanitizer::MAX_FIELDS ),
            'instructions' => (string) $post->post_content,
            'voice_id'     => isset( $meta['voice_id'] ) && is_string( $meta['voice_id'] ) ? $meta['voice_id'] : '',
            'tier'         => isset( $meta['tier'] ) && in_array( $meta['tier'], WritingRunRequest::TIERS, true ) ? $meta['tier'] : 'standard',
            'custom'       => true,
        );
    }

    /**
     * How many templates the site has.
     *
     * @since 1.0.0
     *
     * @return int Count.
     */
    private function count(): int {
        $counts = wp_count_posts( self::POST_TYPE );

        return isset( $counts->publish ) ? (int) $counts->publish : 0;
    }

    /**
     * A 404 error for a template that does not exist.
     *
     * @since 1.0.0
     *
     * @return WP_Error Error.
     */
    private function not_found(): WP_Error {
        return new WP_Error( 'template_not_found', __( 'That template does not exist.', 'statute-seo' ), array( 'status' => 404 ) );
    }
}
