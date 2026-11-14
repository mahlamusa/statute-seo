<?php
/**
 * Markdown to block markup converter for the docs
 *
 * @since 1.0.0
 *
 * @package StatuteSEO\Docs
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Small Markdown to block markup converter
 *
 * Covers the Markdown the docs use. Raw HTML in prose is escaped, so only
 * fenced code can carry markup.
 *
 * @since 1.0.0
 */
class Statute_Docs_Markdown {

    /**
     * Convert Markdown to block markup
     *
     * @since 1.0.0
     *
     * @param string   $markdown The Markdown body.
     * @param callable $resolve  Called with ( 'link'|'image', $url ) and returns
     *                           array( 'url' => string, 'id' => int ).
     *
     * @return string Block markup.
     */
    public static function to_blocks( $markdown, $resolve ) {
        $markdown = str_replace( array( "\r\n", "\t" ), array( "\n", '    ' ), $markdown );
        $markdown = self::strip_comments( $markdown );

        $converter = new self( $resolve );

        return $converter->blocks( explode( "\n", $markdown ), true );
    }

    /**
     * Remove HTML comments outside fenced code
     *
     * @since 1.0.0
     *
     * @param string $markdown The Markdown.
     *
     * @return string The Markdown without comments.
     */
    private static function strip_comments( $markdown ) {
        $parts = preg_split( '/^(\s*```.*$)/m', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE );
        $out   = '';
        $code  = false;

        foreach ( $parts as $part ) {
            if ( preg_match( '/^\s*```/', $part ) ) {
                $code = ! $code;
                $out .= $part;
                continue;
            }

            $out .= $code ? $part : preg_replace( '/<!--.*?-->\n?/s', '', $part );
        }

        return $out;
    }

    /**
     * Resolves link and image targets.
     *
     * @since 1.0.0
     *
     * @var callable
     */
    private $resolve;

    /**
     * Heading ids used so far, to keep them unique.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    private $ids = array();

    /**
     * Constructor
     *
     * @since 1.0.0
     *
     * @param callable $resolve Link and image resolver.
     */
    public function __construct( $resolve ) {
        $this->resolve = $resolve;
    }

    /**
     * Convert lines into blocks
     *
     * @since 1.0.0
     *
     * @param string[] $lines   The lines, already dedented.
     * @param bool     $as_blocks True for block comments, false for plain HTML (inside list items).
     *
     * @return string The markup.
     */
    public function blocks( array $lines, $as_blocks ) {
        $out   = array();
        $count = count( $lines );
        $i     = 0;

        while ( $i < $count ) {
            $line = $lines[ $i ];

            if ( '' === trim( $line ) ) {
                ++$i;
                continue;
            }

            if ( preg_match( '/^(\s*)```\s*([\w-]*)/', $line, $fence ) ) {
                $code = array();
                ++$i;

                while ( $i < $count && ! preg_match( '/^\s*```\s*$/', $lines[ $i ] ) ) {
                    $code[] = $lines[ $i ];
                    ++$i;
                }

                ++$i;
                $out[] = $this->code( $code, $fence[2], $as_blocks );
                continue;
            }

            if ( preg_match( '/^(#{1,6})\s+(.*?)\s*#*\s*$/', $line, $heading ) ) {
                $out[] = $this->heading( strlen( $heading[1] ), $heading[2], $as_blocks );
                ++$i;
                continue;
            }

            if ( preg_match( '/^\s*([-*_])(\s*\1){2,}\s*$/', $line ) ) {
                $out[] = $as_blocks ? "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->" : '<hr/>';
                ++$i;
                continue;
            }

            if ( '|' === substr( ltrim( $line ), 0, 1 ) && isset( $lines[ $i + 1 ] ) && preg_match( '/^\s*\|?\s*:?-{3,}/', $lines[ $i + 1 ] ) ) {
                $rows = array();

                while ( $i < $count && '|' === substr( ltrim( $lines[ $i ] ), 0, 1 ) ) {
                    $rows[] = $lines[ $i ];
                    ++$i;
                }

                $out[] = $this->table( $rows, $as_blocks );
                continue;
            }

            if ( preg_match( '/^\s*>/', $line ) ) {
                $quote = array();

                while ( $i < $count && '' !== trim( $lines[ $i ] ) ) {
                    $quote[] = preg_replace( '/^\s*> ?/', '', $lines[ $i ] );
                    ++$i;
                }

                $out[] = $this->quote( $quote, $as_blocks );
                continue;
            }

            if ( $this->list_marker( $line ) ) {
                $out[] = $this->listing( $lines, $i, $as_blocks );
                continue;
            }

            if ( preg_match( '/^\s*!\[([^\]]*)\]\(([^)\s]+)(?:\s+"[^"]*")?\)\s*$/', $line, $image ) ) {
                $out[] = $this->image( $image[1], $image[2], $as_blocks );
                ++$i;
                continue;
            }

            $para = array();

            while ( $i < $count && '' !== trim( $lines[ $i ] ) && ! $this->starts_block( $lines[ $i ] ) ) {
                $para[] = trim( $lines[ $i ] );
                ++$i;
            }

            if ( empty( $para ) ) {
                $para[] = trim( $lines[ $i ] );
                ++$i;
            }

            $html  = '<p>' . $this->inline( implode( "\n", $para ) ) . '</p>';
            $out[] = $as_blocks ? "<!-- wp:paragraph -->\n" . $html . "\n<!-- /wp:paragraph -->" : $html;
        }

        return implode( $as_blocks ? "\n\n" : "\n", $out );
    }

