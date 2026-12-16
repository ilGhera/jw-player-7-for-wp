/**
 * JW Player block - editor interface.
 * Plain JavaScript on the wp.* globals, no build step. Dependencies are in editor.asset.php.
 * The editor shows a light preview only: the player is never loaded here.
 */
( function ( wp, window ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;

	var Button = wp.components.Button;
	var Modal = wp.components.Modal;
	var Notice = wp.components.Notice;
	var PanelBody = wp.components.PanelBody;
	var Placeholder = wp.components.Placeholder;
	var SelectControl = wp.components.SelectControl;
	var Spinner = wp.components.Spinner;
	var TextControl = wp.components.TextControl;
	var TextareaControl = wp.components.TextareaControl;
	var ToggleControl = wp.components.ToggleControl;
	var ToolbarButton = wp.components.ToolbarButton;
	var ToolbarGroup = wp.components.ToolbarGroup;

	var BlockControls = wp.blockEditor.BlockControls;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var MediaUpload = wp.blockEditor.MediaUpload;
	var MediaUploadCheck = wp.blockEditor.MediaUploadCheck;
	var useBlockProps = wp.blockEditor.useBlockProps;

	/*Data from jwppp-block.php, with safe defaults*/
	var config = window.jwpppBlock || {};
	var REST_PATH = config.restPath || '/jwppp/v1';
	var PER_PAGE = Math.min( 24, config.maxPerPage || 24 );
	var ID_PATTERN = /^[A-Za-z0-9]{8}$/;
	var RATIO_PATTERN = /^\d{1,3}:\d{1,3}$/;
	var MAX_CHAPTERS = 50;

	/* ------------------------------------------------------------------ *
	 * Helpers
	 * ------------------------------------------------------------------ */

	/**
	 * The ID of the post in the editor, 0 when not available (e.g. site editor)
	 */
	function getPostId() {
		try {
			var store = wp.data.select( 'core/editor' );
			var id = store && store.getCurrentPostId ? parseInt( store.getCurrentPostId(), 10 ) : 0;
			return id > 0 ? id : 0;
		} catch ( e ) {
			return 0;
		}
	}

	/**
	 * GET on the jwppp/v1 proxy. The API v2 secret stays on the server.
	 */
	function apiGet( route, params ) {
		var query = [];
		var all = Object.assign( {}, params || {} );
		var postId = getPostId();

		if ( postId ) {
			all.post = postId;
		}

		Object.keys( all ).forEach( function ( key ) {
			var value = all[ key ];
			if ( undefined !== value && null !== value && '' !== value ) {
				query.push( encodeURIComponent( key ) + '=' + encodeURIComponent( value ) );
			}
		} );

		return wp.apiFetch( { path: REST_PATH + route + ( query.length ? '?' + query.join( '&' ) : '' ) } );
	}

	function openExternal( url ) {
		if ( url ) {
			window.open( url, '_blank', 'noopener,noreferrer' );
		}
	}

	function formatDuration( value ) {
		var total = Math.round( Number( value ) );
		if ( ! total || total < 0 ) {
			return '';
		}
		var hours = Math.floor( total / 3600 );
		var minutes = Math.floor( ( total % 3600 ) / 60 );
		var seconds = total % 60;
		var pad = function ( n ) {
			return n < 10 ? '0' + n : String( n );
		};
		return hours > 0 ? hours + ':' + pad( minutes ) + ':' + pad( seconds ) : minutes + ':' + pad( seconds );
	}

	function ratioToCss( ratio ) {
		return RATIO_PATTERN.test( ratio || '' ) ? ratio.replace( ':', ' / ' ) : '16 / 9';
	}

	/*Same rule of the server: a number alone is pixels*/
	function widthToCss( width ) {
		if ( ! width ) {
			return undefined;
		}
		return /^[\d.]+$/.test( width ) ? width + 'px' : width;
	}

	/**
	 * What the user pasted: a media ID, a playlist, a JW Player link or a self hosted URL
	 *
	 * @return {Object|null} mediaId, mediaKind and playlistType, or null when not valid
	 */
	function parseMediaInput( raw ) {
		var text = String( raw || '' ).trim();
		var match;

		if ( ! text ) {
			return null;
		}

		match = text.match( /^([A-Za-z0-9]{8})\?search=__CONTEXTUAL__$/ );
		if ( match ) {
			return { mediaId: match[ 1 ], mediaKind: 'playlist', playlistType: 'article_matching' };
		}

		if ( ID_PATTERN.test( text ) ) {
			return { mediaId: text, mediaKind: 'media', playlistType: '' };
		}

		if ( ! /^https?:\/\//i.test( text ) || text.length > 2000 ) {
			return null;
		}

		var url;
		try {
			url = new window.URL( text );
		} catch ( e ) {
			return null;
		}

		var host = url.hostname.toLowerCase();
		var path = url.pathname;

		if ( 'cdn.jwplayer.com' === host || 'content.jwplatform.com' === host || 'dashboard.jwplayer.com' === host ) {

			match = path.match( /\/playlists\/([A-Za-z0-9]{8})(?=$|[.\/])/ );
			if ( match ) {
				return { mediaId: match[ 1 ], mediaKind: 'playlist', playlistType: '' };
			}

			match = path.match( /\/(?:v2\/media|media|previews|manifests|players|videos|thumbs)\/([A-Za-z0-9]{8})(?=$|[-.\/])/ );
			if ( match ) {
				return { mediaId: match[ 1 ], mediaKind: 'media', playlistType: '' };
			}

			/*A JW Player address that does not point to a media: better to ask again than to play it as a file*/
			return null;
		}

		return { mediaId: text, mediaKind: 'url', playlistType: '' };
	}

	/**
	 * A readable message for the errors of the proxy
	 */
	function describeError( err ) {
		var code = err && err.code ? err.code : '';
		var data = err && err.data ? err.data : {};
		var settings = false;
		var message;
		var wait;

		switch ( code ) {
			case 'jwppp_auth':
				message = __( 'JW Player did not accept the credentials. Check Site ID and API v2 Secret in the plugin settings.', 'jwppp' );
				settings = true;
				break;
			case 'jwppp_not_configured':
				message = __( 'Set Site ID and API v2 Secret in the plugin settings to use your JW Player library.', 'jwppp' );
				settings = true;
				break;
			case 'jwppp_rate_limit':
				wait = parseInt( data.retry_after, 10 );
				message = wait > 0
					? sprintf(
						/* translators: %d: seconds to wait */
						_n( 'JW Player is receiving too many requests. Try again in %d second.', 'JW Player is receiving too many requests. Try again in %d seconds.', wait, 'jwppp' ),
						wait
					)
					: __( 'JW Player is receiving too many requests. Try again in a few seconds.', 'jwppp' );
				break;
			case 'jwppp_timeout':
				message = __( 'JW Player took too long to respond. Try again in a moment.', 'jwppp' );
				break;
			case 'jwppp_unreachable':
				message = __( 'JW Player cannot be reached from your site right now. Try again later.', 'jwppp' );
				break;
			case 'jwppp_not_found':
				message = __( 'Not found in your JW Player library.', 'jwppp' );
				break;
			case 'rest_forbidden':
			case 'rest_cookie_invalid_nonce':
				message = __( 'You are not allowed to use the JW Player library, or your session has expired. Reload the page and try again.', 'jwppp' );
				break;
			case 'fetch_error':
			case 'offline_error':
				message = __( 'Network error. Check your connection and try again.', 'jwppp' );
				break;
			default:
				message = err && err.message ? err.message : __( 'Something went wrong while contacting JW Player.', 'jwppp' );
		}

		return { code: code, message: message, settings: settings };
	}

	/* ------------------------------------------------------------------ *
	 * Small UI pieces
	 * ------------------------------------------------------------------ */

	var blockIcon = el(
		'svg',
		{ viewBox: '0 0 24 24', width: 24, height: 24, xmlns: 'http://www.w3.org/2000/svg', 'aria-hidden': true, focusable: false },
		el( 'path', {
			fillRule: 'evenodd',
			d: 'M4 5h16c.6 0 1 .4 1 1v12c0 .6-.4 1-1 1H4c-.6 0-1-.4-1-1V6c0-.6.4-1 1-1zm5 3.5v7l6-3.5-6-3.5z',
		} )
	);

	/**
	 * Error notice with the actions that make sense for the error
	 */
	function ErrorNotice( props ) {
		var info = describeError( props.error );
		var actions = [];

		if ( info.settings && config.settingsUrl ) {
			actions.push( {
				label: __( 'Open plugin settings', 'jwppp' ),
				onClick: function () {
					openExternal( config.settingsUrl );
				},
			} );
		}

		if ( props.onRetry && 'rest_forbidden' !== info.code && 'jwppp_not_configured' !== info.code ) {
			actions.push( {
				label: __( 'Try again', 'jwppp' ),
				onClick: props.onRetry,
			} );
		}

		return el(
			Notice,
			{ status: 'error', isDismissible: false, className: 'jwppp-block-notice', actions: actions },
			info.message
		);
	}

	/**
	 * Poster that disappears when the image cannot be loaded
	 */
	function PosterImage( props ) {
		var failed = useState( false );

		if ( ! props.src || failed[ 0 ] ) {
			return null;
		}

		return el( 'img', {
			className: 'jwppp-block-poster',
			src: props.src,
			alt: '',
			loading: 'lazy',
			onError: function () {
				failed[ 1 ]( true );
			},
		} );
	}

	/**
	 * Field to paste a media ID or a URL
	 */
	function PasteForm( props ) {
		var valueState = useState( '' );
		var errorState = useState( '' );
		var value = valueState[ 0 ];

		function submit() {
			var parsed = parseMediaInput( value );

			if ( ! parsed ) {
				errorState[ 1 ]( __( 'This is not a JW Player media ID (8 characters), a JW Player link or a valid http(s) URL.', 'jwppp' ) );
				return;
			}

			errorState[ 1 ]( '' );
			props.onSubmit( parsed );
		}

		var formState = {
			className: 'jwppp-block-paste',
			onSubmit: function ( event ) {
				event.preventDefault();
				submit();
			},
		};

		var children = [
			el( TextControl, {
				key: 'input',
				label: __( 'Media ID or URL', 'jwppp' ),
				value: value,
				placeholder: __( 'Media ID, JW Player link or video URL', 'jwppp' ),
				help: __( 'Use an 8 characters ID from your JW Player library, or the URL of a self-hosted video.', 'jwppp' ),
				onChange: function ( next ) {
					valueState[ 1 ]( next );
					errorState[ 1 ]( '' );
				},
				autoFocus: props.autoFocus,
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			errorState[ 0 ] ? el( Notice, { key: 'error', status: 'error', isDismissible: false, className: 'jwppp-block-notice' }, errorState[ 0 ] ) : null,
			el(
				'div',
				{ key: 'actions', className: 'jwppp-block-actions' },
				el( Button, { variant: 'primary', type: 'submit', disabled: ! value.trim() }, __( 'Use this ID or URL', 'jwppp' ) ),
				props.onCancel ? el( Button, { variant: 'tertiary', onClick: props.onCancel }, __( 'Cancel', 'jwppp' ) ) : null
			),
		];

		/*The children keep a fixed order, the keys avoid rebuilding the input while the error appears*/
		return el.apply( null, [ 'form', formState ].concat( children ) );
	}

	/* ------------------------------------------------------------------ *
	 * Library modal
	 * ------------------------------------------------------------------ */

	/**
	 * Search, results grid and "Load more" for videos or playlists
	 */
	function LibraryList( props ) {
		var isMedia = 'media' === props.kind;
		var searchState = useState( '' );
		var queryState = useState( '' );
		var reloadState = useState( 0 );
		var listState = useState( { items: [], page: 0, hasMore: false, loading: true, error: null } );
		var requestId = useRef( 0 );
		var search = searchState[ 0 ];
		var list = listState[ 0 ];

		/*Debounce: the search starts 300 ms after the last key*/
		useEffect( function () {
			var timer = window.setTimeout( function () {
				queryState[ 1 ]( search );
			}, 300 );

			return function () {
				window.clearTimeout( timer );
			};
		}, [ search ] );

		function fetchPage( page, append ) {
			var id = ++requestId.current;

			listState[ 1 ]( function ( prev ) {
				return {
					items: append ? prev.items : [],
					page: append ? prev.page : 0,
					hasMore: append ? prev.hasMore : false,
					loading: true,
					error: null,
				};
			} );

			apiGet( isMedia ? '/media' : '/playlists', {
				search: queryState[ 0 ],
				page: page,
				per_page: PER_PAGE,
			} ).then(
				function ( response ) {
					if ( id !== requestId.current ) {
						return;
					}
					listState[ 1 ]( function ( prev ) {
						return {
							items: append ? prev.items.concat( response.items || [] ) : response.items || [],
							page: page,
							hasMore: !! response.has_more,
							loading: false,
							error: null,
						};
					} );
				},
				function ( error ) {
					if ( id !== requestId.current ) {
						return;
					}
					listState[ 1 ]( function ( prev ) {
						return { items: prev.items, page: prev.page, hasMore: false, loading: false, error: error || {} };
					} );
				}
			);
		}

		/*New search, or retry: back to the first page*/
		useEffect( function () {
			fetchPage( 1, false );

			return function () {
				requestId.current++;
			};
		}, [ queryState[ 0 ], reloadState[ 0 ] ] );

		var cards = list.items.map( function ( item ) {
			var title = item.title || item.id;
			var meta = [];

			if ( isMedia ) {
				if ( item.duration > 0 ) {
					meta.push( formatDuration( item.duration ) );
				}
				if ( item.status && 'ready' !== item.status ) {
					meta.push( item.status );
				}
			} else if ( item.playlist_type ) {
				meta.push( item.playlist_type.replace( /_/g, ' ' ) );
			}

			return el(
				'li',
				{ key: item.id, className: 'jwppp-block-card-item' },
				el(
					'button',
					{
						type: 'button',
						className: 'jwppp-block-card',
						onClick: function () {
							props.onSelect( item );
						},
					},
					el(
						'span',
						{ className: 'jwppp-block-card__thumb' },
						isMedia ? el( PosterImage, { src: item.poster } ) : el( 'span', { className: 'jwppp-block-card__list-icon', 'aria-hidden': true }, blockIcon )
					),
					el( 'span', { className: 'jwppp-block-card__title' }, title ),
					meta.length ? el( 'span', { className: 'jwppp-block-card__meta' }, meta.join( ' · ' ) ) : null
				)
			);
		} );

		return el(
			'div',
			{ className: 'jwppp-block-library' },
			el( TextControl, {
				label: isMedia ? __( 'Search videos', 'jwppp' ) : __( 'Search playlists', 'jwppp' ),
				hideLabelFromVision: true,
				type: 'search',
				placeholder: __( 'Search by title or ID', 'jwppp' ),
				value: search,
				onChange: searchState[ 1 ],
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			list.error
				? el( ErrorNotice, {
					error: list.error,
					onRetry: function () {
						reloadState[ 1 ]( reloadState[ 0 ] + 1 );
					},
				} )
				: null,
			cards.length ? el( 'ul', { className: 'jwppp-block-grid' }, cards ) : null,
			! list.loading && ! list.error && ! cards.length
				? el( 'p', { className: 'jwppp-block-empty' }, isMedia ? __( 'No videos found.', 'jwppp' ) : __( 'No playlists found.', 'jwppp' ) )
				: null,
			list.loading ? el( 'div', { className: 'jwppp-block-loading' }, el( Spinner, null ) ) : null,
			list.hasMore && ! list.loading
				? el(
					'div',
					{ className: 'jwppp-block-more' },
					el(
						Button,
						{
							variant: 'secondary',
							onClick: function () {
								fetchPage( list.page + 1, true );
							},
						},
						__( 'Load more', 'jwppp' )
					)
				)
				: null
		);
	}

	/**
	 * The modal: videos, playlists, or paste an ID
	 */
	function LibraryModal( props ) {
		var tabState = useState( props.initialTab || 'media' );
		var tab = tabState[ 0 ];
		var tabs = [
			{ name: 'media', label: __( 'Videos', 'jwppp' ) },
			{ name: 'playlist', label: __( 'Playlists', 'jwppp' ) },
			{ name: 'paste', label: __( 'Paste ID or URL', 'jwppp' ) },
		];

		var body;

		if ( 'paste' === tab ) {
			body = el( PasteForm, { onSubmit: props.onPaste, autoFocus: true } );
		} else if ( 'playlist' === tab ) {
			body = el( LibraryList, { key: 'playlist', kind: 'playlist', onSelect: props.onSelectPlaylist } );
		} else {
			body = el( LibraryList, { key: 'media', kind: 'media', onSelect: props.onSelectMedia } );
		}

		return el(
			Modal,
			{
				title: __( 'JW Player library', 'jwppp' ),
				onRequestClose: props.onClose,
				className: 'jwppp-block-modal',
				size: 'large',
			},
			el(
				'div',
				{ className: 'jwppp-block-tabs', role: 'tablist' },
				tabs.map( function ( item ) {
					return el(
						Button,
						{
							key: item.name,
							role: 'tab',
							'aria-selected': item.name === tab,
							variant: item.name === tab ? 'primary' : 'secondary',
							onClick: function () {
								tabState[ 1 ]( item.name );
							},
						},
						item.label
					);
				} )
			),
			body
		);
	}

	/* ------------------------------------------------------------------ *
	 * Data hooks
	 * ------------------------------------------------------------------ */

	var playersPromise = null;

	function loadPlayers() {
		if ( ! playersPromise ) {
			playersPromise = apiGet( '/players' ).catch( function ( error ) {
				playersPromise = null;
				throw error;
			} );
		}
		return playersPromise;
	}

	/**
	 * Cloud players, loaded once for all the blocks of the page
	 */
	function usePlayers( enabled ) {
		var state = useState( { data: null, error: null } );

		useEffect( function () {
			var cancelled = false;

			if ( ! enabled ) {
				return undefined;
			}

			loadPlayers().then(
				function ( data ) {
					if ( ! cancelled ) {
						state[ 1 ]( { data: data, error: null } );
					}
				},
				function ( error ) {
					if ( ! cancelled ) {
						state[ 1 ]( { data: null, error: error || {} } );
					}
				}
			);

			return function () {
				cancelled = true;
			};
		}, [ enabled ] );

		return state[ 0 ];
	}

	/**
	 * The details of the video, for the preview: status and fresh title
	 */
	function useMediaInfo( id, enabled ) {
		var state = useState( { id: '', item: null, error: null } );

		useEffect( function () {
			var cancelled = false;

			if ( ! enabled || ! id ) {
				return undefined;
			}

			apiGet( '/media/' + encodeURIComponent( id ) ).then(
				function ( item ) {
					if ( ! cancelled ) {
						state[ 1 ]( { id: id, item: item, error: null } );
					}
				},
				function ( error ) {
					if ( ! cancelled ) {
						state[ 1 ]( { id: id, item: null, error: error || {} } );
					}
				}
			);

			return function () {
				cancelled = true;
			};
		}, [ id, enabled ] );

		/*Ignore the answer of a previous video*/
		return state[ 0 ].id === id ? state[ 0 ] : { id: id, item: null, error: null };
	}

	/* ------------------------------------------------------------------ *
	 * Preview
	 * ------------------------------------------------------------------ */

	function Preview( props ) {
		var attributes = props.attributes;
		var item = props.info.item;
		var kind = attributes.mediaKind;
		var title = attributes.title || ( item && item.title ) || '';
		var poster = attributes.poster || ( item && item.poster ) || '';
		var duration = formatDuration( attributes.duration || ( item && item.duration ) );
		var notices = [];
		var kindLabel;

		if ( ! poster && 'media' === kind && config.posterTemplate ) {
			poster = config.posterTemplate.replace( '{id}', attributes.mediaId );
		}

		if ( 'playlist' === kind ) {
			kindLabel = __( 'Playlist', 'jwppp' );
			if ( attributes.playlistType ) {
				kindLabel += ' (' + attributes.playlistType.replace( /_/g, ' ' ) + ')';
			}
		} else if ( 'url' === kind ) {
			kindLabel = __( 'Self-hosted video', 'jwppp' );
		} else {
			kindLabel = __( 'JW Player video', 'jwppp' );
		}

		if ( item && item.status && 'ready' !== item.status ) {
			notices.push(
				el(
					Notice,
					{ key: 'status', status: 'warning', isDismissible: false, className: 'jwppp-block-notice' },
					'failed' === item.status
						? __( 'JW Player could not process this video. Replace it or check it in the JW Player dashboard.', 'jwppp' )
						: sprintf(
							/* translators: %s: the status of the video in JW Player */
							__( 'This video is not ready yet (status: %s). It may not play on the site until JW Player has finished processing it.', 'jwppp' ),
							item.status
						)
				)
			);
		}

		if ( props.info.error && 'jwppp_not_found' === props.info.error.code ) {
			notices.push(
				el(
					Notice,
					{ key: 'missing', status: 'warning', isDismissible: false, className: 'jwppp-block-notice' },
					__( 'This ID was not found in your JW Player library. If it is a playlist, use Replace and choose it from the Playlists tab.', 'jwppp' )
				)
			);
		}

		return el(
			'div',
			{ className: 'jwppp-block-preview' },
			el(
				'div',
				{
					className: 'jwppp-block-preview__frame',
					style: { aspectRatio: ratioToCss( attributes.aspectRatio ), maxWidth: widthToCss( attributes.width ) },
				},
				el( PosterImage, { key: poster, src: poster } ),
				el( 'span', { className: 'jwppp-block-preview__play', 'aria-hidden': true }, blockIcon ),
				duration ? el( 'span', { className: 'jwppp-block-preview__duration' }, duration ) : null
			),
			el(
				'div',
				{ className: 'jwppp-block-preview__meta' },
				title ? el( 'strong', { className: 'jwppp-block-preview__title' }, title ) : null,
				el(
					'span',
					{ className: 'jwppp-block-preview__sub' },
					kindLabel + ' · ' + attributes.mediaId
				)
			),
			notices
		);
	}

	/* ------------------------------------------------------------------ *
	 * Inspector panels
	 * ------------------------------------------------------------------ */

	function withCurrent( options, current ) {
		var found = options.some( function ( option ) {
			return option.value === current;
		} );

		return found || ! current ? options : options.concat( [ { label: current, value: current } ] );
	}

	function renderPlayerPanel( props, players ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var isUrl = 'url' === attributes.mediaKind;
		var controls = [];

		if ( config.isCloudLibrary && config.configured && ! isUrl ) {

			var playerOptions = [];
			var defaultName = '';

			if ( players.data ) {
				( players.data.items || [] ).forEach( function ( player ) {
					playerOptions.push( { label: player.name || player.id, value: player.id } );
					if ( player.id === players.data.default_id ) {
						defaultName = player.name || player.id;
					}
				} );
			}

			playerOptions.unshift( {
				label: defaultName
					? sprintf(
						/* translators: %s: the name of the default player */
						__( 'Default player (%s)', 'jwppp' ),
						defaultName
					)
					: __( 'Default player', 'jwppp' ),
				value: '',
			} );

			controls.push(
				el( SelectControl, {
					key: 'player',
					label: __( 'Player', 'jwppp' ),
					value: attributes.playerId || '',
					options: withCurrent( playerOptions, attributes.playerId ),
					onChange: function ( value ) {
						setAttributes( { playerId: value || undefined } );
					},
					help: players.error
						? describeError( players.error ).message
						: __( 'The cloud player used for this video. The default one is set in the plugin settings.', 'jwppp' ),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} )
			);
		}

		controls.push(
			el( SelectControl, {
				key: 'ratio',
				label: __( 'Aspect ratio', 'jwppp' ),
				value: attributes.aspectRatio || '16:9',
				options: withCurrent(
					[
						{ label: '16:9', value: '16:9' },
						{ label: '21:9', value: '21:9' },
						{ label: '4:3', value: '4:3' },
						{ label: '3:2', value: '3:2' },
						{ label: '1:1', value: '1:1' },
						{ label: '9:16', value: '9:16' },
					],
					attributes.aspectRatio
				),
				onChange: function ( value ) {
					setAttributes( { aspectRatio: value } );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( TextControl, {
				key: 'width',
				label: __( 'Maximum width', 'jwppp' ),
				value: attributes.width || '',
				placeholder: __( 'Full width', 'jwppp' ),
				help: __( 'A number is pixels. You can also use %, em, rem or vw, for example 640, 50% or 40rem.', 'jwppp' ),
				onChange: function ( value ) {
					setAttributes( { width: value.trim() || undefined } );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} )
		);

		/*Like the video box: title and description for every source, the poster only for self-hosted videos (JW ones always use their own)*/
		controls.push(
			el( TextControl, {
				key: 'title',
				label: __( 'Video title', 'jwppp' ),
				value: attributes.title || '',
				onChange: function ( value ) {
					setAttributes( { title: value || undefined } );
				},
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} ),
			el( TextareaControl, {
				key: 'description',
				label: __( 'Video description', 'jwppp' ),
				value: attributes.description || '',
				help: isUrl ? undefined : __( 'Title and description are used for search engines. The player shows the ones set in JW Player.', 'jwppp' ),
				rows: 4,
				onChange: function ( value ) {
					setAttributes( { description: value || undefined } );
				},
				__nextHasNoMarginBottom: true,
			} )
		);

		if ( isUrl ) {
			controls.push( renderPosterControl( props ) );
		}

		return el( PanelBody, { key: 'player', title: __( 'Player', 'jwppp' ), initialOpen: true }, el( 'div', { className: 'jwppp-block-fields' }, controls ) );
	}

	/**
	 * Poster of a self-hosted video: from the WordPress media library or by URL, with preview and remove
	 */
	function renderPosterControl( props ) {
		var poster = props.attributes.poster || '';
		var setPoster = function ( url ) {
			props.setAttributes( { poster: url || undefined } );
		};
		var picker = MediaUpload && MediaUploadCheck
			? el(
				MediaUploadCheck,
				null,
				el( MediaUpload, {
					allowedTypes: [ 'image' ],
					onSelect: function ( media ) {
						setPoster( media && media.url ? media.url : '' );
					},
					render: function ( renderProps ) {
						return el(
							Button,
							{ variant: 'secondary', onClick: renderProps.open },
							poster ? __( 'Replace image', 'jwppp' ) : __( 'Choose from media library', 'jwppp' )
						);
					},
				} )
			)
			: null;

		return el(
			'div',
			{ key: 'poster', className: 'jwppp-block-poster-field' },
			el( 'span', { className: 'components-base-control__label' }, __( 'Video poster image', 'jwppp' ) ),
			poster ? el( PosterImage, { key: poster, src: poster } ) : null,
			el(
				'div',
				{ className: 'jwppp-block-actions' },
				picker,
				poster
					? el(
						Button,
						{
							variant: 'tertiary',
							isDestructive: true,
							onClick: function () {
								setPoster( '' );
							},
						},
						__( 'Remove', 'jwppp' )
					)
					: null
			),
			el( TextControl, {
				label: __( 'Poster image URL', 'jwppp' ),
				type: 'url',
				value: poster,
				onChange: setPoster,
				__nextHasNoMarginBottom: true,
				__next40pxDefaultSize: true,
			} )
		);
	}

	function renderPlaybackPanel( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;

		return el(
			PanelBody,
			{ key: 'playback', title: __( 'Playback', 'jwppp' ), initialOpen: true },
			el(
				'div',
				{ className: 'jwppp-block-fields' },
				el( SelectControl, {
					label: __( 'Autostart', 'jwppp' ),
					value: attributes.autostart || 'false',
					options: [
						{ label: __( 'Off', 'jwppp' ), value: 'false' },
						{ label: __( 'On', 'jwppp' ), value: 'true' },
						{ label: __( 'When the player is visible', 'jwppp' ), value: 'viewable' },
					],
					onChange: function ( value ) {
						setAttributes( { autostart: value } );
					},
					help: __( 'Browsers often block autoplay with sound: combine it with Mute.', 'jwppp' ),
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				el( ToggleControl, {
					label: __( 'Mute', 'jwppp' ),
					checked: !! attributes.mute,
					onChange: function ( value ) {
						setAttributes( { mute: !! value } );
					},
					__nextHasNoMarginBottom: true,
				} ),
				el( ToggleControl, {
					label: __( 'Repeat', 'jwppp' ),
					checked: !! attributes.repeat,
					onChange: function ( value ) {
						setAttributes( { repeat: !! value } );
					},
					__nextHasNoMarginBottom: true,
				} )
			)
		);
	}

	/* PREMIUM-START: the panels below exist only in the premium version. In the free version delete this block and the call to renderPremiumPanels in Edit. */

	function renderChaptersPanel( props ) {
		var chapters = Array.isArray( props.attributes.chapters ) ? props.attributes.chapters : [];

		function update( index, patch ) {
			props.setAttributes( {
				chapters: chapters.map( function ( chapter, i ) {
					return i === index ? Object.assign( {}, chapter, patch ) : chapter;
				} ),
			} );
		}

		function seconds( value ) {
			var parsed = parseFloat( value );
			return parsed > 0 ? parsed : 0;
		}

		var rows = chapters.map( function ( chapter, index ) {
			return el(
				'div',
				{ key: index, className: 'jwppp-block-chapter' },
				el( TextControl, {
					label: sprintf(
						/* translators: %d: the number of the chapter */
						__( 'Chapter %d title', 'jwppp' ),
						index + 1
					),
					value: chapter.title || '',
					onChange: function ( value ) {
						update( index, { title: value } );
					},
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
				} ),
				el(
					'div',
					{ className: 'jwppp-block-chapter__times' },
					el( TextControl, {
						label: __( 'Start (seconds)', 'jwppp' ),
						type: 'number',
						min: 0,
						value: String( chapter.start || 0 ),
						onChange: function ( value ) {
							update( index, { start: seconds( value ) } );
						},
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					el( TextControl, {
						label: __( 'End (seconds)', 'jwppp' ),
						type: 'number',
						min: 0,
						value: String( chapter.end || 0 ),
						onChange: function ( value ) {
							update( index, { end: seconds( value ) } );
						},
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} )
				),
				el(
					Button,
					{
						variant: 'link',
						isDestructive: true,
						onClick: function () {
							props.setAttributes( {
								chapters: chapters.filter( function ( unused, i ) {
									return i !== index;
								} ),
							} );
						},
					},
					__( 'Remove chapter', 'jwppp' )
				)
			);
		} );

		return el(
			PanelBody,
			{ key: 'chapters', title: __( 'Chapters', 'jwppp' ), initialOpen: false },
			el(
				'div',
				{ className: 'jwppp-block-fields' },
				rows,
				chapters.length
					? el( 'p', { className: 'components-base-control__help' }, __( 'A chapter without an end lasts until the next one. Chapters without a title are not shown.', 'jwppp' ) )
					: null,
				chapters.length < MAX_CHAPTERS
					? el(
						Button,
						{
							variant: 'secondary',
							onClick: function () {
								props.setAttributes( { chapters: chapters.concat( [ { start: 0, end: 0, title: '' } ] ) } );
							},
						},
						__( 'Add chapter', 'jwppp' )
					)
					: null
			)
		);
	}

	function renderPremiumPanels( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var adTags = Array.isArray( config.adTags ) ? config.adTags : [];
		var adsActive = config.adsActive && ! config.adsVar;
		var adChoice = !! adTags.length || adsActive;
		var panels = [];

		if ( 'playlist' === attributes.mediaKind ) {
			panels.push(
				el(
					PanelBody,
					{ key: 'carousel', title: __( 'Playlist carousel', 'jwppp' ), initialOpen: false },
					el( ToggleControl, {
						label: __( 'Show the carousel under the player', 'jwppp' ),
						checked: !! attributes.carousel,
						onChange: function ( value ) {
							setAttributes( { carousel: !! value } );
						},
						__nextHasNoMarginBottom: true,
					} )
				)
			);
		}

		if ( adChoice ) {
			var adOptions = [ { label: __( 'Default (plugin settings)', 'jwppp' ), value: '' } ]
				.concat(
					adTags.map( function ( tag ) {
						return { label: tag.label || tag.url, value: tag.url };
					} )
				);

			if ( adsActive ) {
				adOptions.push( { label: __( 'No ads', 'jwppp' ), value: 'no-ads' } );
			}

			panels.push(
				el(
					PanelBody,
					{ key: 'ads', title: __( 'Ads', 'jwppp' ), initialOpen: false },
					el( SelectControl, {
						label: __( 'Ad tag', 'jwppp' ),
						value: attributes.adTag || '',
						options: withCurrent( adOptions, attributes.adTag ),
						onChange: function ( value ) {
							setAttributes( { adTag: value || undefined } );
						},
						help: __( 'The ad tags are managed in the Ads tab of the plugin settings.', 'jwppp' ),
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} )
				)
			);
		}

		/*JW Player videos have their chapters in the dashboard: this is for the self-hosted ones*/
		if ( 'url' === attributes.mediaKind ) {
			panels.push( renderChaptersPanel( props ) );
		}

		return panels;
	}

	/* PREMIUM-END */

	/* ------------------------------------------------------------------ *
	 * Edit
	 * ------------------------------------------------------------------ */

	function Edit( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var modalState = useState( '' );
		var pasteState = useState( false );
		var modal = modalState[ 0 ];
		var blockProps = useBlockProps( { className: 'jwppp-block-editor' } );
		var hasMedia = !! attributes.mediaId;
		var kind = attributes.mediaKind || 'media';
		var info = useMediaInfo( attributes.mediaId, hasMedia && 'media' === kind && !! config.configured );
		var players = usePlayers( hasMedia && 'url' !== kind && !! config.isCloudLibrary && !! config.configured );

		function close() {
			modalState[ 1 ]( '' );
		}

		function onSelectMedia( item ) {
			setAttributes( {
				mediaId: item.id,
				mediaKind: 'media',
				playlistType: undefined,
				title: item.title || undefined,
				description: item.description || undefined,
				poster: item.poster || undefined,
				duration: item.duration > 0 ? item.duration : undefined,
			} );
			close();
		}

		function onSelectPlaylist( item ) {
			setAttributes( {
				mediaId: item.id,
				mediaKind: 'playlist',
				playlistType: item.playlist_type || undefined,
				title: item.title || undefined,
				description: item.description || undefined,
				poster: undefined,
				duration: undefined,
			} );
			close();
		}

		function onPaste( parsed ) {
			setAttributes( {
				mediaId: parsed.mediaId,
				mediaKind: parsed.mediaKind,
				playlistType: parsed.playlistType || undefined,
				title: undefined,
				description: undefined,
				poster: undefined,
				duration: undefined,
			} );
			pasteState[ 1 ]( false );
			close();

			/*A pasted ID has no title yet and 8 characters can be a video or a playlist: ask the library*/
			if ( 'media' === parsed.mediaKind && config.configured ) {
				var pastedId = encodeURIComponent( parsed.mediaId );
				var stillThere = function () {
					var current = wp.data.select( 'core/block-editor' ).getBlockAttributes( props.clientId );
					return current && current.mediaId === parsed.mediaId;
				};

				apiGet( '/media/' + pastedId ).then( function ( item ) {
					if ( item && stillThere() ) {
						setAttributes( {
							title: item.title || undefined,
							description: item.description || undefined,
							poster: item.poster || undefined,
							duration: item.duration > 0 ? item.duration : undefined,
						} );
					}
				}, function ( error ) {
					if ( ! error || 'jwppp_not_found' !== error.code ) {
						return;
					}

					apiGet( '/playlists/' + pastedId ).then( function ( item ) {
						if ( item && stillThere() ) {
							setAttributes( {
								mediaKind: 'playlist',
								playlistType: item.playlist_type || undefined,
								title: item.title || undefined,
								description: item.description || undefined,
							} );
						}
					}, function () {} );
				} );
			}
		}

		function replaceTab() {
			if ( ! config.configured ) {
				return 'paste';
			}
			return 'playlist' === kind ? 'playlist' : 'media';
		}

		var modalElement = modal
			? el( LibraryModal, {
				initialTab: modal,
				onClose: close,
				onSelectMedia: onSelectMedia,
				onSelectPlaylist: onSelectPlaylist,
				onPaste: onPaste,
			} )
			: null;

		if ( ! hasMedia ) {
			return el(
				'div',
				blockProps,
				el(
					Placeholder,
					{
						icon: blockIcon,
						label: __( 'JW Player', 'jwppp' ),
						instructions: __( 'Add a video or a playlist from your JW Player library.', 'jwppp' ),
						className: 'jwppp-block-placeholder',
					},
					pasteState[ 0 ]
						? el( PasteForm, {
							autoFocus: true,
							onSubmit: onPaste,
							onCancel: function () {
								pasteState[ 1 ]( false );
							},
						} )
						: el(
							'div',
							{ className: 'jwppp-block-actions' },
							el(
								Button,
								{
									variant: 'primary',
									disabled: ! config.configured,
									onClick: function () {
										modalState[ 1 ]( 'media' );
									},
								},
								__( 'Choose from JW library', 'jwppp' )
							),
							el(
								Button,
								{
									variant: 'secondary',
									onClick: function () {
										pasteState[ 1 ]( true );
									},
								},
								__( 'Paste ID or URL', 'jwppp' )
							),
							config.dashboardUrl
								? el(
									Button,
									{
										variant: 'tertiary',
										onClick: function () {
											openExternal( config.dashboardUrl );
										},
									},
									__( 'Open JW dashboard', 'jwppp' )
								)
								: null
						),
					! config.configured
						? el(
							Notice,
							{
								status: 'warning',
								isDismissible: false,
								className: 'jwppp-block-notice',
								actions: config.settingsUrl
									? [
										{
											label: __( 'Open plugin settings', 'jwppp' ),
											onClick: function () {
												openExternal( config.settingsUrl );
											},
										},
									]
									: [],
							},
							__( 'To browse your JW Player library, set Site ID and API v2 Secret in the plugin settings. You can still paste an ID or a URL.', 'jwppp' )
						)
						: null
				),
				modalElement
			);
		}

		return el(
			Fragment,
			null,
			el(
				BlockControls,
				{ group: 'block' },
				el(
					ToolbarGroup,
					null,
					el(
						ToolbarButton,
						{
							onClick: function () {
								modalState[ 1 ]( replaceTab() );
							},
						},
						__( 'Replace', 'jwppp' )
					),
					'url' !== kind && config.dashboardUrl
						? el(
							ToolbarButton,
							{
								onClick: function () {
									openExternal( config.dashboardUrl );
								},
							},
							__( 'Open in JW dashboard', 'jwppp' )
						)
						: null
				)
			),
			el(
				InspectorControls,
				null,
				renderPlayerPanel( props, players ),
				renderPlaybackPanel( props ),
				renderPremiumPanels( props ) /* PREMIUM: remove this line in the free version */
			),
			el( 'div', blockProps, el( Preview, { attributes: attributes, info: info } ), modalElement )
		);
	}

	/* ------------------------------------------------------------------ *
	 * Transforms from the shortcodes
	 * ------------------------------------------------------------------ */

	/*No transform from [jwp-video] and [jw7-video]: their video is in the post meta (p and n), the editor
	  cannot read it and the block would start empty, so pasting the shortcode or converting a Classic block
	  would remove the video from the page. Those shortcodes stay as they are and keep working.*/

	/*[jwplayer ID] or [jwplayer file="URL"]*/
	function oldShortcodeValue( attrs ) {
		attrs = attrs || {};
		var value = attrs.numeric && attrs.numeric.length ? attrs.numeric[ 0 ] : ( attrs.named || {} ).file;
		return parseMediaInput( value );
	}

	var transforms = {
		from: [
			{
				type: 'shortcode',
				tag: 'jwplayer',
				/*A value the block cannot read stays a shortcode, instead of becoming an empty block*/
				isMatch: function ( attrs ) {
					return !! oldShortcodeValue( attrs );
				},
				attributes: {
					mediaId: {
						type: 'string',
						shortcode: function ( attrs ) {
							var parsed = oldShortcodeValue( attrs );
							return parsed ? parsed.mediaId : undefined;
						},
					},
					mediaKind: {
						type: 'string',
						shortcode: function ( attrs ) {
							var parsed = oldShortcodeValue( attrs );
							return parsed ? parsed.mediaKind : undefined;
						},
					},
					playlistType: {
						type: 'string',
						shortcode: function ( attrs ) {
							var parsed = oldShortcodeValue( attrs );
							return parsed && parsed.playlistType ? parsed.playlistType : undefined;
						},
					},
				},
			},
		],
	};

	wp.blocks.registerBlockType( 'jwppp/player', {
		edit: Edit,
		save: function () {
			return null;
		},
		transforms: transforms,
	} );
}( window.wp, window ) );
