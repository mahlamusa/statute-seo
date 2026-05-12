<?php
namespace SeoMaestro\Services;

use WP_Post;

/**
 * Per-post SEO audit.
 *
 * Scores a single post against four criteria (Basic SEO, Additional, Title
 * Readability, Content Readability) and persists the result in the post's
 * `_seo_maestro_audit_data` meta.
 *
 * Not to be confused with {@see SiteAuditService}, which crawls every public
 * post in batches and persists site-wide health to a single option.
 *
 * @since 1.0.0
 */
class AuditService {

    /**
     * Run full audit and return score plus criteria by section.
     *
     * @param int $post_id Post ID.
     * @return array{error?: string, score?: int, criteria?: array<string, array>, date?: string, findings?: array}
     */
    public function run_quick_audit( $post_id ) {
        $post = get_post( $post_id );
        if ( ! $post ) {
            return array( 'error' => 'Post not found' );
        }

        $seo_title         = get_post_meta( $post_id, '_seo_maestro_title', true );
        $meta_desc         = get_post_meta( $post_id, '_seo_maestro_meta_description', true );
        $focus_keywords    = get_post_meta( $post_id, '_seo_maestro_focus_keywords', true );
        $title_display     = is_string( $seo_title ) && $seo_title !== '' ? $seo_title : $post->post_title;
        $meta_desc_display = is_string( $meta_desc ) ? $meta_desc : (string) $post->post_excerpt;
        $focus             = $this->primary_focus_keyword( $focus_keywords );
        $content_text      = wp_strip_all_tags( $post->post_content );
        $content_words     = str_word_count( $content_text );
        $slug              = $post->post_name;
        $url_length        = mb_strlen( $slug );

        $criteria = array(
            'basic_seo'           => $this->run_basic_seo( $title_display, $meta_desc_display, $slug, $content_text, $content_words, $focus ),
            'additional'          => $this->run_additional( $post, $content_text, $focus, $url_length ),
            'title_readability'   => $this->run_title_readability( $title_display, $focus ),
            'content_readability' => $this->run_content_readability( $post->post_content ),
        );

        $total  = 0;
        $passed = 0;
        foreach ( $criteria as $items ) {
            foreach ( $items as $c ) {
                if ( isset( $c['status'] ) && $c['status'] === 'info' ) {
                    continue;
                }
                ++$total;
                if ( isset( $c['status'] ) && $c['status'] === 'pass' ) {
                    ++$passed;
                }
            }
        }
        $score = $total > 0 ? (int) round( ( $passed / $total ) * 100 ) : 0;
        $score = max( 0, min( 100, $score ) );

        return array(
            'score'    => $score,
            'criteria' => $criteria,
            'date'     => current_time( 'mysql' ),
            'findings' => $this->criteria_to_legacy_findings( $criteria ),
        );
    }

    /**
     * @param mixed $focus_keywords Meta value.
     * @return string Primary focus keyword or empty.
     */
    private function primary_focus_keyword( $focus_keywords ) {
        if ( is_array( $focus_keywords ) && ! empty( $focus_keywords ) ) {
            return sanitize_text_field( (string) reset( $focus_keywords ) );
        }
        if ( is_string( $focus_keywords ) ) {
            return sanitize_text_field( $focus_keywords );
        }
        return '';
    }

    /**
     * Add a criterion helper.
     *
     * @param string $id     Criterion id.
     * @param string $status pass, warning, fail, or info (excluded from score).
     * @param string $message Human message.
     * @return array{id: string, label: string, status: string, message: string}
     */
    private function criterion( $id, $status, $message ) {
        return array(
            'id'      => $id,
            'label'   => $message,
            'status'  => $status,
            'message' => $message,
        );
    }