    /**
     * Whether a line starts a block other than a paragraph
     *
     * @since 1.0.0
     *
     * @param string $line The line.
     *
     * @return bool True when the line starts a block.
     */
    private function starts_block( $line ) {
        return (bool) preg_match( '/^\s*(```|#{1,6}\s|>|\|)/', $line ) || $this->list_marker( $line );
    }

    /**
     * Read a list marker
     *
     * @since 1.0.0
     *
     * @param string $line The line.
     *
     * @return array{indent: int, ordered: bool, start: int, width: int, text: string}|null The marker, or null.
     */
    private function list_marker( $line ) {
        if ( ! preg_match( '/^(\s*)([-*+]|(\d+)[.)])(\s+)(.*)$/', $line, $found ) ) {
            return null;
        }

        return array(
            'indent'  => strlen( $found[1] ),
            'ordered' => '' !== $found[3],
            'start'   => '' !== $found[3] ? (int) $found[3] : 1,
            'width'   => strlen( $found[1] . $found[2] . $found[4] ),
            'text'    => $found[5],
        );
    }

    /**
     * Convert a list starting at a line
     *
     * @since 1.0.0
     *
     * @param string[] $lines     All lines.
     * @param int      $i         Index of the first item; moved past the list.
     * @param bool     $as_blocks Block comments or plain HTML.
     *
     * @return string The markup.
     */
    private function listing( array $lines, &$i, $as_blocks ) {
        $count   = count( $lines );
        $first   = $this->list_marker( $lines[ $i ] );
        $ordered = $first['ordered'];
        $items   = array();

        while ( $i < $count ) {
            $marker = $this->list_marker( $lines[ $i ] );

            if ( ! $marker || $marker['ordered'] !== $ordered || $marker['indent'] > $first['indent'] + 1 ) {
                break;
            }

            $width = $marker['width'];
            $body  = array( $marker['text'] );
            ++$i;

            while ( $i < $count ) {
                $line = $lines[ $i ];

                if ( '' === trim( $line ) ) {
                    $next = $i + 1;

                    while ( $next < $count && '' === trim( $lines[ $next ] ) ) {
                        ++$next;
                    }

                    if ( $next < $count && strlen( $lines[ $next ] ) - strlen( ltrim( $lines[ $next ] ) ) >= $width ) {
                        $body[] = '';
                        ++$i;
                        continue;
                    }

                    break;
                }

                $indent = strlen( $line ) - strlen( ltrim( $line ) );

                if ( $indent >= $width ) {
                    $body[] = substr( $line, $width );
                    ++$i;
                    continue;
                }

                if ( $this->list_marker( $line ) || $this->starts_block( $line ) || '' === end( $body ) ) {
                    break;
                }

                $body[] = trim( $line );
                ++$i;
            }

            $items[] = $body;

            if ( $i < $count && '' === trim( $lines[ $i ] ) ) {
                $next = $i;

                while ( $next < $count && '' === trim( $lines[ $next ] ) ) {
                    ++$next;
                }

                $again = $next < $count ? $this->list_marker( $lines[ $next ] ) : null;

                if ( ! $again || $again['ordered'] !== $ordered || $again['indent'] > $first['indent'] + 1 ) {
                    break;
                }

                $i = $next;
            }
        }

        $simple = true;
        $html   = array();

        foreach ( $items as $body ) {
            $inner = $this->blocks( $body, false );

            if ( preg_match( '/^<p>(.*)<\/p>$/s', $inner, $only ) && false === strpos( $only[1], '<p>' ) ) {
                $inner = $only[1];
            } else {
                $simple = false;
            }

            $html[] = $inner;
        }

        $tag   = $ordered ? 'ol' : 'ul';
        $start = $ordered && 1 !== $first['start'] ? ' start="' . (int) $first['start'] . '"' : '';

        if ( ! $as_blocks ) {
            return '<' . $tag . $start . '><li>' . implode( "</li>\n<li>", $html ) . '</li></' . $tag . '>';
        }

        if ( ! $simple ) {
            return "<!-- wp:html -->\n<" . $tag . $start . ' class="wp-block-list"><li>' . implode( "</li>\n<li>", $html ) . '</li></' . $tag . ">\n<!-- /wp:html -->";
        }

        $attrs = array();

        if ( $ordered ) {
            $attrs['ordered'] = true;
        }

        if ( $start ) {
            $attrs['start'] = (int) $first['start'];
        }

        $list_items = array();

        foreach ( $html as $item ) {
            $list_items[] = "<!-- wp:list-item -->\n<li>" . $item . "</li>\n<!-- /wp:list-item -->";
        }

        return '<!-- wp:list' . ( $attrs ? ' ' . wp_json_encode( $attrs ) : '' ) . " -->\n<" . $tag . $start . ' class="wp-block-list">' . implode( "\n\n", $list_items ) . '</' . $tag . ">\n<!-- /wp:list -->";
    }

