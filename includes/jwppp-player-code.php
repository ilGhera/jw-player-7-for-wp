<?php
/**
 * The inline style of the self hosted player container, to reserve its fixed space before the player loads
 * @param  string $width  the width set in the shortcode
 * @param  string $height the height set in the shortcode
 * @return string         the style attribute value, empty if the size can't be known in advance
 */
function jwppp_get_container_style( $width = '', $height = '' ) {

	$width  = trim( (string) $width );
	$height = trim( (string) $height );

	if ( $width || $height ) {

		if ( ! preg_match( '/^\d+(px)?$/', $width ) || ! preg_match( '/^\d+(px)?$/', $height ) ) {
			return '';
		}

		$width_num  = absint( $width );
		$height_num = absint( $height );

	} else {

		$width_num  = absint( get_option( 'jwppp-player-width' ) );
		$height_num = absint( get_option( 'jwppp-player-height' ) );

	}

	if ( ! $width_num || ! $height_num ) {
		$width_num  = 640;
		$height_num = 360;
	}

	return 'width:' . $width_num . 'px;max-width:100%;aspect-ratio:' . $width_num . ' / ' . $height_num . ';';

}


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
 * Player options set in the block, they are not in the post meta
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
 * The player code block
 *
 * @author ilGhera
 * @package jw-player-7-for-wp/includes
 *
 * @since 2.3.4
 *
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

	/*Get the id of post/ page*/
	if ( $p ) {
		$p_id = $p;
	} else {
		$p_id = get_the_ID();
	}

	/*Get the number of every single video*/
	$videos             = explode( ',', $n );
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

		if ( $video_description ) {
			$itemprop_description = $video_description;
		} elseif ( has_excerpt( $p_id ) ) {
			$itemprop_description = get_the_excerpt( $p_id );
		}

		if ( ! $dashboard_player || $sh_video ) {

			$jwppp_activate_media_type = jwppp_player_meta( $p_id, '_jwppp-activate-media-type-' . $number, true );
			$jwppp_media_type          = jwppp_player_meta( $p_id, '_jwppp-media-type-' . $number, true );

			/*Embed option*/
			$jwppp_embed_video  = sanitize_text_field( get_option( 'jwppp-embed-video' ) );
			$jwppp_single_embed = $jwppp_embed_video;

		}
	}

	/*Check for playlist*/
	$file_info      = pathinfo( $jwppp_video_url );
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
		$self_content = strpos( $jwppp_video_url, 'http' );

		/*Output the player*/
		echo "<div id='jwppp-video-box-" . $instance_id . "' class='jwppp-video-box' itemprop='video' itemscope itemtype='http://schema.org/VideoObject' data-video='" . esc_attr( $n ) . "' style=\"margin: 1rem 0;\">\n";

			if ( is_array( $block_context ) ) {
				$is_cloud_playlist = ! empty( $block_context['is_playlist'] );
			} else {
				$is_cloud_playlist = is_cloud_playlist( $p_id, $n, $jwppp_video_url );
			}
			$content_url    = $is_cloud_playlist ? 'https://cdn.jwplayer.com/v2/playlists/' . $jwppp_video_url : 'https://cdn.jwplayer.com/v2/media/' . $jwppp_video_url;
			$video_duration = get_duration_iso_format( jwppp_player_meta( $p_id, '_jwppp-video-duration-' . $number, true ) );

			echo $itemprop_title ? "<meta itemprop='name' content='" . esc_attr( $itemprop_title ) . "'/>\n" : null;
			echo $itemprop_description ? "<meta itemprop='description' content='" . esc_attr( $itemprop_description ) . "'/>\n" : null;
			echo $video_duration ? "<meta itemprop='duration' content='" . esc_attr( $video_duration ) . "'/>\n" : null;
			echo $itemprop_image ? "<meta itemprop='thumbnailUrl' content='" . esc_attr( $itemprop_image ) . "'/>\n" : null;
			echo "<meta itemprop='uploadDate' content='" . esc_attr( get_the_date( 'c', $p_id ) ) . "'/>\n";
			echo "<meta itemprop='contentUrl' content='" . esc_attr( $content_url ) . "'/>\n";

			echo "<div id='jwppp-video-" . $instance_id . "' class='jwplayer'>";

				/*Loading the player text*/
				echo esc_html( __( 'Loading the player...', 'jwppp' ) );

			echo "</div>\n";

			echo "<script type='text/javascript'>\n";
				echo 'var playerInstance_' . $instance_id . ' = jwplayer( ' . wp_json_encode( 'jwppp-video-' . $instance_id ) . " );\n";
				echo 'playerInstance_' . $instance_id . ".setup({\n";

		if ( $contextual || $is_cloud_playlist ) {

			echo 'playlist: ' . wp_json_encode( 'https://cdn.jwplayer.com/v2/playlists/' . $jwppp_video_url, JSON_UNESCAPED_SLASHES ) . ",\n";

		} else {

			echo 'playlist: ' . wp_json_encode( 'https://cdn.jwplayer.com/v2/media/' . $jwppp_video_url, JSON_UNESCAPED_SLASHES ) . ",\n";

		}

		/*Options set in the block*/
		if ( is_array( $block_context ) ) {
			jwppp_player_block_options( $ar );
		}

				echo "})\n";
			echo '</script>';
		echo '</div>';

	} elseif ( $jwppp_video_url && $sh_video ) {

		$instance_id = jwppp_player_instance_id( $this_video );

		echo "<div id='jwppp-video-box-" . $instance_id . "' class='jwppp-video-box' itemprop='video' itemscope itemtype='http://schema.org/VideoObject' data-video='" . esc_attr( $n ) . "' style=\"margin: 1rem 0;\">\n";

			echo $itemprop_title ? "<meta itemprop='name' content='" . esc_attr( $itemprop_title ) . "'/>\n" : null;
			echo $itemprop_description ? "<meta itemprop='description' content='" . esc_attr( $itemprop_description ) . "'/>\n" : null;
			echo $itemprop_image ? "<meta itemprop='thumbnailUrl' content='" . esc_attr( $itemprop_image ) . "'/>\n" : null;
			echo "<meta itemprop='uploadDate' content='" . esc_attr( get_the_date( 'c', $p_id ) ) . "'/>\n";
			echo "<meta itemprop='contentUrl' content='" . esc_attr( $jwppp_video_url ) . "'/>\n";

			/*The block sets the width of the player itself: no fixed space reserved*/
			$container_style = ( $dashboard_player || is_array( $block_context ) ) ? '' : jwppp_get_container_style( $width, $height );

			echo "<div id='jwppp-video-" . $instance_id . "' class='jwplayer'" . ( $container_style ? " style='" . esc_attr( $container_style ) . "'" : '' ) . '>';

				/*Loading the player text*/
				echo esc_html( __( 'Loading the player...', 'jwppp' ) );

			echo "</div>\n";

			echo "<script type='text/javascript'>\n";
				echo 'var playerInstance_' . $instance_id . ' = jwplayer(' . wp_json_encode( 'jwppp-video-' . $instance_id ) . " );\n";
				echo 'playerInstance_' . $instance_id . ".setup({\n";
		if ( $jwppp_playlist ) {
			echo 'playlist: ' . wp_json_encode( jwppp_player_meta( $p_id, '_jwppp-video-url-' . $number, true ), JSON_UNESCAPED_SLASHES ) . ",\n";
		} else {
			if ( $jwppp_new_playlist ) {
				$n = 0;
				echo "playlist: [\n";
			}
			foreach ( $videos as $number ) {

				$jwppp_video_url           = jwppp_player_meta( $p_id, '_jwppp-video-url-' . $number, true );
				$jwppp_sources_number      = 1;
				$jwppp_source_1            = jwppp_player_meta( $p_id, '_jwppp-' . $number . '-source-1-url', true );
				$video_title               = jwppp_player_meta( $p_id, '_jwppp-video-title-' . $number, true );
				$video_description         = jwppp_player_meta( $p_id, '_jwppp-video-description-' . $number, true );
				$jwppp_activate_media_type = jwppp_player_meta( $p_id, '_jwppp-activate-media-type-' . $number, true );
				$jwppp_media_type          = jwppp_player_meta( $p_id, '_jwppp-media-type-' . $number, true );
				$jwppp_single_embed        = $jwppp_embed_video;

				/*Check for a yt video*/
				$youtube         = jwppp_search_yt( $jwppp_video_url );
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

				echo 'file: ' . wp_json_encode( $jwppp_video_url, JSON_UNESCAPED_SLASHES ) . ",\n";

				if ( $jwppp_source_1 ) {
					echo "},\n";
				}

				if ( $jwppp_source_1 ) {
					for ( $i = 1; $i < $jwppp_sources_number + 1; $i++ ) {
						$source_url = jwppp_player_meta( $p_id, '_jwppp-' . $number . '-source-' . $i . '-url', true );
						if ( $source_url ) {
							echo "{\n";
							echo 'file: ' . wp_json_encode( $source_url, JSON_UNESCAPED_SLASHES ) . ",\n";
							echo "},\n";
						}
					}
				}

				if ( $jwppp_source_1 ) {
					echo "],\n";
				}

				/*Video title*/
				if ( $video_title ) {
					echo 'title: ' . wp_json_encode( $video_title ) . ",\n";
				}

				/*Video description*/
				if ( $video_description ) {
					echo 'description: ' . wp_json_encode( $video_description ) . ",\n";
				}

				/*Poster image*/
				$block_image = is_array( $block_context ) ? jwppp_player_meta( $p_id, '_jwppp-video-image-' . $number, true ) : '';

				if ( $block_image ) {
					echo 'image: ' . wp_json_encode( $block_image, JSON_UNESCAPED_SLASHES ) . ",\n";
				} elseif ( has_post_thumbnail( $p_id ) && 1 === intval( get_option( 'jwppp-post-thumbnail' ) ) ) {
					echo 'image: ' . wp_json_encode( get_the_post_thumbnail_url(), JSON_UNESCAPED_SLASHES ) . ",\n";
				} elseif ( $youtube['yes'] ) {
					echo 'image: ' . wp_json_encode( $yt_video_image, JSON_UNESCAPED_SLASHES ) . ",\n";
				} elseif ( get_option( 'jwppp-poster-image' ) ) {
					echo 'image: ' . wp_json_encode( get_option( 'jwppp-poster-image' ), JSON_UNESCAPED_SLASHES ) . ",\n";
				}

				if ( $jwppp_new_playlist ) {
					echo "mediaid: '" . wp_json_encode( $this_video . $n++ ) . "',\n";
				}

				/*Media type*/
				if ( $jwppp_media_type ) {
					echo 'type: ' . wp_json_encode( $jwppp_media_type ) . ",\n";
				}

				/*Aoogle Analytics*/
				echo "ga: {},\n";

				/*Share*/
				$active_share = sanitize_text_field( get_option( 'jwppp-active-share' ) );
				if ( ! $jwppp_new_playlist && 1 === intval( $active_share ) ) {
					echo "sharing: {\n";
						$jwppp_share_heading = sanitize_text_field( get_option( 'jwppp-share-heading' ) );
					if ( null !== $jwppp_share_heading ) {
							echo 'heading: ' . wp_json_encode( $jwppp_share_heading ) . ",\n";
					} else {
								echo "heading: '" . esc_html( __( 'Share Video', 'jwppp' ) ) . "',\n";
					}
									echo "sites: ['email','facebook','twitter','pinterest','reddit','linkedin'],\n";
					if ( $jwppp_embed_video && ! $jwppp_playlist ) {
						echo 'code: ' . wp_json_encode( "<iframe class='jwp-video-code' src='$jwppp_embed_url'  width='640'  height='360'  frameborder='0'  scrolling='auto'></iframe>", JSON_UNESCAPED_SLASHES ) . "\n";
					}
									echo "},\n";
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
					echo 'heading: ' . wp_json_encode( $jwppp_share_heading ) . ",\n";
			} else {
						echo "heading: '" . esc_html( __( 'Share Video', 'jwppp' ) ) . "',\n";
			}
							echo "sites: ['email','facebook','twitter','pinterest','reddit','linkedin'],\n";
							echo "},\n";
		}

				/*Options set in the block, with every kind of player*/
		if ( is_array( $block_context ) ) {

			jwppp_player_block_options( $ar );

		}

				/*Options available only with self-hosted player*/
		if ( ! $dashboard_player ) {

			echo esc_html( jwppp_sh_player_option( $ar, $width, $height, is_array( $block_context ) ) );

		}

			echo "});\n";

			if ( $container_style ) {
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

		echo '</div>'; // jwppp-video-box

	}

	/*Back to the post meta: a closed context must not leak into the next player*/
	jwppp_player_context( null );

}
