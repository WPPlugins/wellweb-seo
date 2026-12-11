<?php
/**
 * Shop policies for Product schema: what shipping costs and how returns work.
 *
 * Google's merchant listings accept a product without them and say so on every
 * offer ("Missing field shippingDetails", "Missing field hasMerchantReturnPolicy").
 * WooCommerce cannot answer either: its shipping is zones, methods and often a
 * carrier's live rate, and it has no notion of a return policy at all. So these
 * are asked for once, in Settings, and written onto every offer.
 *
 * Nothing is printed for a part that has not been filled in. A shipping rate
 * nobody entered is not zero, and a return policy nobody chose is not "none".
 *
 * @package WellWeb_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
  exit;
}

if ( ! defined( 'WELLWEB_SEO_SHOP_GROUP' ) ) {
  define( 'WELLWEB_SEO_SHOP_GROUP', 'wellweb-seo-shop-settings' );
}

/**
 * The saved shop policies, every key present.
 *
 * @return array
 */
function wellweb_seo_shop_settings() {
  $saved = get_option( 'wellweb-seo-shop', array() );

  return array_merge( array(
    'ship_country'  => '',
    'ship_rate'     => '',
    'handling_min'  => '',
    'handling_max'  => '',
    'transit_min'   => '',
    'transit_max'   => '',
    'return_policy' => '',
    'return_days'   => '',
    'return_country' => '',
    'return_method' => 'mail',
    'return_fees'   => 'customer',
    'return_fee_amount' => '',
  ), is_array( $saved ) ? $saved : array() );
}

/**
 * Sanitize the shop policies: each field by what it is.
 *
 * @param mixed $value
 * @return array
 */
function wellweb_seo_sanitize_shop_settings( $value ) {
  $value = is_array( $value ) ? $value : array();
  $clean = array();

  $country = function ( $v ) {
    $v = strtoupper( preg_replace( '/[^A-Za-z]/', '', is_scalar( $v ) ? (string) $v : '' ) );
    return strlen( $v ) === 2 ? $v : '';
  };
  $days = function ( $v ) {
    $v = is_scalar( $v ) ? trim( (string) $v ) : '';
    return ( $v === '' || ! ctype_digit( $v ) ) ? '' : (string) min( 365, (int) $v );
  };
  $money = function ( $v ) {
    $v = is_scalar( $v ) ? str_replace( ',', '.', trim( (string) $v ) ) : '';
    return ( $v !== '' && is_numeric( $v ) && (float) $v >= 0 ) ? number_format( (float) $v, 2, '.', '' ) : '';
  };
  $one_of = function ( $v, $allowed, $default ) {
    $v = is_scalar( $v ) ? (string) $v : '';
    return in_array( $v, $allowed, true ) ? $v : $default;
  };

  $clean['ship_country']   = $country( $value['ship_country'] ?? '' );
  $clean['ship_rate']      = $money( $value['ship_rate'] ?? '' );
  $clean['return_country'] = $country( $value['return_country'] ?? '' );
  foreach ( array( 'handling_min', 'handling_max', 'transit_min', 'transit_max', 'return_days' ) as $key ) {
    $clean[ $key ] = $days( $value[ $key ] ?? '' );
  }
  // A range entered backwards is still a range.
  foreach ( array( 'handling', 'transit' ) as $range ) {
    $min = $clean[ $range . '_min' ];
    $max = $clean[ $range . '_max' ];
    if ( $min !== '' && $max !== '' && (int) $min > (int) $max ) {
      $clean[ $range . '_min' ] = $max;
      $clean[ $range . '_max' ] = $min;
    }
  }

  $clean['return_policy']     = $one_of( $value['return_policy'] ?? '', array( '', 'window', 'none' ), '' );
  $clean['return_method']     = $one_of( $value['return_method'] ?? '', array( 'mail', 'store' ), 'mail' );
  $clean['return_fees']       = $one_of( $value['return_fees'] ?? '', array( 'free', 'customer', 'fixed' ), 'customer' );
  $clean['return_fee_amount'] = $money( $value['return_fee_amount'] ?? '' );

  return $clean;
}

/**
 * The offer fields the saved policies stand for, in schema.org's vocabulary.
 *
 * @param string $currency The shop's currency code.
 * @return array Zero, one or both of `shippingDetails` and `hasMerchantReturnPolicy`.
 */
