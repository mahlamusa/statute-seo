<?php
/**
 * Tests for ContentBriefHandler.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Jobs\ContentBriefHandler;
use StatuteSeo\Services\ContentBrief\ContentBriefStore;
use StatuteSeo\Tests\Services\KeywordResearch\StubsUserMeta;

/**
 * Covers storing content brief webhook results per user.
 *
 * @covers \StatuteSeo\Cloud\Jobs\ContentBriefHandler
 * @covers \StatuteSeo\Services\ContentBrief\ContentBriefStore
 */
class ContentBriefHandlerTest extends TestCase {

    use StubsUserMeta;

    /**
     * Set up Brain\Monkey and the meta stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->alias(
            static function ( $text ) {
                return trim( (string) preg_replace( '/<[^>]*>/', '', (string) $text ) );
            }
        );
        Functions\when( 'sanitize_key' )->alias( 'strtolower' );
        Functions\when( 'esc_url_raw' )->alias(
            static function ( $url, $protocols ) {
                $scheme = strtolower( (string) strstr( $url, ':', true ) );
                return in_array( $scheme, $protocols, true ) ? $url : '';
            }
        );
        $this->stub_user_meta();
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
     * Mark a brief pending for a user, as the service does.
     *
     * @param int    $user_id User ID.
     * @param string $job_id  Job ID.
     *
     * @return void
     */
    private function pending( int $user_id, string $job_id ): void {
        ContentBriefStore::save(
            $user_id,
            array(
                'status'  => 'pending',
                'keyword' => 'trail shoes',
                'country' => 'GB',
                'job_id'  => $job_id,
            )
        );
    }

    /**
     * A completed brief is cleaned and stored for the user on the job.
     *
     * @return void
     */
    public function test_stores_a_clean_brief_for_the_job_user(): void {
        $this->pending( 5, 'j1' );

        $stored = ContentBriefHandler::handle(
            array(
                'job_id'  => 'j1',
                'user_id' => 5,
            ),
            array(
                'keyword'           => 'trail shoes',
                'language'          => 'en',
                'outline'           => array(
                    array(
                        'level' => 2,
                        'text'  => '<b>What are trail shoes</b>',
                    ),
                    array(
                        'level' => 3,
                        'text'  => 'Grip',
                    ),
                    array(
                        'level' => 5,
                        'text'  => 'Odd level',
                    ),
                    array(
                        'level' => 2,
                        'text'  => '',
                    ),
                    'not a row',
                ),
                'questions'         => array( 'Are they waterproof?', 'are they waterproof?', '' ),
                'target_word_count' => '1800',
                'related_terms'     => array( 'grip', array( 'x' ) ),
                'competing_urls'    => array(
                    array(
                        'rank'   => 1,
                        'url'    => 'https://example.com/shoes',
                        'title'  => 'Best shoes',
                        'domain' => 'example.com',
                    ),
                    array(
                        'rank' => 2,
                        'url'  => 'javascript:alert(1)',
                    ),
                ),
            )
        );

        $record = ContentBriefStore::get( 5 );
        $brief  = $record['brief'];

        $this->assertTrue( $stored );
        $this->assertSame( 'completed', $record['status'] );
        $this->assertSame( 'trail shoes', $record['keyword'] );
        $this->assertSame( 'GB', $record['country'] );
        $this->assertSame(
            array(
                array(
                    'level' => 2,
                    'text'  => 'What are trail shoes',
                ),
                array(
                    'level' => 3,
                    'text'  => 'Grip',
                ),
                array(
                    'level' => 2,
                    'text'  => 'Odd level',
                ),
            ),
            $brief['outline']
        );
        $this->assertSame( array( 'Are they waterproof?' ), $brief['questions'] );
        $this->assertSame( 1800, $brief['target_word_count'] );
        $this->assertSame( array( 'grip' ), $brief['related_terms'] );
        $this->assertCount( 1, $brief['competing_urls'] );
        $this->assertSame( 'https://example.com/shoes', $brief['competing_urls'][0]['url'] );
    }

    /**
     * A job without a user cannot be stored.
     *
     * @return void
     */
    public function test_job_without_user_is_refused(): void {
        $this->assertFalse( ContentBriefHandler::handle( array( 'job_id' => 'j1' ), array() ) );
    }

    /**
     * A late result from an older job does not replace a newer pending brief.
     *
     * @return void
     */
    public function test_late_result_does_not_replace_a_newer_brief(): void {
        $this->pending( 5, 'j2' );

        $this->assertTrue(
            ContentBriefHandler::handle(
                array(
                    'job_id'       => 'j1',
                    'user_id'      => 5,
                    'submitted_at' => time() - 60,
                ),
                array(
                    'outline' => array(
                        array(
                            'level' => 2,
                            'text'  => 'Old',
                        ),
                    ),
                )
            )
        );

        $this->assertSame( 'pending', ContentBriefStore::get( 5 )['status'] );
        $this->assertSame( 'j2', ContentBriefStore::get( 5 )['job_id'] );
    }

    /**
     * Each cloud failure code gets its own message, all saying no credits were charged.
     *
     * @dataProvider failure_codes
     *
     * @param string $code     Cloud failure code.
     * @param string $contains Text the message must contain.
     *
     * @return void
     */
    public function test_failure_is_recorded_with_a_message_for_its_code( string $code, string $contains ): void {
        $this->pending( 5, 'j1' );

        ContentBriefHandler::failed(
            'j1',
            array(
                'type'    => 'content_brief',
                'user_id' => 5,
            ),
            array( 'error' => array( 'code' => $code ) )
        );

        $record = ContentBriefStore::get( 5 );
        $this->assertSame( 'failed', $record['status'] );
        $this->assertStringContainsString( $contains, $record['message'] );
        $this->assertStringContainsString( 'No credits were charged', $record['message'] );
    }

    /**
     * A brief this site could not store was charged, so its message makes no credit claim.
     *
     * @return void
     */
    public function test_brief_not_stored_makes_no_credit_claim(): void {
        $this->pending( 5, 'j1' );

        ContentBriefHandler::failed(
            'j1',
            array(
                'type'    => 'content_brief',
                'user_id' => 5,
            ),
            array( 'error' => array( 'code' => 'handler_exception' ) )
        );

        $record = ContentBriefStore::get( 5 );
        $this->assertSame( 'failed', $record['status'] );
        $this->assertStringContainsString( 'could not save', $record['message'] );
        $this->assertStringNotContainsString( 'credits', $record['message'] );
    }

    /**
     * Failure codes and a phrase of their message.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function failure_codes(): array {
        return array(
            'not configured' => array( 'serp_not_configured', 'not configured' ),
            'unavailable'    => array( 'serp_unavailable', 'not available right now' ),
            'no results'     => array( 'serp_no_results', 'No search results' ),
            'job failed'     => array( 'job_failed', 'failed on Statute Cloud' ),
        );
    }

    /**
     * Failures of other job types are ignored.
     *
     * @return void
     */
    public function test_failure_of_other_job_types_is_ignored(): void {
        $this->pending( 5, 'j1' );

        ContentBriefHandler::failed(
            'j1',
            array(
                'type'    => 'keyword_research',
                'user_id' => 5,
            ),
            array( 'error' => array( 'code' => 'job_failed' ) )
        );

        $this->assertSame( 'pending', ContentBriefStore::get( 5 )['status'] );
    }
}
