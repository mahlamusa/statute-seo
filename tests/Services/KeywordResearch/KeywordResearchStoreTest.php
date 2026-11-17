<?php
/**
 * Tests for KeywordResearchStore.
 *
 * @package StatuteSeo\Tests\Services\KeywordResearch
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services\KeywordResearch;

use Brain\Monkey;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\KeywordResearch\KeywordResearchStore;

/**
 * Covers how a user's keyword research run is stored in user meta.
 *
 * @covers \StatuteSeo\Services\KeywordResearch\KeywordResearchStore
 * @since 1.0.0
 */
class KeywordResearchStoreTest extends TestCase {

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
     * Seed, keywords and message read back unchanged, backslashes, quotes and accents included.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_text_round_trips_with_backslashes(): void {
        $keywords = array(
            array(
                'keyword' => 'C:\\path\\to',
                'volume'  => 10,
            ),
            array(
                'keyword' => '\\"quoted\\" café',
                'volume'  => 5,
            ),
        );

        KeywordResearchStore::save(
            3,
            array(
                'status'   => 'completed',
                'seed'     => 'C:\\path\\to "quoted"',
                'keywords' => $keywords,
                'message'  => 'Done \\o/ café',
            )
        );

        $record = KeywordResearchStore::get( 3 );
        $this->assertSame( 'C:\\path\\to "quoted"', $record['seed'] );
        $this->assertSame( $keywords, $record['keywords'] );
        $this->assertSame( 'Done \\o/ café', $record['message'] );
    }
}
