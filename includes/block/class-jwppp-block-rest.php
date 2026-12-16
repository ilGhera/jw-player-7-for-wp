<?php
/**
 * REST proxy between the block editor and the JW Player API v2
 * The API v2 secret never leaves the server.
 *
 * @author ilGhera
 * @package jw-player-7-for-wp/includes/block
 */

/*No direct access*/
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * JWPPP_Block_Api class
 * The existing dashboard API class, with the HTTP errors available
 */
class JWPPP_Block_Api extends JWPPP_Dashboard_Api {

	/**
	 * Seconds to wait after a 429 without a valid Retry-After, and the longest wait accepted
	 */
	const DEFAULT_RETRY_AFTER = 10;
	const MAX_RETRY_AFTER     = 300;

	/**
	 * The constructor
	 *
	 * @return void
	 */
	public function __construct() {

		parent::__construct();

		$this->url = 'https://api.jwplayer.com/v2/sites/' . rawurlencode( trim( (string) $this->api_key ) ) . '/';

	}


	/**
	 * Check if Site ID and API v2 secret are set
	 *
	 * @return bool
	 */
	public function is_configured() {

		return $this->api_key && $this->api_secret_v2;

	}


	/**
	 * The transient that keeps the site quiet after a 429
	 *
	 * @return string
	 */
	private function lock_key() {

		return 'jwppp_blk_rl_' . md5( $this->url );

	}


	/**
	 * Seconds left before the API can be called again, 0 when it can
	 *
	 * @return int
	 */
	public function locked_for() {

		$until = (int) get_transient( $this->lock_key() );

		return $until > time() ? $until - time() : 0;

	}


	/**
	 * The Retry-After header: seconds or an HTTP date
	 *
	 * @param string|array $header the header value.
	 *
	 * @return int seconds, 0 when missing or not valid
	 */
	private function parse_retry_after( $header ) {

		$header = trim( (string) ( is_array( $header ) ? reset( $header ) : $header ) );

		if ( '' === $header ) {
			return 0;
		}

		if ( ctype_digit( $header ) ) {
			return (int) $header;
		}

		$time = strtotime( $header );

		return $time ? max( 0, $time - time() ) : 0;

	}


	/**
	 * The error of a rate limited call
	 *
	 * @param int      $wait      seconds to wait.
	 * @param int|null $remaining requests left, if JW said it.
	 *
	 * @return WP_Error
	 */
	private function rate_limit_error( $wait, $remaining ) {

		return new WP_Error(
			'jwppp_rate_limit',
			sprintf(
				/* translators: %d: seconds to wait */
				_n( 'JW Player is receiving too many requests. Try again in %d second.', 'JW Player is receiving too many requests. Try again in %d seconds.', $wait, 'jwppp' ),
				$wait
			),
			array(
				'status'      => 429,
				'remaining'   => $remaining,
				'retry_after' => (int) $wait,
			)
		);

	}


