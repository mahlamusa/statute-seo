<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Settings;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Utils\SchemaProperties;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Rich Snippet schema integration: per-post schema type selection and custom schema builders.
 *
 * @since 1.0.0
 */
class RichSnippet {

    /**
     * Schema types built by this module (not Article variants), mapped to their builder method.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private const COMPLEX_TYPE_BUILDERS = array(
        'Recipe'              => 'build_recipe_schema',
        'HowTo'               => 'build_howto_schema',
        'FAQ'                 => 'build_faq_schema',
        'Course'              => 'build_course_schema',
        'Event'               => 'build_event_schema',
        'Review'              => 'build_review_schema',
        'Person'              => 'build_person_schema',
        'LocalBusiness'       => 'build_local_business_schema',
        'SoftwareApplication' => 'build_software_application_schema',
    );

    /**
     * Article type variants that override the default Article @type.
     *
     * @var array<string>
     */
    private static $article_types = array(
        'Article',
        'BlogPosting',
        'NewsArticle',
        'TechArticle',
    );

    /**
     * Register hooks.
     */
    public function register_hooks(): void {
        add_filter( 'statute_seo_schema_graph', array( $this, 'add_schema_graph' ) );
    }

    /**
     * Check if the Rich Snippet module is enabled.
     *
     * @return bool
     */
    public static function is_module_enabled(): bool {
        return ModuleRegistry::is_enabled( 'rich-snippet' );
    }

    /**
     * Get all supported schema types.
     *
     * @return array<string, string>
     */
    public static function get_schema_types(): array {
        return array(
            'none'                => __( 'None', 'statute-seo' ),
            'Article'             => __( 'Article', 'statute-seo' ),
            'BlogPosting'         => __( 'BlogPosting', 'statute-seo' ),
            'NewsArticle'         => __( 'NewsArticle', 'statute-seo' ),
            'TechArticle'         => __( 'TechArticle', 'statute-seo' ),
            'Recipe'              => __( 'Recipe', 'statute-seo' ),
            'HowTo'               => __( 'HowTo', 'statute-seo' ),
            'FAQ'                 => __( 'FAQ', 'statute-seo' ),
            'Course'              => __( 'Course', 'statute-seo' ),
            'Event'               => __( 'Event', 'statute-seo' ),
            'Review'              => __( 'Review', 'statute-seo' ),
            'Person'              => __( 'Person', 'statute-seo' ),
            'LocalBusiness'       => __( 'LocalBusiness', 'statute-seo' ),
            'SoftwareApplication' => __( 'SoftwareApplication', 'statute-seo' ),
        );
    }

