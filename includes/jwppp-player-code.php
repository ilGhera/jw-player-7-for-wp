<?php
/**
 * Player code helpers and the player code block
 * @author ilGhera
 * @package jw-player-7-for-wp/includes
 * @since 2.1.0
 */

/**
 * Set or read the explicit data of the video being rendered by the block
 *
 * @param array|null|false $context array to set it, null to reset it, false to read it.
 *
 * @return array|null
 */
function jwppp_player_context( $context = false ) {

	static $current = null;

	if ( false !== $context ) {
		$current = $context;
	}

	return $current;

}


/**
 * Read a video meta from the post or, rendering the block, from its explicit data
 *
 * @param int    $post_id the post id.
 * @param string $key     the meta key.
 * @param bool   $single  same as get_post_meta().
 *
 * @return mixed
 */
function jwppp_player_meta( $post_id, $key, $single = false ) {

	$context = jwppp_player_context();

	if ( is_array( $context ) ) {

		$meta = isset( $context['meta'] ) && is_array( $context['meta'] ) ? $context['meta'] : array();

		if ( array_key_exists( $key, $meta ) ) {
			return $single ? $meta[ $key ] : array( $meta[ $key ] );
		}

		return $single ? '' : array();

	}

	return get_post_meta( $post_id, $key, $single );

}


/**
 * Tell if what is being rendered ends up in the page
 * Excerpts and the head are rendered to be thrown away. Before the head only the block themes render what is printed later: the template is built first
 *
 * @return bool
 */
function jwppp_player_output_is_kept() {

	if ( doing_filter( 'get_the_excerpt' ) || doing_action( 'wp_head' ) ) {
		return false;
	}

	if ( did_action( 'wp_head' ) ) {
		return true;
	}

	return did_action( 'template_redirect' ) && function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

}


/**
 * Keep track of the library printed last in the page
 * A library replaces the previous one: a player has to find its own when it is set up, so a library is skipped only if it is the last one printed
 *
 * @param string $player_id the player id.
 *
 * @return bool true if the library has to be printed
 */
function jwppp_player_library_track( $player_id ) {

	static $last = null;

	if ( $last === $player_id ) {
		return false;
	}

	$last = $player_id;

	return true;

}


/**
 * Tell if the player library script has to be printed
 * Same for blocks, shortcodes and meta box: once per page for every library
 *
 * @param string $player_id the player id.
 *
 * @return bool
 */
function jwppp_player_library_needed( $player_id ) {

	/*In the content, blocks, meta box and shortcodes are not rendered in the order they appear: jwppp_player_libraries_once() cleans up at the end*/
	if ( doing_filter( 'the_content' ) || ! jwppp_player_output_is_kept() ) {
		return true;
	}

	return jwppp_player_library_track( $player_id );

}


/**
 * Print the library script of a player
 *
 * @param string $player_id the player id.
 *
 * @return void
 */
function jwppp_player_library_script( $player_id ) {

	if ( ! $player_id || ! jwppp_player_library_needed( $player_id ) ) {
		return;
	}

	if ( get_option( 'jwppp-secure-player-embeds' ) ) {
		$src = jwppp_get_signed_embed( $player_id );
	} else {
		$src = "https://content.jwplatform.com/libraries/$player_id.js";
	}

	echo '<script type="text/javascript" src="' . esc_url( $src ) . '" data-jwppp-library="' . esc_attr( $player_id ) . '"></script>';

}


/**
 * The content is the only place where the players are not rendered in the order they appear: the libraries repeated in a row are removed from the final HTML
 *
 * @param string $content the content.
 *
 * @return string
 */
function jwppp_player_libraries_once( $content ) {

	if ( ! is_string( $content ) || false === strpos( $content, 'data-jwppp-library' ) || ! jwppp_player_output_is_kept() ) {
		return $content;
	}

	/*The content of another post rendered inside this one is cleaned with it*/
	$filters = isset( $GLOBALS['wp_current_filter'] ) && is_array( $GLOBALS['wp_current_filter'] ) ? $GLOBALS['wp_current_filter'] : array();
	$passes  = array_count_values( $filters );

	if ( isset( $passes['the_content'] ) && $passes['the_content'] > 1 ) {
		return $content;
	}

	$cleaned = preg_replace_callback(
		'#<script type="text/javascript" src="[^"]*" data-jwppp-library="([A-Za-z0-9]+)"></script>#',
		function ( $match ) {
			return jwppp_player_library_track( $match[1] ) ? $match[0] : '';
		},
		$content
	);

	return null === $cleaned ? $content : $cleaned;

}
add_filter( 'the_content', 'jwppp_player_libraries_once', 99999 );


