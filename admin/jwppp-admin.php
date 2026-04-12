<?php
/**
 * Plugin options page
 *
 * @author ilGhera
 * @package jw-player-7-for-wp/admin
 * @since 2.1.0
 */

/**
 * Register plugin scripts and style
 */
function jwppp_register_js_menu() {
	wp_register_script( 'jwppp-admin', plugin_dir_url( __DIR__ ) . 'js/jwppp-admin.js', array( 'jquery' ), JWPPP_VERSION, true );
	wp_enqueue_style( 'jwppp-admin-style', plugin_dir_url( __DIR__ ) . 'css/jwppp-admin-style.css', array(), JWPPP_VERSION );
}
add_action( 'admin_init', 'jwppp_register_js_menu' );


/**
 * Menu's script
 */
function jwppp_js_menu() {
	wp_enqueue_script( 'jwppp-admin' );
}
add_action( 'admin_menu', 'jwppp_js_menu' );


/**
 * Enqueue different scripts
 */
function jwppp_enqueue_scripts() {

	if ( is_admin() ) {

		/*ColorPicker*/
		wp_enqueue_style( 'wp-color-picker' );
		wp_enqueue_script( 'wp-color-picker', null, array( 'jquery' ), JWPPP_VERSION, true );
		wp_enqueue_script( 'jwppp-single-video', plugin_dir_url( __DIR__ ) . 'js/jwppp-single-video.js', array(), JWPPP_VERSION, false );

		/*Select contents from the JWP Dashboard*/
		wp_enqueue_script( 'jwppp-select', plugin_dir_url( __DIR__ ) . 'js/jwppp-select.js', array( 'jquery' ), JWPPP_VERSION, false );
		wp_localize_script(
			'jwppp-select',
			'jwpppSelect',
			array(
				'pluginUrl' => plugin_dir_url( __DIR__ ),
			)
		);

		$admin_page = get_current_screen();
		if ( 'toplevel_page_jw-player-for-wp' === $admin_page->base ) {

			/*tzCheckBox*/
			wp_enqueue_style( 'tzcheckbox-style', JWPPP_URI . 'js/tzCheckbox/jquery.tzCheckbox/jquery.tzCheckbox.css', array(), JWPPP_VERSION );
			wp_enqueue_script( 'tzcheckbox', JWPPP_URI . 'js/tzCheckbox/jquery.tzCheckbox/jquery.tzCheckbox.js', array( 'jquery' ), JWPPP_VERSION, false );
			wp_enqueue_script( 'tzcheckbox-script', JWPPP_URI . 'js/tzCheckbox/js/script.js', array( 'jquery' ), JWPPP_VERSION, false );

			$jwplayer   = sanitize_text_field( get_option( 'jwppp-library' ) );
			$nonce_skin = wp_create_nonce( 'jwppp-nonce-skin' );

			/*Load the script only with the local jwplayer.js file*/
			if ( $jwplayer ) {

				if ( 0 === substr_compare( $jwplayer, 'jwplayer.js', strlen( $jwplayer ) - strlen( 'jwplayer.js' ), strlen( 'jwplayer.js' ) ) ) {

					/*Ajax - Check the player version for skin customization*/
					wp_enqueue_script( 'jwppp-skin-customization', plugin_dir_url( __DIR__ ) . 'js/jwppp-skin-customization.js', array( 'jquery' ), JWPPP_VERSION, false );

					wp_localize_script(
						'jwppp-skin-customization',
						'jwpppSkin',
						array(
							'player' => $jwplayer,
							'nonce'  => $nonce_skin,
						)
					);
				}
			}

			/*Ajax - Update the options page on player library change*/
			wp_enqueue_script( 'jwppp-player-check', plugin_dir_url( __DIR__ ) . 'js/jwppp-player-check.js', array( 'jquery' ), JWPPP_VERSION, false );

			$nonce_player_check = wp_create_nonce( 'jwppp-nonce-player-check' );

			wp_localize_script(
				'jwppp-player-check',
				'jwpppPlayerCheck',
				array(
					'nonce' => $nonce_player_check,
				)
			);
		}
	}
}
add_action( 'admin_enqueue_scripts', 'jwppp_enqueue_scripts' );


/**
 * ColorPicker color validation
 *
 * @param  string $value the color choosed by the user.
 *
 * @return bool
 */
function jwppp_check_color( $value ) {
	if ( preg_match( '/^#[a-f0-9]{6}$/i', $value ) || '' === $value ) {
		return true;
	}
	return false;
}


/**
 * Register menu page
 */
function jwppp_add_menu() {
	$jwppp_page = add_menu_page( 'JW Player for WordPress', 'JW Player', 'manage_options', 'jw-player-for-wp', 'jwppp_options', 'dashicons-format-video' );

	add_action( 'admin_print_scripts-' . $jwppp_page, 'jwppp_js_menu' );

	return $jwppp_page;
}
add_action( 'admin_menu', 'jwppp_add_menu' );


/**
 * Callback - Skin customization by player version
 *
 * @return void
 */
