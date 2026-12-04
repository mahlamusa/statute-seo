<?php
/**
 * Tests for the post SEO abilities.
 *
 * @package StatuteSeo\Tests\Abilities
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Abilities;

use Brain\Monkey\Functions;
use Mockery;
use Mockery\MockInterface;
use StatuteSeo\Abilities\AbilityRegistrar;
use StatuteSeo\Abilities\AbilityRunner;
use StatuteSeo\Abilities\Definitions\PostSeoAbilities;
use StatuteSeo\Abilities\Definitions\SiteOverviewAbilities;
use StatuteSeo\Abilities\Log\AbilityLogRepository;
use StatuteSeo\Abilities\PostSeo\PostSeoAbilityService;
use StatuteSeo\Abilities\ProviderDirectory;
use StatuteSeo\Abilities\Support\CloudRequirement;
use StatuteSeo\Abilities\Support\CreditGuard;
use StatuteSeo\Abilities\Support\JobRegistry;
use StatuteSeo\Tests\Support\PostAccessFixture;
use WP_Error;

/**
 * Covers registration, the permission checks of the matching Statute SEO
 * routes, the not-found and post type guards, input handling, the output
 * schemas and the agent log of `get-post-seo`, `find-posts`,
 * `update-post-seo` and `audit-post`.
 *
 * @covers \StatuteSeo\Abilities\Definitions\PostSeoAbilities
 */
class PostSeoAbilitiesTest extends AbilitiesTestCase {

    use PostAccessFixture;
    use MatchesSchema;

    /**
     * Arguments of each `wp_register_ability()` call, by name.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $registered = array();

    /**
     * Mocked ability service.
     *
     * @var PostSeoAbilityService&MockInterface
     */
    private $service;

    /**
     * Register the abilities over a mocked service, as an editor.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->registered = array();
        Functions\when( 'wp_register_ability' )->alias(
            function ( string $name, array $args ) {
                $this->registered[ $name ] = $args;
                return null;
            }
        );
        Functions\when( 'sanitize_key' )->alias( 'strtolower' );
        Functions\when( 'post_type_exists' )->alias(
            static function ( $type ): bool {
                return in_array( $type, array( 'post', 'page' ), true );
            }
        );
        $this->act_as( 'editor' );
        $this->enable_modules( array( 'ai-agent-access' ) );

        $this->service = Mockery::mock( PostSeoAbilityService::class );
        ( new AbilityRegistrar(
            array( new PostSeoAbilities( $this->service ) ),
            new AbilityRunner( new CreditGuard( new CloudRequirement( $this->cloud( null ) ) ), new AbilityLogRepository(), new JobRegistry() ),
            new JobRegistry()
        ) )->register();
    }

    /**
     * The four abilities are registered with their annotations, and the provider folder finds both providers.
     *
     * @return void
     */
    public function test_registration(): void {
        $this->assertSame(
            array( 'statute-seo/get-post-seo', 'statute-seo/find-posts', 'statute-seo/update-post-seo', 'statute-seo/audit-post' ),
            array_keys( $this->registered )
        );

        $annotations = array_map(
            static function ( array $args ): array {
                return $args['meta']['annotations'];
            },
            $this->registered
        );
        $this->assertTrue( $annotations['statute-seo/get-post-seo']['readonly'] );
        $this->assertTrue( $annotations['statute-seo/find-posts']['readonly'] );
        $this->assertSame(
            array(
                'readonly'    => false,
                'destructive' => false,
                'idempotent'  => false,
            ),
            $annotations['statute-seo/update-post-seo']
        );
        $this->assertSame(
            array(
                'readonly'    => false,
                'destructive' => false,
                'idempotent'  => true,
            ),
            $annotations['statute-seo/audit-post']
        );
        foreach ( $this->registered as $args ) {
            $this->assertTrue( $args['meta']['mcp']['public'] );
            $this->assertTrue( $args['meta']['show_in_rest'] );
            $this->assertFalse( $args['input_schema']['additionalProperties'] );
        }

        $classes = array_map( 'get_class', ProviderDirectory::plugin()->providers() );
        $this->assertContains( PostSeoAbilities::class, $classes );
        $this->assertContains( SiteOverviewAbilities::class, $classes );
    }

