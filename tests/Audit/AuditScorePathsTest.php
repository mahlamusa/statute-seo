<?php
/**
 * Tests that every scoring path gives the same score for the same post.
 *
 * @package StatuteSeo\Tests\Audit
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Audit;

use Brain\Monkey;
use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use StatuteSeo\Admin\ScoreChipRenderer;
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\AuditEngine;
use StatuteSeo\Audit\Criteria\MetaDescriptionLength;
use StatuteSeo\Audit\Criteria\SeoTitleLength;
use StatuteSeo\Audit\Criteria\TitleContainsNumber;
use StatuteSeo\Audit\SiteAuditEngine;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Plugin;
use StatuteSeo\REST\ContentController;
use StatuteSeo\REST\PostSettingsController;
use StatuteSeo\Services\LazyEvaluationEngine;
use WP_Post;
use WP_REST_Request;

/**
 * The post list, the background audit job, the drawer preview, the drawer
 * save and the site audit all score the SEO title and meta description the
 * front end outputs, so they agree on the score.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Audit\AuditContext
 * @covers \StatuteSeo\Audit\AuditEngine
 */
class AuditScorePathsTest extends TestCase {

    /**
     * ID of the post under test.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const POST_ID = 13;

    /**
     * Post meta by key, for the post under test.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Options by name.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Plugin instance in place before the test, restored afterwards.
     *
     * @since 1.0.0
     *
     * @var Plugin|null
     */
    private ?Plugin $saved_plugin = null;

    /**
     * Stub WordPress with in-memory post meta and options, and give the
     * plugin a real audit engine that runs only the title and description checks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->meta    = array();
        $this->options = array(
            'blogname'             => 'KB site',
            'statute_seo_settings' => array(
                'titles' => array( 'title_separator' => '-' ),
            ),
        );

        $post               = new WP_Post();
        $post->ID           = self::POST_ID;
        $post->post_type    = 'post';
        $post->post_status  = 'publish';
        $post->post_title   = 'KBW article';
        $post->post_name    = 'kbw-article';
        $post->post_excerpt = '';
        $post->post_content = '<p>Short body text for the article that the description template falls back to.</p>';

        Functions\when( '__' )->returnArg();
        Functions\when( 'esc_html__' )->returnArg();
        Functions\when( '_n' )->returnArg();
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'has_blocks' )->justReturn( false );
        Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
        Functions\when( 'strip_shortcodes' )->returnArg();
        Functions\when( 'wp_trim_words' )->returnArg();
        Functions\when( 'wp_slash' )->returnArg();
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'current_time' )->justReturn( '2026-11-21 10:00:00' );
        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'post_type_exists' )->justReturn( true );
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'get_transient' )->justReturn( false );
        Functions\when( 'set_transient' )->justReturn( true );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'as_enqueue_async_action' )->justReturn( 1 );
        Functions\when( 'get_post_type' )->justReturn( 'post' );
        Functions\when( 'get_the_title' )->alias(
            static function ( $id ) use ( $post ) {
                return self::POST_ID === (int) $id ? $post->post_title : '';
            }
        );
        foreach ( array( 'is_paged', 'is_search', 'is_date', 'is_author' ) as $conditional ) {
            Functions\when( $conditional )->justReturn( false );
        }
        Functions\when( 'get_posts' )->justReturn( array( self::POST_ID ) );
        Functions\when( 'get_bloginfo' )->alias(
            function ( $show = '' ) {
                return 'name' === $show ? $this->options['blogname'] : '';
            }
        );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) use ( $post ) {
                return self::POST_ID === (int) $id ? $post : null;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key = '', $single = false ) {
                $value = self::POST_ID === (int) $id && array_key_exists( $key, $this->meta ) ? $this->meta[ $key ] : '';
                return $single ? $value : array( $value );
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );

        Filters\expectApplied( 'statute_seo_audit_criteria' )->zeroOrMoreTimes()->andReturn(
            array( SeoTitleLength::class, MetaDescriptionLength::class, TitleContainsNumber::class )
        );

        $property = ( new ReflectionClass( Plugin::class ) )->getProperty( 'instance' );
        $property->setAccessible( true );
        $this->saved_plugin = $property->getValue();

        $plugin = ( new ReflectionClass( Plugin::class ) )->newInstanceWithoutConstructor();
        $engine = ( new ReflectionClass( Plugin::class ) )->getProperty( 'audit_service' );
        $engine->setAccessible( true );
        $engine->setValue( $plugin, new AuditEngine() );
        $property->setValue( null, $plugin );
    }

    /**
     * Restore the plugin instance and tear down Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        $property = ( new ReflectionClass( Plugin::class ) )->getProperty( 'instance' );
        $property->setAccessible( true );
        $property->setValue( null, $this->saved_plugin );

        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * SEO title cases: none, a plain explicit title and an explicit template.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string}> Stored SEO title and the title the front end outputs.
     */
    public static function title_cases(): array {
        return array(
            'no explicit SEO title'   => array( '', 'KBW article - KB site' ),
            'explicit SEO title'      => array( 'Ten ways 2 test a knowledge base article well', 'Ten ways 2 test a knowledge base article well' ),
            'template with site name' => array( '%title% %sep% %sitename%', 'KBW article - KB site' ),
        );
    }

