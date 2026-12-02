<?php

namespace Plover\Toolkit\Html;

use Plover\Toolkit\StyleEngine;

/**
 * Element wrapper backed by \WP_HTML_Tag_Processor.
 *
 * @since 1.0.4
 */
class Tag {

	/**
	 * @var RawTagProcessor
	 */
	private $processor;

	/**
	 * @var TagProcessor
	 */
	private $owner;

	/**
	 * @var string
	 */
	private $bookmark;

	/**
	 * @param RawTagProcessor $processor
	 * @param string                $bookmark
	 */
	public function __construct( RawTagProcessor $processor, string $bookmark, TagProcessor $owner ) {
		$this->processor = $processor;
		$this->bookmark  = $bookmark;
		$this->owner = $owner;
	}

	/**
	 * Move processor cursor to this tag's bookmark.
	 */
	private function seek(): void {
		$this->processor->seek( $this->bookmark );
	}

	/**
	 * Get current tag's bookmark
	 * 
	 * @return string
	 */
	public function get_bookmark() {
		return $this->bookmark;
	}

	/**
	 * @return string
	 */
	public function get_tag_name(): string {
		$this->seek();
		return strtolower( $this->processor->get_tag() ?? '' );
	}

	/**
	 * @param string $qualified_name
	 * @param string $value
	 */
	public function set_attribute( string $qualified_name, string $value ): void {
		$this->seek();
		$this->processor->set_attribute( $qualified_name, $value );
	}

	/**
	 * @param string $qualified_name
	 */
	public function remove_attribute( string $qualified_name ): void {
		$this->seek();
		$this->processor->remove_attribute( $qualified_name );
	}

	/**
	 * Return empty string when attribute is missing for backward compatibility.
	 *
	 * @param string $qualified_name
	 * @return string
	 */
	public function get_attribute( string $qualified_name ): string {
		$this->seek();
		return $this->get_attribute_value( $qualified_name );
	}

	/**
	 * @param string $qualified_name
	 * @return string
	 */
	private function get_attribute_value( string $qualified_name ): string {
		$value = $this->processor->get_attribute( $qualified_name );
		return is_string( $value ) ? $value : '';
	}

	/**
	 * @param string|string[] $classnames
	 */
	public function add_classnames( $classnames ): void {
		$names = $this->classnames_to_array( $classnames );
		if ( empty( $names ) ) {
			return;
		}

		$this->seek();

		if ( method_exists( $this->processor, 'add_class' ) ) {
			foreach ( $names as $name ) {
				$this->processor->add_class( $name );
			}
			return;
		}

		$existing = $this->classnames_to_array( $this->get_attribute_value( 'class' ) );
		$merged   = array_values( array_unique( array_merge( $existing, $names ) ) );
		$this->processor->set_attribute( 'class', implode( ' ', $merged ) );
	}

	/**
	 * @param string|string[] $classnames
	 */
	public function remove_classnames( $classnames ): void {
		$names = $this->classnames_to_array( $classnames );
		if ( empty( $names ) ) {
			return;
		}

		$this->seek();

		if ( method_exists( $this->processor, 'remove_class' ) ) {
			foreach ( $names as $name ) {
				$this->processor->remove_class( $name );
			}
			return;
		}

		$existing  = $this->classnames_to_array( $this->get_attribute_value( 'class' ) );
		$remaining = array_values( array_diff( $existing, $names ) );
		$this->processor->set_attribute( 'class', implode( ' ', $remaining ) );
	}

	/**
	 * @param string|array $css
	 */
	public function add_styles( $css ): void {
		$css = is_array( $css ) ? $css : StyleEngine::css_to_declarations( $css );

		$this->seek();
		$existing = StyleEngine::css_to_declarations( $this->get_attribute_value( 'style' ) );
		$this->processor->set_attribute(
			'style',
			StyleEngine::compile_css( array_merge( $existing, $css ) )
		);
	}

	/**
	 * @param string|string[] $properties
	 * @return array
	 */
	public function get_styles( $properties = array() ): array {
		$this->seek();
		$styles = StyleEngine::css_to_declarations( $this->get_attribute_value( 'style' ) );

		if ( empty( $properties ) ) {
			return $styles;
		}

		return array_intersect_key( $styles, array_flip( $properties ) );
	}

