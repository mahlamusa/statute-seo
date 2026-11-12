<?php
/**
 * Tests for the AI preferences reader.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\AiPreferences;

/**
 * Covers how the saved AI preferences are shaped and cut to what Statute Cloud accepts.
 *
 * @covers \StatuteSeo\Cloud\AiPreferences
 */
class AiPreferencesTest extends TestCase {

    /**
     * Saved content_ai settings returned by get_option().
     *
     * @var array<string, mixed>
     */
    private array $content_ai = array();

    /**
     * Set up Brain Monkey and the settings option.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->content_ai = array();
        Functions\when( '__' )->returnArg();
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return 'statute_seo_settings' === $name ? array( 'content_ai' => $this->content_ai ) : $fallback;
            }
        );
    }

    /**
     * Tear down Brain Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Every saved preference is sent under the name Statute Cloud reads.
     *
     * @return void
     */
    public function test_reads_every_saved_preference(): void {
        $this->content_ai = array(
            'tone'           => 'casual',
            'language'       => 'pt-BR',
            'audience'       => ' Small-business owners ',
            'brand_voice'    => 'Plain words.',
            'required_terms' => 'invoice, cash flow',
            'avoid_terms'    => 'cheap',
        );

        $this->assertSame(
            array(
                'tone'        => 'casual',
                'language'    => 'pt-BR',
                'audience'    => 'Small-business owners',
                'brand_voice' => 'Plain words.',
                'terms_use'   => array( 'invoice', 'cash flow' ),
                'terms_avoid' => array( 'cheap' ),
            ),
            AiPreferences::read()
        );
    }

    /**
     * With nothing saved, only the default tone and language are sent.
     *
     * @return void
     */
    public function test_defaults_send_tone_and_language_only(): void {
        $this->assertSame(
            array(
                'tone'     => 'professional',
                'language' => 'auto',
            ),
            AiPreferences::read()
        );
    }

    /**
     * Long text and long or extra terms are cut to the limits, so the request never fails validation.
     *
     * @return void
     */
    public function test_cuts_every_value_to_the_limits(): void {
        $use   = array();
        $avoid = array();
        for ( $i = 1; $i <= 25; $i++ ) {
            $use[]   = 'use' . $i;
            $avoid[] = 'avoid' . $i;
        }
        $this->content_ai = array(
            'tone'           => str_repeat( 'a', 40 ),
            'audience'       => str_repeat( 'é', 310 ),
            'brand_voice'    => str_repeat( 'b', 510 ),
            'required_terms' => str_repeat( 'x', 150 ) . ',' . implode( ',', $use ),
            'avoid_terms'    => implode( ',', $avoid ),
        );

        $preferences = AiPreferences::read();

        $this->assertSame( str_repeat( 'a', 32 ), $preferences['tone'] );
        $this->assertSame( 300, mb_strlen( $preferences['audience'] ) );
        $this->assertSame( 500, mb_strlen( $preferences['brand_voice'] ) );
        $this->assertCount( 10, $preferences['terms_use'] );
        $this->assertSame( str_repeat( 'x', 100 ), $preferences['terms_use'][0] );
        $this->assertSame( 'use9', $preferences['terms_use'][9] );
        $this->assertCount( 20, $preferences['terms_avoid'] );
        $this->assertSame( 'avoid20', $preferences['terms_avoid'][19] );
    }

    /**
     * Empty and duplicate terms are dropped and the list stays sequential.
     *
     * @return void
     */
    public function test_drops_empty_and_duplicate_terms(): void {
        $this->content_ai = array(
            'required_terms' => ' , invoice,,invoice , ledger ',
            'avoid_terms'    => ' , ',
        );

        $preferences = AiPreferences::read();

        $this->assertSame( array( 'invoice', 'ledger' ), $preferences['terms_use'] );
        $this->assertArrayNotHasKey( 'terms_avoid', $preferences );
        $this->assertArrayNotHasKey( 'audience', $preferences );
        $this->assertArrayNotHasKey( 'brand_voice', $preferences );
    }

    /**
     * A tone or language Statute Cloud would reject is left out instead of failing the request.
     *
     * @return void
     */
    public function test_leaves_out_values_the_cloud_rejects(): void {
        $this->content_ai = array(
            'tone'     => '-friendly!',
            'language' => 'en-',
        );

        $this->assertSame( array(), AiPreferences::read() );
    }

    /**
     * Language codes with a region are accepted in both separator styles.
     *
     * @return void
     */
    public function test_accepts_region_language_codes(): void {
        $this->content_ai = array( 'language' => 'en_US' );
        $this->assertSame( 'en_US', AiPreferences::read()['language'] );

        $this->content_ai = array( 'language' => 'pt-BR' );
        $this->assertSame( 'pt-BR', AiPreferences::read()['language'] );
    }
}