    /**
     * Basic SEO criteria.
     *
     * @param string $title_display   SEO or post title.
     * @param string $meta_desc_display Meta description.
     * @param string $slug            Post slug.
     * @param string $content_text    Plain text content.
     * @param int    $content_words   Word count.
     * @param string $focus           Primary focus keyword.
     * @return array<int, array>
     */
    private function run_basic_seo( $title_display, $meta_desc_display, $slug, $content_text, $content_words, $focus ) {
        $items         = array();
        $focus_lower   = mb_strtolower( $focus );
        $title_lower   = mb_strtolower( $title_display );
        $meta_lower    = mb_strtolower( $meta_desc_display );
        $slug_lower    = mb_strtolower( $slug );
        $content_lower = mb_strtolower( $content_text );
        $first_50      = mb_substr( $content_lower, 0, 50 );

        if ( $focus === '' ) {
            $items[] = $this->criterion( 'focus_keyword_in_title', 'fail', __( 'Set a Focus Keyword for this content.', 'seo-maestro' ) );
            $items[] = $this->criterion( 'focus_keyword_in_meta_description', 'fail', __( 'Set a Focus Keyword for this content.', 'seo-maestro' ) );
            $items[] = $this->criterion( 'focus_keyword_in_url', 'fail', __( 'Set a Focus Keyword for this content.', 'seo-maestro' ) );
            $items[] = $this->criterion( 'focus_keyword_beginning_content', 'fail', __( 'Set a Focus Keyword for this content.', 'seo-maestro' ) );
            $items[] = $this->criterion( 'focus_keyword_in_content', 'fail', __( 'Set a Focus Keyword for this content.', 'seo-maestro' ) );
        } else {
            $items[] = $this->criterion(
                'focus_keyword_in_title',
                strpos( $title_lower, $focus_lower ) !== false ? 'pass' : 'fail',
                $focus ? ( strpos( $title_lower, $focus_lower ) !== false ? __( 'Focus Keyword appears in the SEO title.', 'seo-maestro' ) : __( 'Add Focus Keyword to the SEO title.', 'seo-maestro' ) ) : __( 'Set a Focus Keyword.', 'seo-maestro' )
            );
            $items[] = $this->criterion(
                'focus_keyword_in_meta_description',
                strpos( $meta_lower, $focus_lower ) !== false ? 'pass' : 'fail',
                strpos( $meta_lower, $focus_lower ) !== false ? __( 'Focus Keyword found in your SEO Meta Description.', 'seo-maestro' ) : __( 'Add Focus Keyword to your SEO Meta Description.', 'seo-maestro' )
            );
            $items[] = $this->criterion(
                'focus_keyword_in_url',
                strpos( $slug_lower, $focus_lower ) !== false ? 'pass' : 'fail',
                strpos( $slug_lower, $focus_lower ) !== false ? __( 'Focus Keyword used in the URL.', 'seo-maestro' ) : __( 'Use Focus Keyword in the URL.', 'seo-maestro' )
            );
            $items[] = $this->criterion(
                'focus_keyword_beginning_content',
                strpos( $first_50, $focus_lower ) !== false ? 'pass' : 'fail',
                strpos( $first_50, $focus_lower ) !== false ? __( 'Focus Keyword appears at the beginning of your content.', 'seo-maestro' ) : __( 'Use Focus Keyword at the beginning of your content.', 'seo-maestro' )
            );
            $items[] = $this->criterion(
                'focus_keyword_in_content',
                strpos( $content_lower, $focus_lower ) !== false ? 'pass' : 'fail',
                strpos( $content_lower, $focus_lower ) !== false ? __( 'Focus Keyword appears in the content.', 'seo-maestro' ) : __( 'Use Focus Keyword in the content.', 'seo-maestro' )
            );
        }

        $min_words = 600;
        if ( $content_words >= $min_words ) {
            $items[] = $this->criterion( 'content_min_600_words', 'pass', sprintf( __( 'Content is %d words. Good length.', 'seo-maestro' ), $content_words ) );
        } elseif ( $content_words >= (int) round( $min_words * 0.5 ) ) {
            $items[] = $this->criterion( 'content_min_600_words', 'warning', sprintf( __( 'Content is %d words. Consider using at least 600 words.', 'seo-maestro' ), $content_words ) );
        } else {
            $items[] = $this->criterion( 'content_min_600_words', 'fail', sprintf( __( 'Content is %d words long. Consider using at least 600 words.', 'seo-maestro' ), $content_words ) );
        }

        return $items;
    }

