<?php
/**
 * Tests for TwitterCardType.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Frontend;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Frontend\TwitterCardType;

/**
 * Covers how a post's X (Twitter) card type is cleaned and resolved.
 *
 * @covers \StatuteSeo\Frontend\TwitterCardType
 */
class TwitterCardTypeTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain\Monkey.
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
     * Stub the site card type setting.
     *
     * @since 1.0.0
     *
     * @param mixed $site_card_type Value stored in the Titles settings.
     *
     * @return void
     */
    private function stub_site_card_type( $site_card_type ): void {
        $settings = Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'get' )
            ->with( 'titles', 'twitter_card_type', TwitterCardType::FALLBACK )
            ->andReturn( $site_card_type );
    }

    /**
     * Only the two card types the drawer offers are kept; anything else means the site default.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sanitize_keeps_only_known_card_types(): void {
        $this->assertSame( 'summary', TwitterCardType::sanitize( 'summary' ) );
        $this->assertSame( 'summary_large_image', TwitterCardType::sanitize( 'summary_large_image' ) );
        $this->assertSame( '', TwitterCardType::sanitize( 'player' ) );
        $this->assertSame( '', TwitterCardType::sanitize( '' ) );
        $this->assertSame( '', TwitterCardType::sanitize( array( 'summary' ) ) );
    }

    /**
     * A post's own card type wins over the site setting.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_card_type_overrides_site_default(): void {
        $this->stub_site_card_type( 'summary_large_image' );
        Functions\expect( 'get_post_meta' )
            ->once()
            ->with( 12, TwitterCardType::META_KEY, true )
            ->andReturn( 'summary' );

        $this->assertSame( 'summary', TwitterCardType::for_post( 12 ) );
    }

    /**
     * A post without a card type uses the site setting.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_post_without_card_type_uses_site_default(): void {
        $this->stub_site_card_type( 'summary' );
        Functions\when( 'get_post_meta' )->justReturn( '' );

        $this->assertSame( 'summary', TwitterCardType::for_post( 12 ) );
    }

    /**
     * An empty site setting falls back to the large image card.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_empty_site_setting_falls_back_to_large_image(): void {
        $this->stub_site_card_type( '' );

        $this->assertSame( 'summary_large_image', TwitterCardType::site_default() );
    }
}