    /**
     * Who may run each ability, by role and post, as the matching route decides.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool}> Ability, role, post and whether it is allowed.
     */
    public static function permission_cases(): array {
        return array(
            'read: editor, other draft'           => array( 'get-post-seo', 'editor', 'other draft', true ),
            'read: author, other published'       => array( 'get-post-seo', 'author', 'other published', true ),
            'read: author, other draft'           => array( 'get-post-seo', 'author', 'other draft', false ),
            'read: author, other password'        => array( 'get-post-seo', 'author', 'other password', false ),
            'read: subscriber, own published'     => array( 'get-post-seo', 'subscriber', 'own published', false ),
            'read: admin, nonexistent'            => array( 'get-post-seo', 'administrator', 'nonexistent', false ),
            'find: author'                        => array( 'find-posts', 'author', 'own draft', true ),
            'find: subscriber'                    => array( 'find-posts', 'subscriber', 'own draft', false ),
            'find: anonymous'                     => array( 'find-posts', 'anonymous', 'own draft', false ),
            'update: author, own draft'           => array( 'update-post-seo', 'author', 'own draft', true ),
            'update: author, other published'     => array( 'update-post-seo', 'author', 'other published', false ),
            'update: editor, other draft'         => array( 'update-post-seo', 'editor', 'other draft', true ),
            'update: subscriber, other published' => array( 'update-post-seo', 'subscriber', 'other published', false ),
            'audit: author, own published'        => array( 'audit-post', 'author', 'own published', true ),
            'audit: author, other published'      => array( 'audit-post', 'author', 'other published', false ),
            'audit: admin, other private'         => array( 'audit-post', 'administrator', 'other private', true ),
            'audit: subscriber, own published'    => array( 'audit-post', 'subscriber', 'own published', false ),
        );
    }

    /**
     * Each ability allows and denies like its route.
     *
     * @dataProvider permission_cases
     *
     * @param string $ability Ability name without the namespace.
     * @param string $role    Role of the current user.
     * @param string $post    Post name from the fixture.
     * @param bool   $allowed Whether the user may run the ability.
     *
     * @return void
     */
    public function test_permission( string $ability, string $role, string $post, bool $allowed ): void {
        $this->act_as( $role );

        $this->assertSame( $allowed, $this->registered[ 'statute-seo/' . $ability ]['permission_callback']( array( 'post_id' => self::$post_ids[ $post ] ) ) );
    }