    /**
     * Additional criteria.
     *
     * @param WP_Post $post         Post object.
     * @param string  $content_text Plain text content.
     * @param string  $focus       Primary focus keyword.
     * @param int     $url_length  Slug length.
     * @return array<int, array>
     */
    private function run_additional( $post, $content_text, $focus, $url_length ) {
        $items       = array();
        $content     = $post->post_content;
        $focus_lower = mb_strtolower( $focus );

        $subheadings       = preg_match_all( '/<h[2-4][^>]*>(.*?)<\/h[2-4]>/is', $content, $h_m ) ? implode( ' ', $h_m[1] ) : '';
        $subheadings_lower = mb_strtolower( wp_strip_all_tags( $subheadings ) );
        $has_focus_in_sub  = $focus !== '' && strpos( $subheadings_lower, $focus_lower ) !== false;
        $items[]           = $this->criterion(
            'focus_keyword_in_subheadings',
            $focus === '' ? 'fail' : ( $has_focus_in_sub ? 'pass' : 'fail' ),
            $focus === '' ? __( 'Set a Focus Keyword.', 'seo-maestro' ) : ( $has_focus_in_sub ? __( 'Focus Keyword in subheading(s) like H2, H3, H4.', 'seo-maestro' ) : __( 'Use Focus Keyword in subheading(s) like H2, H3, H4.', 'seo-maestro' ) )
        );

        $has_img_alt      = (bool) preg_match( '/<img[^>]+alt=["\']([^"\']*)["\'][^>]*>/i', $content );
        $has_focus_in_alt = false;
        if ( $focus !== '' && preg_match_all( '/<img[^>]+alt=["\']([^"\']*)["\'][^>]*>/i', $content, $alts ) ) {
            foreach ( $alts[1] as $alt ) {
                if ( strpos( mb_strtolower( $alt ), $focus_lower ) !== false ) {
                    $has_focus_in_alt = true;
                    break;
                }
            }
        }
        $items[] = $this->criterion(
            'image_alt_focus_keyword',
            $focus === '' ? 'fail' : ( $has_focus_in_alt ? 'pass' : ( $has_img_alt ? 'warning' : 'fail' ) ),
            $focus === '' ? __( 'Set a Focus Keyword.', 'seo-maestro' ) : ( $has_focus_in_alt ? __( 'Image with Focus Keyword as alt text.', 'seo-maestro' ) : __( 'Add an image with your Focus Keyword as alt text.', 'seo-maestro' ) )
        );

        $word_count    = str_word_count( $content_text );
        $keyword_count = $focus === '' ? 0 : substr_count( mb_strtolower( $content_text ), $focus_lower );
        $density       = $word_count > 0 ? ( $keyword_count / $word_count ) * 100 : 0;
        if ( $focus === '' ) {
            $items[] = $this->criterion( 'keyword_density', 'fail', __( 'Set a Focus Keyword.', 'seo-maestro' ) );
        } elseif ( $density >= 0.8 && $density <= 1.5 ) {
            $items[] = $this->criterion( 'keyword_density', 'pass', sprintf( __( 'Keyword Density is %.2f%%. Good.', 'seo-maestro' ), $density ) );
        } elseif ( $density > 0 ) {
            $items[] = $this->criterion( 'keyword_density', 'warning', sprintf( __( 'Keyword Density is %.2f%%. Aim for around 1%%.', 'seo-maestro' ), $density ) );
        } else {
            $items[] = $this->criterion( 'keyword_density', 'fail', __( 'Keyword Density is 0. Aim for around 1% Keyword Density.', 'seo-maestro' ) );
        }

        if ( $url_length <= 60 ) {
            $items[] = $this->criterion( 'url_length', 'pass', sprintf( __( 'URL is %d characters long. Kudos!', 'seo-maestro' ), $url_length ) );
        } else {
            $items[] = $this->criterion( 'url_length', 'warning', sprintf( __( 'URL is %d characters long. Consider shortening.', 'seo-maestro' ), $url_length ) );
        }

        $external_links    = preg_match_all( '/<a[^>]+href=["\'](https?:\/\/[^"\']+)["\'][^>]*>/i', $content, $m ) ? count( array_unique( $m[1] ) ) : 0;
        $items[]           = $this->criterion( 'external_links', $external_links > 0 ? 'pass' : 'fail', $external_links > 0 ? __( 'You link out to external resources.', 'seo-maestro' ) : __( 'Link out to external resources.', 'seo-maestro' ) );
        $dofollow_external = 0;
        if ( preg_match_all( '/<a[^>]+href=["\'](https?:\/\/[^"\']+)["\'][^>]*>/i', $content, $ext_m ) ) {
            foreach ( $ext_m[0] as $tag ) {
                if ( stripos( $tag, 'nofollow' ) === false ) {
                    ++$dofollow_external;
                }
            }
        }
        $items[] = $this->criterion( 'dofollow_external_links', $dofollow_external > 0 ? 'pass' : 'fail', $dofollow_external > 0 ? __( 'You have DoFollow links pointing to external resources.', 'seo-maestro' ) : __( 'Add DoFollow links pointing to external resources.', 'seo-maestro' ) );

        $internal = preg_match_all( '/<a[^>]+href=["\'][^"\']*["\'][^>]*>/i', $content );
        $items[]  = $this->criterion( 'internal_links', $internal > 0 ? 'pass' : 'fail', $internal > 0 ? __( 'You have internal links in your content.', 'seo-maestro' ) : __( 'Add internal links in your content.', 'seo-maestro' ) );

        $items[] = $this->criterion( 'focus_keyword_set', $focus !== '' ? 'pass' : 'fail', $focus !== '' ? __( 'Focus Keyword is set.', 'seo-maestro' ) : __( 'Set a Focus Keyword for this content.', 'seo-maestro' ) );

        $items[] = $this->criterion( 'content_ai', 'info', __( 'Use Content AI to optimise.', 'seo-maestro' ) );

        return $items;
    }