	/**
	 * @param string|array $css
	 */
	public function set_styles( $css ): void {
		$css = is_array( $css ) ? $css : StyleEngine::css_to_declarations( $css );

		$this->seek();
		$this->processor->set_attribute( 'style', StyleEngine::compile_css( $css ) );
	}

	/**
	 * @param string|string[] $properties
	 * @return array
	 */
	public function remove_styles( $properties = array() ): array {
		$this->seek();
		$styles = StyleEngine::css_to_declarations( $this->get_attribute_value( 'style' ) );

		if ( empty( $properties ) ) {
			return $styles;
		}

		$removed   = array_intersect_key( $styles, array_flip( $properties ) );
		$remaining = array_diff_key( $styles, array_flip( $properties ) );

		$this->processor->set_attribute( 'style', StyleEngine::compile_css( $remaining ) );

		return $removed;
	}

	/**
	 * @param mixed $classnames
	 * @return array
	 */
	private function classnames_to_array( $classnames ): array {
		if ( is_string( $classnames ) ) {
			return array_values(
				array_filter(
					array_map( 'trim', explode( ' ', $classnames ) ),
					'strlen'
				)
			);
		}

		return is_array( $classnames ) ? array_values( $classnames ) : array();
	}

	/**
	 * Get the plain text content of the current element
	 * 
	 * @return string
	 */
	public function get_text_content(): string {
		$this->seek();

		$root_tag = $this->processor->get_tag();
		if ( ! $root_tag ) {
			return '';
		}

		$text = '';
		$depth = 0;

		while ( $this->processor->next_token() ) {
			$token_type = $this->processor->get_token_type();
			 if ( '#tag' === $token_type && $this->processor->get_tag() === $root_tag ) {
				if ( $this->processor->is_tag_closer() ) {
					if ( 0 === $depth ) break;
					$depth--;
				} else {
					$depth++;
				}
			}

			if ( '#text' === $token_type ) {
				$text .= $this->processor->get_modifiable_text();
			}
		}

		$this->seek();

		return trim( html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Iterate over direct child elements and invoke callback for each.
	 *
	 * @param callable(Tag): void $callback
	 */
	public function each_child( callable $callback ): void {
		$this->seek();

		$root_tag = $this->processor->get_tag();
		if ( ! $root_tag ) {
			return;
		}

		// Current element is at depth 0; direct children are at depth 1.
		$depth = 0;

		while ( $this->processor->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag_name   = $this->processor->get_tag();
			$is_closer  = $this->processor->is_tag_closer();

			if ( ! $tag_name ) {
				continue;
			}

			if ( $is_closer ) {
				if ( 0 === $depth && $tag_name === $root_tag ) {
					// Reached the closing tag of current element; stop scanning.
					break;
				}
				$depth = max( 0, $depth - 1 );
				continue;
			}

			// Opening tag: depth before incrementing tells us its nesting level.
			if ( 0 === $depth ) {
				$child_bookmark = '__plover_child_' . uniqid( '', true );
				$this->processor->set_bookmark( $child_bookmark );

				$child_tag = new self( $this->processor, $child_bookmark, $this->owner );
				$callback( $child_tag );

				// Return to child position and release temporary bookmark.
				$this->processor->seek( $child_bookmark );
				$this->processor->release_bookmark( $child_bookmark );
			}

			if ( ! in_array( $tag_name, TagProcessor::VOID_ELEMENTS, true ) ) {
				$depth++;
			}
		}

		$this->seek();
	}

	/**
	 * Append raw HTML right before the closing tag of the current element.
	 *
	 * @param string $html
	 * 
	 * @return bool
	 */
	public function append_html( string $html ): bool {
		if ( ! $this->owner ) {
			return false;
		}

		return $this->owner->append_html_to_element( $this->bookmark, $html );
	}

	/**
	 * Insert HTML into the header of the current element.
	 *
	 * @param string $html
	 * @return bool
	 */
	public function prepend_html( string $html ): bool {
		if ( ! $this->owner ) {
			return false;
		}
		return $this->owner->prepend_html_to_element( $this->bookmark, $html );
	}
}
