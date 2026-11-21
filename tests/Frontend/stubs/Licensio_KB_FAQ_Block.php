<?php
/**
 * Stand-in for the Licensio KB FAQ block in unit tests.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, WordPress.Files.FileName -- Mirrors the global class name Licensio KB ships.

/**
 * Returns canned entries per block category and records the attributes it gets.
 *
 * @since 1.0.0
 */
class Licensio_KB_FAQ_Block {

    /**
     * Entries to return, keyed by the `category` attribute.
     *
     * @since 1.0.0
     *
     * @var array<string, array<int, array<string, mixed>>>
     */
    public static array $entries = array();

    /**
     * Attributes of each call, in call order.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, mixed>>
     */
    public static array $calls = array();

    /**
     * The questions and answers a block lists.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $attributes Block attributes.
     *
     * @return array<int, array<string, mixed>> Canned entries for the block's category.
     */
    public static function entries( array $attributes ): array {
        self::$calls[] = $attributes;

        return self::$entries[ (string) ( $attributes['category'] ?? '' ) ] ?? array();
    }
}
