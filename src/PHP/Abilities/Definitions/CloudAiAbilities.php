<?php
/**
 * The AI fix abilities that spend Statute Cloud credits.
 *
 * @package StatuteSeo\Abilities\Definitions
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Definitions;

use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityProvider;
use StatuteSeo\Abilities\CloudAi\AiFixEstimates;
use StatuteSeo\Abilities\CloudAi\AiFixJobStatus;
use StatuteSeo\Abilities\CloudAi\AiFixService;
use StatuteSeo\Abilities\CloudAi\CreditBalance;
use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\BulkMeta\BulkMetaFields;
use StatuteSeo\BulkMeta\BulkMetaService;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\ImageAlt\ImageAltService;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Optimize\OptimizeMetrics;
use StatuteSeo\REST\CloudContextController;
use StatuteSeo\Services\BulkOptimizeService;
use StatuteSeo\Services\DrawerAccess;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Describes `statute-seo/get-credit-balance`,
 * `statute-seo/generate-titles-descriptions`, `statute-seo/optimize-posts`
 * and `statute-seo/generate-alt-text`.
 *
 * The three fixes spend credits: each needs `max_credits`, supports
 * `dry_run` and is refused, with nothing charged, when its worst-case
 * estimate ({@see AiFixEstimates}) is over the budget, the site ceiling or
 * the balance. They queue Statute Cloud work and return a `job_id` for
 * `get-job-status`. Permissions are those of the matching screens: the
 * optimizer capability or `manage_options` for posts (BulkMetaController and
 * OptimizeController), `upload_files` for images (the Media Library bulk
 * action), and `edit_post` for each item when the run is queued. No module
 * gates them: AI alt text runs whether or not the Image SEO module is on, as
 * in the Media Library.
 *
 * The cloud services are built on the first call, so listing the abilities
 * builds nothing.
 *
 * @since 1.0.0
 */
class CloudAiAbilities implements AbilityProvider {

    /**
     * Most posts or images one call names.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_ITEMS = 50;

    /**
     * AI fix runner, or null until the first call builds it.
     *
     * @since 1.0.0
     *
     * @var AiFixService|null
     */
    private ?AiFixService $fixes;

    /**
     * Credit balance report, or null until the first call builds it.
     *
     * @since 1.0.0
     *
     * @var CreditBalance|null
     */
    private ?CreditBalance $balance;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param AiFixService|null  $fixes   AI fix runner; built on the first call when null.
     * @param CreditBalance|null $balance Credit balance report; built on the first call when null.
     */
    public function __construct( ?AiFixService $fixes = null, ?CreditBalance $balance = null ) {
        $this->fixes   = $fixes;
        $this->balance = $balance;
    }

    /**
     * The abilities.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry.
     *
     * @return AbilityDefinition[] Definitions.
     */
    public function definitions( JobRegistry $jobs ): array {
        $status = new AiFixJobStatus( new BulkProgress() );
        $batch  = array( $status, 'batch' );

        return array(
            $this->credit_balance(),
            $this->titles_descriptions( $jobs )->with_job_type( AiFixJobStatus::META, $batch ),
            $this->optimize_posts( $jobs )->with_job_type( AiFixJobStatus::OPTIMIZE, $batch ),
            $this->alt_text( $jobs )->with_job_type( AiFixJobStatus::ALT_TEXT, array( $status, 'alt_text' ) ),
        );
    }

