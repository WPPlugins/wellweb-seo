/**
 * Marks the section you are actually looking at in a `.wpds-subnav`.
 *
 * The stylesheet has always had `.wpds-subnav a.is-active`; nothing ever set
 * it, so the sidebar on Settings sat inert — six links, none of them showing
 * where you were, on a page long enough that you could not tell by scrolling.
 *
 * Uses IntersectionObserver against the panels rather than scroll maths
 * because the panels differ wildly in height (AI is four fields, Content types
 * is a table), so any fixed-offset calculation is wrong for most of them. The
 * top-most intersecting panel wins, which is what "the section I am reading"
 * means when two are on screen at once.
 */
( function () {
  'use strict';

  var nav = document.querySelector( '.wpds-subnav' );
  if ( ! nav ) {
    return;
  }

  var links = Array.prototype.slice.call( nav.querySelectorAll( 'a[href^="#"]' ) );
  if ( ! links.length ) {
    return;
  }

  var byId = {};
  var panels = [];

  links.forEach( function ( link ) {
    var id = link.getAttribute( 'href' ).slice( 1 );
    var panel = id ? document.getElementById( id ) : null;
    if ( ! panel ) {
      return;
    }
    byId[ id ] = link;
    panels.push( panel );
  } );

  if ( ! panels.length ) {
    return;
  }

  function activate( id ) {
    links.forEach( function ( link ) {
      link.classList.remove( 'is-active' );
      link.removeAttribute( 'aria-current' );
    } );
    if ( byId[ id ] ) {
      byId[ id ].classList.add( 'is-active' );
      // The class is the visible state; aria-current is the same fact for a
      // screen reader, which cannot see a background colour.
      byId[ id ].setAttribute( 'aria-current', 'true' );
    }
  }

  // Clicking a link should light it up immediately. Waiting for the smooth
  // scroll to settle reads as an unresponsive control.
  nav.addEventListener( 'click', function ( event ) {
    var link = event.target.closest( 'a[href^="#"]' );
    if ( link && nav.contains( link ) ) {
      activate( link.getAttribute( 'href' ).slice( 1 ) );
    }
  } );

  if ( ! ( 'IntersectionObserver' in window ) ) {
    // No observer: the hash, or the first section, and leave it there. A
    // stale-but-plausible highlight beats none.
    activate( ( window.location.hash || '' ).slice( 1 ) || panels[ 0 ].id );
    return;
  }

  var visible = {};

  var observer = new IntersectionObserver( function ( entries ) {
    entries.forEach( function ( entry ) {
      visible[ entry.target.id ] = entry.isIntersecting;
    } );

    // Document order, so "top-most on screen" is just the first match.
    for ( var i = 0; i < panels.length; i++ ) {
      if ( visible[ panels[ i ].id ] ) {
        activate( panels[ i ].id );
        return;
      }
    }
  }, {
    // Discount the admin bar and the sticky nav at the top, and ignore the
    // bottom two-thirds so a tall panel scrolling into view does not steal
    // the highlight from the one being read.
    rootMargin: '-80px 0px -66% 0px',
  } );

  panels.forEach( function ( panel ) {
    observer.observe( panel );
  } );

  activate( ( window.location.hash || '' ).slice( 1 ) || panels[ 0 ].id );
} )();
