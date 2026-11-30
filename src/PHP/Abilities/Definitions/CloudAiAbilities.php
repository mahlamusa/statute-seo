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
 * action), and `edit_post` for each item when the run is queued. An ID that
 * does not exist is skipped at no cost like one the user cannot edit, so an
 * answer never tells whether a post exists. The alt text estimate leaves out
 * images that have alt text, which any user who can upload files already
 * sees in the Media Library. No module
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
            __( 'Reports the Statute Cloud plan, the credit balance and the credit price of each AI action, so you can choose max_credits before calling an AI tool, and max_credits_per_call, the most credits this site lets one agent call spend. prices.actions holds flat prices by action (generate_meta and image_alt are per post or image); prices.optimize holds the Optimize price per post: base plus per_metric for each check fixed, at most max. A price is null when Statute Cloud does not report it. Fails with not_connected and the connect URL while the site is not connected to Statute Cloud.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(),
            ),
            array(
                'type'       => 'object',
                'required'   => array( 'connected', 'plan', 'credit_balance', 'credits_per_period', 'period_renews_at', 'max_credits_per_call', 'prices' ),
                'properties' => array(
                    'connected'            => array( 'type' => 'boolean' ),
                    'plan'                 => array( 'type' => array( 'string', 'null' ) ),
                    'credit_balance'       => $nullable_int,
                    'credits_per_period'   => $nullable_int,
                    'period_renews_at'     => array( 'type' => array( 'string', 'null' ) ),
                    'max_credits_per_call' => array(
                        'type'        => 'integer',
                        'description' => __( 'The most credits one agent call may spend on this site; a call whose worst case is higher is refused with credit_ceiling_exceeded.', 'statute-seo' ),
                    ),
                    'prices'               => array(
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
            __( 'Writes SEO titles and meta descriptions with Statute Cloud AI for up to 50 posts, in the background. An empty field is filled straight away; a field that already has a value gets suggestions that wait for a person to review them in Statute SEO, so nothing written by a person is replaced. mode empty only works on empty fields; mode failing also rewrites fields that fail their SEO checks (those go to review). Costs the per-post generate_meta price for each post that needs a field; the worst case, every post named, must fit max_credits. Posts that do not exist, that you cannot edit or whose post type Statute SEO does not track, posts with nothing to fill and posts already being written are skipped at no cost. Returns a job_id for statute-seo/get-job-status (null when nothing was sent); its progress is kept for about 12 hours.', 'statute-seo' ),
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
                'post_id',
                array( 'not_editable', 'nothing_to_fix', 'in_progress', 'not_audited', 'failed' ),
                __( 'Posts not sent, each once with the reason: not_editable (does not exist, you cannot edit it or Statute SEO does not track its post type), nothing_to_fix (nothing to fill, no text or password protected), in_progress (its titles and descriptions are already being written), not_audited (no SEO audit yet: an audit was started; run it again later) or failed (Statute Cloud did not take it). Skipped posts cost nothing.', 'statute-seo' )
            ),
            AbilityDefinition::WRITE,
            array( DrawerAccess::class, 'can_optimize' ),
            function ( array $input ) use ( $jobs ) {
                return $this->fixes( $jobs )->titles_descriptions( $input );
            }
        ) )
            ->with_object_type( 'post' )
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
            __( 'Fixes the failing SEO checks of up to 50 posts with Statute Cloud AI, in the background: it can rewrite the SEO title, meta description, focus keyword, body text, internal links and image alt text, depending on groups. Each post is optimized from its stored SEO audit; a post with no audit yet gets one and is left out of this run. The last optimization of a post can be reverted in the SEO drawer. Costs at most prices.optimize.max credits per post (see statute-seo/get-credit-balance), usually less; the worst case, the maximum for every post named, must fit max_credits. Posts that do not exist, that you cannot edit or whose post type Statute SEO does not track, posts with nothing to fix and posts already being optimized are skipped at no cost. Returns a job_id for statute-seo/get-job-status (null when nothing was sent); its progress is kept for about 12 hours.', 'statute-seo' ),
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
                'post_id',
                array( 'not_editable', 'nothing_to_fix', 'too_long', 'in_progress', 'not_audited', 'failed' ),
                __( 'Posts not sent, each once with the reason: not_editable (does not exist, you cannot edit it or Statute SEO does not track its post type), nothing_to_fix (password protected or nothing the AI can fix), too_long (too long to optimize with AI), in_progress (already being optimized), not_audited (no SEO audit yet: an audit was started; run it again later) or failed (Statute Cloud did not take it). Skipped posts cost nothing.', 'statute-seo' )
            ),
            AbilityDefinition::WRITE,
            array( DrawerAccess::class, 'can_optimize' ),
            function ( array $input ) use ( $jobs ) {
                return $this->fixes( $jobs )->optimize( $input );
            }
        ) )
            ->with_object_type( 'post' )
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
            __( 'Writes alt text with Statute Cloud AI for up to 50 Media Library images that have none, in the background. Images that already have alt text are skipped at no cost, so alt text a person wrote is never replaced, as are IDs that do not exist, are not images or that you cannot edit. Costs the image_alt price for each image without alt text; that must fit max_credits. job_id is null when no image was sent. When Statute Cloud stops the run part way, the images already sent are still written and error says why the rest were not sent.', 'statute-seo' ),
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
                'attachment_id',
                array( 'not_editable', 'unsupported', 'has_alt', 'in_progress', 'failed', 'out_of_time', 'not_sent' ),
                __( 'Images not sent, each once with the reason: not_editable (does not exist, is not a Media Library item or you cannot edit it), unsupported (not a JPEG, PNG or WebP image up to 4 MB), has_alt (already has alt text), in_progress (its alt text is already being written), failed (Statute Cloud could not take it), out_of_time (the run ran out of time; send it again) or not_sent (Statute Cloud stopped the run first, see error). Skipped images cost nothing.', 'statute-seo' ),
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
            ->spends_credits( array( AiFixEstimates::class, 'alt_text' ), AiFixEstimates::ALT_TEXT_ACTION );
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
     * Output schema of a started run: the job, the queued IDs and the skipped ones with their reason.
     *
     * @since 1.0.0
     *
     * @param string                              $id_key              Key of the ID in a skipped item, `post_id` or `attachment_id`.
     * @param string[]                            $reasons             Reasons an item can be skipped for.
     * @param string                              $skipped_description Description of the skipped items and their reasons.
     * @param array<string, array<string, mixed>> $extra               Other properties.
     *
     * @return array<string, mixed> JSON Schema.
     */
    private static function job_output( string $id_key, array $reasons, string $skipped_description, array $extra = array() ): array {
        $properties  = array(
            'job_id'  => array(
                'type'        => array( 'string', 'null' ),
                'description' => __( 'Pass to statute-seo/get-job-status to follow the run; null when nothing was sent.', 'statute-seo' ),
            ),
            'queued'  => array(
                'type'        => 'array',
                'items'       => array( 'type' => 'integer' ),
                'description' => __( 'IDs sent to Statute Cloud.', 'statute-seo' ),
            ),
            'skipped' => SiteHealthAbilities::skipped_schema( $id_key, $reasons ) + array( 'description' => $skipped_description ),
        );
        $properties += $extra;

        return array(
            'type'       => 'object',
            'required'   => array_keys( $properties ),
            'properties' => $properties,
        );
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
