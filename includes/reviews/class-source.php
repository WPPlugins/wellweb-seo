<?php
/**
 * Base class for review sources.
 *
 * A source returns an aggregate `['rating'=>float,'count'=>int]` or null when
 * unavailable. Concrete sources live in class-source-{slug}.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

abstract class WellWeb_Reviews_Source {

  /** @return string slug used in option storage and SEO source attribution */
  abstract public function slug();

  /** @return string|null rating + review count, or null when not configured/unavailable */
  abstract public function fetch();
}