    /**
     * Get field definitions for a schema type.
     *
     * @param string $type Schema type.
     * @return array
     */
    public static function get_schema_type_fields( $type ): array {
        $fields = array(
            'Recipe'              => array(
                'name'               => array(
                    'type'     => 'text',
                    'required' => true,
                    'label'    => __( 'Recipe Name', 'statute-seo' ),
                ),
                'description'        => array(
                    'type'  => 'textarea',
                    'label' => __( 'Description', 'statute-seo' ),
                ),
                'prepTime'           => array(
                    'type'  => 'duration',
                    'label' => __( 'Prep Time', 'statute-seo' ),
                ),
                'cookTime'           => array(
                    'type'  => 'duration',
                    'label' => __( 'Cook Time', 'statute-seo' ),
                ),
                'totalTime'          => array(
                    'type'  => 'duration',
                    'label' => __( 'Total Time', 'statute-seo' ),
                ),
                'recipeYield'        => array(
                    'type'  => 'text',
                    'label' => __( 'Yield', 'statute-seo' ),
                ),
                'recipeCategory'     => array(
                    'type'  => 'text',
                    'label' => __( 'Category', 'statute-seo' ),
                ),
                'recipeCuisine'      => array(
                    'type'  => 'text',
                    'label' => __( 'Cuisine', 'statute-seo' ),
                ),
                'recipeIngredient'   => array(
                    'type'  => 'repeater_text',
                    'label' => __( 'Ingredients', 'statute-seo' ),
                ),
                'recipeInstructions' => array(
                    'type'  => 'repeater_step',
                    'label' => __( 'Instructions', 'statute-seo' ),
                ),
                'nutrition'          => array(
                    'type'  => 'nutrition',
                    'label' => __( 'Nutrition', 'statute-seo' ),
                ),
                'image'              => array(
                    'type'  => 'image',
                    'label' => __( 'Image', 'statute-seo' ),
                ),
            ),
            'HowTo'               => array(
                'name'          => array(
                    'type'     => 'text',
                    'required' => true,
                    'label'    => __( 'Name', 'statute-seo' ),
                ),
                'description'   => array(
                    'type'  => 'textarea',
                    'label' => __( 'Description', 'statute-seo' ),
                ),
                'estimatedCost' => array(
                    'type'  => 'text',
                    'label' => __( 'Estimated Cost', 'statute-seo' ),
                ),
                'totalTime'     => array(
                    'type'  => 'duration',
                    'label' => __( 'Total Time', 'statute-seo' ),
                ),
                'supply'        => array(
                    'type'  => 'repeater_text',
                    'label' => __( 'Supplies', 'statute-seo' ),
                ),
                'tool'          => array(
                    'type'  => 'repeater_text',
                    'label' => __( 'Tools', 'statute-seo' ),
                ),
                'step'          => array(
                    'type'  => 'repeater_step',
                    'label' => __( 'Steps', 'statute-seo' ),
                ),
                'image'         => array(
                    'type'  => 'image',
                    'label' => __( 'Image', 'statute-seo' ),
                ),
            ),
            'FAQ'                 => array(
                'mainEntity' => array(
                    'type'  => 'repeater_faq',
                    'label' => __( 'Questions', 'statute-seo' ),
                ),
            ),
            'Course'              => array(
                'name'             => array(
                    'type'     => 'text',
                    'required' => true,
                    'label'    => __( 'Course Name', 'statute-seo' ),
                ),
                'description'      => array(
                    'type'  => 'textarea',
                    'label' => __( 'Description', 'statute-seo' ),
                ),
                'provider'         => array(
                    'type'  => 'text',
                    'label' => __( 'Provider', 'statute-seo' ),
                ),
                'educationalLevel' => array(
                    'type'    => 'select',
                    'label'   => __( 'Level', 'statute-seo' ),
                    'options' => array( 'Beginner', 'Intermediate', 'Advanced' ),
                ),
                'timeRequired'     => array(
                    'type'  => 'duration',
                    'label' => __( 'Time Required', 'statute-seo' ),
                ),
                'image'            => array(
                    'type'  => 'image',
                    'label' => __( 'Image', 'statute-seo' ),
                ),
            ),
            'Event'               => array(
                'name'        => array(
                    'type'     => 'text',
                    'required' => true,
                    'label'    => __( 'Event Name', 'statute-seo' ),
                ),
                'description' => array(
                    'type'  => 'textarea',
                    'label' => __( 'Description', 'statute-seo' ),
                ),
                'startDate'   => array(
                    'type'  => 'datetime',
                    'label' => __( 'Start Date', 'statute-seo' ),
                ),
                'endDate'     => array(
                    'type'  => 'datetime',
                    'label' => __( 'End Date', 'statute-seo' ),
                ),
                'location'    => array(
                    'type'  => 'text',
                    'label' => __( 'Location', 'statute-seo' ),
                ),
                'organizer'   => array(
                    'type'  => 'text',
                    'label' => __( 'Organizer', 'statute-seo' ),
                ),
                'offers'      => array(
                    'type'  => 'offer',
                    'label' => __( 'Offers', 'statute-seo' ),
                ),
                'image'       => array(
                    'type'  => 'image',
                    'label' => __( 'Image', 'statute-seo' ),
                ),
            ),
            'Review'              => array(
                'itemReviewed'  => array(
                    'type'     => 'text',
                    'required' => true,
                    'label'    => __( 'Item Reviewed', 'statute-seo' ),
                ),
                'reviewRating'  => array(
                    'type'  => 'number',
                    'label' => __( 'Rating', 'statute-seo' ),
                    'min'   => 1,
                    'max'   => 5,
                ),
                'author'        => array(
                    'type'  => 'text',
                    'label' => __( 'Author', 'statute-seo' ),
                ),
                'reviewBody'    => array(
                    'type'  => 'textarea',
                    'label' => __( 'Review Body', 'statute-seo' ),
                ),
                'datePublished' => array(
                    'type'  => 'date',
                    'label' => __( 'Date Published', 'statute-seo' ),
                ),
            ),
            'Person'              => array(
                'name'     => array(
                    'type'     => 'text',
                    'required' => true,
                    'label'    => __( 'Name', 'statute-seo' ),
                ),
                'jobTitle' => array(
                    'type'  => 'text',
                    'label' => __( 'Job Title', 'statute-seo' ),
                ),
                'url'      => array(
                    'type'  => 'url',
                    'label' => __( 'URL', 'statute-seo' ),
                ),
                'image'    => array(
                    'type'  => 'image',
                    'label' => __( 'Image', 'statute-seo' ),
                ),
            ),
            'LocalBusiness'       => array(
                'name'      => array(
                    'type'     => 'text',
                    'required' => true,
                    'label'    => __( 'Business Name', 'statute-seo' ),
                ),
                'address'   => array(
                    'type'  => 'text',
                    'label' => __( 'Address', 'statute-seo' ),
                ),
                'telephone' => array(
                    'type'  => 'text',
                    'label' => __( 'Telephone', 'statute-seo' ),
                ),
                'url'       => array(
                    'type'  => 'url',
                    'label' => __( 'URL', 'statute-seo' ),
                ),
                'image'     => array(
                    'type'  => 'image',
                    'label' => __( 'Image', 'statute-seo' ),
                ),
            ),
            'SoftwareApplication' => array(
                'name'                => array(
                    'type'     => 'text',
                    'required' => true,
                    'label'    => __( 'Name', 'statute-seo' ),
                ),
                'applicationCategory' => array(
                    'type'  => 'text',
                    'label' => __( 'Category', 'statute-seo' ),
                ),
                'operatingSystem'     => array(
                    'type'  => 'text',
                    'label' => __( 'Operating System', 'statute-seo' ),
                ),
                'offers'              => array(
                    'type'  => 'offer',
                    'label' => __( 'Offers', 'statute-seo' ),
                ),
            ),
        );

        return isset( $fields[ $type ] ) ? $fields[ $type ] : array();
    }