	/**
	 * The API call, same request of call() but with the errors preserved
	 *
	 * @param string $endpoint the endpoint with its query string.
	 *
	 * @return array|WP_Error the decoded body
	 */
	public function request( $endpoint ) {

		global $wp_version;

		$locked = $this->locked_for();

		if ( $locked > 0 ) {
			return $this->rate_limit_error( $locked, null );
		}

		$response = wp_remote_get( // @codingStandardsIgnoreLine -- for non-VIP environments
			$this->url . ltrim( $endpoint, '/' ),
			array(
				'timeout'    => (int) apply_filters( 'jwppp_block_api_timeout', 5 ),
				'user-agent' => 'WordPress/' . $wp_version . ' JWPlayerForWordPress/' . JWPPP_VERSION . ' PHP/' . phpversion(),
				'headers'    => array(
					'Authorization' => 'Bearer ' . $this->api_secret_v2,
					'Content-Type'  => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {

			$message = $response->get_error_message();

			if ( false !== stripos( $message, 'timed out' ) || false !== stripos( $message, 'error 28' ) ) {
				return new WP_Error( 'jwppp_timeout', __( 'The JW Player API took too long to respond', 'jwppp' ), array( 'status' => 504 ) );
			}

			return new WP_Error( 'jwppp_unreachable', __( 'The JW Player API is not reachable', 'jwppp' ), array( 'status' => 502 ) );

		}

		$code      = (int) wp_remote_retrieve_response_code( $response );
		$remaining = wp_remote_retrieve_header( $response, 'jw-request-remaining' );

		if ( 200 === $code ) {

			$body = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( is_array( $body ) ) {
				return $body;
			}

			return new WP_Error( 'jwppp_api_error', __( 'Unexpected response from the JW Player API', 'jwppp' ), array( 'status' => 502 ) );

		}

		if ( 401 === $code || 403 === $code ) {

			return new WP_Error( 'jwppp_auth', __( 'Check Site ID and API v2 Secret', 'jwppp' ), array( 'status' => 502 ) );

		}

		if ( 429 === $code ) {

			$wait = $this->parse_retry_after( wp_remote_retrieve_header( $response, 'retry-after' ) );
			$wait = $wait > 0 ? min( $wait, self::MAX_RETRY_AFTER ) : self::DEFAULT_RETRY_AFTER;

			/*No other call until the time JW asked for, from any user of the site*/
			set_transient( $this->lock_key(), time() + $wait, $wait );

			return $this->rate_limit_error( $wait, '' !== $remaining ? absint( $remaining ) : null );

		}

		if ( 404 === $code ) {

			return new WP_Error( 'jwppp_not_found', __( 'Not found in the JW Player library', 'jwppp' ), array( 'status' => 404 ) );

		}

		return new WP_Error( 'jwppp_api_error', __( 'Unexpected response from the JW Player API', 'jwppp' ), array( 'status' => 502 ) );

	}

}


/**
 * JWPPP_Block_Rest class
 */
class JWPPP_Block_Rest {

	const REST_NAMESPACE = 'jwppp/v1';
	const MAX_PER_PAGE   = 50;
	const LIST_CACHE     = 120;
	const DETAIL_CACHE   = 600;

	/**
	 * The only fields allowed in the q parameter of the API
	 */
	const Q_FIELDS = array( 'title', 'id', 'tags', 'status' );


	/**
	 * The constructor
	 *
	 * @return void
	 */
	public function __construct() {

		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_filter( 'rest_post_dispatch', array( $this, 'add_retry_after_header' ), 10, 3 );

	}


	/**
	 * Tell the client how long to wait when JW Player said so
	 *
	 * @param WP_HTTP_Response $response the response.
	 * @param WP_REST_Server   $server   the server.
	 * @param WP_REST_Request  $request  the request.
	 *
	 * @return WP_HTTP_Response
	 */
	public function add_retry_after_header( $response, $server, $request ) {

		if ( 429 === $response->get_status() && 0 === strpos( $request->get_route(), '/' . self::REST_NAMESPACE . '/' ) ) {

			$data = $response->get_data();
			$wait = isset( $data['data']['retry_after'] ) ? absint( $data['data']['retry_after'] ) : 0;

			if ( $wait > 0 ) {
				$response->header( 'Retry-After', (string) $wait );
			}
		}

		return $response;

	}


	/**
	 * Arguments shared by all the routes
	 *
	 * @return array
	 */
	private function common_args() {

		return array(
			'post' => array(
				'type'              => 'integer',
				'minimum'           => 0,
				'default'           => 0,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'absint',
			),
		);

	}


	/**
	 * Arguments of the routes with a list as result
	 *
	 * @return array
	 */
	private function list_args() {

		return array_merge(
			$this->common_args(),
			array(
				'search'   => array(
					'type'              => 'string',
					'default'           => '',
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => array( $this, 'sanitize_text' ),
				),
				'page'     => array(
					'type'              => 'integer',
					'minimum'           => 1,
					'maximum'           => 1000,
					'default'           => 1,
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'absint',
				),
				'per_page' => array(
					'type'              => 'integer',
					'minimum'           => 1,
					'maximum'           => self::MAX_PER_PAGE,
					'default'           => 20,
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'absint',
				),
			)
		);

	}


	/**
	 * Register the routes
	 *
	 * @return void
	 */
	public function register_routes() {

		register_rest_route(
			self::REST_NAMESPACE,
			'/media',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_media_list' ),
				'permission_callback' => array( $this, 'permissions_check' ),
				'args'                => array_merge(
					$this->list_args(),
					array(
						'tag'    => array(
							'type'              => 'string',
							'default'           => '',
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => array( $this, 'sanitize_text' ),
						),
						'status' => array(
							'type'              => 'string',
							'enum'              => array( '', 'ready', 'processing', 'failed', 'created' ),
							'default'           => '',
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'sanitize_key',
						),
						'sort'   => array(
							'type'              => 'string',
							'enum'              => array( 'created:dsc', 'created:asc', 'title:asc', 'title:dsc' ),
							'default'           => 'created:dsc',
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'sanitize_text_field',
						),
					)
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/media/(?P<id>[A-Za-z0-9]{8})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_media_item' ),
				'permission_callback' => array( $this, 'permissions_check' ),
				'args'                => array_merge(
					$this->common_args(),
					array(
						'id' => array(
							'type'              => 'string',
							'pattern'           => '^[A-Za-z0-9]{8}$',
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'sanitize_text_field',
						),
					)
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/playlists',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_playlists' ),
				'permission_callback' => array( $this, 'permissions_check' ),
				'args'                => $this->list_args(),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/playlists/(?P<id>[A-Za-z0-9]{8})',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_playlist_item' ),
				'permission_callback' => array( $this, 'permissions_check' ),
				'args'                => array_merge(
					$this->common_args(),
					array(
						'id' => array(
							'type'              => 'string',
							'pattern'           => '^[A-Za-z0-9]{8}$',
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'sanitize_text_field',
						),
					)
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/players',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_players' ),
				'permission_callback' => array( $this, 'permissions_check' ),
				'args'                => $this->common_args(),
			)
		);

	}


	/**
	 * Who can use the proxy: who can edit posts, and the post sent if any
	 *
	 * @param WP_REST_Request $request the request.
	 *
	 * @return bool|WP_Error
	 */
	public function permissions_check( $request ) {

		$post_id = absint( $request->get_param( 'post' ) );

		if ( current_user_can( 'edit_posts' ) && ( ! $post_id || current_user_can( 'edit_post', $post_id ) ) ) {
			return true;
		}

		return new WP_Error(
			'rest_forbidden',
			__( 'Sorry, you are not allowed to do that.', 'jwppp' ),
			array( 'status' => rest_authorization_required_code() )
		);

	}


	/**
	 * Sanitize a free text argument
	 *
	 * @param mixed $value the value.
	 *
	 * @return string
	 */
	public function sanitize_text( $value ) {

		return jwppp_block_text( $value, 100 );

	}


	/**
	 * One clause of the q parameter, field names not in the white list are dropped
	 *
	 * @param string $field the field.
	 * @param string $value the value to search.
	 *
	 * @return string
	 */
	private function q_clause( $field, $value ) {

		if ( ! in_array( $field, self::Q_FIELDS, true ) ) {
			return '';
		}

		$value = preg_replace( '/[\x00-\x1F\x7F]+/', ' ', (string) $value );
		$value = str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $value );

		return $field . ':"' . $value . '"';

	}


	/**
	 * The query string of a list endpoint
	 *
	 * @param WP_REST_Request $request the request.
	 * @param bool            $media   true for media, false for playlists.
	 *
	 * @return string
	 */
	private function list_query( $request, $media ) {

		$params = array(
			'page'        => absint( $request['page'] ),
			'page_length' => absint( $request['per_page'] ),
			'sort'        => $media ? $request['sort'] : 'created:dsc',
		);

		$and    = array();
		$search = (string) $request['search'];

		if ( '' !== $search ) {
			$and[] = $this->q_clause( 'title', $search ) . ' OR ' . $this->q_clause( 'id', $search );
		}

		if ( $media ) {

			if ( $and && ( '' !== (string) $request['tag'] || '' !== (string) $request['status'] ) ) {
				$and[0] = '(' . $and[0] . ')';
			}

			if ( '' !== (string) $request['tag'] ) {
				$and[] = $this->q_clause( 'tags', (string) $request['tag'] );
			}

			if ( '' !== (string) $request['status'] ) {
				$and[] = $this->q_clause( 'status', (string) $request['status'] );
			}
		}

		if ( $and ) {
			$params['q'] = implode( ' AND ', $and );
		}

		return http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );

	}