    /**
     * Title readability criteria.
     *
     * @param string $title_display SEO or post title.
     * @param string $focus         Primary focus keyword.
     * @return array<int, array>
     */
    private function run_title_readability( $title_display, $focus ) {
        $items       = array();
        $title_lower = mb_strtolower( $title_display );
        $focus_lower = mb_strtolower( $focus );
        $first_20    = mb_substr( $title_lower, 0, 20 );

        $near_beginning = $focus !== '' && strpos( $first_20, $focus_lower ) !== false;
        $items[]        = $this->criterion(
            'focus_keyword_beginning_title',
            $focus === '' ? 'fail' : ( $near_beginning ? 'pass' : 'fail' ),
            $focus === '' ? __( 'Set a Focus Keyword.', 'seo-maestro' ) : ( $near_beginning ? __( 'Focus Keyword near the beginning of SEO title.', 'seo-maestro' ) : __( 'Use the Focus Keyword near the beginning of SEO title.', 'seo-maestro' ) )
        );

        $sentiment_words = apply_filters( 'seo_maestro/audit/sentiment_words', array( 'best', 'worst', 'great', 'bad', 'love', 'hate', 'amazing', 'terrible', 'easy', 'hard', 'simple', 'complex', 'free', 'pro', 'top', 'avoid', 'never', 'always', 'proven', 'secret' ) );
        $has_sentiment   = false;
        foreach ( (array) $sentiment_words as $w ) {
            if ( preg_match( '/\b' . preg_quote( $w, '/' ) . '\b/i', $title_display ) ) {
                $has_sentiment = true;
                break;
            }
        }
        $items[] = $this->criterion( 'title_sentiment', $has_sentiment ? 'pass' : 'fail', $has_sentiment ? __( 'Your title contains a positive or negative sentiment word.', 'seo-maestro' ) : __( "Your title doesn't contain a positive or a negative sentiment word.", 'seo-maestro' ) );

        $power_words = apply_filters( 'seo_maestro/audit/power_words', array( 'ultimate', 'essential', 'proven', 'secret', 'kudos', 'booyah', 'free', 'new', 'instant', 'guaranteed', 'exclusive', 'limited' ) );
        $power_count = 0;
        foreach ( (array) $power_words as $w ) {
            $power_count += preg_match_all( '/\b' . preg_quote( $w, '/' ) . '\b/i', $title_display );
        }
        $items[] = $this->criterion( 'title_power_word', $power_count >= 1 ? 'pass' : 'fail', $power_count >= 1 ? sprintf( __( 'Your title contains %d power word(s). Booyah!', 'seo-maestro' ), $power_count ) : __( 'Your title must contain 1 power word(s).', 'seo-maestro' ) );

        $has_number = (bool) preg_match( '/[0-9]+/', $title_display );
        $items[]    = $this->criterion( 'title_contains_number', $has_number ? 'pass' : 'fail', $has_number ? __( 'Your SEO title contains a number.', 'seo-maestro' ) : __( "Your SEO title doesn't contain a number.", 'seo-maestro' ) );

        return $items;
    }