    /**
     * Get the schema type for a post, with auto-detection fallback.
     *
     * The single source of the type the front end and the posts list column
     * show; the drawer preview reads its default from
     * {@see self::get_default_schema_type()}. The type picked on the post wins
     * while this module is on; otherwise the post takes its default type.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Schema type, or `none` when the post outputs no schema type.
     */
    public static function get_schema_type( $post_id ): string {
        $type = self::is_module_enabled() ? get_post_meta( $post_id, '_statute_seo_schema_type', true ) : '';
        if ( is_string( $type ) && '' !== $type ) {
            return $type;
        }

        return self::get_default_schema_type( $post_id );
    }

    /**
     * Get the schema type a post takes when it picks none of its own.
     *
     * Products take none, knowledge base articles take the Licensio KB
     * module's article type while its schema is on, and every other post
     * takes this module's default article type. With this module off, posts
     * keep the core Article schema and other post types output none.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return string Schema type, or `none` when the post outputs no schema type.
     */
    public static function get_default_schema_type( $post_id ): string {
        $post_type = get_post_type( $post_id );
        if ( 'product' === $post_type ) {
            return 'none';
        }

        if ( LicensioKb::is_schema_article( $post_id ) ) {
            return (string) Settings::get( 'licensio_kb', 'default_article_type', 'TechArticle' );
        }

        if ( ! self::is_module_enabled() ) {
            return 'post' === $post_type ? 'Article' : 'none';
        }

        return (string) Settings::get( 'rich_snippet', 'default_article_type', 'Article' );
    }

    /**
     * Check if a schema type is a complex type (built by this class, not an Article variant).
     *
     * @since 1.0.0
     *
     * @param string $type Schema type.
     *
     * @return bool
     */
    public static function is_complex_type( $type ): bool {
        return is_string( $type ) && isset( self::COMPLEX_TYPE_BUILDERS[ $type ] );
    }

    /**
     * Complex schema types this class builds.
     *
     * @since 1.0.0
     *
     * @return string[] Schema types, such as Recipe and Course.
     */
    public static function complex_types(): array {
        return array_keys( self::COMPLEX_TYPE_BUILDERS );
    }

