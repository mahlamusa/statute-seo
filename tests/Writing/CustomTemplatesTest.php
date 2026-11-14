<?php
/**
 * Tests for the custom writing templates.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Functions;
use StatuteSeo\REST\WritingTemplatesController;
use StatuteSeo\Writing\CustomTemplates;
use StatuteSeo\Writing\CustomTemplateSanitizer;
use StatuteSeo\Writing\CustomTemplatesTransfer;
use StatuteSeo\Writing\VoiceProfiles;
use StatuteSeo\Writing\VoiceProfileSanitizer;
use WP_Error;
use WP_Post;
use WP_REST_Request;

/**
 * Covers template validation, storage, the REST routes and the settings export and import.
 *
 * @covers \StatuteSeo\Writing\CustomTemplates
 * @covers \StatuteSeo\Writing\CustomTemplateSanitizer
 * @covers \StatuteSeo\Writing\CustomTemplatesTransfer
 * @covers \StatuteSeo\REST\WritingTemplatesController
 */
class CustomTemplatesTest extends WritingTestCase {

    /**
     * Stored template posts, by ID.
     *
     * @var array<int, WP_Post>
     */
    private array $posts = array();

    /**
     * Stored post meta, by post ID and key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Set up an in-memory post store.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->posts = array();
        $this->meta  = array();
        $next        = 100;

        Functions\when( 'wp_slash' )->returnArg();
        $save = function ( array $post ) use ( &$next ) {
            $id = isset( $post['ID'] ) ? (int) $post['ID'] : ++$next;
            $wp = $this->posts[ $id ] ?? new WP_Post();
            foreach ( $post as $key => $value ) {
                $wp->$key = $value;
            }
            $wp->ID             = $id;
            $this->posts[ $id ] = $wp;
            return $id;
        };
        Functions\when( 'wp_insert_post' )->alias( $save );
        Functions\when( 'wp_update_post' )->alias( $save );
        Functions\when( 'get_post' )->alias(
            function ( $id ) {
                return $this->posts[ (int) $id ] ?? null;
            }
        );
        Functions\when( 'get_posts' )->alias(
            function () {
                $posts = array_values( $this->posts );
                usort(
                    $posts,
                    static function ( $a, $b ) {
                        return strcmp( $a->post_title, $b->post_title );
                    }
                );
                return $posts;
            }
        );
        Functions\when( 'wp_delete_post' )->alias(
            function ( $id ) {
                unset( $this->posts[ (int) $id ] );
                return true;
            }
        );
        Functions\when( 'wp_count_posts' )->alias(
            function () {
                return (object) array( 'publish' => count( $this->posts ) );
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ (int) $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ (int) $id ][ $key ] ?? '';
            }
        );
    }

    /**
     * A template store, with one voice profile on the site.
     *
     * @return CustomTemplates Store.
     */
    private function store(): CustomTemplates {
        $voices = new VoiceProfiles( new VoiceProfileSanitizer() );
        if ( array() === $voices->all() ) {
            $voices->create( array( 'name' => 'Brand' ), true );
        }

        return new CustomTemplates( new CustomTemplateSanitizer( $voices ) );
    }

    /**
     * A valid template.
     *
     * @return array<string, mixed> Template fields.
     */
    private function template(): array {
        return array(
            'name'         => 'Event invite',
            'category'     => 'Email',
            'description'  => 'Invite customers to an event.',
            'fields'       => array(
                array(
                    'name'     => 'event',
                    'label'    => 'Event',
                    'type'     => 'text',
                    'required' => true,
                ),
                array(
                    'name'    => 'mood',
                    'label'   => 'Mood',
                    'type'    => 'select',
                    'options' => array( 'warm', 'formal' ),
                ),
            ),
            'instructions' => 'Write an invite to {event} in a {mood} mood.',
            'voice_id'     => 'voice-1',
            'tier'         => 'premium',
        );
    }

    /**
     * A template is created, read back with its settings, updated and deleted.
     *
     * @return void
     */
    public function test_crud(): void {
        $store = $this->store();

        $created = $store->create( $this->template() );
        $this->assertIsArray( $created );
        $this->assertSame( 'Event invite', $created['name'] );
        $this->assertSame( 'email', $created['category'] );
        $this->assertSame( 'premium', $created['tier'] );
        $this->assertSame( 'voice-1', $created['voice_id'] );
        $this->assertSame( array( 'event', 'mood' ), array_column( $created['fields'], 'name' ) );
        $this->assertSame( array( 'warm', 'formal' ), array_column( $created['fields'][1]['options'], 'value' ) );
        $this->assertTrue( $created['custom'] );
        $this->assertNotSame( '', $created['uid'] );

        $updated = $store->update( $created['id'], array( 'name' => 'Launch invite' ) + $this->template() );
        $this->assertSame( 'Launch invite', $updated['name'] );
        $this->assertSame( $created['uid'], $updated['uid'] );

        $this->assertTrue( $store->delete( $created['id'] ) );
        $this->assertNull( $store->get( $created['id'] ) );
        $this->assertSame( 'template_not_found', $store->delete( $created['id'] )->get_error_code() );
    }

