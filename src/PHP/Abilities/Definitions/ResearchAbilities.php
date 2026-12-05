<?php
/**
 * The research abilities that spend Statute Cloud credits.
 *
 * @package StatuteSeo\Abilities\Definitions
 * @since   1.0.0
 */

namespace StatuteSeo\Abilities\Definitions;

use StatuteSeo\Abilities\AbilityDefinition;
use StatuteSeo\Abilities\AbilityProvider;
use StatuteSeo\Abilities\CloudAi\CloudFailure;
use StatuteSeo\Abilities\Research\CloudAuditJobs;
use StatuteSeo\Abilities\Research\JobStart;
use StatuteSeo\Abilities\Research\PostAiService;
use StatuteSeo\Abilities\Research\ResearchEstimates;
use StatuteSeo\Abilities\Research\UserResearchService;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\InputSchemas;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Cloud\CloudAuditRun;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Cloud\Faq\FaqRequestBuilder;
use StatuteSeo\Cloud\Faq\FaqService;
use StatuteSeo\Cloud\SiteCloudAudit;
use StatuteSeo\InternalLinks\InternalLinksService;
use StatuteSeo\Optimize\SitePostsProvider;
use StatuteSeo\Plugin;
use StatuteSeo\REST\CloudAuditController;
use StatuteSeo\REST\ContentBriefController;
use StatuteSeo\REST\KeywordResearchController;
use StatuteSeo\Services\ContentBrief\ContentBriefService;
use StatuteSeo\Services\KeywordResearch\KeywordResearchService;
use StatuteSeo\Services\PostAccess;

defined( 'ABSPATH' ) || exit;

/**
 * Describes `statute-seo/keyword-research`, `statute-seo/create-content-brief`,
 * `statute-seo/generate-faq`, `statute-seo/suggest-internal-links` and
 * `statute-seo/run-cloud-audit`.
 *
 * Each sends one Statute Cloud job at a flat price ({@see ResearchEstimates}):
 * it needs `max_credits`, supports `dry_run` and is refused, with nothing
 * charged, when its worst-case estimate is over the budget, the site
 * ceiling or the balance, or the plan lacks the action. Statute Cloud
 * answers by webhook, so each returns a `job_id`, and `get-job-status`
 * reports the result from what the matching screen stores. Permissions are
 * the checks of the matching REST routes: the optimizer capability or
 * `manage_options` for keyword research (KeywordResearchController), that
 * and `edit_posts` for the content brief (ContentBriefController's draft
 * check), `edit_post` for the FAQ and link suggestions (FaqController and
 * InternalLinksController) and the cloud audit capability for the cloud
 * audit (CloudAuditController), which also needs the Site Auditor module.
 * Nothing is published or written into a post: FAQ pairs and link
 * suggestions wait in the SEO drawer for a person.
 *
 * The cloud services are built on the first call, so listing the abilities
 * builds nothing.
 *
 * @since 1.0.0
 */
class ResearchAbilities implements AbilityProvider {

    /**
     * Keyword research and content briefs, or null until the first call builds them.
     *
     * @since 1.0.0
     *
     * @var UserResearchService|null
     */
    private ?UserResearchService $research;

    /**
     * FAQ and link suggestions, or null until the first call builds them.
     *
     * @since 1.0.0
     *
     * @var PostAiService|null
     */
    private ?PostAiService $posts;

    /**
     * Cloud audit, or null until the first call builds it.
     *
     * @since 1.0.0
     *
     * @var CloudAuditJobs|null
     */
    private ?CloudAuditJobs $audits;

    /**
     * Job registry the abilities were described with.
     *
     * @since 1.0.0
     *
     * @var JobRegistry
     */
    private JobRegistry $jobs;

    /**
     * Statute Cloud error mapping, or null until the first call builds it.
     *
     * @since 1.0.0
     *
     * @var CloudFailure|null
     */
    private ?CloudFailure $failure = null;