    /**
     * Article schema types a post can pick, built by the schema output.
     *
     * @since 1.0.0
     *
     * @return string[] Schema types, such as Article and BlogPosting.
     */
    public static function article_types(): array {
        return self::$article_types;
    }

    /**
     * Complex schema types that print nothing for a post.
     *
     * A builder returns nothing when the post lacks the data the type needs,
     * such as FAQ without questions. The front end then prints no item of
     * that type, so the drawer's JSON-LD preview leaves it out too.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Post object.
     *
     * @return string[] Schema types whose builder returns nothing for the post.
     */
    public static function empty_complex_types( WP_Post $post ): array {
        $builder = new self();

        return array_values(
            array_filter(
                self::complex_types(),
                static function ( string $type ) use ( $builder, $post ): bool {
                    return empty( $builder->build_schema( $type, $post ) );
                }
            )
        );
    }

    /**
     * Check if a schema type is an Article variant.
     *
     * @param string $type Schema type.
     * @return bool
     */
    public static function is_article_type( $type ): bool {
        return in_array( $type, self::$article_types, true );
    }

    /**
     * Add custom schema entities to the graph via filter.
     *
     * @param array $graph Schema graph items.
     * @return array
     */
    public function add_schema_graph( array $graph ): array {
        if ( ! self::is_module_enabled() || ! is_singular() ) {
            return $graph;
        }

        $post    = get_queried_object();
        $post_id = $post instanceof WP_Post ? $post->ID : 0;
        if ( ! $post_id ) {
            return $graph;
        }

        $type = self::get_schema_type( $post_id );

        if ( 'none' === $type ) {
            return $graph;
        }

        if ( self::is_complex_type( $type ) ) {
            $schema = $this->build_schema( $type, $post );
            if ( ! empty( $schema ) ) {
                $graph[] = $schema;
            }
        }

        return $graph;
    }

    /**
     * Build a schema array for the given type.
     *
     * Properties the builder left empty are omitted rather than output as
     * empty strings.
     *
     * @since 1.0.0
     *
     * @param string  $type Complex schema type, a key of the complex type builder map.
     * @param WP_Post $post Post object.
     *
     * @return array Schema entity, or an empty array when the builder produced nothing.
     */
    private function build_schema( $type, WP_Post $post ): array {
        $data   = self::get_schema_data( $post->ID );
        $method = self::COMPLEX_TYPE_BUILDERS[ $type ];
        $schema = SchemaProperties::without_empty( $this->$method( $data, $post ) );
        if ( empty( $schema ) ) {
            return array();
        }

        // Add post permalink as @id when not already set.
        if ( ! isset( $schema['@id'] ) ) {
            $schema['@id'] = get_permalink( $post->ID ) . '#' . strtolower( $type );
        }

        return $schema;
    }

    /**
     * Get parsed schema data for a post.
     *
     * @param int $post_id Post ID.
     * @return array
     */
    public static function get_schema_data( $post_id ): array {
        $raw = get_post_meta( $post_id, '_statute_seo_schema_data', true );
        if ( is_string( $raw ) && '' !== $raw ) {
            $decoded = json_decode( $raw, true );
            if ( is_array( $decoded ) ) {
                return $decoded;
            }
        }
        return array();
    }

    /**
     * Validate required fields for a schema type.
     *
     * @param string $type    Schema type.
     * @param array  $data    Schema data.
     * @param int    $post_id Post ID (used to fall back to the featured image when no `image` field is set).
     *
     * @return array Array of missing field names.
     */
    public static function validate_schema_data( $type, $data, $post_id = 0 ): array {
        $fields   = self::get_schema_type_fields( $type );
        $missing  = array();
        $image_id = 0;

        foreach ( $fields as $field => $def ) {
            if ( empty( $def['required'] ) ) {
                continue;
            }
            $value = isset( $data[ $field ] ) ? $data[ $field ] : '';

            if ( 'repeater_text' === $def['type'] || 'repeater_step' === $def['type'] || 'repeater_faq' === $def['type'] ) {
                if ( ! is_array( $value ) || empty( $value ) ) {
                    $missing[] = $def['label'];
                }
            } elseif ( 'image' === $def['type'] ) {
                $image_id = intval( $value );
                if ( ! $image_id ) {
                    // Fall back to featured image.
                    $image_id = get_post_thumbnail_id( $post_id );
                }
            } elseif ( '' === $value ) {
                $missing[] = $def['label'];
            }
        }

        return $missing;
    }