    /**
     * A post that does not exist is refused with not_found before the service runs, and the refusal is not logged.
     *
     * @return void
     */
    public function test_missing_post_is_not_found(): void {
        $this->service->shouldNotReceive( 'get', 'update', 'audit' );

        foreach ( array( 'get-post-seo', 'update-post-seo', 'audit-post' ) as $ability ) {
            $result = $this->run_ability(
                $ability,
                array(
                    'post_id' => 999,
                    'fields'  => array( 'title' => 'New' ),
                )
            );
            $this->assertInstanceOf( WP_Error::class, $result );
            $this->assertSame( 'not_found', $result->get_error_code() );
        }
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * A post type Statute SEO does not track is refused, with the tracked types as the reason, instead of listing every type.
     *
     * @return void
     */
    public function test_untracked_post_type_is_invalid(): void {
        $this->service->shouldNotReceive( 'find' );

        $result = $this->run_ability( 'find-posts', array( 'post_type' => 'product' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'invalid_input', $result->get_error_code() );
        $this->assertSame( 'post_type is not a post type Statute SEO tracks; use one of post, page', $result->get_error_data()['reason'] );
        $this->assertStringContainsString( '(reason: post_type is not a post type Statute SEO tracks; use one of post, page)', $result->get_error_message() );
    }

    /**
     * The input schemas refuse what the abilities cannot take.
     *
     * @return void
     */
    public function test_input_schemas(): void {
        $update = $this->registered['statute-seo/update-post-seo']['input_schema'];
        $this->assertSame( array( 'post_id', 'fields' ), $update['required'] );
        $this->assertSame( 1, $update['properties']['fields']['minProperties'] );
        $this->assertFalse( $update['properties']['fields']['additionalProperties'] );
        $this->assertArrayNotHasKey( 'facebook_image', $update['properties']['fields']['properties'] );
        $this->assertSame( 5, $update['properties']['fields']['properties']['focus_keywords']['maxItems'] );

        $find = $this->registered['statute-seo/find-posts']['input_schema'];
        $this->assertSame( 100, $find['properties']['per_page']['maximum'] );
        $this->assertSame( '^[a-z0-9_-]+$', $find['properties']['failing_check']['pattern'] );
        $this->assertSame( array(), $find['default'] );

        $this->assertSame( array( 'post_id' ), $this->registered['statute-seo/get-post-seo']['input_schema']['required'] );
        $this->assertSame( 1, $this->registered['statute-seo/audit-post']['input_schema']['properties']['post_id']['minimum'] );

        foreach ( array( 'page', 'per_page', 'orderby', 'order' ) as $key ) {
            $this->assertNotEmpty( $find['properties'][ $key ]['description'], $key );
        }
        $this->assertSame( 20, $find['properties']['per_page']['default'] );

        $status = $this->registered['statute-seo/audit-post']['output_schema']['properties']['checks']['items']['properties']['status'];
        $this->assertSame( array( 'pass', 'warning', 'fail', 'info', 'na' ), $status['enum'] );
    }

    /**
     * Reading a post answers the service output, matches the output schema and is not logged.
     *
     * @return void
     */
    public function test_get_post_seo(): void {
        $output = self::post_seo();
        $this->service->shouldReceive( 'get' )->once()->with( Mockery::on( static fn( $post ) => 13 === $post->ID ) )->andReturn( $output );

        // On WordPress before 7.1 a read run over GET has its input as strings.
        $result = $this->run_ability( 'get-post-seo', array( 'post_id' => '13' ) );

        $this->assertSame( $output, $result );
        $this->assertMatchesSchema( $result, $this->registered['statute-seo/get-post-seo']['output_schema'] );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * Finding posts hands the input to the service and matches the output schema.
     *
     * @return void
     */
    public function test_find_posts(): void {
        $input  = array(
            'post_type' => 'post',
            'score_max' => 50,
        );
        $output = array(
            'posts'       => array(
                array(
                    'post_id'        => 13,
                    'post_title'     => 'Post 13',
                    'post_type'      => 'post',
                    'post_status'    => 'publish',
                    'url'            => 'https://example.test/post-13/',
                    'title'          => '',
                    'description'    => 'A description.',
                    'focus_keywords' => array( 'seo' ),
                    'noindex'        => false,
                    'score'          => 42,
                    'audited_at'     => 1764460800,
                    'failing_checks' => array( 'seo_title_length' ),
                    'can_edit'       => true,
                ),
            ),
            'total'       => 1,
            'total_pages' => 1,
            'page'        => 1,
            'per_page'    => 20,
        );
        $this->service->shouldReceive( 'find' )->once()->with( $input )->andReturn( $output );

        $result = $this->run_ability( 'find-posts', $input );

        $this->assertSame( $output, $result );
        $this->assertMatchesSchema( $result, $this->registered['statute-seo/find-posts']['output_schema'] );
        $this->assertSame( array(), $this->db->rows );
    }

    /**
     * Updating a post saves the fields sent, answers previous and current, and logs one row with the post.
     *
     * @return void
     */
    public function test_update_post_seo_is_logged(): void {
        $output = array(
            'post_id'  => 17,
            'previous' => array( 'title' => '' ),
            'current'  => array( 'title' => 'A better title' ),
            'score'    => 71,
        );
        $this->service->shouldReceive( 'update' )->once()->with( 17, array( 'title' => 'A better title' ) )->andReturn( $output );

        $result = $this->run_ability(
            'update-post-seo',
            array(
                'post_id' => 17,
                'fields'  => array( 'title' => 'A better title' ),
            )
        );

        $this->assertSame( $output, $result );
        $this->assertMatchesSchema( $result, $this->registered['statute-seo/update-post-seo']['output_schema'] );
        $this->assertCount( 1, $this->db->rows );
        $row = reset( $this->db->rows );
        $this->assertSame( 'statute-seo/update-post-seo', $row['ability'] );
        $this->assertSame( 'post', $row['object_type'] );
        $this->assertSame( '[17]', $row['object_ids'] );
        $this->assertSame( 'success', $row['result'] );
    }

    /**
     * Auditing a post answers the score and checks and logs one row with the post.
     *
     * @return void
     */
    public function test_audit_post_is_logged(): void {
        $check  = array(
            'id'      => 'seo_title_length',
            'section' => 'basic_seo',
            'status'  => 'warning',
            'message' => 'The SEO title is short.',
        );
        $output = array(
            'post_id'        => 13,
            'score'          => 64,
            'audited_at'     => 1764460800,
            'checks'         => array( $check ),
            'failing_checks' => array( $check ),
        );
        $this->service->shouldReceive( 'audit' )->once()->with( 13 )->andReturn( $output );

        $result = $this->run_ability( 'audit-post', array( 'post_id' => 13 ) );

        $this->assertSame( $output, $result );
        $this->assertMatchesSchema( $result, $this->registered['statute-seo/audit-post']['output_schema'] );
        $this->assertCount( 1, $this->db->rows );
        $this->assertSame( 'statute-seo/audit-post', reset( $this->db->rows )['ability'] );
    }

    /**
     * Output of the read ability for post 13.
     *
     * @return array<string, mixed> Output.
     */
    private static function post_seo(): array {
        return array(
            'post_id'        => 13,
            'post_title'     => 'Post 13',
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'url'            => 'https://example.test/post-13/',
            'fields'         => array(
                'title'                => '',
                'description'          => '',
                'focus_keywords'       => array(),
                'pillar_content'       => false,
                'canonical_url'        => '',
                'robots'               => array( 'noindex' ),
                'schema_type'          => '',
                'facebook_title'       => '',
                'facebook_description' => '',
                'facebook_image'       => '',
                'twitter_title'        => '',
                'twitter_description'  => '',
                'twitter_image'        => '',
                'twitter_card_type'    => '',
            ),
            'score'          => 0,
            'audited_at'     => 0,
            'failing_checks' => array(),
        );
    }

    /**
     * Run a registered ability's execute callback.
     *
     * @param string               $ability Ability name without the namespace.
     * @param array<string, mixed> $input   Input.
     *
     * @return mixed Output or error.
     */
    private function run_ability( string $ability, array $input ) {
        return $this->registered[ 'statute-seo/' . $ability ]['execute_callback']( $input );
    }
}
