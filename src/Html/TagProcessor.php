<?php

namespace Plover\Toolkit\Html;

/**
 * Wrapper for \WP_HTML_Tag_Processor.
 *
 * @since 1.0.4
 */
class TagProcessor {

	/**
	 * @var RawTagProcessor
	 */
	private $processor;

	/**
	 * @var int
	 */
	private $bookmark_counter = 0;

	/**
	 * @var string[]
	 */
	private $active_bookmarks = array();

	/**
	 * Void HTML elements that do not have closing tags.
	 *
	 * @var string[]
	 */
	public const VOID_ELEMENTS = array(
		'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT',
		'LINK', 'META', 'PARAM', 'SOURCE', 'TRACK', 'WBR',
	);

	/**
	 * @param string $raw
	 */
	public function __construct( $raw ) {
		$this->processor = new RawTagProcessor( (string) $raw );
	}

	/**
	 * Find the $index-th matching tag from the current cursor position.
	 *
	 * @param string $tag
	 * @param int    $index
	 * @return Tag|null
	 */
	public function get_element_by_tag_name( string $tag, int $index = 0 ) {
		$tag = strtoupper( $tag );
		$found     = 0;

        if ( $tag === '*' ) {
            $tag = null;
        }

		while ( $this->processor->next_tag( $tag ) ) {
			if ( $found === $index ) {
				return $this->make_element();
			}
			$found++;
		}

		return null;
	}

	/**
	 * Search tags by priority; resets cursor after a miss to scan the next candidate.
	 *
	 * @param array $tags
	 * @return Tag|null
	 */
	public function get_element_by_tags_priority( $tags = array( '*' ) ) {
		foreach ( $tags as $tag ) {
			$el = $this->get_element_by_tag_name( $tag );
			if ( $el ) {
				return $el;
			}
			$this->reset_cursor();
		}

		return null;
	}

	/**
	 * @return Tag|null
	 */
	public function get_root_element() {
		if ( $this->processor->next_tag() ) {
			return $this->make_element();
		}

		return null;
	}

	/**
	 * Prepend HTML before the first child element corresponding to the specified bookmark.
	 * 
	 * @param string|Tag $bookmark
	 * @param string $html
	 * @return bool
	 */
	public function prepend_html_to_element( $bookmark, string $html ): bool {
		if ( $bookmark instanceof Tag ) {
			$bookmark = $bookmark->get_bookmark();
		}

		if ( ! is_string( $bookmark ) ) {
			return false;
		}

		try {
			if ( ! $this->processor->seek( $bookmark ) ) {
				return false;
			}
		} catch ( \Throwable $e ) {
			return false;
		}

		$tag_name = $this->processor->get_tag();
		if ( ! $tag_name || $this->processor->is_tag_closer() ) {
			return false;
		}

		$tag_upper = strtoupper( $tag_name );

		// Void element has no child elements, so nothing can be added inside it.
		if ( in_array( $tag_upper, self::VOID_ELEMENTS, true ) ) {
			return false;
		}

		// Get the span of the opening tag
		$span = $this->processor->get_span();
		if ( false === $span ) {
			return false;
		}

		$insert_pos = $span->start + $span->length;

		$full_html = $this->processor->get_updated_html();

		$new_html = substr( $full_html, 0, $insert_pos )
				. $html
				. substr( $full_html, $insert_pos );

		$this->reset( $new_html );

		return true;
	}

	/**
	 * Append HTML before the closing tag of the element corresponding to the specified bookmark.
	 * 
	 * @param string|Tag $bookmark
	 * @param string $html
	 * @return bool
	 */
	public function append_html_to_element( $bookmark, string $html ): bool {
		if ( $bookmark instanceof Tag ) {
			$bookmark = $bookmark->get_bookmark();
		}

		if ( ! is_string( $bookmark ) ) {
			return false;
		}
	
		try {
			if ( ! $this->processor->seek( $bookmark ) ) {
				return false;
			}
		} catch ( \Throwable $e ) {
			return false;
		}

		$tag_name = $this->processor->get_tag();
		if ( ! $tag_name || $this->processor->is_tag_closer() ) {
			return false;
		}

		$tag_upper = strtoupper( $tag_name );

		// Void element has no closing tag, so nothing can be added inside it.
		if ( in_array( $tag_upper, self::VOID_ELEMENTS, true ) ) {
			return false;
		}

		// Retrieve the HTML containing all the applied changes,
		// and then make the insertions based on that.
		$full_html = $this->processor->get_updated_html();

		// Find the closer tag
		$depth       = 1;
		$closing_pos = null;

		while ( $this->processor->next_token() ) {
			if ( '#tag' !== $this->processor->get_token_type() ) {
				continue;
			}

			if ( $this->processor->get_tag() !== $tag_upper ) {
				continue;
			}

			if ( $this->processor->is_tag_closer() ) {
				$depth--;
				if ( 0 === $depth ) {
					$span = $this->processor->get_span();
					if ( false === $span ) {
						return false;
					}
					$closing_pos = $span->start;
					break;
				}
			} else {
				$depth++;
			}
		}

		if ( null === $closing_pos ) {
			return false;
		}

		// Insert HTML before the start of the closing tag
		$new_html = substr( $full_html, 0, $closing_pos )
				. $html
				. substr( $full_html, $closing_pos );

		// Rebuild the processor based on the new HTML and clean up old bookmarks
		$this->reset( $new_html );

		return true;
	}

	/**
	 * @return string
	 */
	public function save_html(): string {
		foreach ( $this->active_bookmarks as $bookmark ) {
			$this->release_bookmark_safe( $bookmark );
		}
		$this->active_bookmarks = array();

		return $this->processor->get_updated_html();
	}

	/**
	 * Rebuild the processor based on the new HTML.
	 * 
	 * @param string $html
	 * @return void
	 */
	private function reset( string $html ): void {
		foreach ( $this->active_bookmarks as $bookmark ) {
			$this->release_bookmark_safe( $bookmark );
		}
		$this->active_bookmarks = array();
		$this->bookmark_counter = 0;
		$this->processor        = new RawTagProcessor( $html );
	}

	/**
	 * Create a Tag bound to a new bookmark at the current cursor.
	 *
	 * @return Tag
	 */
	private function make_element(): Tag {
		$bookmark = 'plover_el_' . ( $this->bookmark_counter++ );
		$this->processor->set_bookmark( $bookmark );
		$this->active_bookmarks[] = $bookmark;

		return new Tag( $this->processor, $bookmark, $this );
	}

	/**
	 * Rebuild processor from current HTML so cursor returns to start; invalidates prior bookmarks.
	 */
	private function reset_cursor(): void {
		$this->reset( $this->processor->get_updated_html() );
	}

	/**
	 * @param string $bookmark
	 */
	private function release_bookmark_safe( string $bookmark ): void {
		try {
			$this->processor->release_bookmark( $bookmark );
		} catch ( \Throwable $e ) {
			// Ignore stale bookmarks after processor reset.
		}
	}
}