    // --- Schema Builders ---

    /**
     * Build Recipe schema.
     *
     * @since 1.0.0
     *
     * @param array   $data Schema data fields.
     * @param WP_Post $post Post object.
     *
     * @return array
     */
    private function build_recipe_schema( array $data, WP_Post $post ): array {
        $schema = array(
            '@type'          => 'Recipe',
            'name'           => $this->get_field( $data, 'name', SchemaOutput::plain_text( $post->post_title ) ),
            'description'    => $this->get_field( $data, 'description', '' ),
            'prepTime'       => $this->get_duration( $data, 'prepTime' ),
            'cookTime'       => $this->get_duration( $data, 'cookTime' ),
            'totalTime'      => $this->get_duration( $data, 'totalTime' ),
            'recipeYield'    => $this->get_field( $data, 'recipeYield', '' ),
            'recipeCategory' => $this->get_field( $data, 'recipeCategory', '' ),
            'recipeCuisine'  => $this->get_field( $data, 'recipeCuisine', '' ),
        );

        $ingredients = $this->get_repeater( $data, 'recipeIngredient' );
        if ( ! empty( $ingredients ) ) {
            $schema['recipeIngredient'] = $ingredients;
        }

        $instructions = $this->get_step_repeater( $data, 'recipeInstructions' );
        if ( ! empty( $instructions ) ) {
            $schema['recipeInstructions'] = $instructions;
        }

        $nutrition = $this->get_nutrition( $data );
        if ( ! empty( $nutrition ) ) {
            $schema['nutrition'] = $nutrition;
        }

        $image = $this->get_image_url( $data, 'image', $post->ID );
        if ( $image ) {
            $schema['image'] = $image;
        }

        return $schema;
    }

    /**
     * Build HowTo schema.
     *
     * @since 1.0.0
     *
     * @param array   $data Schema data fields.
     * @param WP_Post $post Post object.
     *
     * @return array
     */
    private function build_howto_schema( array $data, WP_Post $post ): array {
        $schema = array(
            '@type'         => 'HowTo',
            'name'          => $this->get_field( $data, 'name', SchemaOutput::plain_text( $post->post_title ) ),
            'description'   => $this->get_field( $data, 'description', '' ),
            'estimatedCost' => $this->get_field( $data, 'estimatedCost', '' ),
            'totalTime'     => $this->get_duration( $data, 'totalTime' ),
        );

        $supplies = $this->get_repeater( $data, 'supply' );
        if ( ! empty( $supplies ) ) {
            $schema['supply'] = $supplies;
        }

        $tools = $this->get_repeater( $data, 'tool' );
        if ( ! empty( $tools ) ) {
            $schema['tool'] = $tools;
        }

        $steps = $this->get_step_repeater( $data, 'step' );
        if ( ! empty( $steps ) ) {
            $schema['step'] = $steps;
        }

        $image = $this->get_image_url( $data, 'image', $post->ID );
        if ( $image ) {
            $schema['image'] = $image;
        }

        return $schema;
    }

    /**
     * Build FAQ schema.
     *
     * @param array   $data Schema data fields.
     * @param WP_Post $post Post object.
     *
     * @return array
     */
    private function build_faq_schema( array $data, WP_Post $post ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Uniform builder signature; FAQ entity is fully derived from $data.
        unset( $post );
        $questions = $this->get_faq_repeater( $data, 'mainEntity' );
        if ( empty( $questions ) ) {
            return array();
        }

        return array(
            '@type'      => 'FAQPage',
            'mainEntity' => $questions,
        );
    }

    /**
     * Build Course schema.
     *
     * @since 1.0.0
     *
     * @param array   $data Schema data fields.
     * @param WP_Post $post Post object.
     *
     * @return array
     */
    private function build_course_schema( array $data, WP_Post $post ): array {
        $schema = array(
            '@type'            => 'Course',
            'name'             => $this->get_field( $data, 'name', SchemaOutput::plain_text( $post->post_title ) ),
            'description'      => $this->get_field( $data, 'description', '' ),
            'provider'         => $this->get_field( $data, 'provider', '' ),
            'educationalLevel' => $this->get_field( $data, 'educationalLevel', '' ),
            'timeRequired'     => $this->get_duration( $data, 'timeRequired' ),
        );

        $image = $this->get_image_url( $data, 'image', $post->ID );
        if ( $image ) {
            $schema['image'] = $image;
        }

        return $schema;
    }