    /**
     * Convert a heading
     *
     * @since 1.0.0
     *
     * @param int    $level     Heading level.
     * @param string $text      Heading text.
     * @param bool   $as_blocks Block comments or plain HTML.
     *
     * @return string The markup.
     */
    private function heading( $level, $text, $as_blocks ) {
        $inner = $this->inline( $text );
        $id    = sanitize_title( wp_strip_all_tags( html_entity_decode( $inner, ENT_QUOTES ) ) );

        if ( isset( $this->ids[ $id ] ) ) {
            ++$this->ids[ $id ];
            $id .= '-' . $this->ids[ $id ];
        } else {
            $this->ids[ $id ] = 1;
        }

        $html = sprintf( '<h%1$d class="wp-block-heading" id="%2$s">%3$s</h%1$d>', $level, esc_attr( $id ), $inner );

        if ( ! $as_blocks ) {
            return $html;
        }

        $attrs = 2 === $level ? '' : ' ' . wp_json_encode( array( 'level' => $level ) );

        return '<!-- wp:heading' . $attrs . " -->\n" . $html . "\n<!-- /wp:heading -->";
    }

    /**
     * Convert a fenced code block
     *
     * @since 1.0.0
     *
     * @param string[] $code      The code lines.
     * @param string   $language  The fence language, if any.
     * @param bool     $as_blocks Block comments or plain HTML.
     *
     * @return string The markup.
     */
    private function code( array $code, $language, $as_blocks ) {
        $indent = PHP_INT_MAX;

        foreach ( $code as $line ) {
            if ( '' !== trim( $line ) ) {
                $indent = min( $indent, strlen( $line ) - strlen( ltrim( $line ) ) );
            }
        }

        $indent = PHP_INT_MAX === $indent ? 0 : $indent;
        $code   = array_map(
            function ( $line ) use ( $indent ) {
                return (string) substr( $line, $indent );
            },
            $code
        );

        $class = $language ? ' class="language-' . esc_attr( $language ) . '"' : '';
        $html  = '<pre class="wp-block-code"><code' . $class . '>' . esc_html( implode( "\n", $code ) ) . '</code></pre>';

        return $as_blocks ? "<!-- wp:code -->\n" . $html . "\n<!-- /wp:code -->" : $html;
    }

    /**
     * Convert a table
     *
     * @since 1.0.0
     *
     * @param string[] $rows      The table lines, header first, separator second.
     * @param bool     $as_blocks Block comments or plain HTML.
     *
     * @return string The markup.
     */
    private function table( array $rows, $as_blocks ) {
        $cells = function ( $row ) {
            $row = trim( trim( $row ), '|' );

            return array_map( 'trim', preg_split( '/(?<!\\\\)\|/', $row ) );
        };

        $head = '';

        foreach ( $cells( $rows[0] ) as $cell ) {
            $head .= '<th>' . $this->inline( $cell ) . '</th>';
        }

        $body = '';

        foreach ( array_slice( $rows, 2 ) as $row ) {
            $body .= '<tr>';

            foreach ( $cells( $row ) as $cell ) {
                $body .= '<td>' . $this->inline( str_replace( '\|', '|', $cell ) ) . '</td>';
            }

            $body .= '</tr>';
        }

        $html = '<figure class="wp-block-table"><table><thead><tr>' . $head . '</tr></thead><tbody>' . $body . '</tbody></table></figure>';

        return $as_blocks ? "<!-- wp:table -->\n" . $html . "\n<!-- /wp:table -->" : $html;
    }

