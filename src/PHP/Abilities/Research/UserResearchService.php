<?php
/**
 * Keyword research and content briefs for AI agents.
 *
 * @package StatuteSeo\Abilities\Research
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Research;

use StatuteSeo\Abilities\AbilityOutcome;
use StatuteSeo\Abilities\CloudAi\CloudFailure;
use StatuteSeo\Abilities\Support\AbilityError;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Cloud\Jobs\UserJobStatus;
use StatuteSeo\Cloud\OptionLock;
use StatuteSeo\Optimize\OptimizeRequestBuilder;
use StatuteSeo\Services\ContentBrief\ContentBriefService;
use StatuteSeo\Services\ContentBrief\ContentBriefStore;
use StatuteSeo\Services\KeywordResearch\KeywordResearchService;
use StatuteSeo\Services\KeywordResearch\KeywordResearchStore;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Starts keyword research and content briefs through the services the
 * keyword research and content brief panels use, records each run as a job,
 * and reports the job from the record those panels read.
 *
 * Both tools keep one record per user, which the webhook fills when Statute
 * Cloud answers. A job follows the Statute Cloud job it started: once the
 * same user starts another run in the panel or through an agent, the record
 * holds that run and the older job reads `cancelled`. So that a run still
 * waiting for its result is never replaced after it was paid for, a start
 * while the user's run is pending sends and charges nothing and answers
 * `job_running` with a job that follows the pending run. A per-user lock
 * for each tool, held from that check until the new run is recorded, makes
 * two calls at the same moment send one run: the other answers `job_running`
 * without a job, and a call made shortly after follows the run.
 *
 * @since 1.0.0
 */
class UserResearchService {

    /**
     * Job type of a keyword research run.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KEYWORD_RESEARCH = 'keyword_research';

    /**
     * Job type of a content brief.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CONTENT_BRIEF = 'content_brief';

    /**
     * Option name prefix of the start lock, followed by the job type and the user ID.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const START_LOCK_PREFIX = 'statute_seo_research_start_';

    /**
     * Seconds after which a start lock counts as left behind by a request that died.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const START_LOCK_STALE_AFTER = MINUTE_IN_SECONDS;

    /**
     * Keyword research.
     *
     * @since 1.0.0
     *
     * @var KeywordResearchService
     */
    private KeywordResearchService $keywords;

    /**
     * Content briefs.
     *
     * @since 1.0.0
     *
     * @var ContentBriefService
     */
    private ContentBriefService $briefs;

    /**
     * Statute Cloud error mapping.
     *
     * @since 1.0.0
     *
     * @var CloudFailure
     */
    private CloudFailure $failure;

    /**
     * Job registry.
     *
     * @since 1.0.0
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param KeywordResearchService $keywords Keyword research.
     * @param ContentBriefService    $briefs   Content briefs.
     * @param CloudFailure           $failure  Statute Cloud error mapping.
     * @param JobRegistry            $jobs     Job registry.
     */
    public function __construct( KeywordResearchService $keywords, ContentBriefService $briefs, CloudFailure $failure, JobRegistry $jobs ) {
        $this->keywords = $keywords;
        $this->briefs   = $briefs;
        $this->failure  = $failure;
        $this->jobs     = $jobs;
    }

    /**
     * Start keyword research for the current user.
     *
     * The job keeps the limit, so its result lists at most that many keywords.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `seed`, and optionally `source` and `limit`.
     *
     * @return AbilityOutcome|WP_Error The job, or the error.
     */
    public function keyword_research( array $input ) {
        $user_id = get_current_user_id();

        return $this->exclusive(
            self::KEYWORD_RESEARCH,
            $user_id,
            function () use ( $input, $user_id ) {
                $prefix  = ResearchEstimates::keyword_limit( $input ) . ':';
                $running = $this->running( self::KEYWORD_RESEARCH, KeywordResearchStore::get( $user_id ), $prefix, $user_id, $input );
                if ( null !== $running ) {
                    return $running;
                }

                $record = $this->keywords->start( $user_id, (string) ( $input['seed'] ?? '' ), (string) ( $input['source'] ?? KeywordResearchService::SOURCE_AI ) );
                if ( is_wp_error( $record ) ) {
                    return $this->failure->error( $record );
                }

                return $this->started( self::KEYWORD_RESEARCH, $prefix . $record['job_id'], $user_id );
            }
        );
    }

    /**
     * Start a content brief for the current user, from search results in the site language.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Input with `keyword`, and optionally `country`.
     *
     * @return AbilityOutcome|WP_Error The job, or the error.
     */
    public function content_brief( array $input ) {
        $user_id = get_current_user_id();

        return $this->exclusive(
            self::CONTENT_BRIEF,
            $user_id,
            function () use ( $input, $user_id ) {
                $running = $this->running( self::CONTENT_BRIEF, ContentBriefStore::get( $user_id ), '', $user_id, $input );
                if ( null !== $running ) {
                    return $running;
                }

                $record = $this->briefs->start(
                    $user_id,
                    (string) ( $input['keyword'] ?? '' ),
                    (string) ( $input['country'] ?? ContentBriefService::DEFAULT_COUNTRY ),
                    OptimizeRequestBuilder::site_language()
                );
                if ( is_wp_error( $record ) ) {
                    return $this->failure->error( $record );
                }

                return $this->started( self::CONTENT_BRIEF, $record['job_id'], $user_id );
            }
        );
    }