/**
 * A unique id for the player of the page: a video can be in the page twice, e.g. shortcode and meta box
 *
 * @param int $video the post id followed by the number of the video.
 *
 * @return string the same number the first time, then a suffix
 */
function jwppp_player_instance_id( $video ) {

	static $used = array();

	$video = intval( $video );

	/*What is thrown away (head, excerpts) must not take the id of the player that is printed later*/
	if ( ! jwppp_player_output_is_kept() ) {
		return (string) $video;
	}

	if ( ! isset( $used[ $video ] ) ) {
		$used[ $video ] = 1;

		return (string) $video;
	}

	$used[ $video ]++;

	return $video . '_' . $used[ $video ];

}


/**
 * Size of the players rendered by the block: the container sets the width, the aspect ratio is the one chosen in the block
 * The setup options win over the configuration of the cloud players
 *
 * @param string $ar the aspect ratio of the block.
 *
 * @return void
 */
function jwppp_player_block_dimensions( $ar ) {

	$ar = is_string( $ar ) && preg_match( '/^\d{1,3}:\d{1,3}$/', $ar ) ? $ar : '16:9';

	echo "width: \"100%\",\n";
	echo 'aspectratio: ' . wp_json_encode( $ar ) . ",\n";

}


/**
 * Player options set in the block, the cloud players don't get them from the post meta
 *
 * @param string $ar the aspect ratio of the block.
 *
 * @return void
 */
function jwppp_player_block_options( $ar = '16:9' ) {

	$context = jwppp_player_context();
	$options = is_array( $context ) && isset( $context['options'] ) && is_array( $context['options'] ) ? $context['options'] : array();

	if ( isset( $options['autostart'] ) && 'true' === $options['autostart'] ) {
		echo "autostart: true,\n";
	} elseif ( isset( $options['autostart'] ) && 'viewable' === $options['autostart'] ) {
		echo "autostart: \"viewable\",\n";
	}

	if ( ! empty( $options['mute'] ) ) {
		echo "mute: true,\n";
	}

	if ( ! empty( $options['repeat'] ) ) {
		echo "repeat: true,\n";
	}

	jwppp_player_block_dimensions( $ar );

}


/**
 * The inline style of the player container, to reserve its space before the player loads
 * @param  string $ar     the aspect ratio of the single video
 * @param  string $width  the width of the single video
 * @param  string $height the height of the single video
 * @param  bool   $custom true if the dimensions are set by the plugin (self hosted player)
 * @param  bool   $block  true if the player is rendered by the block: its wrapper sets the width, the aspect ratio is the one of the block
 * @return string         the style attribute value
 */
function jwppp_get_container_style( $ar = '', $width = '', $height = '', $custom = false, $block = false ) {

	$ratio     = '16 / 9';
	$css_width = '100%';
	$max_width = '100%';

	if ( $block ) {

		if ( is_string( $ar ) && preg_match( '/^(\d{1,3}):(\d{1,3})$/', $ar, $matches ) && (int) $matches[1] > 0 && (int) $matches[2] > 0 ) {
			$ratio = (int) $matches[1] . ' / ' . (int) $matches[2];
		}
	} elseif ( $custom ) {

		/*Only plain numbers or px values are fixed measures: percentages and other units are not*/
		$width_num  = preg_match( '/^\d+(px)?$/', trim( (string) $width ) ) ? absint( $width ) : 0;
		$height_num = preg_match( '/^\d+(px)?$/', trim( (string) $height ) ) ? absint( $height ) : 0;

		if ( ! $width_num || ! $height_num ) {

			$width_num  = 0;
			$height_num = 0;

			/*Mirror the dimensions used by jwppp_sh_player_option(): an empty saved value means the 640x360 default*/
			if ( 'fixed' === sanitize_text_field( get_option( 'jwppp-method-dimensions' ) ) ) {
				$width_num  = absint( get_option( 'jwppp-player-width' ) );
				$height_num = absint( get_option( 'jwppp-player-height' ) );

				if ( ! $width_num || ! $height_num ) {
					$width_num  = 640;
					$height_num = 360;
				}
			}
		}

		if ( $width_num && $height_num ) {

			$ratio     = $width_num . ' / ' . $height_num;
			$max_width = $width_num . 'px';

		} else {

			$responsive_width = absint( get_option( 'jwppp-responsive-width' ) );
			if ( $responsive_width && $responsive_width < 100 ) {
				$css_width = $responsive_width . '%';
			}

			$ar_value = $ar ? $ar : sanitize_text_field( get_option( 'jwppp-aspectratio' ) );
			if ( preg_match( '/^\s*(\d+(?:\.\d+)?)\s*[:\/]\s*(\d+(?:\.\d+)?)\s*$/', (string) $ar_value, $matches ) && (float) $matches[1] > 0 && (float) $matches[2] > 0 ) {
				$ratio = $matches[1] . ' / ' . $matches[2];
			}
		}
	}

	return 'width:' . $css_width . ';max-width:' . $max_width . ';aspect-ratio:' . $ratio . ';';

}