    /**
     * Convert a blockquote
     *
     * @since 1.0.0
     *
     * @param string[] $lines     The quote lines without the `>` markers.
     * @param bool     $as_blocks Block comments or plain HTML.
     *
     * @return string The markup.
     */
    private function quote( array $lines, $as_blocks ) {
        $inner = $this->blocks( $lines, $as_blocks );
        $html  = '<blockquote class="wp-block-quote">' . $inner . '</blockquote>';

        return $as_blocks ? "<!-- wp:quote -->\n" . $html . "\n<!-- /wp:quote -->" : $html;
    }

    /**
     * Convert a standalone image
     *
     * @since 1.0.0
     *
     * @param string $alt       Alt text.
     * @param string $src       Image path from the Markdown.
     * @param bool   $as_blocks Block comments or plain HTML.
     *
     * @return string The markup.
     */
    private function image( $alt, $src, $as_blocks ) {
        $target = call_user_func( $this->resolve, 'image', $src );
        $id     = (int) $target['id'];
        $class  = $id ? ' class="wp-image-' . $id . '"' : '';
        $html   = '<figure class="wp-block-image size-full"><img src="' . esc_url( $target['url'] ) . '" alt="' . esc_attr( $alt ) . '"' . $class . '/></figure>';

        if ( ! $as_blocks ) {
            return $html;
        }

        $attrs = array(
            'sizeSlug'        => 'full',
            'linkDestination' => 'none',
        );

        if ( $id ) {
            $attrs = array( 'id' => $id ) + $attrs;
        }

        return '<!-- wp:image ' . wp_json_encode( $attrs ) . " -->\n" . $html . "\n<!-- /wp:image -->";
    }

    /**
     * Convert inline Markdown
     *
     * @since 1.0.0
     *
     * @param string $text The text.
     *
     * @return string HTML.
     */
    public function inline( $text ) {
        $tokens = array();
        $keep   = function ( $html ) use ( &$tokens ) {
            $tokens[] = $html;

            return "\x1A" . ( count( $tokens ) - 1 ) . "\x1A";
        };

        $text = preg_replace_callback(
            '/(`+)(.+?)\1/s',
            function ( $found ) use ( $keep ) {
                return $keep( '<code>' . esc_html( trim( $found[2] ) ) . '</code>' );
            },
            $text
        );

        $text = preg_replace_callback(
            '/!\[([^\]]*)\]\(([^)\s]+)(?:\s+"[^"]*")?\)/',
            function ( $found ) use ( $keep ) {
                $target = call_user_func( $this->resolve, 'image', $found[2] );

                return $keep( '<img src="' . esc_url( $target['url'] ) . '" alt="' . esc_attr( $found[1] ) . '"/>' );
            },
            $text
        );

        $text = preg_replace_callback(
            '/\[((?:[^\[\]]|\x1A)+)\]\(([^)\s]+)\)/',
            function ( $found ) use ( $keep ) {
                $target = call_user_func( $this->resolve, 'link', $found[2] );

                return $keep( '<a href="' . esc_url( $target['url'] ) . '">' ) . $found[1] . $keep( '</a>' );
            },
            $text
        );

        $text = preg_replace_callback(
            '/<(https?:\/\/[^>\s]+)>/',
            function ( $found ) use ( $keep ) {
                return $keep( '<a href="' . esc_url( $found[1] ) . '">' . esc_html( $found[1] ) . '</a>' );
            },
            $text
        );

        $text = preg_replace( '/^\[ \] /', "\u{2610} ", $text );
        $text = preg_replace( '/^\[x\] /i', "\u{2611} ", $text );
        $text = esc_html( $text );
        $text = preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text );
        $text = preg_replace( '/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/s', '<em>$1</em>', $text );
        $text = preg_replace( '/(?<![\w_])_(?!\s)(.+?)(?<!\s)_(?![\w_])/s', '<em>$1</em>', $text );
        $text = preg_replace( '/ {2,}\n/', "<br>\n", $text );

        while ( false !== strpos( $text, "\x1A" ) ) {
            $before = $text;
            $text   = preg_replace_callback(
                '/\x1A(\d+)\x1A/',
                function ( $found ) use ( $tokens ) {
                    return $tokens[ (int) $found[1] ];
                },
                $text
            );

            if ( $before === $text ) {
                break;
            }
        }

        return $text;
    }
}
