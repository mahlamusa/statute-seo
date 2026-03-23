<?php
namespace SeoMaestro\Frontend;

use SeoMaestro\Settings;

/**
 * JSON-LD structured data output in wp_head.
 */
class SchemaOutput {

	/**
	 * Register WordPress hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_head', array( $this, 'output_schema' ), 10 );
	}

	/**
	 * Output JSON-LD structured data.
	 *
	 * @return void
	 */
	public function output_schema() {
		$graph = $this->build_graph();

		if ( empty( $graph ) ) {
			return;
		}

		$schema = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP );

		if ( ! $json ) {
			return;
		}

		echo "\n<!-- SEO Maestro: JSON-LD Schema -->\n";
		printf(
			'<script type="application/ld+json">%s</script>' . "\n",
			$json
		);
	}

	/**
	 * Build the @graph array of schema entities.
	 *
	 * @return array
	 */
	private function build_graph() {
		$graph = array();

		// WebSite schema on all pages.
		$graph[] = $this->get_website_schema();

		// Organization or Person.
		$entity = $this->get_publisher_schema();
		if ( ! empty( $entity ) ) {
			$graph[] = $entity;
		}

		if ( is_singular() ) {
			$graph[] = $this->get_webpage_schema();

			$post = get_queried_object();
			if ( $post instanceof \WP_Post && 'post' === $post->post_type ) {
				$graph[] = $this->get_article_schema( $post );
			}
		}

		// BreadcrumbList on all pages.
		$breadcrumbs = $this->get_breadcrumb_schema();
		if ( ! empty( $breadcrumbs ) ) {
			$graph[] = $breadcrumbs;
		}

		return $graph;
	}

	/**
	 * Get WebSite schema.
	 *
	 * @return array
	 */
	private function get_website_schema() {
		$name = Settings::get( 'titles', 'website_name', '' );
		if ( ! is_string( $name ) || '' === $name ) {
			$name = get_bloginfo( 'name' );
		}

		return array(
			'@type'           => 'WebSite',
			'@id'             => home_url( '/#website' ),
			'name'            => $name,
			'url'             => home_url( '/' ),
			'potentialAction' => array(
				array(
					'@type'       => 'SearchAction',
					'target'      => array(
						'@type'       => 'EntryPoint',
						'urlTemplate' => home_url( '/?s={search_term_string}' ),
					),
					'query-input' => 'required name=search_term_string',
				),
			),
		);
	}

	/**
	 * Get Organization or Person schema based on settings.
	 *
	 * @return array
	 */
	private function get_publisher_schema() {
		$type = Settings::get( 'titles', 'knowledgegraph_type', '' );

		if ( ! is_string( $type ) || '' === $type ) {
			return array();
		}

		$name = Settings::get( 'titles', 'website_name', '' );
		if ( ! is_string( $name ) || '' === $name ) {
			$name = get_bloginfo( 'name' );
		}

		$schema = array(
			'@type' => ucfirst( $type ),
			'@id'   => home_url( '/#' . strtolower( $type ) ),
			'name'  => $name,
			'url'   => home_url( '/' ),
		);

		// Add site icon as logo for Organization.
		if ( 'organization' === strtolower( $type ) ) {
			$site_icon_id = get_option( 'site_icon' );
			if ( $site_icon_id ) {
				$icon_url = wp_get_attachment_url( $site_icon_id );
				if ( $icon_url ) {
					$schema['logo'] = array(
						'@type' => 'ImageObject',
						'url'   => $icon_url,
					);
				}
			}
		}

		return $schema;
	}

	/**
	 * Get WebPage schema for singular pages.
	 *
	 * @return array
	 */
	private function get_webpage_schema() {
		$post_id = get_queried_object_id();

		$name = get_post_meta( $post_id, '_seo_maestro_title', true );
		if ( ! is_string( $name ) || '' === $name ) {
			$name = get_the_title( $post_id );
		}

		$description = get_post_meta( $post_id, '_seo_maestro_meta_description', true );
		if ( ! is_string( $description ) || '' === $description ) {
			$post = get_post( $post_id );
			$description = $post ? wp_strip_all_tags( $post->post_excerpt ) : '';
		}

		$canonical = get_post_meta( $post_id, '_seo_maestro_canonical_url', true );
		if ( ! is_string( $canonical ) || '' === $canonical ) {
			$canonical = wp_get_canonical_url( $post_id );
			if ( ! is_string( $canonical ) ) {
				$canonical = get_permalink( $post_id );
			}
		}

		return array(
			'@type'         => 'WebPage',
			'@id'           => $canonical . '#webpage',
			'name'          => $name,
			'description'   => $description,
			'url'           => $canonical,
			'datePublished' => get_the_date( 'c', $post_id ),
			'dateModified'  => get_the_modified_date( 'c', $post_id ),
			'isPartOf'      => array(
				'@id' => home_url( '/#website' ),
			),
		);
	}

	/**
	 * Get Article/BlogPosting schema for single posts.
	 *
	 * @param \WP_Post $post Post object.
	 * @return array
	 */
	private function get_article_schema( $post ) {
		$headline = get_post_meta( $post->ID, '_seo_maestro_title', true );
		if ( ! is_string( $headline ) || '' === $headline ) {
			$headline = get_the_title( $post->ID );
		}

		$description = get_post_meta( $post->ID, '_seo_maestro_meta_description', true );
		if ( ! is_string( $description ) || '' === $description ) {
			$description = wp_strip_all_tags( $post->post_excerpt );
		}

		$canonical = get_post_meta( $post->ID, '_seo_maestro_canonical_url', true );
		if ( ! is_string( $canonical ) || '' === $canonical ) {
			$canonical = wp_get_canonical_url( $post->ID );
			if ( ! is_string( $canonical ) ) {
				$canonical = get_permalink( $post->ID );
			}
		}

		$schema = array(
			'@type'         => 'Article',
			'@id'           => $canonical . '#article',
			'headline'      => $headline,
			'description'   => $description,
			'datePublished' => get_the_date( 'c', $post->ID ),
			'dateModified'  => get_the_modified_date( 'c', $post->ID ),
			'isPartOf'      => array(
				'@id' => $canonical . '#webpage',
			),
			'author'        => array(
				'@type' => 'Person',
				'name'  => get_the_author_meta( 'display_name', $post->post_author ),
				'url'   => get_author_posts_url( $post->post_author ),
			),
		);

		// Image.
		$thumbnail_id = get_post_thumbnail_id( $post->ID );
		if ( $thumbnail_id ) {
			$image_url = wp_get_attachment_url( $thumbnail_id );
			if ( $image_url ) {
				$image_schema = array(
					'@type' => 'ImageObject',
					'url'   => $image_url,
				);
				$meta = wp_get_attachment_metadata( $thumbnail_id );
				if ( is_array( $meta ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
					$image_schema['width']  = $meta['width'];
					$image_schema['height'] = $meta['height'];
				}
				$schema['image'] = $image_schema;
			}
		}

		// Publisher.
		$kg_type = Settings::get( 'titles', 'knowledgegraph_type', '' );
		if ( is_string( $kg_type ) && '' !== $kg_type ) {
			$schema['publisher'] = array(
				'@id' => home_url( '/#' . strtolower( $kg_type ) ),
			);
		}

		return $schema;
	}

	/**
	 * Get BreadcrumbList schema.
	 *
	 * @return array
	 */
	private function get_breadcrumb_schema() {
		$items = $this->build_breadcrumb_items();

		if ( count( $items ) < 2 ) {
			return array();
		}

		$list_items = array();
		foreach ( $items as $position => $item ) {
			$list_items[] = array(
				'@type'    => 'ListItem',
				'position' => $position + 1,
				'name'     => $item['name'],
				'item'     => $item['url'],
			);
		}

		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $this->get_current_url() . '#breadcrumb',
			'itemListElement' => $list_items,
		);
	}

	/**
	 * Build breadcrumb trail items: Home > Category > Post/Page.
	 *
	 * @return array<int, array{name: string, url: string}>
	 */
	private function build_breadcrumb_items() {
		$items = array();

		// Home.
		$items[] = array(
			'name' => __( 'Home', 'seo-maestro' ),
			'url'  => home_url( '/' ),
		);

		if ( is_singular() ) {
			$post_id = get_queried_object_id();
			$post    = get_queried_object();

			// Primary category for posts.
			if ( $post instanceof \WP_Post && 'post' === $post->post_type ) {
				$categories = get_the_category( $post_id );
				if ( ! empty( $categories ) ) {
					$primary = $categories[0];
					$breadcrumb_name = get_term_meta( $primary->term_id, '_seo_maestro_breadcrumb_title', true );
					if ( ! is_string( $breadcrumb_name ) || '' === $breadcrumb_name ) {
						$breadcrumb_name = $primary->name;
					}
					$items[] = array(
						'name' => $breadcrumb_name,
						'url'  => get_term_link( $primary ),
					);
				}
			}

			// Page parent hierarchy.
			if ( $post instanceof \WP_Post && 'page' === $post->post_type && $post->post_parent ) {
				$ancestors = array_reverse( get_post_ancestors( $post_id ) );
				foreach ( $ancestors as $ancestor_id ) {
					$breadcrumb_name = get_post_meta( $ancestor_id, '_seo_maestro_breadcrumb_title', true );
					if ( ! is_string( $breadcrumb_name ) || '' === $breadcrumb_name ) {
						$breadcrumb_name = get_the_title( $ancestor_id );
					}
					$items[] = array(
						'name' => $breadcrumb_name,
						'url'  => get_permalink( $ancestor_id ),
					);
				}
			}

			// Current post/page.
			$breadcrumb_name = get_post_meta( $post_id, '_seo_maestro_breadcrumb_title', true );
			if ( ! is_string( $breadcrumb_name ) || '' === $breadcrumb_name ) {
				$breadcrumb_name = get_the_title( $post_id );
			}
			$items[] = array(
				'name' => $breadcrumb_name,
				'url'  => get_permalink( $post_id ),
			);
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$breadcrumb_name = get_term_meta( $term->term_id, '_seo_maestro_breadcrumb_title', true );
				if ( ! is_string( $breadcrumb_name ) || '' === $breadcrumb_name ) {
					$breadcrumb_name = $term->name;
				}
				$url = get_term_link( $term );
				$items[] = array(
					'name' => $breadcrumb_name,
					'url'  => is_string( $url ) ? $url : '',
				);
			}
		} elseif ( is_author() ) {
			$author = get_queried_object();
			if ( $author instanceof \WP_User ) {
				$items[] = array(
					'name' => $author->display_name,
					'url'  => get_author_posts_url( $author->ID ),
				);
			}
		}

		return $items;
	}

	/**
	 * Get the current page URL.
	 *
	 * @return string
	 */
	private function get_current_url() {
		if ( is_singular() ) {
			return get_permalink( get_queried_object_id() );
		}

		global $wp;
		return home_url( $wp->request ? trailingslashit( $wp->request ) : '/' );
	}
}