    /**
     * Statute Cloud check, or null until the first call builds it.
     *
     * @since 1.0.0
     *
     * @var CloudRequirement|null
     */
    private ?CloudRequirement $cloud;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param UserResearchService|null $research Keyword research and content briefs; built on the first call when null.
     * @param PostAiService|null       $posts    FAQ and link suggestions; built on the first call when null.
     * @param CloudAuditJobs|null      $audits   Cloud audit; built on the first call when null.
     * @param CloudRequirement|null    $cloud    Statute Cloud check; built on the first call when null.
     */
    public function __construct( ?UserResearchService $research = null, ?PostAiService $posts = null, ?CloudAuditJobs $audits = null, ?CloudRequirement $cloud = null ) {
        $this->research = $research;
        $this->posts    = $posts;
        $this->audits   = $audits;
        $this->cloud    = $cloud;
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
        $this->jobs = $jobs;

        return array(
            $this->keyword_research()->with_job_type(
                UserResearchService::KEYWORD_RESEARCH,
                function ( array $job ): array {
                    return $this->research()->keyword_research_status( $job );
                }
            ),
            $this->content_brief()->with_job_type(
                UserResearchService::CONTENT_BRIEF,
                function ( array $job ): array {
                    return $this->research()->content_brief_status( $job );
                }
            ),
            $this->faq()->with_job_type(
                PostAiService::FAQ,
                function ( array $job ): array {
                    return $this->posts()->faq_status( $job );
                }
            ),
            $this->internal_links()->with_job_type(
                PostAiService::INTERNAL_LINKS,
                function ( array $job ): array {
                    return $this->posts()->internal_links_status( $job );
                }
            ),
            $this->cloud_audit()->with_job_type(
                CloudAuditJobs::TYPE,
                function ( array $job ): array {
                    return $this->audits()->status( $job );
                }
            ),
        );
    }