    /**
     * Content readability criteria.
     *
     * @param string $content Raw HTML content.
     * @return array<int, array>
     */
    private function run_content_readability( $content ) {
        $items      = array();
        $paragraphs = preg_split( '/<\/p>\s*<p[^>]*>/i', $content );
        $paragraphs = array_filter(
            array_map(
                function ( $p ) {
                    return trim( wp_strip_all_tags( $p ) );
                },
                $paragraphs
            )
        );
        $avg_len    = 0;
        if ( count( $paragraphs ) > 0 ) {
            $total   = array_sum( array_map( 'str_word_count', $paragraphs ) );
            $avg_len = $total / count( $paragraphs );
        }
        $short_paragraphs = $avg_len <= 50 && $avg_len > 0;
        $items[]          = $this->criterion( 'short_paragraphs', $short_paragraphs ? 'pass' : 'warning', $short_paragraphs ? __( 'You are using short paragraphs.', 'seo-maestro' ) : __( 'Content should use short paragraphs.', 'seo-maestro' ) );

        $has_media = (bool) ( preg_match( '/<img/i', $content ) || preg_match( '/<video/i', $content ) || preg_match( '/wp:embed/i', $content ) );
        $items[]   = $this->criterion( 'rich_media', $has_media ? 'pass' : 'fail', $has_media ? __( 'You are using rich media like images or videos.', 'seo-maestro' ) : __( 'You are not using rich media like images or videos.', 'seo-maestro' ) );

        $has_toc = (bool) (
            preg_match( '/table\s+of\s+contents|contents\s*<\/h[1-6]>/i', $content )
            || preg_match( '/\[toc\]|\[table-of-contents\]/i', $content )
            || ( preg_match_all( '/<h[2-6][^>]*>/i', $content ) >= 3 && preg_match_all( '/<a[^>]+href=["\']#[^"\']+["\'][^>]*>/i', $content ) >= 2 )
        );
        $items[] = $this->criterion( 'table_of_contents', $has_toc ? 'pass' : 'warning', $has_toc ? __( 'You appear to be using a Table of Contents.', 'seo-maestro' ) : __( "You don't seem to be using a Table of Contents plugin.", 'seo-maestro' ) );

        return $items;
    }

    /**
     * Convert criteria to legacy findings for backward compatibility.
     *
     * @param array<string, array<int, array>> $criteria Criteria by section.
     * @return array<int, array{type: string, message: string}>
     */
    private function criteria_to_legacy_findings( $criteria ) {
        $findings = array();
        foreach ( $criteria as $section => $items ) {
            foreach ( $items as $c ) {
                if ( isset( $c['status'] ) && $c['status'] !== 'pass' ) {
                    $findings[] = array(
                        'type'    => $section,
                        'message' => isset( $c['message'] ) ? $c['message'] : '',
                    );
                }
            }
        }
        return $findings;
    }
}