    /**
     * The status of a keyword research job.
     *
     * @since 1.0.0
     *
     * @param array{ref: string, user_id: int} $job Job record; `ref` is the limit and the Statute Cloud job ID.
     *
     * @return array{status: string, result?: array<string, mixed>} Status, and the keywords or the failure once known.
     */
    public function keyword_research_status( array $job ): array {
        $parts  = explode( ':', $job['ref'], 2 );
        $record = UserJobStatus::present( KeywordResearchStore::get( $job['user_id'] ) );

        return $this->status(
            $record,
            $parts[1] ?? '',
            static function ( array $record ) use ( $parts ): array {
                return array(
                    'seed'     => $record['seed'],
                    'source'   => $record['source'],
                    'keywords' => array_slice( $record['keywords'], 0, max( 1, (int) $parts[0] ) ),
                );
            }
        );
    }

    /**
     * The status of a content brief job.
     *
     * @since 1.0.0
     *
     * @param array{ref: string, user_id: int} $job Job record; `ref` is the Statute Cloud job ID.
     *
     * @return array{status: string, result?: array<string, mixed>} Status, and the brief or the failure once known.
     */
    public function content_brief_status( array $job ): array {
        return $this->status(
            UserJobStatus::present( ContentBriefStore::get( $job['user_id'] ) ),
            $job['ref'],
            static function ( array $record ): array {
                return array(
                    'keyword' => $record['keyword'],
                    'country' => $record['country'],
                    'brief'   => $record['brief'],
                );
            }
        );
    }

    /**
     * Record a started run as a job.
     *
     * @since 1.0.0
     *
     * @param string $type    Job type.
     * @param string $ref     Reference the resolver reads.
     * @param int    $user_id User who started it.
     *
     * @return AbilityOutcome The job; credits are charged when Statute Cloud answers, so none are recorded yet.
     */
    private function started( string $type, string $ref, int $user_id ): AbilityOutcome {
        $job_id = $this->jobs->create( $type, $ref, $user_id );

        return AbilityOutcome::of( array( 'job_id' => $job_id ) )->with_job_id( $job_id );
    }

    /**
     * Run a start while holding the user's start lock of the tool.
     *
     * The lock is held from the check for a pending run until the new run is
     * recorded, so of two calls at the same moment only one reaches Statute
     * Cloud. The other sends and charges nothing and answers `job_running`
     * without a job, since the run it would follow is not recorded yet. The
     * user's cached meta is dropped once the lock is held, so the check reads
     * a run another request recorded meanwhile.
     *
     * @since 1.0.0
     *
     * @param string   $type    Job type.
     * @param int      $user_id User who asked.
     * @param callable $start   Checks for a pending run and starts one; returns the job or the error.
     *
     * @return AbilityOutcome|WP_Error The job, or the error.
     */
    private function exclusive( string $type, int $user_id, callable $start ) {
        $name = self::START_LOCK_PREFIX . $type . '_' . $user_id;
        $lock = OptionLock::acquire( $name, self::START_LOCK_STALE_AFTER );
        if ( null === $lock ) {
            return AbilityError::create(
                'job_running',
                array(),
                __( 'Another request is starting a run of this tool for you, so nothing was sent or charged. Call again in a moment to follow that run.', 'statute-seo' )
            );
        }

        // The user's meta may have been cached by this request before the lock, so read the run another request recorded meanwhile.
        wp_cache_delete( $user_id, 'user_meta' );

        try {
            return $start();
        } finally {
            OptionLock::release( $name, $lock );
        }
    }

    /**
     * The refusal of a start while the user's previous run still waits for its result.
     *
     * Nothing is sent to Statute Cloud, so nothing is charged. The error
     * carries a job that follows the pending run, so the agent can read its
     * result instead of replacing it.
     *
     * @since 1.0.0
     *
     * @param string               $type    Job type.
     * @param array<string, mixed> $record  The user's stored record.
     * @param string               $prefix  What the job reference holds before the Statute Cloud job ID.
     * @param int                  $user_id User who asked.
     * @param array<string, mixed> $input   Input of the refused start, kept for the job status permission check.
     *
     * @return WP_Error|null The `job_running` error, or null when no run is pending.
     */
    private function running( string $type, array $record, string $prefix, int $user_id, array $input ): ?WP_Error {
        $record = UserJobStatus::present( $record );
        if ( 'pending' !== $record['status'] || '' === $record['job_id'] ) {
            return null;
        }

        $job_id = $this->jobs->create( $type, $prefix . $record['job_id'], $user_id );
        $this->jobs->remember_input( $job_id, $input );

        return AbilityError::create(
            'job_running',
            array( 'job_id' => $job_id ),
            __( 'Your previous run of this tool is still waiting for its result, so nothing was sent or charged. Follow it with statute-seo/get-job-status and the job ID in the error data, and read its result before you start another run.', 'statute-seo' )
        );
    }

    /**
     * A job status from a user's record.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $record       The user's record, as the panel shows it.
     * @param string               $cloud_job_id Statute Cloud job the job follows.
     * @param callable             $result       Given the completed record; returns the result.
     *
     * @return array{status: string, result?: array<string, mixed>} Status.
     */
    private function status( array $record, string $cloud_job_id, callable $result ): array {
        if ( '' === $cloud_job_id || $record['job_id'] !== $cloud_job_id ) {
            return array(
                'status' => 'cancelled',
                'result' => array( 'message' => __( 'A newer run by the same user replaced this result.', 'statute-seo' ) ),
            );
        }

        switch ( $record['status'] ) {
            case 'completed':
                return array(
                    'status' => 'complete',
                    'result' => $result( $record ),
                );
            case 'failed':
                return array(
                    'status' => 'failed',
                    'result' => array( 'message' => $record['message'] ),
                );
            default:
                return array( 'status' => 'running' );
        }
    }
}