    /**
     * `keyword-research`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function keyword_research(): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/keyword-research',
            __( 'Research keywords', 'statute-seo' ),
            __( 'Expands a seed keyword into related keyword ideas with search volume, difficulty, intent and cost per click, with Statute Cloud, in the background. source ai uses AI keyword research; source dataforseo uses live keyword data, which may need a higher Statute Cloud plan (plan_required names it). Costs the flat price of the source (prices.actions.keyword_research or prices.actions.dataforseo_keyword_ideas, see statute-seo/get-credit-balance), whatever the limit, which must fit max_credits. Returns a job_id: follow it with statute-seo/get-job-status, whose result lists up to limit keywords once complete. The result replaces the user\'s latest keyword research in the Statute SEO keyword research panel, so read it before starting another run. While the user\'s previous run is still waiting for its result, nothing is sent or charged and the job_id follows that run (already_running is true). While another request is still starting a run for the user, the call waits up to 10 seconds for it. If that run is still running when the wait ends, the call follows it at no cost (already_running is true); if it already finished, the call starts and charges a new run (already_running is false). If the other request is still starting it after the wait, the call fails with job_running and nothing is charged: call again shortly to follow that run.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'seed' ),
                'properties' => array(
                    'seed'   => array(
                        'type'        => 'string',
                        'minLength'   => 1,
                        'maxLength'   => KeywordResearchService::SEED_MAX_LENGTH,
                        'description' => __( 'Seed keyword or phrase, up to 80 characters.', 'statute-seo' ),
                    ),
                    'source' => array(
                        'type'        => 'string',
                        'enum'        => array( KeywordResearchService::SOURCE_AI, KeywordResearchService::SOURCE_DATAFORSEO ),
                        'default'     => KeywordResearchService::SOURCE_AI,
                        'description' => __( 'ai for AI keyword research, dataforseo for live keyword data. Defaults to ai.', 'statute-seo' ),
                    ),
                    'limit'  => array(
                        'type'        => 'integer',
                        'minimum'     => 1,
                        'maximum'     => ResearchEstimates::MAX_LIMIT,
                        'default'     => ResearchEstimates::DEFAULT_LIMIT,
                        'description' => __( 'Most keywords the result lists, up to 200. Defaults to 50. The limit only trims the list the run returned, so any limit costs the same.', 'statute-seo' ),
                    ),
                ),
            ),
            self::job_output(),
            AbilityDefinition::WRITE,
            array( new KeywordResearchController(), 'check_permission' ),
            function ( array $input ) {
                return $this->research()->keyword_research( $input );
            }
        ) )
            ->with_object_type( 'job' )
            ->spends_credits( array( ResearchEstimates::class, 'keyword_research' ), array( ResearchEstimates::class, 'keyword_action' ) );
    }

    /**
     * `create-content-brief`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function content_brief(): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/create-content-brief',
            __( 'Create a content brief', 'statute-seo' ),
            __( 'Writes a content brief for a target keyword with Statute Cloud, in the background, from the live search results in a country and the site language: an outline of H2 and H3 headings, the questions searchers ask, a target word count, related terms and the competing pages. May need a higher Statute Cloud plan (plan_required names it). Costs the flat prices.actions.content_brief price (see statute-seo/get-credit-balance), which must fit max_credits. Returns a job_id: follow it with statute-seo/get-job-status, whose result holds the brief once complete. Nothing is written to a post. The brief replaces the user\'s latest brief in the Statute SEO content brief panel, so read it before starting another brief. While the user\'s previous brief is still waiting for its result, nothing is sent or charged and the job_id follows that brief (already_running is true). While another request is still starting a brief for the user, the call waits up to 10 seconds for it. If that brief is still running when the wait ends, the call follows it at no cost (already_running is true); if it already finished, the call starts and charges a new brief (already_running is false). If the other request is still starting it after the wait, the call fails with job_running and nothing is charged: call again shortly to follow that brief.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'keyword' ),
                'properties' => array(
                    'keyword' => array(
                        'type'        => 'string',
                        'minLength'   => 1,
                        'maxLength'   => ContentBriefService::KEYWORD_MAX_LENGTH,
                        'description' => __( 'Target keyword, up to 80 characters.', 'statute-seo' ),
                    ),
                    'country' => array(
                        'type'        => 'string',
                        'pattern'     => '^[A-Za-z]{2}$',
                        'minLength'   => 2,
                        'maxLength'   => 2,
                        'default'     => ContentBriefService::DEFAULT_COUNTRY,
                        'description' => __( 'Two-letter country code (ISO 3166-1) of the search results, such as US or GB. Defaults to US.', 'statute-seo' ),
                    ),
                ),
            ),
            self::job_output(),
            AbilityDefinition::WRITE,
            array( new ContentBriefController(), 'check_draft_permission' ),
            function ( array $input ) {
                return $this->research()->content_brief( $input );
            }
        ) )
            ->with_object_type( 'job' )
            ->spends_credits( ResearchEstimates::flat_price( ResearchEstimates::CONTENT_BRIEF ), ResearchEstimates::CONTENT_BRIEF );
    }

    /**
     * `generate-faq`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function faq(): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/generate-faq',
            __( 'Generate a FAQ for a post', 'statute-seo' ),
            __( 'Writes questions and answers from a post\'s saved content with Statute Cloud AI, in the background. The post is not changed: the pairs wait in the post\'s SEO drawer, where a person can insert them as a FAQ block with FAQPage schema. Costs the flat prices.actions.faq price (see statute-seo/get-credit-balance), which must fit max_credits. While a FAQ for the same content is still being written, nothing is sent or charged and the job_id follows that job (already_running is true). While another request is sending one for the post, the call waits up to 10 seconds for it. If that FAQ job is still running when the wait ends, the call follows it at no cost (already_running is true); if it already finished, the call starts and charges a new FAQ job (already_running is false). If the other request is still sending it after the wait, the call fails with job_running and nothing is charged. Password-protected posts and posts without content are refused. Returns a job_id: follow it with statute-seo/get-job-status, whose result holds the pairs once complete.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'post_id' ),
                'properties' => array(
                    'post_id' => InputSchemas::post_id(),
                ),
            ),
            self::job_output(),
            AbilityDefinition::WRITE,
            array( self::class, 'can_edit_post' ),
            function ( array $input ) {
                return $this->posts()->faq( $input );
            }
        ) )
            ->with_object_type( 'post' )
            ->with_guard( array( PostSeoAbilities::class, 'post_exists' ) )
            ->spends_credits( ResearchEstimates::flat_price( ResearchEstimates::FAQ ), ResearchEstimates::FAQ );
    }

    /**
     * `suggest-internal-links`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function internal_links(): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/suggest-internal-links',
            __( 'Suggest internal links for a post', 'statute-seo' ),
            __( 'Suggests links from a post\'s paragraphs and lists to the site\'s other published posts and pages with Statute Cloud AI, in the background. The post is not changed: the suggestions wait in the post\'s SEO drawer, where a person can insert each one. May need a higher Statute Cloud plan (plan_required names it). Costs the flat prices.actions.internal_links price (see statute-seo/get-credit-balance), which must fit max_credits; suggestions already made for the same content are answered again at no cost. While a request for the same content is still running, nothing is sent or charged and the job_id follows it (already_running is true). While another request is sending one for the post, the call waits up to 10 seconds for it. If that request is still running when the wait ends, the call follows it at no cost (already_running is true); if it already finished, the call answers its suggestions at no cost, or starts and charges a new request when there are none (already_running is false). If the other request is still sending it after the wait, the call fails with job_running and nothing is charged. Returns a job_id: follow it with statute-seo/get-job-status, whose result holds the suggestions once complete.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'required'   => array( 'post_id' ),
                'properties' => array(
                    'post_id' => InputSchemas::post_id(),
                ),
            ),
            self::job_output(),
            AbilityDefinition::WRITE,
            array( self::class, 'can_edit_post' ),
            function ( array $input ) {
                return $this->posts()->internal_links( $input );
            }
        ) )
            ->with_object_type( 'post' )
            ->with_guard( array( PostSeoAbilities::class, 'post_exists' ) )
            ->spends_credits( ResearchEstimates::flat_price( ResearchEstimates::INTERNAL_LINKS ), ResearchEstimates::INTERNAL_LINKS );
    }

    /**
     * `run-cloud-audit`.
     *
     * @since 1.0.0
     *
     * @return AbilityDefinition Definition.
     */
    private function cloud_audit(): AbilityDefinition {
        return ( new AbilityDefinition(
            'statute-seo/run-cloud-audit',
            __( 'Run the cloud audit', 'statute-seo' ),
            __( 'Runs the Statute Cloud audit of the whole site, in the background: its authority score, backlinks, referring domains, estimated organic traffic and keywords, and its top pages and keywords, as in the Site Auditor. May need a higher Statute Cloud plan (plan_required names it). Costs the flat prices.actions.cloud_audit price (see statute-seo/get-credit-balance), which must fit max_credits. If a cloud audit is already running, no new one is sent or charged and the job_id follows the running one (already_running is true). While another request is still sending a cloud audit, the call waits up to 10 seconds for it. If that audit is still running when the wait ends, the call follows it at no cost (already_running is true); if it already finished, the call starts and charges a new audit (already_running is false). If the other request is still sending it after the wait, the call fails with job_running and nothing is charged: call again shortly to follow that audit. Returns a job_id: follow it with statute-seo/get-job-status, whose result holds the audit once complete.', 'statute-seo' ),
            array(
                'type'       => 'object',
                'properties' => array(),
            ),
            self::job_output(),
            AbilityDefinition::WRITE,
            array( new CloudAuditController(), 'check_permission' ),
            function () {
                return $this->audits()->start();
            }
        ) )
            ->for_module( 'seo-analysis' )
            ->with_object_type( 'job' )
            ->spends_credits( ResearchEstimates::flat_price( ResearchEstimates::CLOUD_AUDIT ), ResearchEstimates::CLOUD_AUDIT );
    }