    /**
     * `get-credit-balance`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function credit_balance(): AbilityDefinition {
        $nullable_int = array( 'type' => array( 'integer', 'null' ) );

        return new AbilityDefinition(
            'statute-seo/get-credit-balance',
            __( 'Get Statute Cloud credit balance', 'statute-seo' ),
            __( 'Reports the Statute Cloud plan, the credit balance and the credit price of each AI action, so you can choose max_credits before calling an AI tool. prices.actions holds flat prices by action (generate_meta and image_alt are per post or image); prices.optimize holds the Optimize price per post: base plus per_metric for each check fixed, at most max. A price is null when Statute Cloud does not report it. Fails with not_connected and the connect URL while the site is not connected to Statute Cloud.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'connected', 'plan', 'credit_balance', 'credits_per_period', 'period_renews_at', 'prices' ),
                'properties' => array(
                    'connected'          => array( 'type' => 'boolean' ),
                    'plan'               => array( 'type' => array( 'string', 'null' ) ),
                    'credit_balance'     => $nullable_int,
                    'credits_per_period' => $nullable_int,
                    'period_renews_at'   => array( 'type' => array( 'string', 'null' ) ),
                    'prices'             => array(
                        'type'       => 'object',
                        'properties' => array(
                            'actions'  => array( 'type' => array( 'object', 'null' ) ),
                            'optimize' => array(
                                'type'       => array( 'object', 'null' ),
                                'properties' => array(
                                    'base'       => array( 'type' => 'integer' ),
                                    'per_metric' => array( 'type' => 'integer' ),
                                    'max'        => array( 'type' => 'integer' ),
                                ),
                            ),
                        ),
                    ),
                ),
            ),
            AbilityDefinition::READ,
            array( new CloudContextController(), 'check_permission' ),
            function () {
                return $this->balance()->report();
            }
        );
    }

    /**
     * `generate-titles-descriptions`.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry.
     *
     * @return AbilityDefinition Definition.
     */
    private function titles_descriptions( JobRegistry $jobs ): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/generate-titles-descriptions',
            __( 'Generate SEO titles and descriptions', 'statute-seo' ),
            __( 'Writes SEO titles and meta descriptions with Statute Cloud AI for up to 50 posts, in the background. An empty field is filled straight away; a field that already has a value gets suggestions that wait for a person to review them in Statute SEO, so nothing written by a person is replaced. mode empty only works on empty fields; mode failing also rewrites fields that fail their SEO checks (those go to review). Costs the per-post generate_meta price for each post that needs a field; the worst case, every post named, must fit max_credits. Posts you cannot edit, posts with nothing to fill and posts already being written are skipped at no cost. Returns a job_id for get-job-status; its progress is kept for about 12 hours.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'post_ids' ),
                'properties' => array(
                    'post_ids' => self::id_list( __( 'IDs of the posts to write titles and descriptions for.', 'statute-seo' ) ),
                    'fields'   => array(
                        'type'        => 'array',
                        'items'       => array(
                            'type' => 'string',
                            'enum' => BulkMetaFields::keys(),
                        ),
                        'minItems'    => 1,
                        'uniqueItems' => true,
                        'default'     => BulkMetaFields::keys(),
                        'description' => __( 'Fields to write: title, description or both. Defaults to both.', 'statute-seo' ),
                    ),
                    'mode'     => array(
                        'type'        => 'string',
                        'enum'        => BulkMetaFields::modes(),
                        'default'     => BulkMetaFields::MODE_EMPTY,
                        'description' => __( 'empty: only fields with no value. failing: also fields that fail their SEO checks, as suggestions for review. Defaults to empty.', 'statute-seo' ),
                    ),
                ),
            ),
            self::job_output(
                array(
                    'skipped'     => self::skipped_description(),
                    'in_progress' => __( 'Posts whose titles and descriptions are already being written.', 'statute-seo' ),
                    'not_audited' => __( 'Posts with no SEO audit yet: an audit was started; their filled-in fields were not checked.', 'statute-seo' ),
                )
            ),
            AbilityDefinition::WRITE,
            array( DrawerAccess::class, 'can_optimize' ),
            function ( array $input ) use ( $jobs ) {
                return $this->fixes( $jobs )->titles_descriptions( $input );
            }
        ) )
            ->with_object_type( 'post' )
            ->with_guard( array( self::class, 'posts_exist' ) )
            ->spends_credits( array( AiFixEstimates::class, 'titles_descriptions' ), AiFixEstimates::META_ACTION );
    }

    /**
     * `optimize-posts`.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry.
     *
     * @return AbilityDefinition Definition.
     */
    private function optimize_posts( JobRegistry $jobs ): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/optimize-posts',
            __( 'Optimize posts with AI', 'statute-seo' ),
            __( 'Fixes the failing SEO checks of up to 50 posts with Statute Cloud AI, in the background: it can rewrite the SEO title, meta description, focus keyword, body text, internal links and image alt text, depending on groups. Each post is optimized from its stored SEO audit; a post with no audit yet gets one and is left out of this run. The last optimization of a post can be reverted in the SEO drawer. Costs at most prices.optimize.max credits per post (see get-credit-balance), usually less; the worst case, the maximum for every post named, must fit max_credits. Posts you cannot edit, posts with nothing to fix and posts already being optimized are skipped at no cost. Returns a job_id for get-job-status; its progress is kept for about 12 hours.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'post_ids' ),
                'properties' => array(
                    'post_ids'       => self::id_list( __( 'IDs of the posts to optimize.', 'statute-seo' ) ),
                    'groups'         => array(
                        'type'        => 'array',
                        'items'       => array(
                            'type' => 'string',
                            'enum' => OptimizeMetrics::group_keys(),
                        ),
                        'minItems'    => 1,
                        'uniqueItems' => true,
                        'default'     => OptimizeMetrics::group_keys(),
                        'description' => __( 'Kinds of checks to fix. Defaults to all of them.', 'statute-seo' ),
                    ),
                    'featured_image' => array(
                        'type'        => 'boolean',
                        'default'     => false,
                        'description' => __( 'Also give a post without a featured image the first Media Library image in its content. Free.', 'statute-seo' ),
                    ),
                ),
            ),
            self::job_output(
                array(
                    'skipped'     => self::skipped_description(),
                    'too_long'    => __( 'Posts too long to optimize with AI.', 'statute-seo' ),
                    'in_progress' => __( 'Posts already being optimized.', 'statute-seo' ),
                    'not_audited' => __( 'Posts with no SEO audit yet: an audit was started; run them again later.', 'statute-seo' ),
                )
            ),
            AbilityDefinition::WRITE,
            array( DrawerAccess::class, 'can_optimize' ),
            function ( array $input ) use ( $jobs ) {
                return $this->fixes( $jobs )->optimize( $input );
            }
        ) )
            ->with_object_type( 'post' )
            ->with_guard( array( self::class, 'posts_exist' ) )
            ->spends_credits( array( AiFixEstimates::class, 'optimize' ), AiFixEstimates::OPTIMIZE_ACTION );
    }

    /**
     * `generate-alt-text`.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry.
     *
     * @return AbilityDefinition Definition.
     */
    private function alt_text( JobRegistry $jobs ): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/generate-alt-text',
            __( 'Generate image alt text', 'statute-seo' ),
            __( 'Writes alt text with Statute Cloud AI for up to 50 Media Library images that have none, in the background. Images that already have alt text are skipped at no cost, so alt text a person wrote is never replaced. Costs the image_alt price for each image without alt text; that must fit max_credits. job_id is null when no image was sent. When Statute Cloud stops the run part way, the images already sent are still written and error says why the rest were not sent.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'attachment_ids' ),
                'properties' => array(
                    'attachment_ids' => self::id_list( __( 'IDs of the Media Library images.', 'statute-seo' ) ),
                    'update_content' => array(
                        'type'        => 'boolean',
                        'default'     => false,
                        'description' => __( 'Also fill the new alt text into the posts that show the image, where their image has no alt text. Free.', 'statute-seo' ),
                    ),
                ),
            ),
            self::job_output(
                array(
                    'has_alt'     => __( 'Images that already had alt text, skipped at no cost.', 'statute-seo' ),
                    'in_progress' => __( 'Images whose alt text is already being written.', 'statute-seo' ),
                    'unsupported' => __( 'Files that are not JPEG, PNG or WebP images up to 4 MB, or that you cannot edit.', 'statute-seo' ),
                    'failed'      => __( 'Images Statute Cloud could not take.', 'statute-seo' ),
                    'out_of_time' => __( 'Images not sent because the run ran out of time; send them again.', 'statute-seo' ),
                ),
                array(
                    'error' => array(
                        'type'        => array( 'string', 'null' ),
                        'description' => __( 'Why Statute Cloud stopped the run before every image was sent, or null.', 'statute-seo' ),
                    ),
                )
            ),
            AbilityDefinition::WRITE,
            array( ImageAltService::class, 'can_run' ),
            function ( array $input ) use ( $jobs ) {
                return $this->fixes( $jobs )->alt_text( $input );
            }
        ) )
            ->with_object_type( 'post' )
            ->with_guard( array( self::class, 'images_exist' ) )
            ->spends_credits( array( AiFixEstimates::class, 'alt_text' ), AiFixEstimates::ALT_TEXT_ACTION );
    }

    /**
     * Guard: every post named exists.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `post_ids`.
     *
     * @return WP_Error|null `not_found` when one is missing, else null.
     */
    public static function posts_exist( array $input ): ?WP_Error {
        foreach ( AiFixEstimates::ids( $input['post_ids'] ?? array() ) as $id ) {
            $post = get_post( $id );
            if ( ! $post instanceof WP_Post || 'attachment' === $post->post_type ) {
                return AbilityError::create( 'not_found' );
            }
        }

        return null;
    }

    /**
     * Guard: every attachment named exists and is an image.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `attachment_ids`.
     *
     * @return WP_Error|null `not_found` when one is missing or not an image, else null.
     */
    public static function images_exist( array $input ): ?WP_Error {
        foreach ( AiFixEstimates::ids( $input['attachment_ids'] ?? array() ) as $id ) {
            if ( 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) ) {
                return AbilityError::create( 'not_found' );
            }
        }

        return null;
    }

    /**
     * Schema of a list of post or attachment IDs.
     *
     * @since 1.0.0
     *
     * @param string $description Description.
     *
     * @return array<string, mixed> JSON Schema.
     */
    private static function id_list( string $description ): array {
        return array(
            'type'        => 'array',
            'items'       => array(
                'type'    => 'integer',
                'minimum' => 1,
            ),
            'minItems'    => 1,
            'maxItems'    => self::MAX_ITEMS,
            'uniqueItems' => true,
            'description' => $description,
        );
    }

    /**
     * Output schema of a started run: the job, the queued count and the other counts.
     *
     * @since 1.0.0
     *
     * @param array<string, string>               $counts Other counts, each a description by key.
     * @param array<string, array<string, mixed>> $extra  Other properties.
     *
     * @return array<string, mixed> JSON Schema.
     */
    private static function job_output( array $counts, array $extra = array() ): array {
        $properties = array(
            'job_id' => array(
                'type'        => array( 'string', 'null' ),
                'description' => __( 'Pass to get-job-status to follow the run.', 'statute-seo' ),
            ),
            'queued' => array(
                'type'        => 'integer',
                'description' => __( 'Items sent to Statute Cloud.', 'statute-seo' ),
            ),
        );
        foreach ( $counts as $key => $description ) {
            $properties[ $key ] = array(
                'type'        => 'integer',
                'description' => $description,
            );
        }
        $properties += $extra;

        return array(
            'type'       => 'object',
            'required'   => array_keys( $properties ),
            'properties' => $properties,
        );
    }

    /**
     * Description of the count of posts skipped at no cost.
     *
     * @since 1.0.0
     *
     * @return string Description.
     */
    private static function skipped_description(): string {
        return __( 'Posts skipped at no cost: you cannot edit them, they are password protected or they have nothing to fix.', 'statute-seo' );
    }

    /**
     * The AI fix runner, built on the first call.
     *
     * @since 1.0.0
     *
     * @param JobRegistry $jobs Job registry.
     *
     * @return AiFixService Runner.
     */
    private function fixes( JobRegistry $jobs ): AiFixService {
        if ( null === $this->fixes ) {
            $this->fixes = new AiFixService( new BulkMetaService(), new BulkOptimizeService(), ImageAltService::create(), new CloudRequirement( CloudContext::create() ), $jobs );
        }

        return $this->fixes;
    }

    /**
     * The credit balance report, built on the first call.
     *
     * @since 1.0.0
     *
     * @return CreditBalance Report.
     */
    private function balance(): CreditBalance {
        if ( null === $this->balance ) {
            $this->balance = new CreditBalance( new CloudRequirement( CloudContext::create() ) );
        }

        return $this->balance;
    }
}
