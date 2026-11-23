<?php
/**
 * Role matrix for the bulk titles and descriptions tool on the AI page.
 *
 * @package StatuteSeo\Tests\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Admin;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Admin\AiPageAccess;
use StatuteSeo\BulkMeta\BulkMetaTool;
use StatuteSeo\Cloud\AiToolRegistry;
use StatuteSeo\REST\BulkMetaController;
use StatuteSeo\RoleManager\AiActionsCapability;
use StatuteSeo\Services\DrawerAccess;

/**
 * Who opens the AI page, sees the bulk titles and descriptions tool and may
 * call its REST routes.
 *
 * The tool follows the rule of the Posts list bulk action: the Content
 * Optimizer capability or manage_options. Users with it who lack the settings
 * capability open the AI page for its Tools tab.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Admin\AiPageAccess
 * @covers \StatuteSeo\BulkMeta\BulkMetaTool
 */
class AiPageToolAccessTest extends TestCase {

    /**
     * Set up Brain Monkey and the helpers the tool registry uses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_key' )->returnArg();
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\when( 'apply_filters' )->alias(
            static function ( $hook, $value ) {
                return AiToolRegistry::FILTER === $hook ? ( new BulkMetaTool() )->add_tool( $value ) : $value;
            }
        );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Give the current user these capabilities, mapping the AI actions meta
     * capability the way WordPress does through map_meta_cap.
     *
     * @since 1.0.0
     *
     * @param string[] $caps The user's primitive capabilities.
     *
     * @return void
     */
    private function grant( array $caps ): void {
        $has = static function ( $cap ) use ( $caps ): bool {
            return in_array( $cap, $caps, true );
        };

        Functions\when( 'user_can' )->alias(
            static function ( $user_id, $cap ) use ( $has ): bool {
                return $has( $cap );
            }
        );
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap ) use ( $has ): bool {
                if ( AiActionsCapability::NAME !== $cap ) {
                    return $has( $cap );
                }

                $required = ( new AiActionsCapability() )->map( array( $cap ), $cap, 1 );

                return count( $required ) === count( array_filter( $required, $has ) );
            }
        );
    }

    /**
     * Roles and what each may do: open the AI page, see the tool, call its routes.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string[], 1: bool}>
     */
    public static function roles(): array {
        return array(
            'administrator'                       => array( array( 'manage_options', 'statute_seo_settings', 'statute_seo_optimizer', 'edit_posts' ), true ),
            'administrator without the optimizer' => array( array( 'manage_options', 'statute_seo_settings', 'edit_posts' ), true ),
            'optimizer only'                      => array( array( 'statute_seo_optimizer' ), true ),
            'editor with the optimizer'           => array( array( 'edit_posts', 'edit_others_posts', 'statute_seo_optimizer' ), true ),
            'editor without the optimizer'        => array( array( 'edit_posts', 'edit_others_posts' ), false ),
        );
    }

    /**
     * The tool is listed, its REST routes allow the user and the AI page
     * opens, all by the same rule.
     *
     * @since 1.0.0
     *
     * @dataProvider roles
     *
     * @param string[] $caps    The user's capabilities.
     * @param bool     $allowed Whether the user may use the tool.
     *
     * @return void
     */
    public function test_tool_follows_the_optimizer_rule( array $caps, bool $allowed ): void {
        $this->grant( $caps );

        $listed = in_array( BulkMetaTool::ID, array_column( AiToolRegistry::all(), 'id' ), true );

        $this->assertSame( $allowed, $listed, 'tool listed' );
        $this->assertSame( $allowed, ( new BulkMetaController() )->check_permission(), 'REST permission' );
        $this->assertSame( $allowed, DrawerAccess::can_optimize(), 'Tools tab flag' );
        $this->assertSame( $allowed, current_user_can( AiPageAccess::capability() ), 'AI page opens' );
    }

    /**
     * Users with the settings capability open the page by it, whatever their
     * other capabilities, and see the Overview instead of the Tools tab.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_settings_users_open_the_page_by_the_settings_capability(): void {
        $this->grant( array( 'statute_seo_settings' ) );

        $this->assertSame( 'statute_seo_settings', AiPageAccess::capability() );
        $this->assertFalse( in_array( BulkMetaTool::ID, array_column( AiToolRegistry::all(), 'id' ), true ) );
    }

    /**
     * Users without the settings capability need the AI actions meta capability.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_users_need_the_ai_actions_capability(): void {
        $this->grant( array( 'statute_seo_optimizer' ) );

        $this->assertSame( AiActionsCapability::NAME, AiPageAccess::capability() );
    }
}