	/**
	 * Get a cached response or ask the API
	 *
	 * @param string   $kind     the kind of data, used in the cache key.
	 * @param string   $endpoint the endpoint.
	 * @param int      $ttl      seconds of cache.
	 * @param callable $reduce   builds the response from the API body.
	 *
	 * @return array|WP_Error
	 */
	private function cached_call( $kind, $endpoint, $ttl, $reduce ) {

		$api = new JWPPP_Block_Api();

		if ( ! $api->is_configured() ) {
			return new WP_Error( 'jwppp_not_configured', __( 'Set Site ID and API v2 Secret in the plugin settings', 'jwppp' ), array( 'status' => 503 ) );
		}

		$key  = 'jwppp_blk_d_' . md5( $api->url . '|' . $kind . '|' . $endpoint );
		$data = get_transient( $key );

		if ( is_array( $data ) ) {
			return $data;
		}

		$body = $api->request( $endpoint );

		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$data = call_user_func( $reduce, $body );

		if ( $data ) {
			set_transient( $key, $data, $ttl );
		}

		return $data;

	}


	/**
	 * The reduced version of a media
	 *
	 * @param mixed $item the media from the API.
	 *
	 * @return array|null
	 */
	private function reduce_media( $item ) {

		if ( ! is_array( $item ) || ! isset( $item['id'] ) || ! is_string( $item['id'] ) || ! preg_match( '/^[A-Za-z0-9]{8}$/', $item['id'] ) ) {
			return null;
		}

		$metadata = isset( $item['metadata'] ) && is_array( $item['metadata'] ) ? $item['metadata'] : array();
		$tags     = isset( $metadata['tags'] ) && is_array( $metadata['tags'] ) ? $metadata['tags'] : array();

		return array(
			'id'          => $item['id'],
			'title'       => isset( $metadata['title'] ) ? jwppp_block_text( $metadata['title'] ) : '',
			'description' => isset( $metadata['description'] ) ? jwppp_block_description( $metadata['description'] ) : '',
			'duration'    => isset( $item['duration'] ) && is_numeric( $item['duration'] ) ? (float) $item['duration'] : 0,
			'status'      => isset( $item['status'] ) ? sanitize_key( $item['status'] ) : '',
			'poster'      => 'https://cdn.jwplayer.com/v2/media/' . $item['id'] . '/poster.jpg?width=320',
			'tags'        => array_values( array_filter( array_map( 'jwppp_block_text', array_slice( $tags, 0, 50 ) ) ) ),
			'created'     => isset( $item['created'] ) ? jwppp_block_text( $item['created'], 40 ) : '',
		);

	}