    /**
     * Templates that cannot run are refused with what to fix.
     *
     * @return void
     */
    public function test_validation(): void {
        $store = $this->store();

        $this->assertSame( 'invalid_template', $store->create( array( 'name' => '' ) + $this->template() )->get_error_code() );
        $this->assertSame( 'invalid_template', $store->create( array( 'instructions' => '' ) + $this->template() )->get_error_code() );
        $this->assertSame( 'invalid_template', $store->create( array( 'instructions' => str_repeat( 'x', 4001 ) ) + $this->template() )->get_error_code() );
        $this->assertSame( 'invalid_template', $store->create( array( 'voice_id' => 'nope' ) + $this->template() )->get_error_code() );

        $unknown = $store->create( array( 'instructions' => 'Write about {venue}.' ) + $this->template() );
        $this->assertInstanceOf( WP_Error::class, $unknown );
        $this->assertStringContainsString( '{venue}', $unknown->get_error_message() );

        // A bad tier falls back to Standard.
        $fields         = $this->template();
        $fields['tier'] = 'ultra';
        $this->assertSame( 'standard', $store->create( $fields )['tier'] );

        // A choice without choices, or a field whose name does not start with a letter, is refused, not dropped.
        $fields             = $this->template();
        $fields['fields'][] = array(
            'name' => 'empty',
            'type' => 'select',
        );
        $this->assertSame( 'invalid_template', $store->create( $fields )->get_error_code() );
        $fields             = $this->template();
        $fields['fields'][] = array( 'name' => '9lives' );
        $this->assertSame( 'invalid_template', $store->create( $fields )->get_error_code() );

        // A dash becomes an underscore, and a long text field takes no more than Statute Cloud accepts.
        $fields             = $this->template();
        $fields['fields'][] = array(
            'name' => 'long-notes',
            'type' => 'textarea',
        );
        $named              = $store->create( $fields );
        $this->assertSame( array( 'event', 'mood', 'long_notes' ), array_column( $named['fields'], 'name' ) );
        $this->assertSame( 10000, $named['fields'][2]['max_length'] );
    }

    /**
     * The REST routes need the Manage AI templates capability and answer store errors with their status.
     *
     * @return void
     */
    public function test_controller(): void {
        $controller = new WritingTemplatesController( $this->store() );
        $this->assertFalse( $controller->check_permission() );
        $this->caps = array( 'statute_seo_optimizer' );
        $this->assertFalse( $controller->check_permission() );
        $this->caps = array( 'statute_seo_ai_templates' );
        $this->assertTrue( $controller->check_permission() );

        $request = new WP_REST_Request();
        $request->set_json_params( $this->template() );
        $response = $controller->create( $request );
        $this->assertSame( 201, $response->get_status() );
        $id = $response->get_data()['id'];

        $this->assertSame( array( $id ), array_column( $controller->list_templates()->get_data()['templates'], 'id' ) );

        $bad = new WP_REST_Request();
        $bad->set_param( 'id', $id );
        $bad->set_json_params( array( 'name' => '' ) );
        $this->assertSame( 400, $controller->update( $bad )->get_status() );

        $missing = new WP_REST_Request();
        $missing->set_param( 'id', 999 );
        $this->assertSame( 404, $controller->delete( $missing )->get_status() );
    }

    /**
     * Export carries the templates without IDs; import adds new ones, replaces ones with a known uid and drops unknown voices.
     *
     * @return void
     */
    public function test_export_and_import(): void {
        $this->caps = array( 'manage_options' );
        $store      = $this->store();
        $transfer   = new CustomTemplatesTransfer( $store );
        $created    = $store->create( $this->template() );

        $payload = $transfer->export( array( 'settings' => array() ), array() );
        $this->assertCount( 1, $payload['ai_templates'] );
        $this->assertArrayNotHasKey( 'id', $payload['ai_templates'][0] );
        $this->assertArrayNotHasKey( 'ai_templates', $transfer->export( array(), array( 'general' ) ) );

        $file                            = $payload;
        $file['ai_templates'][0]['name'] = 'Renamed';
        $file['ai_templates'][]          = array(
            'uid'      => 'other-site',
            'voice_id' => 'missing',
        ) + $this->template();
        $file['ai_templates'][]          = array( 'name' => 'Broken' );
        $result                          = $transfer->import( array(), $file );

        $this->assertSame( array( 'ai_templates' ), $result['imported_groups'] );
        $this->assertCount( 1, $result['warnings'] );
        $this->assertStringContainsString( 'Broken', $result['warnings'][0] );

        $all = $store->all();
        $this->assertCount( 2, $all );
        $this->assertSame( 'Renamed', $store->get( $created['id'] )['name'] );
        $imported = array_values( array_filter( $all, static fn( $t ) => 'other-site' === $t['uid'] ) );
        $this->assertSame( '', $imported[0]['voice_id'] );

        // Without the capability, nothing is exported or imported.
        $this->caps = array( 'statute_seo_settings' );
        $this->assertArrayNotHasKey( 'ai_templates', $transfer->export( array(), array() ) );
        $denied = $transfer->import( array(), $file );
        $this->assertSame( array(), $denied['imported_groups'] );
        $this->assertCount( 1, $denied['warnings'] );
    }
}