/**
 * The player code block
 * @author ilGhera
 * @package jw-player-7-for-wp/includes
 * @since 2.1.0
 * @param  int    $p            the post id
 * @param  int    $n            the number of video
 * @param  string $ar           the aspect ratio
 * @param  int    $width        the with of the player
 * @param  int    $height       the height of the player
 * @param  int    $pl_autostart the autostart option for playlists
 * @param  int    $pl_mute      the mute option for playlists
 * @param  int    $pl_repeat    the repeat option for playlists
 * @param  array  $block_args   optional explicit data from the JW Player block, used instead of the post meta
 * @return string               the block of code
 */
function jwppp_player_code( $p, $n, $ar, $width, $height, $pl_autostart, $pl_mute, $pl_repeat, $block_args = null ) {

	/*Explicit data from the block, null for shortcodes and meta box*/
	$block_context = is_array( $block_args ) ? $block_args : null;
	jwppp_player_context( $block_context );

	/*Is it a dashboard player?*/
	$dashboard_player = is_dashboard_player();

	/*Default dashboard player informations*/
	if ( $dashboard_player ) {
		$get_library = get_option( 'jwppp-library' );
		if ( strpos( $get_library, 'jwplatform.com' ) !== false ) {
			$library_parts = explode( 'https://content.jwplatform.com/libraries/', $get_library );
		} else {
			$library_parts = explode( 'https://cdn.jwplayer.com/libraries/', $get_library );
		}
		$player_parts = explode( '.js', $library_parts[1] );
	}

	/*Ads var block*/
	$active_ads_var = sanitize_text_field( get_option( 'jwppp-active-ads-var' ) );
	if ( $active_ads_var ) {
		$ads_var_name = sanitize_text_field( get_option( 'jwppp-ads-var-name' ) );
		$ajaxurl = admin_url( 'admin-ajax.php' );
        $nonce = wp_create_nonce( 'jwppp-tag' ); 
		?>
		<script>
			jQuery(document).ready(function($){
				var ajaxurl = '<?php echo wp_json_encode( $ajaxurl, JSON_UNESCAPED_SLASHES ); ?>';
				var tag = null;

				if(typeof <?php echo trim( wp_json_encode( $ads_var_name ), '"' ); ?> !== 'undefined') {
					tag = <?php echo trim( wp_json_encode( $ads_var_name ), '"' ); ?>;
				}
				var data = {
					'action': 'ads-var',
                    'nonce': '<?php echo $nonce; ?>',
                    'tag': JSON.stringify( tag )
				}
				$.post(ajaxurl, data, function(response){
				})
			})
		</script>
		<?php
	}

	/*Get the id of post/ page*/
	if ( $p ) {
		$p_id = $p;
	} else {
		$p_id = get_the_ID();
	}

	/*Get the number of every single video*/
	$videos = explode( ',', $n );
	$jwppp_new_playlist = ( count( $videos ) > 1 ) ? true : false;

	foreach ( $videos as $number ) {

		/*Video url or media id*/
		$jwppp_video_url = jwppp_player_meta( $p_id, '_jwppp-video-url-' . $number, true );
		$contextual      = false !== strpos( $jwppp_video_url, '__CONTEXTUAL__' ) ? true : false;

		/*Is video self hosted?*/
		$sh_video = strrpos( $jwppp_video_url, 'http' ) === 0 ? true : false;

		/*Playlist carousel*/
		$jwppp_playlist_carousel = jwppp_player_meta( $p_id, '_jwppp-playlist-carousel-' . $number, true );
        $video_title             = jwppp_player_meta( $p_id, '_jwppp-video-title-' . $number, true );
        $video_description       = jwppp_player_meta( $p_id, '_jwppp-video-description-' . $number, true );

        /*Video image*/
        $video_image = jwppp_get_poster_image( $p_id, $jwppp_video_url );

        /*SEO items props*/
        $itemprop_title = $video_title ? $video_title : get_the_title( $p_id );
        $itemprop_image = $video_image ? $video_image : get_the_post_thumbnail_url( $p_id );

        $itemprop_description = null;

        if( $video_description ) {
            $itemprop_description = $video_description;
        } elseif( has_excerpt( $p_id ) ) {
            $itemprop_description = get_the_excerpt( $p_id );
        }

		if ( ! $dashboard_player || $sh_video ) {

			$jwppp_activate_media_type = jwppp_player_meta( $p_id, '_jwppp-activate-media-type-' . $number, true );
			$jwppp_media_type = jwppp_player_meta( $p_id, '_jwppp-media-type-' . $number, true );
			$jwppp_autoplay = jwppp_player_meta( $p_id, '_jwppp-autoplay-' . $number, true );
			$jwppp_mute = jwppp_player_meta( $p_id, '_jwppp-mute-' . $number, true );
			$jwppp_repeat = jwppp_player_meta( $p_id, '_jwppp-repeat-' . $number, true );

			/*Embed option*/
			$jwppp_embed_video = sanitize_text_field( get_option( 'jwppp-embed-video' ) );
			$jwppp_single_embed = jwppp_player_meta( $p_id, '_jwppp-single-embed-' . $number, true );
			if ( ! $jwppp_single_embed ) {
				$jwppp_single_embed = $jwppp_embed_video;
			}

			$jwppp_add_chapters = jwppp_player_meta( $p_id, '_jwppp-add-chapters-' . $number, true );
			$jwppp_chapters_subtitles = jwppp_player_meta( $p_id, '_jwppp-chapters-subtitles-' . $number, true );
			$jwppp_chapters_number = jwppp_player_meta( $p_id, '_jwppp-chapters-number-' . $number, true );
			$jwppp_subtitles_method = jwppp_player_meta( $p_id, '_jwppp-subtitles-method-' . $number, true );
			$jwppp_subtitles_load_default = jwppp_player_meta( $p_id, '_jwppp-subtitles-load-default-' . $number, true );
			$jwppp_subtitles_write_default = jwppp_player_meta( $p_id, '_jwppp-subtitles-write-default-' . $number, true );

		}
	}

	/*Check for playlist*/
	$file_info = pathinfo( $jwppp_video_url );
	$jwppp_playlist = false;
	if ( array_key_exists( 'extension', $file_info ) ) {
		if ( in_array( $file_info['extension'], array( 'xml', 'feed', 'php', 'rss' ), true ) ) {
			$jwppp_playlist = true;
		}
	}

	/*Specific video element defined by his number and the post id*/
	$this_video = $p_id . $number;

	if ( $dashboard_player && ! $sh_video && $jwppp_video_url ) {

		$instance_id = jwppp_player_instance_id( $this_video );

		/*Video*/
		$self_content  = strpos( $jwppp_video_url, 'http' );

		/*Choose player*/
		$choose_player = jwppp_player_meta( $p_id, '_jwppp-choose-player-' . $number, true ) ? jwppp_player_meta( $p_id, '_jwppp-choose-player-' . $number, true ) : $player_parts[0];

		/*Output the player*/
		echo "<div id='jwppp-video-box-" . $instance_id . "' class='jwppp-video-box' itemprop='video' itemscope itemtype='http://schema.org/VideoObject' data-video='" . esc_attr( $n ) . "' style=\"margin: 1rem 0;\">\n";

            /*Check if the security option is activated*/
            $security_urls = get_option( 'jwppp-secure-video-urls' );

            if ( is_array( $block_context ) ) {
                $is_cloud_playlist = ! empty( $block_context['is_playlist'] );
            } else {
                $is_cloud_playlist = is_cloud_playlist( $p_id, $n, $jwppp_video_url, $security_urls );
            }
            $content_url       = $is_cloud_playlist ? 'https://cdn.jwplayer.com/v2/playlists/' . $jwppp_video_url : 'https://cdn.jwplayer.com/v2/media/' . $jwppp_video_url;
            $video_duration    = get_duration_iso_format( jwppp_player_meta( $p_id, '_jwppp-video-duration-' . $number, true ) ); 

            echo $itemprop_title ? "<meta itemprop='name' content='" . esc_attr( $itemprop_title ) . "'/>\n" : null;
            echo $itemprop_description ? "<meta itemprop='description' content='" .  esc_attr( $itemprop_description ) . "'/>\n" : null;
            echo $video_duration ? "<meta itemprop='duration' content='" .  esc_attr( $video_duration ) . "'/>\n" : null;
            echo $itemprop_image ? "<meta itemprop='thumbnailUrl' content='" . esc_attr( $itemprop_image ) . "'/>\n" : null;
            echo "<meta itemprop='uploadDate' content='" .  esc_attr( get_the_date( 'c', $p_id ) ) . "'/>\n";
            echo "<meta itemprop='contentUrl' content='" . esc_attr( $content_url ) . "'/>\n";

			echo "<div id='jwppp-video-" . $instance_id . "' class='jwplayer' style='" . esc_attr( jwppp_get_container_style( $ar, $width, $height, false, is_array( $block_context ) ) ) . "'>";

				/*Loading the player text*/
				if ( get_option( 'jwppp-text' ) ) {
					echo esc_html( get_option( 'jwppp-text' ) );
				} else {
					echo esc_html( __( 'Loading the player...', 'jwppp' ) );
				}
			echo "</div>\n";

			/*Playlist carousel*/
			$jwppp_playlist_carousel ? jwppp_playlist_carousel( $instance_id ) : '';

			/*Player choose - library, once per page*/
			jwppp_player_library_script( $choose_player );

			echo "<script type='text/javascript'>\n";
				echo "var playerInstance_" . $instance_id . " = jwplayer( " . wp_json_encode( "jwppp-video-" . $instance_id ) . " );\n";
				echo "playerInstance_" . $instance_id . ".setup({\n";

				if ( $security_urls ) {

					echo "playlist: " . wp_json_encode( jwppp_get_signed_url( $jwppp_video_url, false, $contextual, $is_cloud_playlist ), JSON_UNESCAPED_SLASHES ) . ",\n";

				} else {

					if ( $contextual || $is_cloud_playlist ) {

                        echo "playlist: " . wp_json_encode( "https://cdn.jwplayer.com/v2/playlists/" . $jwppp_video_url, JSON_UNESCAPED_SLASHES ) . ",\n";

					} else {

                        echo "playlist: " . wp_json_encode( "https://cdn.jwplayer.com/v2/media/" . $jwppp_video_url, JSON_UNESCAPED_SLASHES ) . ",\n";

                    }

				}

				/*Options set in the block*/
				if ( is_array( $block_context ) ) {
					jwppp_player_block_options( $ar );
				}

				/*Ads block*/
				jwppp_ads_code_block( $p_id, $number );

				echo "})\n";
				echo 'playerInstance_' . $instance_id . ".on('ready', function(){ var c = document.getElementById(" . wp_json_encode( 'jwppp-video-' . $instance_id ) . "); if (c) { c.style.aspectRatio = ''; } });\n";

				if ( $jwppp_playlist_carousel ) {
					$carousel_style = sanitize_text_field( get_option( 'jwppp-playlist-carousel-style' ) );
					$playlist_id = $security_urls ? jwppp_get_signed_url( $jwppp_video_url, true, $contextual, true ) : $jwppp_video_url;

					/*Everything that is not a number goes into the script as a JSON string*/
					$js_flags = JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

					echo "var e = new XMLHttpRequest;\n";
					echo "e.onreadystatechange = function() { 4 === e.readyState && (e.status >= 200 && JSON.parse(e.responseText).widgets.forEach(function(e) { outPlayerWidget(e) })) }, e.open('GET', " . wp_json_encode( home_url() . '?jwp-carousel-config=1&playlist-id=', $js_flags ) . " + encodeURIComponent(" . wp_json_encode( $playlist_id, $js_flags ) . ") + '&player-id=" . rawurlencode( $instance_id ) . "&carousel-style=' + encodeURIComponent(" . wp_json_encode( $carousel_style, $js_flags ) . "), !0), e.send()\n";
				}
			echo '</script>';
		echo '</div>';

	} elseif ( $jwppp_video_url && $sh_video ) {

		$instance_id = jwppp_player_instance_id( $this_video );

		echo "<div id='jwppp-video-box-" . $instance_id . "' class='jwppp-video-box' itemprop='video' itemscope itemtype='http://schema.org/VideoObject' data-video='" . esc_attr( $n ) . "' style=\"margin: 1rem 0;\">\n";

            echo $itemprop_title ? "<meta itemprop='name' content='" . esc_attr( $itemprop_title ) . "'/>\n" : null;
            echo $itemprop_description ? "<meta itemprop='description' content='" .  esc_attr( $itemprop_description ) . "'/>\n" : null;
            echo $itemprop_image ? "<meta itemprop='thumbnailUrl' content='" . esc_attr( $itemprop_image ) . "'/>\n" : null;
            echo "<meta itemprop='uploadDate' content='" .  esc_attr( get_the_date( 'c', $p_id ) ) . "'/>\n";
            echo "<meta itemprop='contentUrl' content='" . esc_attr( $jwppp_video_url ) . "'/>\n";

			/*Player definition*/
			if ( $dashboard_player ) {
				/*Choose player*/
					$choose_player = jwppp_player_meta( $p_id, '_jwppp-choose-player-' . $number, true ) ? jwppp_player_meta( $p_id, '_jwppp-choose-player-' . $number, true ) : $player_parts[0];
			}

			echo "<div id='jwppp-video-" . $instance_id . "' class='jwplayer' style='" . esc_attr( jwppp_get_container_style( $ar, $width, $height, ! $dashboard_player, is_array( $block_context ) ) ) . "'>";

				/*Loading the player text*/
				if ( get_option( 'jwppp-text' ) ) {
					echo esc_html( get_option( 'jwppp-text' ) );
				} else {
					echo esc_html( __( 'Loading the player...', 'jwppp' ) );
				}

			echo "</div>\n";

			if ( $dashboard_player ) {

				/*Player choose - library, once per page*/
				jwppp_player_library_script( $choose_player );

			}

			echo "<script type='text/javascript'>\n";
				echo "var playerInstance_" . $instance_id . " = jwplayer(" . wp_json_encode( "jwppp-video-" . $instance_id ) . " );\n";
				echo 'playerInstance_' . $instance_id . ".setup({\n";
				if ( $jwppp_playlist ) {
					echo "playlist: " . wp_json_encode( jwppp_player_meta( $p_id, '_jwppp-video-url-' . $number, true ), JSON_UNESCAPED_SLASHES ) . ",\n";
				} else {
					if ( $jwppp_new_playlist ) {
						$n = 0;
						echo "playlist: [\n";
					}
					foreach ( $videos as $number ) {

						$jwppp_video_url = jwppp_player_meta( $p_id, '_jwppp-video-url-' . $number, true );
						$jwppp_sources_number = jwppp_player_meta( $p_id, '_jwppp-sources-number-' . $number );
						$jwppp_source_1 = jwppp_player_meta( $p_id, '_jwppp-' . $number . '-source-1-url', true );
						$video_image = jwppp_player_meta( $p_id, '_jwppp-video-image-' . $number, true );
						$video_title = jwppp_player_meta( $p_id, '_jwppp-video-title-' . $number, true );
						$video_description = jwppp_player_meta( $p_id, '_jwppp-video-description-' . $number, true );
						$jwppp_activate_media_type = jwppp_player_meta( $p_id, '_jwppp-activate-media-type-' . $number, true );
						$jwppp_media_type = jwppp_player_meta( $p_id, '_jwppp-media-type-' . $number, true );
						$jwppp_autoplay = jwppp_player_meta( $p_id, '_jwppp-autoplay-' . $number, true );
						$jwppp_mute = jwppp_player_meta( $p_id, '_jwppp-mute-' . $number, true );
						$jwppp_repeat = jwppp_player_meta( $p_id, '_jwppp-repeat-' . $number, true );
						$jwppp_single_embed = jwppp_player_meta( $p_id, '_jwppp-single-embed-' . $number, true );
						$jwppp_single_embed = $jwppp_single_embed ? $jwppp_single_embed : $jwppp_embed_video;
						$jwppp_add_chapters = jwppp_player_meta( $p_id, '_jwppp-add-chapters-' . $number, true );
						$jwppp_chapters_number = jwppp_player_meta( $p_id, '_jwppp-chapters-number-' . $number, true );
						$jwppp_chapters_subtitles = jwppp_player_meta( $p_id, '_jwppp-chapters-subtitles-' . $number, true );
						$jwppp_subtitles_method = jwppp_player_meta( $p_id, '_jwppp-subtitles-method-' . $number, true );
						$jwppp_subtitles_load_default = jwppp_player_meta( $p_id, '_jwppp-subtitles-load-default-' . $number, true );
						$jwppp_subtitles_write_default = jwppp_player_meta( $p_id, '_jwppp-subtitles-write-default-' . $number, true );

						/*Check for a yt video*/
						$youtube = jwppp_search_yt( $jwppp_video_url );
						$jwppp_embed_url = $youtube['embed-url'];
						$yt_video_image  = $youtube['video-image'];

						if ( $jwppp_new_playlist ) {
							echo "{\n";
						}

						/*Video sources*/
						if ( $jwppp_source_1 ) {
							echo "sources: [\n";
							echo "{\n";
						}

						echo "file: " . wp_json_encode( $jwppp_video_url, JSON_UNESCAPED_SLASHES ) . ",\n";
						if ( $jwppp_sources_number && $jwppp_sources_number[0] > 1 ) {
							$main_source_label = jwppp_player_meta( $p_id, '_jwppp-' . $number . '-main-source-label', true );
							echo ( $main_source_label ) ? "label: " . wp_json_encode( $main_source_label ) . "\n" : '';
						}

						if ( $jwppp_source_1 ) {
							echo "},\n";
						}

						if ( $jwppp_source_1 ) {
							for ( $i = 1; $i < $jwppp_sources_number[0] + 1; $i++ ) {
								$source_url = jwppp_player_meta( $p_id, '_jwppp-' . $number . '-source-' . $i . '-url', true );
								$source_label = jwppp_player_meta( $p_id, '_jwppp-' . $number . '-source-' . $i . '-label', true );
								if ( $source_url ) {
									echo "{\n";
									echo "file: " . wp_json_encode( $source_url, JSON_UNESCAPED_SLASHES ) . ",\n";
									echo ( $source_label ) ? "label: " . wp_json_encode( $source_label ) . "\n" : '';
									echo "},\n";
								}
							}
						}

						if ( $jwppp_source_1 ) {
							echo "],\n";
						}

						/*Video title*/
						if ( $video_title ) {
							echo "title: " . wp_json_encode( $video_title ) . ",\n";
						}

						/*Video description*/
						if ( $video_description ) {
							echo "description: " . wp_json_encode( $video_description ) . ",\n";
						}

						/*Poster image*/
						if ( $video_image ) {
							echo "image: " . wp_json_encode( $video_image, JSON_UNESCAPED_SLASHES ) . ",\n";
						} else if ( has_post_thumbnail( $p_id ) && 1 === intval( get_option( 'jwppp-post-thumbnail' ) ) ) {
							echo "image: " . wp_json_encode( get_the_post_thumbnail_url(), JSON_UNESCAPED_SLASHES ) . ",\n";
						} else if ( $youtube['yes'] ) {
							echo "image: " . wp_json_encode( $yt_video_image, JSON_UNESCAPED_SLASHES ) . ",\n";
						} else if ( get_option( 'jwppp-poster-image' ) ) {
							echo "image: " . wp_json_encode( get_option( 'jwppp-poster-image' ), JSON_UNESCAPED_SLASHES ) . ",\n";
						}

						if ( $jwppp_new_playlist ) {
							echo "mediaid: '" . wp_json_encode( $this_video . $n++ ) . "',\n";
						}

						/*Ads code block*/
						jwppp_ads_code_block( $p_id, $number );

						/*Media type*/
						if ( $jwppp_media_type ) {
							echo "type: " . wp_json_encode( $jwppp_media_type ) . ",\n";
						}

						/*Autoplay*/
						if ( ! $jwppp_new_playlist && 1 === intval( $jwppp_autoplay ) ) {
							echo "autostart: 'true',\n";
						}

						/*Mute*/
						if ( ! $jwppp_new_playlist && 1 === intval( $jwppp_mute ) ) {
							echo "mute: 'true',\n";
						}

						/*Mepeat*/
						if ( ! $jwppp_new_playlist && 1 === intval( $jwppp_repeat ) ) {
							echo "repeat: 'true',\n";
						}

						/*Aoogle Analytics*/
						echo "ga: {},\n";

						/*Share*/
						$active_share = sanitize_text_field( get_option( 'jwppp-active-share' ) );
						if ( ! $jwppp_new_playlist && 1 === intval( $active_share ) ) {
							echo "sharing: {\n";
								$jwppp_share_heading = sanitize_text_field( get_option( 'jwppp-share-heading' ) );
								if ( null !== $jwppp_share_heading ) {
									echo "heading: " . wp_json_encode( $jwppp_share_heading ) . ",\n";
								} else {
									echo "heading: '" . esc_html( __( 'Share Video', 'jwppp' ) ) . "',\n";
								}
								echo "sites: ['email','facebook','twitter','pinterest','reddit','linkedin'],\n";
								if ( ( $jwppp_embed_video || 1 === intval( $jwppp_single_embed ) ) && ! $jwppp_playlist ) {
									echo "code: " . wp_json_encode( "<iframe class='jwp-video-code' src='$jwppp_embed_url'  width='640'  height='360'  frameborder='0'  scrolling='auto'></iframe>", JSON_UNESCAPED_SLASHES ) . "\n";
								}
							echo "},\n";
						}

						/*Add chapters/ subtitles*/
						if ( 1 === intval( $jwppp_add_chapters ) ) {
							echo "tracks:[\n";

							if ( 'subtitles' === $jwppp_chapters_subtitles && 'load' === $jwppp_subtitles_method ) {
								for ( $i = 1; $i < $jwppp_chapters_number + 1; $i++ ) {
									echo "{\n";
									echo "file:" . wp_json_encode( jwppp_player_meta( $p_id, '_jwppp-' . $number . '-subtitle-' . $i . '-url', true ), JSON_UNESCAPED_SLASHES ) . ",\n";
									echo "kind:'captions',\n";
									echo "label:" . wp_json_encode( jwppp_player_meta( $p_id, '_jwppp-' . $number . '-subtitle-' . $i . '-label', true ) ) . ",\n";
									if ( 1 === $i && 1 === intval( $jwppp_subtitles_load_default ) ) {
										echo "'default': 'true'\n";
									}
									echo "},\n";
								}
							} else {
								echo "{\n";
								/*The block has no post meta to read: its chapters travel in a signed URL*/
								$chapters_file = is_array( $block_context ) && ! empty( $block_context['chapters_url'] ) ? $block_context['chapters_url'] : home_url() . '?jwp-chapters=1&id=' . $p_id . '&number=' . $number;
								echo "file:" . wp_json_encode( $chapters_file, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . ",\n";
								if ( 'chapters' === $jwppp_chapters_subtitles ) {
									echo "kind:'chapters'\n";
								} else if ( 'subtitles' === $jwppp_chapters_subtitles ) {
									echo "kind:'captions',\n";
									if ( 1 === intval( $jwppp_subtitles_write_default ) ) {
										echo "'default': 'true'\n";
									}
								} else {
									echo "kind:'thumbnails'\n";
								}
								echo "}\n";
							}

							echo "],\n";

						}

						if ( $jwppp_new_playlist ) {
							echo "},\n";
						}
					}

					if ( $jwppp_new_playlist ) {
						echo "],\n";
					}
				}

				/*Playlist sharing*/
				if ( $jwppp_new_playlist && 1 === intval( $active_share ) ) {
					echo "sharing: {\n";
						$jwppp_share_heading = sanitize_text_field( get_option( 'jwppp-share-heading' ) );
						if ( null !== $jwppp_share_heading ) {
							echo "heading: " . wp_json_encode( $jwppp_share_heading ) . ",\n";
						} else {
							echo "heading: '" . esc_html( __( 'Share Video', 'jwppp' ) ) . "',\n";
						}
						echo "sites: ['email','facebook','twitter','pinterest','reddit','linkedin'],\n";
					echo "},\n";
				}

				/*Related posts*/
				$jwppp_show_related = sanitize_text_field( get_option( 'jwppp-show-related' ) );
				$jwppp_related_heading = sanitize_text_field(get_option('jwppp-related-heading' ) );
			    if ( '1' === $jwppp_show_related && null !== jwppp_get_feed_url() ) {
					echo "related: {\n";
					echo "file: '" . jwppp_get_feed_url() . "',\n";
					if ( null !== $jwppp_related_heading ) {
						echo "heading: '" . wp_json_encode( $jwppp_related_heading ) . "',\n";
					} else {
						echo "heading: '" . esc_html( __( 'Related Videos', 'jwppp' ) ) . "',\n";
					}
					echo "onclick: 'link'\n";				
					echo "},\n";
				}

				/*Shortcode options for playlists*/
				if ( $jwppp_new_playlist ) {

					/*Autoplay*/
					if ( 1 === intval( $pl_autostart ) ) {
						echo "autostart: 'true',\n";
					}

					/*Mute*/
					if ( 1 === intval( $pl_mute ) ) {
						echo "mute: 'true',\n";
					}

					/*Repeat*/
					if ( 1 === intval( $pl_repeat ) ) {
						echo "repeat: 'true',\n";
					}
				}

				/*Size set by the block, with every kind of player*/
				if ( is_array( $block_context ) ) {

					jwppp_player_block_dimensions( $ar );

				}

				/*Options available only with self-hosted player*/
				if ( ! $dashboard_player ) {

					echo esc_html( jwppp_sh_player_option( $ar, $width, $height, is_array( $block_context ) ) );

				}

			echo "});\n";

			if ( $dashboard_player ) {
				echo 'playerInstance_' . $instance_id . ".on('ready', function(){ var c = document.getElementById(" . wp_json_encode( 'jwppp-video-' . $instance_id ) . "); if (c) { c.style.aspectRatio = ''; } });\n";
			}

			/*Check for a YouTube video*/
			$is_yt = jwppp_search_yt( '', $number );

			if ( $is_yt['yes'] || 1 === intval( $pl_mute ) ) {

				/*Volume off*/
				echo 'playerInstance_' . $instance_id . ".on('play', function(){\n";
					echo 'var sound_off = playerInstance_' . $instance_id . ".getMute();\n";
					echo "if(sound_off) {\n";
						echo 'playerInstance_' . $instance_id . ".setVolume(0);\n";
					echo "}\n";
				echo "})\n";

			}

			echo "</script>\n";

		echo '</div>'; //jwppp-video-box

	}

	/*Back to the post meta: a closed context must not leak into the next player*/
	jwppp_player_context( null );

}