    /**
     * The audit context holds the SEO title and description the front end outputs.
     *
     * @since 1.0.0
     *
     * @dataProvider title_cases
     *
     * @param string $stored   Stored SEO title.
     * @param string $expected Title the front end outputs.
     *
     * @return void
     */
    public function test_context_scores_the_front_end_title_and_description( string $stored, string $expected ): void {
        $this->meta['_statute_seo_title'] = $stored;

        $context = new AuditContext( get_post( self::POST_ID ) );

        $this->assertSame( $expected, $context->seo_title );
        $this->assertSame( 'Short body text for the article that the description template falls back to.', $context->meta_desc );
    }

    /**
     * An explicit meta description is scored as stored, with its template tags resolved.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_context_resolves_an_explicit_description_template(): void {
        $this->meta['_statute_seo_meta_description'] = 'Read %title% on %sitename%.';

        $context = new AuditContext( get_post( self::POST_ID ) );

        $this->assertSame( 'Read KBW article on KB site.', $context->meta_desc );
    }

    /**
     * Every scoring path stores the same score for the same post.
     *
     * @since 1.0.0
     *
     * @dataProvider title_cases
     *
     * @param string $stored   Stored SEO title.
     * @param string $expected Title the front end outputs.
     *
     * @return void
     */
    public function test_every_path_gives_the_same_score( string $stored, string $expected ): void {
        $this->meta['_statute_seo_title'] = $stored;

        $scores = array(
            'list'       => $this->score_from_list(),
            'audit job'  => $this->score_from_job(),
            'preview'    => $this->score_from_preview(),
            'drawer'     => $this->score_from_drawer(),
            'site audit' => $this->score_from_site_audit(),
        );

        // The score equals the one for a post whose stored title is exactly what the front end outputs.
        $this->meta['_statute_seo_title'] = $expected;
        $reference                        = ( new AuditEngine() )->run_quick_audit( self::POST_ID )['score'];

        foreach ( $scores as $path => $score ) {
            $this->assertSame( $reference, $score, $path . ' path score differs' );
        }
    }

