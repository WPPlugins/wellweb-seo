<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

include_once __DIR__ . "/functions.php";

add_action( 'admin_init', 'wellweb_seoheaders_meta_init' );
function wellweb_seoheaders_meta_init(){
  $isOn = (bool) get_option( 'wellweb-seo-toggle', true );

  add_action( 'admin_enqueue_scripts', 'wellweb_seoheaders_admin_styles' );

  if( !$isOn ) return;
}

function wellweb_seoheaders_admin_styles(){
  // One stylesheet, one handle. admin.css / main.css / pseo-admin.css were
  // four sheets with four handles and no declared dependencies, so the
  // cascade order was whatever each screen happened to enqueue — which is
  // why the same control could look different on two screens. They are
  // folded into wpds.css now; see the banners in that file.
  wellweb_seo_enqueue_wpds();
} // wellweb_seoheaders_admin_styles




include "metabox-headers.php";
include "metabox-redirect.php";