    /**
     * Permission of the post abilities: `edit_post` on the post, as FaqController and InternalLinksController check.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $input Ability input.
     *
     * @return bool True when the user may edit the post.
     */
    public static function can_edit_post( array $input ): bool {
        return PostAccess::can_edit( (int) ( $input['post_id'] ?? 0 ) );
    }

    /**
     * Output schema of a started job, the shape of {@see JobStart::outcome()}.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> JSON Schema.
     */
    private static function job_output(): array {
        $properties = array(
            'job_id'          => array(
                'type'        => 'string',
                'description' => __( 'Pass to statute-seo/get-job-status to follow the job and read its result.', 'statute-seo' ),
            ),
            'already_running' => array(
                'type'        => 'boolean',
                'description' => __( 'True when job_id follows a run already in progress instead of a new one; nothing new was sent or charged. For keyword research and content briefs that is the user\'s run already in progress, which may have other input than this call.', 'statute-seo' ),
            ),
        );

        return array(
            'type'       => 'object',
            'required'   => array_keys( $properties ),
            'properties' => $properties,
        );
    }

    /**
     * The Statute Cloud check, built on the first call.
     *
     * @since 1.0.0
     *
     * @return CloudRequirement Check.
     */
    private function cloud(): CloudRequirement {
        if ( null === $this->cloud ) {
            $this->cloud = new CloudRequirement( CloudContext::create() );
        }

        return $this->cloud;
    }

    /**
     * The Statute Cloud error mapping, built on the first call.
     *
     * @since 1.0.0
     *
     * @return CloudFailure Mapping.
     */
    private function failure(): CloudFailure {
        if ( null === $this->failure ) {
            $this->failure = new CloudFailure( $this->cloud() );
        }

        return $this->failure;
    }

    /**
     * Keyword research and content briefs, built on the first call.
     *
     * @since 1.0.0
     *
     * @return UserResearchService Service.
     */
    private function research(): UserResearchService {
        if ( null === $this->research ) {
            $api            = Plugin::get_instance()->get_cloud_api();
            $this->research = new UserResearchService( new KeywordResearchService( $api ), new ContentBriefService( $api ), $this->failure(), $this->jobs, JobStart::create() );
        }

        return $this->research;
    }

    /**
     * FAQ and link suggestions, built on the first call.
     *
     * @since 1.0.0
     *
     * @return PostAiService Service.
     */
    private function posts(): PostAiService {
        if ( null === $this->posts ) {
            $api         = Plugin::get_instance()->get_cloud_api();
            $this->posts = new PostAiService( new FaqService( $api, new FaqRequestBuilder() ), new InternalLinksService( $api, new SitePostsProvider() ), $this->failure(), $this->jobs, JobStart::create() );
        }

        return $this->posts;
    }

    /**
     * The cloud audit, built on the first call.
     *
     * @since 1.0.0
     *
     * @return CloudAuditJobs Service.
     */
    private function audits(): CloudAuditJobs {
        if ( null === $this->audits ) {
            $this->audits = new CloudAuditJobs( SiteCloudAudit::create(), new CloudAuditRun(), $this->failure(), $this->jobs, JobStart::create() );
        }

        return $this->audits;
    }
}
