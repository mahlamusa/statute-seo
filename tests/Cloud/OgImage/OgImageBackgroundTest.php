<?php
/**
 * Tests for OgImageBackground.
 *
 * @package StatuteSeo\Tests\Cloud\OgImage
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud\OgImage;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\OgImage\OgImageBackground;

/**
 * The background a post's social image is drawn over.
 *
 * @covers \StatuteSeo\Cloud\OgImage\OgImageBackground
 * @since 1.0.0
 */
class OgImageBackgroundTest extends TestCase {

    /**
     * Post meta by post ID and key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Post type by post ID.
     *
     * @var array<int, string>
     */
    private array $types = array();

    /**
     * Featured image ID of post 5.
     *
     * @var int
     */
    private int $thumbnail = 0;

    /**
     * Set up Brain\Monkey and an in-memory post meta store.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta      = array();
        $this->types     = array();
        $this->thumbnail = 0;
        Functions\when( 'get_post_thumbnail_id' )->alias(
            function () {
                return $this->thumbnail;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            function ( $id, $key ) {
                unset( $this->meta[ $id ][ $key ] );
                return true;
            }
        );
        Functions\when( 'get_post_type' )->alias(
            function ( $id ) {
                return $this->types[ $id ] ?? false;
            }
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A post with a featured image defaults to it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_choice_defaults_to_featured_with_a_thumbnail(): void {
        $this->thumbnail = 12;

        $this->assertSame( 'featured', ( new OgImageBackground() )->choice( 5 ) );
    }

    /**
     * A post without a featured image defaults to the plain background.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_choice_defaults_to_plain_without_a_thumbnail(): void {
        $this->assertSame( 'plain', ( new OgImageBackground() )->choice( 5 ) );
    }

    /**
     * A saved valid choice wins over the default.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_saved_choice_wins(): void {
        $this->thumbnail                                 = 12;
        $this->meta[5][ OgImageBackground::CHOICE_META ] = 'ai';

        $this->assertSame( 'ai', ( new OgImageBackground() )->choice( 5 ) );
    }

    /**
     * A saved value that is not a background is ignored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_an_invalid_saved_choice_is_ignored(): void {
        $this->meta[5][ OgImageBackground::CHOICE_META ] = 'sepia';

        $this->assertSame( 'plain', ( new OgImageBackground() )->choice( 5 ) );
    }

    /**
     * Choosing saves a valid background.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_choose_saves_a_valid_choice(): void {
        ( new OgImageBackground() )->choose( 5, 'featured' );

        $this->assertSame( 'featured', $this->meta[5][ OgImageBackground::CHOICE_META ] );
    }

    /**
     * Choosing the default background stores nothing and clears an earlier choice.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_choose_deletes_the_meta_for_the_default(): void {
        $background                                      = new OgImageBackground();
        $this->meta[5][ OgImageBackground::CHOICE_META ] = 'ai';

        $background->choose( 5, 'plain' );
        $this->assertArrayNotHasKey( OgImageBackground::CHOICE_META, $this->meta[5] );

        $this->thumbnail                                 = 12;
        $this->meta[5][ OgImageBackground::CHOICE_META ] = 'plain';
        $background->choose( 5, 'featured' );
        $this->assertArrayNotHasKey( OgImageBackground::CHOICE_META, $this->meta[5] );
    }

    /**
     * A choice that is not the default is stored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_choose_stores_a_non_default_choice(): void {
        $background = new OgImageBackground();

        $background->choose( 5, 'ai' );
        $this->assertSame( 'ai', $this->meta[5][ OgImageBackground::CHOICE_META ] );

        $this->thumbnail = 12;
        $background->choose( 5, 'plain' );
        $this->assertSame( 'plain', $this->meta[5][ OgImageBackground::CHOICE_META ] );
    }

    /**
     * Choosing something that is not a background saves nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_choose_ignores_an_invalid_choice(): void {
        ( new OgImageBackground() )->choose( 5, 'sepia' );

        $this->assertSame( array(), $this->meta );
    }

    /**
     * An AI background that is no longer an attachment counts as none.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ai_attachment_id_is_zero_when_the_attachment_is_gone(): void {
        $this->meta[5][ OgImageBackground::AI_META ] = '33';
        $background                                  = new OgImageBackground();

        $this->assertSame( 0, $background->ai_attachment_id( 5 ) );

        $this->types[33] = 'attachment';
        $this->assertSame( 33, $background->ai_attachment_id( 5 ) );
    }

    /**
     * A post without an AI background has attachment ID 0.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ai_attachment_id_is_zero_when_none_was_made(): void {
        $this->assertSame( 0, ( new OgImageBackground() )->ai_attachment_id( 5 ) );
    }

    /**
     * The attachment depends on the choice.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_attachment_id_per_choice(): void {
        $this->thumbnail                             = 12;
        $this->meta[5][ OgImageBackground::AI_META ] = '33';
        $this->types[33]                             = 'attachment';
        $background                                  = new OgImageBackground();

        $this->assertSame( 12, $background->attachment_id( 5, 'featured' ) );
        $this->assertSame( 33, $background->attachment_id( 5, 'ai' ) );
        $this->assertSame( 0, $background->attachment_id( 5, 'plain' ) );
    }

    /**
     * Keeping an AI background stores it apart, without choosing it: both happen when a preview over it is used.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keep_ai_stores_the_id_without_choosing_it(): void {
        ( new OgImageBackground() )->keep_ai( 5, 33 );

        $this->assertSame( 33, $this->meta[5][ OgImageBackground::NEW_AI_META ] );
        $this->assertArrayNotHasKey( OgImageBackground::AI_META, $this->meta[5] );
        $this->assertArrayNotHasKey( OgImageBackground::CHOICE_META, $this->meta[5] );
    }
}