	/**
	 * The reduced version of a playlist
	 *
	 * @param mixed $item the playlist from the API.
	 *
	 * @return array|null
	 */
	private function reduce_playlist( $item ) {

		if ( ! is_array( $item ) || ! isset( $item['id'] ) || ! is_string( $item['id'] ) || ! preg_match( '/^[A-Za-z0-9]{8}$/', $item['id'] ) ) {
			return null;
		}

		$metadata = isset( $item['metadata'] ) && is_array( $item['metadata'] ) ? $item['metadata'] : array();
		$type     = isset( $item['playlist_type'] ) && is_string( $item['playlist_type'] ) ? $item['playlist_type'] : '';

		return array(
			'id'            => $item['id'],
			'title'         => isset( $metadata['title'] ) ? jwppp_block_text( $metadata['title'] ) : '',
			'description'   => isset( $metadata['description'] ) ? jwppp_block_description( $metadata['description'] ) : '',
			'playlist_type' => in_array( $type, jwppp_block_playlist_types(), true ) ? $type : '',
			'created'       => isset( $item['created'] ) ? jwppp_block_text( $item['created'], 40 ) : '',
		);

	}


	/**
	 * The page of a list response
	 *
	 * @param array           $body    the API body.
	 * @param string          $key     the list key in the API body.
	 * @param callable        $reduce  the function that reduces a single item.
	 * @param WP_REST_Request $request the request.
	 *
	 * @return array
	 */
	private function reduce_list( $body, $key, $reduce, $request ) {

		$items = array();
		$list  = isset( $body[ $key ] ) && is_array( $body[ $key ] ) ? $body[ $key ] : array();

		foreach ( $list as $item ) {
			$reduced = call_user_func( $reduce, $item );
			if ( $reduced ) {
				$items[] = $reduced;
			}
		}

		$page     = absint( $request['page'] );
		$per_page = absint( $request['per_page'] );
		$total    = isset( $body['total'] ) && is_numeric( $body['total'] ) ? absint( $body['total'] ) : count( $items );

		return array(
			'items'    => $items,
			'page'     => $page,
			'per_page' => $per_page,
			'total'    => $total,
			'has_more' => ( $page * $per_page ) < $total,
		);

	}