    /**
     * Build Event schema.
     *
     * @since 1.0.0
     *
     * @param array   $data Schema data fields.
     * @param WP_Post $post Post object.
     *
     * @return array
     */
    private function build_event_schema( array $data, WP_Post $post ): array {
        $schema = array(
            '@type'       => 'Event',
            'name'        => $this->get_field( $data, 'name', SchemaOutput::plain_text( $post->post_title ) ),
            'description' => $this->get_field( $data, 'description', '' ),
            'startDate'   => $this->get_datetime( $data, 'startDate' ),
            'endDate'     => $this->get_datetime( $data, 'endDate' ),
            'location'    => $this->get_field( $data, 'location', '' ),
            'organizer'   => $this->get_field( $data, 'organizer', '' ),
        );

        $offers = $this->get_offer( $data, 'offers' );
        if ( ! empty( $offers ) ) {
            $schema['offers'] = $offers;
        }

        $image = $this->get_image_url( $data, 'image', $post->ID );
        if ( $image ) {
            $schema['image'] = $image;
        }

        return $schema;
    }

    /**
     * Build Review schema.
     *
     * @param array   $data Schema data fields.
     * @param WP_Post $post Post object.
     *
     * @return array
     */
    private function build_review_schema( array $data, WP_Post $post ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Uniform builder signature; Review entity is fully derived from $data.
        unset( $post );
        $schema = array(
            '@type'         => 'Review',
            'itemReviewed'  => $this->get_field( $data, 'itemReviewed', '' ),
            'reviewRating'  => $this->get_rating( $data, 'reviewRating' ),
            'author'        => $this->get_field( $data, 'author', '' ),
            'reviewBody'    => $this->get_field( $data, 'reviewBody', '' ),
            'datePublished' => $this->get_date( $data, 'datePublished' ),
        );

        return $schema;
    }

    /**
     * Build Person schema.
     *
     * @since 1.0.0
     *
     * @param array   $data Schema data fields.
     * @param WP_Post $post Post object.
     *
     * @return array
     */
    private function build_person_schema( array $data, WP_Post $post ): array {
        $schema = array(
            '@type'    => 'Person',
            'name'     => $this->get_field( $data, 'name', SchemaOutput::plain_text( $post->post_title ) ),
            'jobTitle' => $this->get_field( $data, 'jobTitle', '' ),
        );

        $url = $this->get_field( $data, 'url', '' );
        if ( $url ) {
            $schema['url'] = esc_url( $url );
        }

        $image = $this->get_image_url( $data, 'image', $post->ID );
        if ( $image ) {
            $schema['image'] = $image;
        }

        return $schema;
    }

    /**
     * Build LocalBusiness schema.
     *
     * @since 1.0.0
     *
     * @param array   $data Schema data fields.
     * @param WP_Post $post Post object.
     *
     * @return array
     */
    private function build_local_business_schema( array $data, WP_Post $post ): array {
        $schema = array(
            '@type'     => 'LocalBusiness',
            'name'      => $this->get_field( $data, 'name', SchemaOutput::plain_text( $post->post_title ) ),
            'address'   => $this->get_field( $data, 'address', '' ),
            'telephone' => $this->get_field( $data, 'telephone', '' ),
        );

        $url = $this->get_field( $data, 'url', '' );
        if ( $url ) {
            $schema['url'] = esc_url( $url );
        }

        $image = $this->get_image_url( $data, 'image', $post->ID );
        if ( $image ) {
            $schema['image'] = $image;
        }

        return $schema;
    }

    /**
     * Build SoftwareApplication schema.
     *
     * @since 1.0.0
     *
     * @param array   $data Schema data fields.
     * @param WP_Post $post Post object.
     *
     * @return array
     */
    private function build_software_application_schema( array $data, WP_Post $post ): array {
        $schema = array(
            '@type'               => 'SoftwareApplication',
            'name'                => $this->get_field( $data, 'name', SchemaOutput::plain_text( $post->post_title ) ),
            'applicationCategory' => $this->get_field( $data, 'applicationCategory', '' ),
            'operatingSystem'     => $this->get_field( $data, 'operatingSystem', '' ),
        );

        $offers = $this->get_offer( $data, 'offers' );
        if ( ! empty( $offers ) ) {
            $schema['offers'] = $offers;
        }

        return $schema;
    }

