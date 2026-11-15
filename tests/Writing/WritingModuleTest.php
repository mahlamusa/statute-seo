<?php
/**
 * Tests for the Content AI writer module wiring, pricing and capability.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Writing;

use Brain\Monkey\Actions;
use Brain\Monkey\Filters;
use Mockery;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\RoleManager\CapabilityManager;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Writing\RunKinds;
use StatuteSeo\Writing\WriteJobHandler;
use StatuteSeo\Writing\WritingModule;
use StatuteSeo\Writing\WritingPricing;

/**
 * Covers the module on and off, the pricing block and the Manage AI templates capability.
 *
 * @covers \StatuteSeo\Writing\WritingModule
 * @covers \StatuteSeo\Writing\WritingPricing
 * @covers \StatuteSeo\Writing\RunKinds
 */
class WritingModuleTest extends WritingTestCase {

    /**
     * Statute Cloud actions map to the kinds the history keeps.
     *
     * @return void
     */
    public function test_run_kinds(): void {
        $this->assertSame( 'tool', RunKinds::for_action( 'freeform' ) );
        $this->assertSame( 'tool', RunKinds::for_action( 'tool' ) );
        $this->assertSame( 'command', RunKinds::for_action( 'command' ) );
        $this->assertSame( 'article', RunKinds::for_action( 'article.section' ) );
        $this->assertSame( 'voice', RunKinds::for_action( 'voice.learn' ) );
        $this->assertSame( 'chat', RunKinds::for_action( 'chat' ) );
        $this->assertSame( 'tool', RunKinds::for_action( 'unheard-of' ) );
    }

    /**
     * The module is on by default and registers the routes, the history and chat privacy tools and the privacy policy text.
     *
     * @return void
     */
    public function test_module_on_registers_routes_and_privacy_tools(): void {
        Actions\expectAdded( 'rest_api_init' )->once();
        Actions\expectAdded( 'statute_seo_cloud_job_failed' )->once()->with( array( WriteJobHandler::class, 'failed' ), 10, 2 );
        Filters\expectAdded( 'wp_privacy_personal_data_exporters' )->twice();
        Filters\expectAdded( 'wp_privacy_personal_data_erasers' )->twice();
        Actions\expectAdded( 'admin_init' )->once();
        // The editor and product screen scripts both load after the drawer (priority 11), or the drawer never loads.
        Actions\expectAdded( 'admin_enqueue_scripts' )->twice()->with( Mockery::any(), 20 );

        $this->assertTrue( ModuleRegistry::is_enabled( 'content-writer' ) );
        ( new WritingModule( Mockery::mock( ApiClient::class ) ) )->register_hooks();
    }

    /**
     * Switched off, the writing routes are gone but the history and chats stay exportable and erasable and the privacy policy text stays.
     *
     * @return void
     */
    public function test_module_off_registers_no_routes_but_keeps_privacy_tools(): void {
        $this->options['statute_seo_settings'] = array( 'modules' => array( 'enabled' => array( 'sitemap' ) ) );
        Actions\expectAdded( 'rest_api_init' )->never();
        Actions\expectAdded( 'statute_seo_cloud_job_failed' )->once();
        Filters\expectAdded( 'wp_privacy_personal_data_exporters' )->twice();
        Filters\expectAdded( 'wp_privacy_personal_data_erasers' )->twice();
        Actions\expectAdded( 'admin_init' )->once();

        $this->assertFalse( ModuleRegistry::is_enabled( 'content-writer' ) );
        ( new WritingModule( Mockery::mock( ApiClient::class ) ) )->register_hooks();
    }

    /**
     * Administrators get the Manage AI templates capability by default; editors do not.
     *
     * @return void
     */
    public function test_manage_ai_templates_capability(): void {
        $capabilities = CapabilityManager::get()->get_capabilities();

        $this->assertSame( 'Manage AI templates', $capabilities['statute_seo_ai_templates'] );

        $method = new \ReflectionMethod( CapabilityManager::class, 'get_default_capabilities_for_role' );
        $method->setAccessible( true );
        $this->assertContains( 'statute_seo_ai_templates', $method->invoke( CapabilityManager::get(), 'administrator' ) );
        $this->assertNotContains( 'statute_seo_ai_templates', $method->invoke( CapabilityManager::get(), 'editor' ) );
    }

    /**
     * The writing price block is read from the account, and a missing or partial block is null.
     *
     * @return void
     */
    public function test_pricing_block(): void {
        $tier    = array(
            'words_per_credit'       => 1000,
            'input_words_per_credit' => 20000,
            'minimum_credits'        => 1,
        );
        $account = array(
            'pricing' => array(
                'writing' => array(
                    'tiers'               => array(
                        'standard' => $tier,
                        'premium'  => array( 'words_per_credit' => 250 ) + $tier,
                    ),
                    'research_credits'    => 3,
                    'image_credits'       => 2,
                    'voice_learn_credits' => 3,
                ),
            ),
        );

        $pricing = WritingPricing::from_response( $account );

        $this->assertSame( 250, $pricing['tiers']['premium']['words_per_credit'] );
        $this->assertSame( 3, $pricing['research_credits'] );
        $this->assertSame( 2, CloudContext::snapshot_from_account( $account )['pricing']['writing']['image_credits'] );
        $this->assertSame( 2, CloudContext::snapshot_from_pricing( $account )['pricing']['writing']['image_credits'] );

        unset( $account['pricing']['writing']['tiers']['premium']['words_per_credit'] );
        $this->assertNull( WritingPricing::from_response( $account ) );
        $this->assertNull( WritingPricing::from_response( array( 'pricing' => array() ) ) );
        $this->assertNull( CloudContext::snapshot_from_account( array() )['pricing']['writing'] );
    }
}