function wellweb_seo_shop_offer_policies( $currency ) {
  $s   = wellweb_seo_shop_settings();
  $out = array();

  // Shipping needs a destination and a rate. "0.00" is a rate — free shipping.
  if ( $s['ship_country'] !== '' && $s['ship_rate'] !== '' ) {
    $shipping = array(
      '@type'               => 'OfferShippingDetails',
      'shippingRate'        => array( '@type' => 'MonetaryAmount', 'value' => $s['ship_rate'], 'currency' => $currency ),
      'shippingDestination' => array( '@type' => 'DefinedRegion', 'addressCountry' => $s['ship_country'] ),
    );

    $time = array();
    foreach ( array( 'handling' => 'handlingTime', 'transit' => 'transitTime' ) as $key => $property ) {
      $min = $s[ $key . '_min' ];
      $max = $s[ $key . '_max' ];
      if ( $min === '' && $max === '' ) {
        continue;
      }
      $time[ $property ] = array(
        '@type'    => 'QuantitativeValue',
        'minValue' => (int) ( $min !== '' ? $min : $max ),
        'maxValue' => (int) ( $max !== '' ? $max : $min ),
        'unitCode' => 'DAY',
      );
    }
    if ( $time ) {
      $shipping['deliveryTime'] = array( '@type' => 'ShippingDeliveryTime' ) + $time;
    }

    $out['shippingDetails'] = $shipping;
  }

  if ( $s['return_country'] !== '' && $s['return_policy'] === 'none' ) {
    $out['hasMerchantReturnPolicy'] = array(
      '@type'                => 'MerchantReturnPolicy',
      'applicableCountry'    => $s['return_country'],
      'returnPolicyCategory' => 'https://schema.org/MerchantReturnNotPermitted',
    );
  } elseif ( $s['return_country'] !== '' && $s['return_policy'] === 'window' && (int) $s['return_days'] > 0 ) {
    $policy = array(
      '@type'                => 'MerchantReturnPolicy',
      'applicableCountry'    => $s['return_country'],
      'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
      'merchantReturnDays'   => (int) $s['return_days'],
      'returnMethod'         => $s['return_method'] === 'store' ? 'https://schema.org/ReturnInStore' : 'https://schema.org/ReturnByMail',
    );
    if ( $s['return_fees'] === 'free' ) {
      $policy['returnFees'] = 'https://schema.org/FreeReturn';
    } elseif ( $s['return_fees'] === 'fixed' && $s['return_fee_amount'] !== '' ) {
      $policy['returnFees']              = 'https://schema.org/ReturnShippingFees';
      $policy['returnShippingFeesAmount'] = array( '@type' => 'MonetaryAmount', 'value' => $s['return_fee_amount'], 'currency' => $currency );
    } else {
      $policy['returnFees'] = 'https://schema.org/ReturnFeesCustomerResponsibility';
    }
    $out['hasMerchantReturnPolicy'] = $policy;
  }

  return $out;
}

add_action( 'admin_init', 'wellweb_seo_shop_register_settings' );
function wellweb_seo_shop_register_settings() {
  register_setting( WELLWEB_SEO_SHOP_GROUP, 'wellweb-seo-shop', array(
    'type'              => 'array',
    'default'           => array(),
    'sanitize_callback' => 'wellweb_seo_sanitize_shop_settings',
  ) );
}

// The section exists only where there is a shop to describe.
add_filter( 'wellweb_seo_settings_sections', 'wellweb_seo_shop_settings_section' );
function wellweb_seo_shop_settings_section( $sections ) {
  if ( ! function_exists( 'wellweb_seo_commerce_available' ) || ! wellweb_seo_commerce_available() ) {
    return $sections;
  }

  $shop = array(
    's-shop' => array(
      'label'  => __( 'Shop', 'wellweb-seo' ),
      'intro'  => __( 'What shipping costs and how returns work. Google shows these with your products; leave a part empty and nothing is said about it.', 'wellweb-seo' ),
      'render' => 'wellweb_seo_shop_render_section',
    ),
  );

  // After Brand and Titles, before Google — or last, if those are not there.
  $out   = array();
  $added = false;
  foreach ( (array) $sections as $id => $section ) {
    if ( $id === 's-google' ) {
      $out  += $shop;
      $added = true;
    }
    $out[ $id ] = $section;
  }

  return $added ? $out : $out + $shop;
}