    // --- Field Helpers ---

    /**
     * Get a text field value.
     *
     * @param array  $data          Schema data array.
     * @param string $key           Field key.
     * @param mixed  $default_value Default value when missing or empty.
     *
     * @return mixed
     */
    private function get_field( array $data, $key, $default_value = '' ) {
        $value = isset( $data[ $key ] ) ? $data[ $key ] : '';
        return is_string( $value ) && '' !== $value ? $value : $default_value;
    }

    /**
     * Get an image URL from attachment ID or post featured image.
     *
     * @param array  $data    Schema data array.
     * @param string $key     Field key.
     * @param int    $post_id Post ID to use for the featured-image fallback.
     *
     * @return string Image URL, or empty string when none found.
     */
    private function get_image_url( array $data, $key, $post_id ) {
        $attachment_id = intval( $this->get_field( $data, $key, 0 ) );
        if ( ! $attachment_id ) {
            $attachment_id = get_post_thumbnail_id( $post_id );
        }
        if ( ! $attachment_id ) {
            return '';
        }
        $url = wp_get_attachment_url( $attachment_id );
        return $url ? $url : '';
    }

    /**
     * Get a duration in ISO 8601 PT format.
     *
     * @param array  $data Schema data array.
     * @param string $key  Field key.
     *
     * @return string ISO 8601 duration prefixed with `PT`.
     */
    private function get_duration( array $data, $key ) {
        $value = $this->get_field( $data, $key, '' );
        if ( '' === $value || 'PT' === strtoupper( substr( $value, 0, 2 ) ) ) {
            return $value;
        }
        return 'PT' . strtoupper( $value );
    }

    /**
     * Get a datetime in ISO 8601 format.
     *
     * @param array  $data Schema data array.
     * @param string $key  Field key.
     *
     * @return string ISO 8601 datetime, or empty string on parse failure.
     */
    private function get_datetime( array $data, $key ) {
        $value = $this->get_field( $data, $key, '' );
        if ( '' === $value ) {
            return '';
        }
        $ts = strtotime( $value );
        return $ts ? gmdate( 'c', $ts ) : '';
    }

    /**
     * Get a date in ISO 8601 format.
     *
     * @param array  $data Schema data array.
     * @param string $key  Field key.
     *
     * @return string ISO 8601 date (YYYY-MM-DD), or empty string on parse failure.
     */
    private function get_date( array $data, $key ) {
        $value = $this->get_field( $data, $key, '' );
        if ( '' === $value ) {
            return '';
        }
        $ts = strtotime( $value );
        return $ts ? gmdate( 'Y-m-d', $ts ) : '';
    }

    /**
     * Get a rating value clamped to min/max.
     *
     * A rating the author did not give is left empty, so the schema omits it
     * instead of claiming the lowest rating.
     *
     * @since 1.0.0
     *
     * @param array  $data Schema data array.
     * @param string $key  Field key (used to read min/max bounds from the Review schema definition).
     *
     * @return float|string Rating clamped to [min, max], or an empty string when none is set.
     */
    private function get_rating( array $data, $key ) {
        $value = isset( $data[ $key ] ) ? $data[ $key ] : '';
        if ( ! is_numeric( $value ) ) {
            return '';
        }
        $value  = floatval( $value );
        $fields = self::get_schema_type_fields( 'Review' );
        $def    = isset( $fields[ $key ] ) ? $fields[ $key ] : array();
        $min    = isset( $def['min'] ) ? floatval( $def['min'] ) : 1;
        $max    = isset( $def['max'] ) ? floatval( $def['max'] ) : 5;
        return max( $min, min( $max, $value ) );
    }

    /**
     * Get a repeater text array.
     *
     * @param array  $data Schema data array.
     * @param string $key  Field key.
     *
     * @return array<int, string> Sanitized non-empty strings.
     */
    private function get_repeater( array $data, $key ): array {
        $value = isset( $data[ $key ] ) ? $data[ $key ] : array();
        if ( ! is_array( $value ) ) {
            return array();
        }
        return array_filter( array_map( 'sanitize_text_field', $value ) );
    }