function skin_customization_by_version_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		exit;
	}
	if ( isset( $_POST['hidden-nonce-skin'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-skin'] ) ), 'jwppp-nonce-skin' ) ) {
		$version = isset( $_POST['version'] ) ? sanitize_text_field( wp_unslash( $_POST['version'] ) ) : '';
		if ( $version ) {
			if ( $version < 8 ) {
				include JWPPP_ADMIN . 'skin/jwppp-admin-skin-7.php';
				update_option( 'jwppp-player-version', 7 );
			} else {
				include JWPPP_ADMIN . 'skin/jwppp-admin-skin-8.php';
				update_option( 'jwppp-player-version', 8 );
			}
		}
	}
	exit;
}
add_action( 'wp_ajax_skin-customization', 'skin_customization_by_version_callback' );


/**
 * Check for caption style
 */
function jwppp_caption_style() {
	$options = array(
		'jwppp-subtitles-color',
		'jwppp-subtitles-font-size',
		'jwppp-subtitles-font-family',
		'jwppp-subtitles-opacity',
		'jwppp-subtitles-back-color',
		'jwppp-subtitles-back-opacity',
	);
	foreach ( $options as $option ) {
		if ( get_option( $option ) ) {
			return true;
		}
	}
	return false;
}


/**
 * Check if the player comes from jwp dashboard
 *
 * @param  string $player a given player to check.
 *
 * @return boolean
 */
function is_dashboard_player( $player = null ) {

	$jwplayer = $player ? $player : get_option( 'jwppp-library' );
	$output   = false;

	if ( $jwplayer ) {
		if ( strpos( $jwplayer, 'jwplatform.com' ) !== false || strpos( $jwplayer, 'cdn.jwplayer.com' ) !== false ) {
			$output = true;
		}
	}

	return $output;
}


/**
 * Callback - Update options page
 * Save the new player into db
 *
 * @return void
 */
function jwppp_player_check_callback() {
	if ( ! current_user_can( 'manage_options' ) ) {
		exit;
	}
	if ( isset( $_POST['hidden-nonce-player-check'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-player-check'] ) ), 'jwppp-nonce-player-check' ) ) {
		$player = isset( $_POST['player'] ) ? sanitize_text_field( wp_unslash( $_POST['player'] ) ) : '';
		if ( $player ) {
			update_option( 'jwppp-library', $player );
			echo 'done';
		}
	}
	exit;
}
add_action( 'wp_ajax_player_check', 'jwppp_player_check_callback' );


/**
 * Single ads tag used in ajax callback function
 *
 * @param  int    $n   the video number.
 * @param  string $tag the ads tag.
 *
 * @return mixed  the html element with url and label
 */
function jwppp_ads_tag( $n, $tag = '' ) {

	$ad_url   = isset( $tag['url'] ) ? $tag['url'] : $tag;
	$ad_label = isset( $tag['label'] ) ? sanitize_text_field( $tag['label'] ) : '';
	?>

	<li>
		<input 
		type="text" 
		class="regular-text" 
		id="jwppp-ads-tag" 
		name="jwppp-ads-tag-<?php echo esc_attr( $n ); ?>" 
		placeholder="<?php echo esc_attr_e( 'Add the url of your XML file.', 'jwppp' ); ?>" 
		value="<?php echo esc_attr( wp_strip_all_tags( $ad_url ) ); ?>" />

		<input type="text" 
		id="jwppp-ads-tag-label" 
		name="jwppp-ads-tag-label<?php echo esc_attr( $n ); ?>" 
		placeholder="<?php echo esc_attr_e( 'Add a label for this tag', 'jwppp' ); ?>" 
		value="<?php echo esc_attr( $ad_label ); ?>" />

		<?php if ( 1 === $n ) { ?>
			<div class="add-tag-container">
				<img class="add-tag" src="<?php echo esc_url( plugin_dir_url( __DIR__ ) ); ?>images/add-tag.png">
				<img class="add-tag-hover" src="<?php echo esc_url( plugin_dir_url( __DIR__ ) ); ?>images/add-tag-hover.png">
			</div>
		<?php } else { ?>
			<div class="remove-tag-container">
				<img class="remove-tag" src="<?php echo esc_url( plugin_dir_url( __DIR__ ) ); ?>images/remove-tag.png">
				<img class="remove-tag-hover" src="<?php echo esc_url( plugin_dir_url( __DIR__ ) ); ?>images/remove-tag-hover.png">
			</div>
		<?php } ?>
	</li>

	<?php
}


/**
 * Callback - add a new ads tag
 */
function jwppp_ads_tag_callback() {

	if ( ! current_user_can( 'manage_options' ) ) {
		exit;
	}

	if ( isset( $_POST['hidden-nonce-add-tag'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-add-tag'] ) ), 'jwppp-nonce-add-tag' ) ) {
		$n = isset( $_POST['number'] ) ? sanitize_text_field( wp_unslash( $_POST['number'] ) ) : '';
		if ( $n ) {
			jwppp_ads_tag( $n );
		}
	}

	exit;
}
add_action( 'wp_ajax_add_ads_tag', 'jwppp_ads_tag_callback' );


/**
 * Save the ads var in the db
 */
function jwppp_ads_var_callback() {

	$tag   = isset( $_POST['tag'] ) ? sanitize_text_field( wp_unslash( $_POST['tag'] ) ) : '';
	$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';

	if ( $tag && current_user_can( 'manage_options' ) && wp_verify_nonce( $nonce, 'jwppp-tag' ) ) {
		update_option( 'jwppp-ads-var', $tag );
	}

	exit;
}
add_action( 'wp_ajax_ads-var', 'jwppp_ads_var_callback' );
add_action( 'wp_ajax_nopriv_ads-var', 'jwppp_ads_var_callback' );


/**
 * Escapes a string for JavaScript output, specifically for URLs used in string literals.
 * This function preserves ampersands (&) and custom placeholders (e.g., {{...}})
 * while safely escaping characters that would break the JavaScript string syntax.
 * It handles single quotes ('), double quotes ("), and backslashes (\).
 *
 * @param string $string The input string to be escaped.
 *
 * @return string The escaped string, safe for inclusion in JavaScript string literals.
 */
function jwppp_escape_js_url_tag( $string ) {
    /**
     * Escape characters that would break the JavaScript string literal.
     * Ampersands ('&'), curly braces ('{', '}'), and other URL-specific characters
     * are left as is, as they are valid within a JS string and are necessary for the URL.
     */
    $escaped_string = str_replace(
        array( '\\', "'", '"' ), /* Characters to escape */
        array( '\\\\', "\\'", '\\"' ), /* How they should be escaped in JS */
        $string
    );

    /**
     * Note: Forward slashes ('/') are generally escaped by esc_js() but are
     * not strictly necessary for security within a string literal unless
     * they are part of a closing HTML script tag (e.g., '</script>').
     * For URLs, escaping them can sometimes cause issues with external SDKs
     * that expect literal slashes, so we explicitly do not escape them here.
     */

    return $escaped_string;
}

/**
 * The list of JW Player as partners
 *
 * @return array
 */
function jwppp_ad_partners() {

	$partners = array(
		'MediaGrid',
		'IndexExchange',
		'Rubicon',
		'PubMatic',
		'AppNexus',
		'Verizon',
		'SpotX',
		'MediaNet',
		'DistrictM',
		'SynacorMedia',
		'Unruly',
		'OpenX',
		'Sonobi',
		'EMX',
	);

	return $partners;

}


/**
 * Callback - add a new ad partner
 *
 * @return void
 */
function jwppp_ad_partner_callback() {

	if ( ! current_user_can( 'manage_options' ) ) {
		exit;
	}

	if ( isset( $_POST['hidden-nonce-add-partner'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-add-partner'] ) ), 'jwppp-nonce-add-partner' ) ) {
		$n             = isset( $_POST['number'] ) ? sanitize_text_field( wp_unslash( $_POST['number'] ) ) : '';
		$used_partners = isset( $_POST['used-partners'] ) ? sanitize_text_field( wp_unslash( $_POST['used-partners'] ) ) : '';
		$used_partners = explode( ',', $used_partners );

		if ( $n ) {
			jwppp_ad_partner( $n, false, null, $used_partners );
		}
	}

	exit;
}
add_action( 'wp_ajax_add_ad_partner', 'jwppp_ad_partner_callback' );


/**
 * The single ad partner added in the bidding options
 *
 * @param int   $i       the element number.
 * @param mixed $hide    hiddend if ads are disabled.
 * @param array $data    the ad partners data.
 * @param array $exclude the ad partners to exclude.
 *
 * @return void
 */
function jwppp_ad_partner( $i, $hide, $data = array(), $exclude = array() ) {

	/*Get the partners list*/
	$partners = jwppp_ad_partners();

	if ( is_array( $exclude ) && ! empty( $exclude ) ) {

		$partners = array_diff( $partners, $exclude );

	}

	$ad_partner   = isset( $data['name'] ) ? $data['name'] : null;
	$channel_id   = isset( $data['id'] ) ? $data['id'] : null;
	$del_domain   = isset( $data['delDomain'] ) ? $data['delDomain'] : null;
	$site_id      = isset( $data['siteId'] ) ? $data['siteId'] : null;
	$zone_id      = isset( $data['zoneId'] ) ? $data['zoneId'] : null;
	$inv_code     = isset( $data['invCode'] ) ? $data['invCode'] : null;
	$member_id    = isset( $data['member'] ) ? $data['member'] : null;
	$publisher_id = isset( $data['publisherId'] ) ? $data['publisherId'] : null;

	$allowed_tags = array(
		'u'      => array(),
		'strong' => array(),
		'a'      => array(
			'href'   => array(),
			'target' => array(),
		),
		'br'     => array(),
	);

	echo '<li class="single-partner-' . esc_attr( $i ) . ' single-partner" data-number="' . esc_attr( $i ) . '"' . esc_attr( $hide ) . '>';
	echo '<select id="jwppp-ad-partner-' . esc_attr( $i ) . '" class="jwppp-ad-partner" name="jwppp-ad-partner-' . esc_attr( $i ) . '">';
	echo '<option>' . esc_html__( 'Select an ad partner', 'jwppp' ) . '</option>';

	foreach ( $partners as $partner ) {

		echo '<option value="' . esc_attr( $partner ) . '"' . ( $ad_partner === $partner ? ' selected="selected"' : null ) . '>' . esc_html( $partner ) . '</option>';

	}

	echo '</select>';
	echo '<p class="description">' . wp_kses( __( 'The Ad partner', 'jwppp' ), $allowed_tags ) . '</p>';

	echo '<input type="text" class="regular-text" id="jwppp-channel-id-' . esc_attr( $i ) . '" name="jwppp-channel-id-' . esc_attr( $i ) . '" placeholder="' . esc_attr( __( 'Add a Channel ID', 'jwppp' ) ) . '" value="' . esc_attr( $channel_id ) . '" />';
	echo '<p class="description">' . wp_kses( __( 'Identifier issued by the bidding partner that represents a segment of a publisher\'s inventory', 'jwppp' ), $allowed_tags ) . '</p>';

	echo '<div class="ads-options bidding del-domain-' . esc_attr( $i ) . '">';
	echo '<input type="text" class="regular-text" id="jwppp-del-domain-' . esc_attr( $i ) . '" name="jwppp-del-domain-' . esc_attr( $i ) . '" placeholder="' . esc_attr( __( 'Delivery domain', 'jwppp' ) ) . '" value="' . esc_attr( $del_domain ) . '" />';
	echo '<p class="description">' . wp_kses( __( 'The delivey domain provided by OpenX', 'jwppp' ), $allowed_tags ) . '</p>';
	echo '</div>';

	echo '<div class="ads-options bidding site-id-' . esc_attr( $i ) . '">';
	echo '<input type="text" class="regular-text" id="jwppp-site-id-' . esc_attr( $i ) . '" name="jwppp-site-id-' . esc_attr( $i ) . '" placeholder="' . esc_attr( __( 'Site ID', 'jwppp' ) ) . '" value="' . esc_attr( $site_id ) . '" />';
	echo '<p class="description">' . wp_kses( __( 'The site id required by Rubicon', 'jwppp' ), $allowed_tags ) . '</p>';
	echo '</div>';

	echo '<div class="ads-options bidding zone-id-' . esc_attr( $i ) . '">';
	echo '<input type="text" class="regular-text" id="jwppp-zone-id-' . esc_attr( $i ) . '" name="jwppp-zone-id-' . esc_attr( $i ) . '" placeholder="' . esc_attr( __( 'Zone ID', 'jwppp' ) ) . '" value="' . esc_attr( $zone_id ) . '" />';
	echo '<p class="description">' . wp_kses( __( 'The zone id required by Rubicon', 'jwppp' ), $allowed_tags ) . '</p>';
	echo '</div>';

	echo '<div class="ads-options bidding inv-code-' . esc_attr( $i ) . '">';
	echo '<input type="text" class="regular-text" id="jwppp-inv-code-' . esc_attr( $i ) . '" name="jwppp-inv-code-' . esc_attr( $i ) . '" placeholder="' . esc_attr( __( 'Inventory code', 'jwppp' ) ) . '" value="' . esc_attr( $inv_code ) . '" />';
	echo '<p class="description">' . wp_kses( __( 'The inventory code required by AppNexus', 'jwppp' ), $allowed_tags ) . '</p>';
	echo '</div>';

	echo '<div class="ads-options bidding member-id-' . esc_attr( $i ) . '">';
	echo '<input type="text" class="regular-text" id="jwppp-member-id-' . esc_attr( $i ) . '" name="jwppp-member-id-' . esc_attr( $i ) . '" placeholder="' . esc_attr( __( 'Member id', 'jwppp' ) ) . '" value="' . esc_attr( $member_id ) . '" />';
	echo '<p class="description">' . wp_kses( __( 'The member id required by AppNexus', 'jwppp' ), $allowed_tags ) . '</p>';
	echo '</div>';

	echo '<div class="ads-options bidding publisher-id-' . esc_attr( $i ) . '">';
	echo '<input type="text" class="regular-text" id="jwppp-publisher-id-' . esc_attr( $i ) . '" name="jwppp-publisher-id-' . esc_attr( $i ) . '" placeholder="' . esc_attr( __( 'Publisher id', 'jwppp' ) ) . '" value="' . esc_attr( $publisher_id ) . '" />';
	echo '<p class="description">' . wp_kses( __( 'The publisher id required by AppNexus', 'jwppp' ), $allowed_tags ) . '</p>';
	echo '</div>';

	if ( 1 === $i ) {
		echo '<div class="add-tag-container">';
		echo '<img class="add-tag" src="' . esc_url( plugin_dir_url( __DIR__ ) ) . 'images/add-tag.png">';
		echo '<img class="add-tag-hover partner" src="' . esc_url( plugin_dir_url( __DIR__ ) ) . 'images/add-tag-hover.png">';
		echo '</div>';
	} else {
		echo '<div class="remove-tag-container">';
		echo '<img class="remove-tag" src="' . esc_url( plugin_dir_url( __DIR__ ) ) . 'images/remove-tag.png">';
		echo '<img class="remove-tag-hover partner" src="' . esc_url( plugin_dir_url( __DIR__ ) ) . 'images/remove-tag-hover.png">';
		echo '</div>';
	}

	echo '</li>';
}


/**
 * Plugin options page
 */
function jwppp_options() {

	/*Verify if the user can access*/
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html( __( 'It looks like you do not have sufficient permissions to view this page.', 'jwppp' ) ) );
	}

	/*Is it a dashboard player?*/
	$dashboard_player = is_dashboard_player();

	/*Start page template*/
	echo '<div class="wrap">';
	echo '<div class="wrap-left" style="float:left; width:70%;">';

	echo '<div id="jwppp-description">';
		echo '<h1 class="jwppp main">' . esc_html( __( 'JW Player for WordPress', 'jwppp' ) ) . '</h1>';
	echo '</div>';

	?>

	<!-- Tabs menu: the options are based on which kind of player the publisher is using -->
	<h2 id="jwppp-admin-menu" class="nav-tab-wrapper">
		<a href="#" data-link="jwppp-settings" class="nav-tab nav-tab-active" onclick="return false;"><?php esc_html_e( 'Settings', 'jwppp' ); ?></a>
		<?php if ( ! $dashboard_player ) { ?>
			<a href="#" data-link="jwppp-skin" class="nav-tab" onclick="return false;"><?php esc_html_e( 'Skin', 'jwppp' ); ?></a>
			<a href="#" data-link="jwppp-subtitles" class="nav-tab" onclick="return false;"><?php esc_html_e( 'Subtitles', 'jwppp' ); ?></a>
			<a href="#" data-link="jwppp-social" class="nav-tab" onclick="return false;"><?php esc_html_e( 'Sharing', 'jwppp' ); ?></a>    
			<a href="#" data-link="jwppp-related" class="nav-tab" onclick="return false;"><?php esc_html_e( 'Related posts', 'jwppp' ); ?></a>
		<?php } else { ?>
			<a href="#" data-link="jwppp-playlist-carousel" class="nav-tab" onclick="return false;"><?php esc_html_e( 'Playlist carousel', 'jwppp' ); ?></a>    
			<a href="#" data-link="jwppp-security" class="nav-tab" onclick="return false;"><?php esc_html_e( 'Security', 'jwppp' ); ?></a>    
		<?php } ?>		         
		<a href="#" data-link="jwppp-ads" class="nav-tab" onclick="return false;"><?php esc_html_e( 'Ads', 'jwppp' ); ?></a>
	</h2>

	<div name="jwppp-settings" id="jwppp-settings" class="jwppp-admin" style="display: block;">

		<?php
		echo '<form id="jwppp-options" class="jwppp-settings-form" method="post" action="">';
		echo '<table class="form-table">';

		/*JW Player library url*/
		$library = sanitize_text_field( get_option( 'jwppp-library' ) );
		if ( isset( $_POST['jwppp-library'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
			$library = sanitize_text_field( wp_unslash( $_POST['jwppp-library'] ) );
			update_option( 'jwppp-library', $library );
		}

		/*Style*/
		echo '<style>';
		echo '.question-mark {position:relative; float:right; top:2px; right:3rem;}';
		echo '</style>';

		echo '<tr>';
		echo '<th scope="row">' . esc_html( __( 'Player library URL', 'jwppp' ) );
		echo '<a href="https://www.ilghera.com/documentation/setup-the-player/" title="More informations" target="_blank"><img class="question-mark" src="' . esc_url( plugin_dir_url( __DIR__ ) ) . 'images/question-mark.png" /></a></th>';
		echo '<td>';
		echo '<input type="text" class="regular-text" id="jwppp-library" name="jwppp-library" placeholder="https://content.jwplatform.com/libraries/jREFGDT.js" value="' . esc_url( $library ) . '" />';
		echo '<p class="description">' . esc_html( __( 'Cloud-hosted or self-hosted player library URL', 'jwppp' ) ) . '</p>';
		echo '</td>';
		echo '</tr>';

		if ( ! $dashboard_player ) {

			/**
			 * For self-hosted player
			 * JW Player licence key
			 */
			$licence = sanitize_text_field( get_option( 'jwppp-licence' ) );
			if ( isset( $_POST['jwppp-licence'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$licence = sanitize_text_field( wp_unslash( $_POST['jwppp-licence'] ) );
				update_option( 'jwppp-licence', $licence );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'JWP License Key', 'jwppp' ) );
			echo '<a href="https://www.ilghera.com/support/topic/jw-player-self-hosted-setup/" title="More informations" target="_blank"><img class="question-mark" src="' . esc_url( plugin_dir_url( __DIR__ ) ) . 'images/question-mark.png" /></a></th>';
			echo '<td>';
			echo '<input type="text" class="regular-text" id="jwppp-licence" name="jwppp-licence" placeholder="Only for self-hosted players" value="' . esc_attr( $licence ) . '" />';
			echo '<p class="description">' . esc_html( __( 'For Self hosted player, add your JW Player license key.', 'jwppp' ) ) . '</p>';
			echo '</td>';
			echo '</tr>';

		} else {

			/**
			 * For cloud player
			 * Api credentials
			 */
			$api_key = sanitize_text_field( get_option( 'jwppp-api-key' ) );
			if ( isset( $_POST['jwppp-api-key'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$api_key = sanitize_text_field( wp_unslash( $_POST['jwppp-api-key'] ) );
				update_option( 'jwppp-api-key', $api_key );
			}
			$api_secret_v2 = sanitize_text_field( get_option( 'jwppp-api-secret-v2' ) );
			if ( isset( $_POST['jwppp-api-secret-v2'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$api_secret_v2 = sanitize_text_field( wp_unslash( $_POST['jwppp-api-secret-v2'] ) );
				update_option( 'jwppp-api-secret-v2', $api_secret_v2 );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'API v2 Credentials', 'jwppp' ) );
			echo '<a href="https://developer.jwplayer.com/jwplayer/reference/building-a-request#site-id" title="Get your Site ID" target="_blank"><img class="question-mark" src="' . esc_url( plugin_dir_url( __DIR__ ) ) . 'images/question-mark.png" /></a>';
			echo '<a href="https://developer.jwplayer.com/jwplayer/reference/api-v2-authentication" title="Get your API v2 Secret" target="_blank"><img class="question-mark second" src="' . esc_url( plugin_dir_url( __DIR__ ) ) . 'images/question-mark.png" /></a></th>';
			echo '<td>';
			echo '<input type="text" class="regular-text" id="jwppp-api-key" name="jwppp-api-key" placeholder="' . esc_attr( __( 'Add your Site ID', 'jwppp' ) ) . '" value="' . esc_attr( $api_key ) . '" /><br>';
			echo '<p></p>';
			echo '<input type="text" class="regular-text" id="jwppp-api-secret-v2" name="jwppp-api-secret-v2" placeholder="' . esc_attr( __( 'Add your API Secret', 'jwppp' ) ) . '" value="' . esc_attr( $api_secret_v2 ) . '" />';
			echo '<p class="description">' . esc_html( __( 'Site ID and API Secret', 'jwppp' ) ) . '</p>';

			/*Api class instance*/
			$api = new JWPPP_Dashboard_Api();

			/*Credentials validation*/
			if ( ! $api->args_check() ) {
				echo '<span class="jwppp-alert api">' . esc_html__( 'Invalid API Credentials', 'jwppp' ) . '</span>';
			}
				echo '</td>';
				echo '</tr>';
		}

			/*Post types selection*/
			$jwppp_get_types = get_post_types( array( 'public' => true ) );
			$exclude         = array( 'attachment', 'nav_menu_item' );

			echo '<tr class="jwppp-types-row">';
			echo '<th scope="row">' . esc_html( __( 'Post types', 'jwppp' ) ) . '</th>';
			echo '<td>';

		foreach ( $jwppp_get_types as $type ) {

			if ( ! in_array( $type, $exclude, true ) ) {

				$var_type = sanitize_text_field( get_option( 'jwppp-type-' . $type ) );

				if ( isset( $_POST['done'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {

					$var_type = isset( $_POST[ $type ] ) ? sanitize_text_field( wp_unslash( $_POST[ $type ] ) ) : 0;
					update_option( 'jwppp-type-' . $type, $var_type );

				}
				echo '<input type="checkbox" name="' . esc_attr( $type ) . '" id="' . esc_attr( $type ) . '" value="1"';
				echo ( 1 === intval( $var_type ) ) ? 'checked="checked"' : '';
				echo ' /><span class="jwppp-type">' . esc_html( ucfirst( $type ) ) . '</span><br>';
			}
		}

			echo '<p class="description">' . esc_html( __( 'Content types that use video', 'jwppp' ) ) . '<br>';
			echo '</td>';
			echo '</tr>';

			/*Player position*/
			$position = sanitize_text_field( get_option( 'jwppp-position' ) );
		if ( isset( $_POST['position'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
			$position = sanitize_text_field( wp_unslash( $_POST['position'] ) );
			update_option( 'jwppp-position', $position );
		}

			echo '<th scope="row">' . esc_html( __( 'Video Player position', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<select id="position" name="position" />';
			echo '<option id="before-content"  name="before-content" value="before-content"';
			echo ( 'before-content' === $position ) ? ' selected="selected"' : '';
			echo ' />' . esc_html( __( 'Before the content', 'jwppp' ) );
			echo '<option id="after-content"  name="after-content" value="after-content"';
			echo ( 'after-content' === $position ) ? ' selected="selected"' : '';
			echo ' />' . esc_html( __( 'After the content', 'jwppp' ) );
			echo '<option id="custom"  name="custom" value="custom"';
			echo ( 'custom' === $position ) ? ' selected="selected"' : '';
			echo ' />' . esc_html( __( 'Custom', 'jwppp' ) );
			echo '</select>';
			echo '<p class="description">';
			echo wp_kses(
				__( 'Position of the video embed. Custom position requires use of shortcode <b>[jwp-video]</b> provided by the plugin.', 'jwppp' ),
				array(
					'b' => array(),
				)
			);
			echo '</p>';
			echo '</td>';
			echo '</tr>';

			/*Video post-image as post thumbnail*/
			$poster_image_as_thumb = sanitize_text_field( get_option( 'jwppp-poster-image-as-thumb' ) );
		if ( isset( $_POST['done'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
			$poster_image_as_thumb = isset( $_POST['poster-image-as-thumb'] ) ? sanitize_text_field( wp_unslash( $_POST['poster-image-as-thumb'] ) ) : 0;
			update_option( 'jwppp-poster-image-as-thumb', $poster_image_as_thumb );
		}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'Auto thumbnail', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<input type="checkbox" id="poster-image-as-thumb" name="poster-image-as-thumb" value="1"';
			echo ( 1 === intval( $poster_image_as_thumb ) ) ? ' checked="checked"' : '';
			echo ' />';
			echo '<p class="description">' . esc_html( __( 'Use video poster image as post thumbnail.', 'jwppp' ) ) . '</p>';
			echo '<td>';
			echo '</tr>';

		if ( ! $dashboard_player ) {

			/*Poster image*/
			$poster_image = sanitize_text_field( get_option( 'jwppp-poster-image' ) );
			if ( isset( $_POST['poster-image'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$poster_image = sanitize_text_field( wp_unslash( $_POST['poster-image'] ) );
				update_option( 'jwppp-poster-image', $poster_image );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'Default poster image', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<input type="text" class="regular-text" id="poster-image" name="poster-image" value="' . esc_url( $poster_image ) . '" />';
			echo '<p class="description">' . esc_html( __( 'Default poster image URL.', 'jwppp' ) ) . '</p>';
			echo '<td>';
			echo '</tr>';

			/*Post thumbnail as poster image*/
			$thumbnail = sanitize_text_field( get_option( 'jwppp-post-thumbnail' ) );
			if ( isset( $_POST['done'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$thumbnail = isset( $_POST['post-thumbnail'] ) ? sanitize_text_field( wp_unslash( $_POST['post-thumbnail'] ) ) : 0;
				update_option( 'jwppp-post-thumbnail', $thumbnail );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'Post thumbnail', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<input type="checkbox" id="post-thumbnail" name="post-thumbnail" ';
			echo ( 1 === intval( $thumbnail ) ) ? ' checked="checked"' : '';
			echo 'value="1" />' . esc_html( __( 'Use the post thumbnail', 'jwppp' ) );
			echo '<p class="description">' . esc_html( __( 'Use post thumbnail as poster image.', 'jwppp' ) ) . '</p>';
			echo '<td>';
			echo '</tr>';

			/*The message shown to the user before the player is been embed*/
			$jwppp_text = sanitize_text_field( get_option( 'jwppp-text' ) );
			if ( isset( $_POST['jwppp-text'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_text = sanitize_text_field( wp_unslash( $_POST['jwppp-text'] ) );
				update_option( 'jwppp-text', $jwppp_text );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'Video Loading Message', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<textarea cols="40" rows="2" id="jwppp-text" name="jwppp-text" placeholder="' . esc_attr( __( 'Loading the player...', 'jwppp' ) ) . '">' . esc_html( $jwppp_text ) . '</textarea>';
			echo '<p class="description">' . esc_html( __( 'Video loading message.', 'jwppp' ) ) . '<br>';
			echo '</td>';
			echo '</tr>';

			/*Fixed dimensions or responsive?*/
			$jwppp_method_dimensions = sanitize_text_field( get_option( 'jwppp-method-dimensions' ) );
			if ( isset( $_POST['jwppp-method-dimensions'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_method_dimensions = sanitize_text_field( wp_unslash( $_POST['jwppp-method-dimensions'] ) );
				update_option( 'jwppp-method-dimensions', $jwppp_method_dimensions );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'Player Embed Type', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<select id="jwppp-method-dimensions" name="jwppp-method-dimensions" />';
			echo '<option name="fixed" id="fixed" value="fixed" ';
			echo ( 'fixed' === $jwppp_method_dimensions ) ? 'selected="selected"' : '';
			echo '>' . esc_html( __( 'Fixed', 'jwppp' ) ) . '</option>';
			echo '<option name="responsive" id="responsive" value="responsive"';
			echo ( 'responsive' === $jwppp_method_dimensions ) ? 'selected="selected"' : '';
			echo '>' . esc_html( __( 'Responsive', 'jwppp' ) ) . '</option>';
			echo '</select>';
			echo '<p class="description">' . esc_html( __( 'Player embed type.', 'jwppp' ) ) . '<br>';
			echo '</td>';
			echo '</tr>';

			/*Player fixed width*/
			$jwppp_player_width = sanitize_text_field( get_option( 'jwppp-player-width' ) );
			if ( isset( $_POST['jwppp-player-width'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_player_width = sanitize_text_field( wp_unslash( $_POST['jwppp-player-width'] ) );
				update_option( 'jwppp-player-width', $jwppp_player_width );
			}

			/*Player fixed height*/
			$jwppp_player_height = sanitize_text_field( get_option( 'jwppp-player-height' ) );
			if ( isset( $_POST['jwppp-player-height'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_player_height = sanitize_text_field( wp_unslash( $_POST['jwppp-player-height'] ) );
				update_option( 'jwppp-player-height', $jwppp_player_height );
			}

			echo '<tr class="more-fixed">';
			echo '<th scope="row">' . esc_html( __( 'Fixed measures', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<input type="number" min="1" step="1" class="small-text" id="jwppp-player-width" name="jwppp-player-width" value="';
			echo ( $jwppp_player_width ) ? esc_attr( wp_unslash( $jwppp_player_width ) ) : '640';
			echo '" />';
			echo ' x ';
			echo '<input type="number" min="1" step="1" class="small-text" id="jwppp-player-height" name="jwppp-player-height" value="';
			echo ( $jwppp_player_height ) ? esc_attr( wp_unslash( $jwppp_player_height ) ) : '360';
			echo '" />';
			echo '<p class="description"></p>';
			echo '</td>';
			echo '</tr>';

			/*Player %*/
			$jwppp_responsive_width = sanitize_text_field( get_option( 'jwppp-responsive-width' ) );
			if ( isset( $_POST['jwppp-responsive-width'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_responsive_width = sanitize_text_field( wp_unslash( $_POST['jwppp-responsive-width'] ) );
				update_option( 'jwppp-responsive-width', $jwppp_responsive_width );
			}

			echo '<tr class="more-responsive">';
			echo '<th scope="row">' . esc_html( __( 'Player width', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<input type="number" min="10" step="5" class="small-text" id="jwppp-responsive-width" name="jwppp-responsive-width" value="';
			echo ( $jwppp_responsive_width ) ? esc_attr( wp_unslash( $jwppp_responsive_width ) ) : '100';
			echo '" /> %';
			echo '<p class="description">' . esc_html( __( 'Player width', 'jwppp' ) ) . '</p>';
			echo '</td>';
			echo '</tr>';

			/*Player aspect ratio*/
			$jwppp_aspectratio = sanitize_text_field( get_option( 'jwppp-aspectratio' ) );
			if ( isset( $_POST['jwppp-aspectratio'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_aspectratio = sanitize_text_field( wp_unslash( $_POST['jwppp-aspectratio'] ) );
				update_option( 'jwppp-aspectratio', $jwppp_aspectratio );
			}

			echo '<tr class="more-responsive">';
			echo '<th scope="row">' . esc_html( __( 'Player Aspect Ratio', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<select id="jwppp-aspectratio" name="jwppp-aspectratio" class="small-text" />';
			echo '<option name="16:10" value="16:10"';
			echo ( '16:10' === $jwppp_aspectratio ) ? ' selected="selected"' : '';
			echo '>16:10</option>';
			echo '<option name="16:9" value="16:9"';
			echo ( '16:9' === $jwppp_aspectratio ) ? ' selected="selected"' : '';
			echo '>16:9</option>';
			echo '<option name="4:3" value="4:3"';
			echo ( '4:3' === $jwppp_aspectratio ) ? ' selected="selected"' : '';
			echo '>4:3</option>';
			echo '</select>';
			echo '<p class="description">' . esc_html( __( 'Player aspect ratio', 'jwppp' ) ) . '</p>';
			echo '</td>';
			echo '</tr>';

			/*Logo*/
			$jwppp_logo = sanitize_text_field( get_option( 'jwppp-logo' ) );
			if ( isset( $_POST['jwppp-logo'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_logo = sanitize_text_field( wp_unslash( $_POST['jwppp-logo'] ) );
				update_option( 'jwppp-logo', $jwppp_logo );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'Logo Image', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<input type="text" class="regular-text" id="jwppp-logo" name="jwppp-logo" ';
			echo 'placeholder="' . esc_attr( __( 'Image url', 'jwppp' ) ) . '" value="' . esc_attr( $jwppp_logo ) . '" />';
			echo '<p class="description">' . esc_html( __( 'Custom logo image URL.', 'jwppp' ) ) . '<br>';
			echo '</td>';
			echo '</tr>';

			/*Logo position*/
			$jwppp_logo_vertical = sanitize_text_field( get_option( 'jwppp-logo-vertical' ) );
			if ( isset( $_POST['jwppp-logo-vertical'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_logo_vertical = sanitize_text_field( wp_unslash( $_POST['jwppp-logo-vertical'] ) );
				update_option( 'jwppp-logo-vertical', $jwppp_logo_vertical );
			}
			$jwppp_logo_horizontal = sanitize_text_field( get_option( 'jwppp-logo-horizontal' ) );
			if ( isset( $_POST['jwppp-logo-horizontal'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_logo_horizontal = sanitize_text_field( wp_unslash( $_POST['jwppp-logo-horizontal'] ) );
				update_option( 'jwppp-logo-horizontal', $jwppp_logo_horizontal );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'Logo Position', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<select id="jwppp-logo-vertical" name="jwppp-logo-vertical" />';
			echo '<option id="top" name="top" value="top"';
			echo ( 'top' === $jwppp_logo_vertical ) ? ' selected="selected"' : '';
			echo '>Top</option>';
			echo '<option id="bottom" name="bottom" value="bottom"';
			echo ( 'bottom' === $jwppp_logo_vertical ) ? ' selected="selected"' : '';
			echo '>Bottom</option>';
			echo '</select>';
			echo '<select style="margin-left: 0.5rem;" id="jwppp-logo-horizontal" name="jwppp-logo-horizontal" />';
			echo '<option id="right" name="right" value="right"';
			echo ( 'right' === $jwppp_logo_horizontal ) ? ' selected="selected"' : '';
			echo '>Right</option>';
			echo '<option id="left" name="left" value="left"';
			echo ( 'left' === $jwppp_logo_horizontal ) ? ' selected="selected"' : '';
			echo '>Left</option>';
			echo '</select>';
			echo '<p class="description">' . esc_html( __( 'Logo position.', 'jwppp' ) ) . '</p>';
			echo '</td>';
			echo '</tr>';

			/*Logo link*/
			$jwppp_logo_link = sanitize_text_field( get_option( 'jwppp-logo-link' ) );
			if ( isset( $_POST['jwppp-logo-link'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_logo_link = sanitize_text_field( wp_unslash( $_POST['jwppp-logo-link'] ) );
				update_option( 'jwppp-logo-link', $jwppp_logo_link );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'Logo Link', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<input type="text" class="regular-text" id="jwppp-logo-link" name="jwppp-logo-link" ';
			echo 'placeholder="' . esc_attr( __( 'Link url', 'jwppp' ) ) . '" value="' . esc_attr( $jwppp_logo_link ) . '" />';
			echo '<p class="description">' . esc_html( __( 'Logo click-through URL.', 'jwppp' ) ) . '<br>';
			echo '</td>';
			echo '</tr>';

			/*Next up*/
			$jwppp_next_up = sanitize_text_field( get_option( 'jwppp-next-up' ) );
			if ( isset( $_POST['jwppp-next-up'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_next_up = sanitize_text_field( wp_unslash( $_POST['jwppp-next-up'] ) );
				update_option( 'jwppp-next-up', $jwppp_next_up );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'User Prompt', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<input type="text" class="regular-text" id="jwppp-next-up" name="jwppp-next-up" ';
			echo 'placeholder="' . esc_attr( __( 'Next Up', 'jwppp' ) ) . '" value="' . esc_attr( $jwppp_next_up ) . '" />';
			echo '<p class="description">' . esc_html( __( 'Text for user prompt', 'jwppp' ) ) . '</p>';
			echo '</td>';
			echo '</tr>';

			/*Playlist tooltip*/
			$jwppp_playlist_tooltip = sanitize_text_field( get_option( 'jwppp-playlist-tooltip' ) );
			if ( isset( $_POST['jwppp-playlist-tooltip'], $_POST['hidden-nonce-options'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-options'] ) ), 'jwppp-nonce-options' ) ) {
				$jwppp_playlist_tooltip = sanitize_text_field( wp_unslash( $_POST['jwppp-playlist-tooltip'] ) );
				update_option( 'jwppp-playlist-tooltip', $jwppp_playlist_tooltip );
			}

			echo '<tr>';
			echo '<th scope="row">' . esc_html( __( 'Playlist Tooltip', 'jwppp' ) ) . '</th>';
			echo '<td>';
			echo '<input type="text" class="regular-text" id="jwppp-playlist-tooltip" name="jwppp-playlist-tooltip" ';
			echo 'placeholder="' . esc_attr( __( 'Playlist', 'jwppp' ) ) . '" value="' . esc_attr( $jwppp_playlist_tooltip ) . '" />';
			echo '<p class="description">' . esc_html( __( 'Text for playlist tooltip.', 'jwppp' ) ) . '</p>';
			echo '</td>';
			echo '</tr>';

		}

			echo '</table>';

			echo '<input type="hidden" name="done" value="1" />';

			/*Add nonce to the form*/
			wp_nonce_field( 'jwppp-nonce-options', 'hidden-nonce-options' );

			echo '<input type="submit" class="button button-primary" value="' . esc_attr( __( 'Save changes ', 'jwppp' ) ) . '" />';
			echo '</form>';
		?>
	</div>

	<?php
	/*Skin customization based on the player in use*/
	if ( get_option( 'jwppp-player-version' ) === '7' ) {

		require JWPPP_ADMIN . 'skin/jwppp-admin-skin-7-options.php';

	} elseif ( get_option( 'jwppp-player-version' ) === '8' ) {

		require JWPPP_ADMIN . 'skin/jwppp-admin-skin-8-options.php';

	}
	?>

	<div name="jwppp-skin" id="jwppp-skin" class="jwppp-admin" style="display: none;">
		<div class="jwppp-alert"><?php esc_html_e( 'Skin customization options depends from the JW Player version in use. Please add first the Player library URL.', 'jwppp' ); ?></div>		
	</div>

	<?php include JWPPP_ADMIN . 'jwppp-admin-subtitles.php'; ?>

	<?php include JWPPP_ADMIN . 'jwppp-admin-sharing.php'; ?>

	<?php include JWPPP_ADMIN . 'jwppp-admin-ads.php'; ?>

	<?php include JWPPP_ADMIN . 'jwppp-admin-related-posts.php'; ?>

	<?php include JWPPP_ADMIN . 'jwppp-admin-playlist-carousel.php'; ?>

	<?php include JWPPP_ADMIN . 'jwppp-admin-security.php'; ?>

	</div><!-- wrap-left -->
	<div class="wrap-right" style="float:left; width:30%; text-align:center; padding-top:3rem;">
		<!-- Banners here -->
	</div>
	<div class="clear"></div>

</div>

	<?php

}
