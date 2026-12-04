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
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Cloud\Jobs\UserJobStatus;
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
 * holds that run and the older job reads `cancelled`.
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
        $record  = $this->keywords->start( $user_id, (string) ( $input['seed'] ?? '' ), (string) ( $input['source'] ?? KeywordResearchService::SOURCE_AI ) );
        if ( is_wp_error( $record ) ) {
            return $this->failure->error( $record );
        }

        return $this->started( self::KEYWORD_RESEARCH, ResearchEstimates::keyword_limit( $input ) . ':' . $record['job_id'], $user_id );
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
        $record  = $this->briefs->start(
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