    /**
     * Get a step repeater array (items with name/text/image).
     *
     * @param array  $data Schema data array.
     * @param string $key  Field key.
     *
     * @return array<int, array<string, mixed>> HowToStep entries.
     */
    private function get_step_repeater( array $data, $key ): array {
        $value = isset( $data[ $key ] ) ? $data[ $key ] : array();
        if ( ! is_array( $value ) ) {
            return array();
        }
        $steps = array();
        foreach ( $value as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $step = array(
                '@type' => 'HowToStep',
                'text'  => isset( $item['text'] ) ? sanitize_text_field( $item['text'] ) : '',
            );
            if ( ! empty( $item['name'] ) ) {
                $step['name'] = sanitize_text_field( $item['name'] );
            }
            if ( ! empty( $item['image'] ) ) {
                $image_id = intval( $item['image'] );
                $url      = $image_id ? wp_get_attachment_url( $image_id ) : '';
                if ( $url ) {
                    $step['image'] = $url;
                }
            }
            $steps[] = $step;
        }
        return $steps;
    }

    /**
     * Get FAQ repeater (Question/Answer pairs).
     *
     * @param array  $data Schema data array.
     * @param string $key  Field key.
     *
     * @return array<int, array<string, mixed>> Question/Answer entries.
     */
    private function get_faq_repeater( array $data, $key ): array {
        $value = isset( $data[ $key ] ) ? $data[ $key ] : array();
        if ( ! is_array( $value ) ) {
            return array();
        }
        $items = array();
        foreach ( $value as $item ) {
            if ( ! is_array( $item ) ) {
                continue;
            }
            $question = sanitize_text_field( isset( $item['name'] ) ? $item['name'] : '' );
            $answer   = sanitize_textarea_field( isset( $item['acceptedAnswer'] ) ? $item['acceptedAnswer'] : '' );
            if ( '' === $question && '' === $answer ) {
                continue;
            }
            $items[] = array(
                '@type'          => 'Question',
                'name'           => $question,
                'acceptedAnswer' => array(
                    '@type' => 'Answer',
                    'text'  => $answer,
                ),
            );
        }
        return $items;
    }

    /**
     * Get nutrition object schema.
     *
     * @param array $data Schema data array.
     *
     * @return array<string, mixed> NutritionInformation entity.
     */
    private function get_nutrition( array $data ): array {
        $value = isset( $data['nutrition'] ) ? $data['nutrition'] : array();
        if ( ! is_array( $value ) ) {
            return array();
        }
        $nutrition = array(
            '@type' => 'NutritionInformation',
        );
        $fields    = array( 'calories', 'fatContent', 'saturatedFatContent', 'carbohydrateContent', 'fiberContent', 'proteinContent', 'sodiumContent', 'sugarContent', 'cholesterolContent', 'transFatContent' );
        foreach ( $fields as $field ) {
            if ( isset( $value[ $field ] ) && '' !== $value[ $field ] ) {
                $nutrition[ $field ] = sanitize_text_field( $value[ $field ] );
            }
        }
        return $nutrition;
    }

    /**
     * Get offer object schema.
     *
     * An offer without a price is omitted, since an Offer needs one; a price
     * of 0 is kept.
     *
     * @since 1.0.0
     *
     * @param array  $data Schema data array.
     * @param string $key  Field key.
     *
     * @return array<string, mixed> Offer entity, or an empty array when no price is set.
     */
    private function get_offer( array $data, $key ): array {
        $value = isset( $data[ $key ] ) ? $data[ $key ] : array();
        if ( ! is_array( $value ) ) {
            return array();
        }
        $price = sanitize_text_field( isset( $value['price'] ) ? (string) $value['price'] : '' );
        if ( '' === $price ) {
            return array();
        }
        $offer = array(
            '@type'         => 'Offer',
            'price'         => $price,
            'priceCurrency' => sanitize_text_field( isset( $value['currency'] ) ? $value['currency'] : 'USD' ),
            'availability'  => sanitize_text_field( isset( $value['availability'] ) ? $value['availability'] : 'https://schema.org/InStock' ),
        );
        return $offer;
    }
}
