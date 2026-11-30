<?php
/**
 * Tests for the stored SEO audit of a post.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\PostAudit;

/**
 * Covers reading the stored audit, the score the posts list shows and the
 * checks a post fails.
 *
 * @covers \StatuteSeo\Services\PostAudit
 */
class PostAuditTest extends TestCase {

    /**
     * Post meta by key.
     *
     * @var array<string, mixed>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and post meta.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta = array();
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->meta[ $key ] ?? '';
            }
        );
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * The audit is read from JSON or an array; anything else is no audit.
     *
     * @return void
     */
    public function test_stored(): void {
        $audit = new PostAudit();
        $this->assertNull( $audit->stored( 1 ) );

        $this->meta['_statute_seo_audit_data'] = '{"score":70}';
        $this->assertSame( array( 'score' => 70 ), $audit->stored( 1 ) );

        $this->meta['_statute_seo_audit_data'] = array( 'score' => 60 );
        $this->assertSame( array( 'score' => 60 ), $audit->stored( 1 ) );

        $this->meta['_statute_seo_audit_data'] = 'not json';
        $this->assertNull( $audit->stored( 1 ) );
    }

    /**
     * The audit score wins over the cached score when above zero.
     *
     * @return void
     */
    public function test_summary(): void {
        $audit                            = new PostAudit();
        $this->meta['_statute_seo_score'] = '33';
        $this->assertSame(
            array(
                'score'      => 33,
                'audited_at' => 0,
            ),
            $audit->summary( 1 )
        );

        $this->meta['_statute_seo_audit_data'] = '{"score":81,"audited_at":1764460800}';
        $this->assertSame(
            array(
                'score'      => 81,
                'audited_at' => 1764460800,
            ),
            $audit->summary( 1 )
        );
    }

    /**
     * Every check comes with its section; the failing ones are those that fail or warn.
     *
     * @return void
     */
    public function test_checks(): void {
        $stored = array(
            'criteria' => array(
                'basic_seo' => array(
                    array(
                        'id'      => 'seo_title_length',
                        'status'  => 'fail',
                        'message' => 'Too short.',
                    ),
                    array(
                        'id'      => 'focus_keyword_in_title',
                        'status'  => 'pass',
                        'message' => 'Good.',
                    ),
                ),
                'media'     => array(
                    array(
                        'id'      => 'featured_image_set',
                        'status'  => 'warning',
                        'message' => 'No image.',
                    ),
                    array(
                        'id'      => 'all_images_have_alt',
                        'status'  => 'na',
                        'message' => 'No images.',
                    ),
                ),
            ),
        );
        $audit  = new PostAudit();

        $this->assertCount( 4, $audit->checks( $stored ) );
        $this->assertSame(
            array(
                'id'      => 'featured_image_set',
                'section' => 'media',
                'status'  => 'warning',
                'message' => 'No image.',
            ),
            $audit->failing_checks( $stored )[1]
        );
        $this->assertSame( array( 'seo_title_length', 'featured_image_set' ), array_column( $audit->failing_checks( $stored ), 'id' ) );
        $this->assertSame( array(), $audit->checks( array() ) );
    }
}