	/**
	 * GET /media
	 *
	 * @param WP_REST_Request $request the request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_media_list( $request ) {

		$data = $this->cached_call(
			'media',
			'media/?' . $this->list_query( $request, true ),
			self::LIST_CACHE,
			function ( $body ) use ( $request ) {
				return $this->reduce_list( $body, 'media', array( $this, 'reduce_media' ), $request );
			}
		);

		return is_wp_error( $data ) ? $data : rest_ensure_response( $data );

	}


	/**
	 * GET /media/<id>
	 *
	 * @param WP_REST_Request $request the request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_media_item( $request ) {

		$id = (string) $request['id'];

		if ( ! preg_match( '/^[A-Za-z0-9]{8}$/', $id ) ) {
			return new WP_Error( 'jwppp_not_found', __( 'Not found in the JW Player library', 'jwppp' ), array( 'status' => 404 ) );
		}

		$data = $this->cached_call(
			'media-item',
			'media/' . $id,
			self::DETAIL_CACHE,
			function ( $body ) {
				$item = $this->reduce_media( $body );

				return $item ? $item : array();
			}
		);

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! $data ) {
			return new WP_Error( 'jwppp_api_error', __( 'Unexpected response from the JW Player API', 'jwppp' ), array( 'status' => 502 ) );
		}

		return rest_ensure_response( $data );

	}


	/**
	 * GET /playlists
	 *
	 * @param WP_REST_Request $request the request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_playlists( $request ) {

		$data = $this->cached_call(
			'playlists',
			'playlists/?' . $this->list_query( $request, false ),
			self::LIST_CACHE,
			function ( $body ) use ( $request ) {
				return $this->reduce_list( $body, 'playlists', array( $this, 'reduce_playlist' ), $request );
			}
		);

		return is_wp_error( $data ) ? $data : rest_ensure_response( $data );

	}


	/**
	 * GET /playlists/<id>
	 *
	 * @param WP_REST_Request $request the request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_playlist_item( $request ) {

		$id = (string) $request['id'];

		if ( ! preg_match( '/^[A-Za-z0-9]{8}$/', $id ) ) {
			return new WP_Error( 'jwppp_not_found', __( 'Not found in the JW Player library', 'jwppp' ), array( 'status' => 404 ) );
		}

		$data = $this->cached_call(
			'playlist-item',
			'playlists/' . $id,
			self::DETAIL_CACHE,
			function ( $body ) {
				$item = $this->reduce_playlist( $body );

				return $item ? $item : array();
			}
		);

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		if ( ! $data ) {
			return new WP_Error( 'jwppp_api_error', __( 'Unexpected response from the JW Player API', 'jwppp' ), array( 'status' => 502 ) );
		}

		return rest_ensure_response( $data );

	}


	/**
	 * GET /players
	 *
	 * @param WP_REST_Request $request the request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_players( $request ) {

		$data = $this->cached_call(
			'players',
			'players',
			self::DETAIL_CACHE,
			function ( $body ) {

				$items = array();
				$list  = isset( $body['players'] ) && is_array( $body['players'] ) ? $body['players'] : array();

				foreach ( $list as $player ) {
					if ( is_array( $player ) && isset( $player['id'] ) && is_string( $player['id'] ) && preg_match( '/^[A-Za-z0-9]{8}$/', $player['id'] ) ) {
						$items[] = array(
							'id'   => $player['id'],
							'name' => isset( $player['metadata']['name'] ) ? jwppp_block_text( $player['metadata']['name'] ) : '',
						);
					}
				}

				return array( 'items' => $items );

			}
		);

		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$data['default_id'] = jwppp_block_default_player_id();

		return rest_ensure_response( $data );

	}

}

new JWPPP_Block_Rest();
