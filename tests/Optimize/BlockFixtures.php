<?php
/**
 * Shared block fixtures for optimize tests.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

/**
 * Hand-built parse_blocks() output and a minimal serialize_blocks() for tests.
 *
 * @since 1.0.0
 */
final class BlockFixtures {

    /**
     * A parsed block.
     *
     * @since 1.0.0
     *
     * @param string|null                      $name         Block name, or null for freeform.
     * @param string                           $html         Inner HTML.
     * @param array<string, mixed>             $attrs        Block attributes.
     * @param array<int, array<string, mixed>> $inner_blocks Inner blocks.
     * @param array<int, string|null>|null     $content      Inner content (defaults to the HTML).
     *
     * @return array<string, mixed> Parsed block.
     */
    public static function block( ?string $name, string $html, array $attrs = array(), array $inner_blocks = array(), ?array $content = null ): array {
        return array(
            'blockName'    => $name,
            'attrs'        => $attrs,
            'innerBlocks'  => $inner_blocks,
            'innerHTML'    => $html,
            'innerContent' => null === $content ? array( $html ) : $content,
        );
    }

    /**
     * Whitespace gap between blocks.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Parsed freeform gap.
     */
    public static function gap(): array {
        return self::block( null, "\n\n" );
    }

    /**
     * A modern core/list with core/list-item inner blocks.
     *
     * @since 1.0.0
     *
     * @param string[] $items Item HTML.
     *
     * @return array<string, mixed> Parsed list block.
     */
    public static function list_block( array $items ): array {
        $inner   = array();
        $content = array( '<ul class="wp-block-list">' );
        foreach ( $items as $item ) {
            $inner[]   = self::block( 'core/list-item', '<li>' . $item . '</li>' );
            $content[] = null;
        }
        $content[] = '</ul>';
        return self::block( 'core/list', '<ul class="wp-block-list"></ul>', array(), $inner, $content );
    }

    /**
     * A core/list whose first item holds a nested core/list, shaped as parse_blocks() returns it.
     *
     * Mirrors the markup the block editor saves for "Fruit (Apple, Banana)" then "Veg".
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Parsed block.
     */
    public static function nested_list_block(): array {
        $sub_list = self::list_block( array( 'Apple', 'Banana' ) );
        $fruit    = self::block( 'core/list-item', '<li>Fruit</li>', array(), array( $sub_list ), array( '<li>Fruit', null, '</li>' ) );
        $veg      = self::block( 'core/list-item', '<li>Veg</li>' );
        return self::block( 'core/list', '<ul class="wp-block-list"></ul>', array(), array( $fruit, $veg ), array( '<ul class="wp-block-list">', null, null, '</ul>' ) );
    }

    /**
     * Sample Gutenberg post: gaps, paragraph, headings, image, list, group.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>> Parsed blocks.
     */
    public static function gutenberg_post(): array {
        return array(
            self::block( 'core/paragraph', "\n<p>First <strong>para</strong> about divorce mediation.</p>\n" ),
            self::gap(),
            self::block( 'core/heading', "\n<h2 class=\"wp-block-heading\">Default level</h2>\n" ),
            self::gap(),
            self::block( 'core/image', "\n<figure class=\"wp-block-image\"><img src=\"https://example.test/a.jpg\" alt=\"\" class=\"wp-image-9\"/></figure>\n", array( 'id' => 9 ) ),
            self::gap(),
            self::list_block( array( 'One', 'Two <em>items</em>' ) ),
            self::gap(),
            self::block( 'core/heading', "\n<h3 class=\"wp-block-heading\">Third</h3>\n", array( 'level' => 3 ) ),
            self::gap(),
            self::block( 'core/group', '<div class="wp-block-group"></div>', array(), array( self::block( 'core/paragraph', '<p>Nested</p>' ) ), array( '<div class="wp-block-group">', null, '</div>' ) ),
        );
    }

    /**
     * Minimal serialize_blocks() equivalent for tests.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $blocks Parsed blocks.
     *
     * @return string Serialized content.
     */
    public static function serialize( array $blocks ): string {
        $out = '';
        foreach ( $blocks as $block ) {
            $out .= self::serialize_block( $block );
        }
        return $out;
    }

    /**
     * Serialize one block.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $block Parsed block.
     *
     * @return string Serialized block.
     */
    private static function serialize_block( array $block ): string {
        $html  = '';
        $inner = $block['innerBlocks'];
        $next  = 0;
        foreach ( $block['innerContent'] as $chunk ) {
            $html .= is_string( $chunk ) ? $chunk : self::serialize_block( $inner[ $next++ ] );
        }
        if ( empty( $block['blockName'] ) ) {
            return $html;
        }
        $name  = preg_replace( '#^core/#', '', $block['blockName'] );
        $attrs = empty( $block['attrs'] ) ? '' : ' ' . json_encode( $block['attrs'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- WordPress is not loaded in unit tests.
        return '<!-- wp:' . $name . $attrs . ' -->' . $html . '<!-- /wp:' . $name . ' -->';
    }
}