    /**
     * A score stored by an older audit engine version is not shown, and the
     * post list audits the post again and stores the current score.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_list_refreshes_a_score_from_an_older_engine(): void {
        $stale                                 = array(
            'score'          => 99,
            'criteria'       => array( 'basic' => array() ),
            'engine_version' => '1.0.0',
        );
        $this->meta['_statute_seo_audit_data'] = wp_json_encode( $stale );
        $this->meta['_statute_seo_score']      = 99;

        $this->assertNull( ( new ScoreChipRenderer() )->resolve_score( self::POST_ID, 'post' ) );

        $summary = ( new LazyEvaluationEngine() )->summarize_many( array( self::POST_ID ) );
        $stored  = json_decode( $this->meta['_statute_seo_audit_data'], true );

        $this->assertSame( AuditEngine::ENGINE_VERSION, $stored['engine_version'] );
        $this->assertSame( $stored['score'], $summary[ self::POST_ID ]['score'] );
        $this->assertNotSame( 99, $summary[ self::POST_ID ]['score'] );
        $this->assertSame( $stored['score'], ( new ScoreChipRenderer() )->resolve_score( self::POST_ID, 'post' ) );
    }

    /**
     * A current stored audit is shown as is and not run again.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_list_keeps_a_current_score(): void {
        $current                               = array(
            'score'          => 77,
            'criteria'       => array( 'basic' => array() ),
            'engine_version' => AuditEngine::ENGINE_VERSION,
        );
        $this->meta['_statute_seo_audit_data'] = wp_json_encode( $current );
        $this->meta['_statute_seo_score']      = 77;

        $summary = ( new LazyEvaluationEngine() )->summarize_many( array( self::POST_ID ) );

        $this->assertSame( 77, $summary[ self::POST_ID ]['score'] );
        $this->assertSame( 77, ( new ScoreChipRenderer() )->resolve_score( self::POST_ID, 'post' ) );
    }

    /**
     * Forget the stored audit so the next path scores the post afresh.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function forget_audit(): void {
        unset( $this->meta['_statute_seo_audit_data'], $this->meta['_statute_seo_score'], $this->meta['_statute_seo_last_audit'] );
    }

    /**
     * Score the post through the lazy post list path.
     *
     * @since 1.0.0
     *
     * @return int Score shown in the list.
     */
    private function score_from_list(): int {
        $this->forget_audit();
        $summary = ( new LazyEvaluationEngine() )->summarize_many( array( self::POST_ID ) );

        $this->assertSame( $summary[ self::POST_ID ]['score'], $this->meta['_statute_seo_score'] );

        return (int) $summary[ self::POST_ID ]['score'];
    }

    /**
     * Score the post through the background audit job (bulk Run SEO Audit and save).
     *
     * @since 1.0.0
     *
     * @return int Stored score.
     */
    private function score_from_job(): int {
        $this->forget_audit();
        ( new RunAuditJob( self::POST_ID ) )->handle( self::POST_ID );

        return (int) $this->meta['_statute_seo_score'];
    }

    /**
     * Score the post through the drawer live preview with no draft changes.
     *
     * @since 1.0.0
     *
     * @return int Preview score.
     */
    private function score_from_preview(): int {
        $this->forget_audit();
        Functions\when( 'add_filter' )->justReturn( true );
        Functions\when( 'remove_filter' )->justReturn( true );

        $request = new WP_REST_Request();
        $request->set_param( 'id', self::POST_ID );
        $request->set_json_params( array( 'overrides' => array() ) );

        $controller = ( new ReflectionClass( ContentController::class ) )->newInstanceWithoutConstructor();

        return (int) $controller->audit_preview( $request )->get_data()['score'];
    }

    /**
     * Score the post through the drawer save with no field changes.
     *
     * @since 1.0.0
     *
     * @return int Score returned and stored by the save.
     */
    private function score_from_drawer(): int {
        $this->forget_audit();
        $request = new WP_REST_Request();
        $request->set_param( 'id', self::POST_ID );
        $request->set_param( 'fields', array() );

        $score = ( new PostSettingsController() )->save_settings( $request )->get_data()['score'];

        $this->assertSame( $score, $this->meta['_statute_seo_score'] );

        return (int) $score;
    }

    /**
     * Score the post through one site audit batch.
     *
     * @since 1.0.0
     *
     * @return int Stored score.
     */
    private function score_from_site_audit(): int {
        $this->forget_audit();
        $this->options[ SiteAuditEngine::STATUS_OPTION ] = array(
            'state'      => 'running',
            'total'      => 100,
            'post_types' => array( 'post' ),
        );

        ( new ReflectionClass( SiteAuditEngine::class ) )->newInstanceWithoutConstructor()->process_batch( 0, 1 );

        return (int) $this->meta['_statute_seo_score'];
    }
}
