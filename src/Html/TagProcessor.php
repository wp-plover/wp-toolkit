<?php

namespace Plover\Toolkit\Html;

/**
 * Wrapper for \WP_HTML_Tag_Processor.
 *
 * @since 1.0.4
 */
class TagProcessor {

	/**
	 * @var \WP_HTML_Tag_Processor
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
	 * @param string $raw
	 */
	public function __construct( $raw ) {
		$this->processor = new \WP_HTML_Tag_Processor( (string) $raw );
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
	 * Create a Tag bound to a new bookmark at the current cursor.
	 *
	 * @return Tag
	 */
	private function make_element(): Tag {
		$bookmark = 'plover_el_' . ( $this->bookmark_counter++ );
		$this->processor->set_bookmark( $bookmark );
		$this->active_bookmarks[] = $bookmark;

		return new Tag( $this->processor, $bookmark );
	}

	/**
	 * Rebuild processor from current HTML so cursor returns to start; invalidates prior bookmarks.
	 */
	private function reset_cursor(): void {
		$html = $this->processor->get_updated_html();

		foreach ( $this->active_bookmarks as $bookmark ) {
			$this->release_bookmark_safe( $bookmark );
		}
		$this->active_bookmarks = array();

		$this->processor = new \WP_HTML_Tag_Processor( $html );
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