function wellweb_seo_shop_render_section() {
  if ( ! current_user_can( 'manage_options' ) ) {
    return;
  }

  $s        = wellweb_seo_shop_settings();
  $base     = function_exists( 'wc_get_base_location' ) ? (array) wc_get_base_location() : array();
  $base     = isset( $base['country'] ) ? (string) $base['country'] : '';
  $currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
  $number   = function ( $key, $label, $value, $max = 365 ) {
    printf(
      '<label class="screen-reader-text" for="wellweb-seo-shop-%1$s">%2$s</label><input type="number" min="0" max="%4$d" step="1" id="wellweb-seo-shop-%1$s" name="wellweb-seo-shop[%1$s]" class="wpds-input" style="width:90px" value="%3$s" placeholder="%2$s" />',
      esc_attr( $key ), esc_attr( $label ), esc_attr( $value ), (int) $max
    );
  };
  ?>
  <form method="post" action="options.php">
    <?php settings_fields( WELLWEB_SEO_SHOP_GROUP ); ?>

    <div class="wpds-card">
      <div class="wpds-card__head">
        <div class="wpds-card__title"><?php esc_html_e( 'Shipping', 'wellweb-seo' ); ?></div>
        <div class="wpds-card__sub"><?php esc_html_e( 'One rate for one country. If your rates are worked out at checkout, enter the most a customer pays for standard shipping, or leave this empty.', 'wellweb-seo' ); ?></div>
      </div>
      <div class="wpds-card__body">
        <div class="wpds-row">
          <div class="wpds-row__label">
            <label for="wellweb-seo-shop-ship_country"><?php esc_html_e( 'Ships to', 'wellweb-seo' ); ?></label>
            <span class="wpds-hint"><?php esc_html_e( 'Two-letter country code, for example US.', 'wellweb-seo' ); ?></span>
          </div>
          <div class="wpds-row__field">
            <input type="text" maxlength="2" id="wellweb-seo-shop-ship_country" name="wellweb-seo-shop[ship_country]" class="wpds-input" style="width:90px"
                   value="<?php echo esc_attr( $s['ship_country'] ); ?>" placeholder="<?php echo esc_attr( $base ); ?>" />
          </div>
        </div>
        <div class="wpds-row">
          <div class="wpds-row__label">
            <label for="wellweb-seo-shop-ship_rate"><?php esc_html_e( 'Shipping rate', 'wellweb-seo' ); ?></label>
            <span class="wpds-hint"><?php
              /* translators: %s: currency code, for example USD. */
              printf( esc_html__( 'In %s. Enter 0 for free shipping.', 'wellweb-seo' ), esc_html( $currency ) );
            ?></span>
          </div>
          <div class="wpds-row__field">
            <input type="text" inputmode="decimal" id="wellweb-seo-shop-ship_rate" name="wellweb-seo-shop[ship_rate]" class="wpds-input" style="width:120px"
                   value="<?php echo esc_attr( $s['ship_rate'] ); ?>" />
          </div>
        </div>
        <div class="wpds-row">
          <div class="wpds-row__label">
            <?php esc_html_e( 'Days to prepare an order', 'wellweb-seo' ); ?>
            <span class="wpds-hint"><?php esc_html_e( 'From and to, in business days.', 'wellweb-seo' ); ?></span>
          </div>
          <div class="wpds-row__field">
            <?php $number( 'handling_min', __( 'From', 'wellweb-seo' ), $s['handling_min'] ); ?>
            &ndash;
            <?php $number( 'handling_max', __( 'To', 'wellweb-seo' ), $s['handling_max'] ); ?>
          </div>
        </div>
        <div class="wpds-row">
          <div class="wpds-row__label">
            <?php esc_html_e( 'Days in transit', 'wellweb-seo' ); ?>
            <span class="wpds-hint"><?php esc_html_e( 'From and to, in business days.', 'wellweb-seo' ); ?></span>
          </div>
          <div class="wpds-row__field">
            <?php $number( 'transit_min', __( 'From', 'wellweb-seo' ), $s['transit_min'] ); ?>
            &ndash;
            <?php $number( 'transit_max', __( 'To', 'wellweb-seo' ), $s['transit_max'] ); ?>
          </div>
        </div>
      </div>
    </div>

    <div class="wpds-card">
      <div class="wpds-card__head">
        <div class="wpds-card__title"><?php esc_html_e( 'Returns', 'wellweb-seo' ); ?></div>
        <div class="wpds-card__sub"><?php esc_html_e( 'The policy on your returns page, in the terms Google understands.', 'wellweb-seo' ); ?></div>
      </div>
      <div class="wpds-card__body">
        <div class="wpds-row">
          <div class="wpds-row__label"><label for="wellweb-seo-shop-return_policy"><?php esc_html_e( 'Return policy', 'wellweb-seo' ); ?></label></div>
          <div class="wpds-row__field">
            <select id="wellweb-seo-shop-return_policy" name="wellweb-seo-shop[return_policy]" class="wpds-select">
              <option value="" <?php selected( $s['return_policy'], '' ); ?>><?php esc_html_e( 'Say nothing', 'wellweb-seo' ); ?></option>
              <option value="window" <?php selected( $s['return_policy'], 'window' ); ?>><?php esc_html_e( 'Returns accepted within a number of days', 'wellweb-seo' ); ?></option>
              <option value="none" <?php selected( $s['return_policy'], 'none' ); ?>><?php esc_html_e( 'No returns', 'wellweb-seo' ); ?></option>
            </select>
          </div>
        </div>
        <div class="wpds-row">
          <div class="wpds-row__label">
            <label for="wellweb-seo-shop-return_country"><?php esc_html_e( 'Applies in', 'wellweb-seo' ); ?></label>
            <span class="wpds-hint"><?php esc_html_e( 'Two-letter country code, for example US.', 'wellweb-seo' ); ?></span>
          </div>
          <div class="wpds-row__field">
            <input type="text" maxlength="2" id="wellweb-seo-shop-return_country" name="wellweb-seo-shop[return_country]" class="wpds-input" style="width:90px"
                   value="<?php echo esc_attr( $s['return_country'] ); ?>" placeholder="<?php echo esc_attr( $base ); ?>" />
          </div>
        </div>
        <div class="wpds-row">
          <div class="wpds-row__label"><?php esc_html_e( 'Days to return', 'wellweb-seo' ); ?></div>
          <div class="wpds-row__field"><?php $number( 'return_days', __( 'Days', 'wellweb-seo' ), $s['return_days'] ); ?></div>
        </div>
        <div class="wpds-row">
          <div class="wpds-row__label"><label for="wellweb-seo-shop-return_method"><?php esc_html_e( 'How items come back', 'wellweb-seo' ); ?></label></div>
          <div class="wpds-row__field">
            <select id="wellweb-seo-shop-return_method" name="wellweb-seo-shop[return_method]" class="wpds-select">
              <option value="mail" <?php selected( $s['return_method'], 'mail' ); ?>><?php esc_html_e( 'By mail', 'wellweb-seo' ); ?></option>
              <option value="store" <?php selected( $s['return_method'], 'store' ); ?>><?php esc_html_e( 'In store', 'wellweb-seo' ); ?></option>
            </select>
          </div>
        </div>
        <div class="wpds-row">
          <div class="wpds-row__label">
            <label for="wellweb-seo-shop-return_fees"><?php esc_html_e( 'Return shipping', 'wellweb-seo' ); ?></label>
            <span class="wpds-hint"><?php esc_html_e( 'The amount is used only with a fixed fee.', 'wellweb-seo' ); ?></span>
          </div>
          <div class="wpds-row__field">
            <select id="wellweb-seo-shop-return_fees" name="wellweb-seo-shop[return_fees]" class="wpds-select">
              <option value="customer" <?php selected( $s['return_fees'], 'customer' ); ?>><?php esc_html_e( 'The customer pays', 'wellweb-seo' ); ?></option>
              <option value="free" <?php selected( $s['return_fees'], 'free' ); ?>><?php esc_html_e( 'Free', 'wellweb-seo' ); ?></option>
              <option value="fixed" <?php selected( $s['return_fees'], 'fixed' ); ?>><?php esc_html_e( 'A fixed fee', 'wellweb-seo' ); ?></option>
            </select>
            <label class="screen-reader-text" for="wellweb-seo-shop-return_fee_amount"><?php esc_html_e( 'Fixed return fee', 'wellweb-seo' ); ?></label>
            <input type="text" inputmode="decimal" id="wellweb-seo-shop-return_fee_amount" name="wellweb-seo-shop[return_fee_amount]" class="wpds-input" style="width:120px"
                   value="<?php echo esc_attr( $s['return_fee_amount'] ); ?>" placeholder="<?php echo esc_attr( $currency ); ?>" />
          </div>
        </div>
      </div>
    </div>

    <?php submit_button(); ?>
  </form>
  <?php
}
