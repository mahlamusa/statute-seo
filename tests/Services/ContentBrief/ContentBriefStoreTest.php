<?php
/**
 * Tests for ContentBriefStore.
 *
 * @package StatuteSeo\Tests\Services\ContentBrief
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\ContentBrief;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\ContentBrief\ContentBriefStore;
use StatuteSeo\Tests\Services\KeywordResearch\StubsUserMeta;

/**
 * Covers how a user's content brief is stored in user meta.
 *
 * @covers \StatuteSeo\Services\ContentBrief\ContentBriefStore
 * @since 1.0.0
 */
class ContentBriefStoreTest extends TestCase {

    use StubsUserMeta;

    /**
     * Set up Brain\Monkey and the user meta stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_wp_slash();
        $this->stub_user_meta();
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
     * Keyword, message and brief text read back unchanged, backslashes, quotes and accents included.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_text_round_trips_with_backslashes(): void {
        $brief = array(
            'title'    => 'Store files in C:\\path\\to',
            'headings' => array( 'Say \\"quoted\\" here', 'Café "menu"' ),
        );

        ContentBriefStore::save(
            3,
            array(
                'status'  => 'completed',
                'keyword' => 'C:\\path\\to "quoted"',
                'brief'   => $brief,
                'message' => 'Done \\o/ café',
            )
        );

        $record = ContentBriefStore::get( 3 );
        $this->assertSame( 'C:\\path\\to "quoted"', $record['keyword'] );
        $this->assertSame( $brief, $record['brief'] );
        $this->assertSame( 'Done \\o/ café', $record['message'] );
    }
}
