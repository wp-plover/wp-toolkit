<?php

namespace Plover\Toolkit\Html;

/**
 * @since 1.0.4
 */
class RawTagProcessor extends \WP_HTML_Tag_Processor {
    
    /**
     * Get the span (offset and length) at the current cursor position。
     *
     * @return \WP_HTML_Span|false
     */
    public function get_span(): \WP_HTML_Span|false {
        // Use a temporary bookmark to mark your current location
        $bookmark = '__plover_span_' . uniqid( '', true );
        $this->set_bookmark( $bookmark );

        // Read the span from the protected $bookmarks property
        if ( ! isset( $this->bookmarks[ $bookmark ] ) ) {
            return false;
        }

        $span = $this->bookmarks[ $bookmark ];

        // Release the temporary bookmark after retrieval is complete
        $this->release_bookmark( $bookmark );

        return $span;
    }
}
