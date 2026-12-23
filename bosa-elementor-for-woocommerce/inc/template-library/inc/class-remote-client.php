<?php
/**
 * HTTP client for the BEW Template Kits Demo Manager REST API.
 *
 * @package Bosa_Elementor_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles all outbound HTTP requests to the remote template service.
 *
 * Since 2.1.4 a client can hold an ordered list of template sources (see
 * bosa_ewc_get_template_sources()). Each request tries them in order and
 * returns the first successful answer, so a site whose server is blocked by
 * one source can still load templates from the next one. Two source types:
 *
 * - 'hub':    the Template Kits Demo Manager REST API (content-hub/v1).
 * - 'static': plain JSON files with the same response shape, e.g. on
 *             Cloudflare Pages (templates.json, import/{id}.json,
 *             categories.json, kits/{id}/items.json).
 */
class Bosa_Ewc_Remote_Client {

	/** Seconds before an outbound request times out. */
	const TIMEOUT = 30;

	/** @var string|null Last request URL (for diagnostics). */
	private $last_request_url = null;

	/** @var string|null Last transport or parse error message. */
	private $last_error = null;

	/** @var string Base URL of the first source, without trailing slash. */
	private $base_url;

	/** @var string Optional API key sent as a custom header. */
	private $api_key;

	/** @var array[] Ordered sources: each [ 'type' => 'hub'|'static', 'url' => string ]. */
	private $sources = [];

	/** @var array Source the current request is being sent to. */
	private $current_source = [];

	/**
	 * @param string       $base_url Remote site URL.
	 * @param string       $api_key  Optional API key for license-gated content.
	 * @param array[]|null $sources  Optional ordered source list. Null keeps
	 *                               the pre-2.1.4 behaviour: one hub source
	 *                               at $base_url.
	 */
	public function __construct( $base_url, $api_key = '', $sources = null ) {
		$this->base_url = untrailingslashit( esc_url_raw( $base_url ) );
		$this->api_key  = sanitize_text_field( $api_key );

		if ( is_array( $sources ) ) {
			foreach ( $sources as $source ) {
				$url = isset( $source['url'] ) ? untrailingslashit( esc_url_raw( (string) $source['url'] ) ) : '';
				if ( '' === $url ) {
					continue;
				}
				$this->sources[] = [
					'type' => ( isset( $source['type'] ) && 'static' === $source['type'] ) ? 'static' : 'hub',
					'url'  => $url,
				];
			}
		}

		if ( empty( $this->sources ) ) {
			$this->sources[] = [ 'type' => 'hub', 'url' => $this->base_url ];
		}

		$this->current_source = $this->sources[0];
	}

	/**
	 * Client for the Template Library, using every configured source in order.
	 *
	 * @return self
	 */
	public static function for_library() {
		return new self( BEW_TL_REMOTE_URL, BEW_TL_API_KEY, bosa_ewc_get_template_sources() );
	}

	/**
	 * Fetch the combined template list (pages + sections).
	 *
	 * @param array $args Optional query args: per_page, page, category, s, is_free.
	 * @return array|WP_Error
	 */
	public function fetch_templates( $args = [] ) {
		return $this->with_failover( function () use ( $args ) {
			if ( $this->is_static() ) {
				return $this->static_templates( $args );
			}
			return $this->get( '/templates', $args );
		} );
	}

	/**
	 * Fetch templates for a specific type.
	 *
	 * The hub only exposes a single combined /templates listing route (no
	 * per-type endpoints), so a specific type is fetched the same way as
	 * "all" and then filtered locally by the item's `type` field. Note this
	 * filters after the hub's own per_page limit is applied, so a small
	 * per_page value mixed with a type filter can return fewer items than
	 * actually exist remotely for that type.
	 *
	 * @param string $type One of: kit, page, section. Empty uses /templates.
	 * @param array  $args Optional query args.
	 * @return array|WP_Error
	 */
	public function fetch_by_type( $type, $args = [] ) {
		$type = sanitize_key( $type );

		if ( '' === $type ) {
			return $this->fetch_templates( $args );
		}

		$result = $this->fetch_templates( $args );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array_values( array_filter( $result, function ( $item ) use ( $type ) {
			return isset( $item['type'] ) && $type === $item['type'];
		} ) );
	}

	/**
	 * Fetch the kits list.
	 *
	 * @param array $args Optional query args.
	 * @return array|WP_Error
	 */
	public function fetch_kits( $args = [] ) {
		return $this->fetch_by_type( 'kit', $args );
	}

	/**
	 * Fetch available categories from the remote service.
	 *
	 * @return array|WP_Error
	 */
	public function fetch_categories() {
		return $this->with_failover( function () {
			if ( $this->is_static() ) {
				return $this->request_get( $this->current_source['url'] . '/categories.json' );
			}
			return $this->get( '/categories' );
		} );
	}

	/**
	 * Fetch a kit's own page/section items directly (older kits whose
	 * catalog row has no included_pages/included_sections to resolve
	 * locally -- see class-api.php's get_remote_kit_items_response()).
	 *
	 * @param int $kit_id Remote kit post ID.
	 * @return array|WP_Error
	 */
	public function fetch_kit_items( $kit_id ) {
		$kit_id = absint( $kit_id );

		return $this->with_failover( function () use ( $kit_id ) {
			if ( $this->is_static() ) {
				return $this->request_get( $this->current_source['url'] . '/kits/' . $kit_id . '/items.json' );
			}
			return $this->get( '/kits/' . $kit_id . '/items' );
		} );
	}

	/**
	 * Retrieve decoded Elementor JSON for a single template.
	 *
	 * @param int $template_id Remote post ID.
	 * @return array|WP_Error
	 */
	public function import_template( $template_id ) {
		$template_id = absint( $template_id );

		return $this->with_failover( function () use ( $template_id ) {
			if ( $this->is_static() ) {
				return $this->request_get( $this->current_source['url'] . '/import/' . $template_id . '.json' );
			}

			$url = $this->endpoint( '/import' );
			$this->last_request_url = $url;
			$response = wp_remote_post( $url, array_merge(
				$this->http_args( 'POST' ),
				[ 'body' => [ 'template_id' => $template_id ] ]
			) );

			return $this->parse_response( $response );
		} );
	}

	/**
	 * Verify connectivity and that the combined templates API returns data.
	 *
	 * @return array{count:int}|WP_Error
	 */
	public function test_connection() {
		$result = $this->get( '/templates', [ 'per_page' => 1 ] );

		if ( is_wp_error( $result ) ) {
			$root = wp_remote_get( $this->base_url . '/wp-json', $this->http_args( 'GET' ) );
			if ( is_wp_error( $root ) ) {
				return $root;
			}

			$code = (int) wp_remote_retrieve_response_code( $root );
			if ( 200 !== $code ) {
				return new WP_Error(
					'bew_tl_connection_failed',
					/* translators: %d: HTTP status code */
					sprintf( __( 'Remote service returned unexpected status code: %d', 'bosa-elementor-for-woocommerce' ), $code )
				);
			}

			$detail = $this->last_error ?: $result->get_error_message();

			return new WP_Error(
				'bew_tl_templates_unreachable',
				sprintf(
					/* translators: 1: templates endpoint URL, 2: error detail */
					__( 'WordPress REST is reachable, but the template list could not be read from %1$s: %2$s', 'bosa-elementor-for-woocommerce' ),
					$this->last_request_url ?: $this->endpoint( '/templates' ),
					$detail
				)
			);
		}

		return [ 'count' => is_array( $result ) ? count( $result ) : 0 ];
	}

	/**
	 * @return string
	 */
	public function get_last_request_url() {
		return $this->last_request_url ? (string) $this->last_request_url : '';
	}

	/**
	 * @return string
	 */
	public function get_last_error() {
		return $this->last_error ? (string) $this->last_error : '';
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Run a request against each source in order until one succeeds.
	 *
	 * Records the outcome (see bosa_ewc_tl_set_fetch_status()) so the editor
	 * and System Status can tell "the server is unreachable" apart from
	 * "there are no templates".
	 *
	 * @param callable $request Runs one request against $this->current_source.
	 * @return mixed|WP_Error First successful result, or the last error.
	 */
	private function with_failover( callable $request ) {
		$error = null;

		foreach ( $this->sources as $source ) {
			$this->current_source = $source;
			$this->base_url       = $source['url'];

			$result = $request();

			if ( ! is_wp_error( $result ) ) {
				bosa_ewc_tl_set_fetch_status( true, $source['url'] );
				return $result;
			}

			$error = $result;
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( sprintf(
				'BEW template library: source %s failed (%s): %s',
				$source['url'],
				$this->get_last_request_url(),
				$result->get_error_message()
			) );
		}

		bosa_ewc_tl_set_fetch_status( false, $this->current_source['url'], $error );

		return $error;
	}

	/**
	 * @return bool
	 */
	private function is_static() {
		return isset( $this->current_source['type'] ) && 'static' === $this->current_source['type'];
	}

	/**
	 * Static source: the whole catalog lives in one templates.json file, so
	 * page 1 returns everything and later pages are empty. Category and
	 * search filters, done by the hub's query, are applied here instead.
	 *
	 * @param array $args Query args as sent to the hub.
	 * @return array|WP_Error
	 */
	private function static_templates( $args ) {
		$page = isset( $args['page'] ) ? absint( $args['page'] ) : 1;
		if ( $page > 1 ) {
			return [];
		}

		$items = $this->request_get( $this->current_source['url'] . '/templates.json' );
		if ( is_wp_error( $items ) ) {
			return $items;
		}

		$category = ! empty( $args['category'] ) ? sanitize_title( (string) $args['category'] ) : '';
		$search   = '';
		if ( ! empty( $args['search'] ) ) {
			$search = (string) $args['search'];
		} elseif ( ! empty( $args['s'] ) ) {
			$search = (string) $args['s'];
		}

		if ( '' === $category && '' === $search ) {
			return $items;
		}

		return array_values( array_filter( $items, function ( $item ) use ( $category, $search ) {
			if ( ! is_array( $item ) ) {
				return false;
			}
			if ( '' !== $category ) {
				$slugs = isset( $item['categories'] ) && is_array( $item['categories'] ) ? array_map( 'sanitize_title', $item['categories'] ) : [];
				if ( ! empty( $item['category'] ) ) {
					$slugs[] = sanitize_title( (string) $item['category'] );
				}
				if ( ! in_array( $category, $slugs, true ) ) {
					return false;
				}
			}
			if ( '' !== $search && false === stripos( isset( $item['title'] ) ? (string) $item['title'] : '', $search ) ) {
				return false;
			}
			return true;
		} ) );
	}

	/**
	 * @param string $path Path starting with a forward slash.
	 * @return string
	 */
	private function endpoint( $path ) {
		return $this->base_url . '/wp-json/content-hub/v1' . $path;
	}

	/**
	 * @return array
	 */
	private function request_headers() {
		$headers = [ 'Accept' => 'application/json' ];
		// The client key is for the hub only; static file hosts don't need it.
		if ( $this->api_key && ! $this->is_static() ) {
			$headers['X-Bosa-TK-Key'] = $this->api_key;
		}
		return $headers;
	}

	/**
	 * @param string $path Path starting with a forward slash.
	 * @param array  $args Query string parameters.
	 * @return array|WP_Error
	 */
	private function get( $path, $args = [] ) {
		// add_query_arg() does not encode values: a category such as
		// "Finance & Accounting" would otherwise split at the "&".
		$url = add_query_arg( rawurlencode_deep( array_filter( $args ) ), $this->endpoint( $path ) );
		return $this->request_get( $url );
	}

	/**
	 * @param string $url Full URL.
	 * @return array|WP_Error
	 */
	private function request_get( $url ) {
		$this->last_request_url = $url;
		$this->last_error       = null;

		$response = wp_remote_get( $url, $this->http_args( 'GET' ) );
		$parsed   = $this->parse_response( $response );

		if ( is_wp_error( $parsed ) ) {
			$this->last_error = $parsed->get_error_message();
		}

		return $parsed;
	}

	/**
	 * @param string $method HTTP method.
	 * @return array
	 */
	private function http_args( $method = 'GET' ) {
		$args = [
			'headers'     => $this->request_headers(),
			'timeout'     => self::TIMEOUT,
			'redirection' => 5,
			'user-agent'  => 'BosaElementorWooCommerce/' . ( defined( 'BEW_VERSION' ) ? BEW_VERSION : '1.0.0' ) . '; ' . home_url(),
		];

		return apply_filters( 'bosa_ewc_remote_http_args', $args, $method );
	}

	/**
	 * Accept only a 2xx JSON answer. Anything else (firewall challenge page,
	 * rate limit, HTML error page, invalid JSON) is returned as a WP_Error,
	 * never as an empty list, so it is not cached as "no templates".
	 *
	 * @param array|WP_Error $response
	 * @return array|WP_Error
	 */
	private function parse_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );

		if ( wp_remote_retrieve_header( $response, 'cf-mitigated' ) || ( in_array( $code, [ 403, 429, 503 ], true ) && false !== stripos( (string) wp_remote_retrieve_header( $response, 'server' ), 'cloudflare' ) ) ) {
			return new WP_Error(
				'bew_tl_remote_blocked',
				/* translators: %d: HTTP status code */
				sprintf( __( 'The template server\'s firewall blocked this site\'s request (HTTP %d).', 'bosa-elementor-for-woocommerce' ), $code ),
				[ 'status_code' => $code ]
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			return new WP_Error(
				'bew_tl_remote_http_error',
				/* translators: %d: HTTP status code */
				sprintf( __( 'Remote service returned status %d.', 'bosa-elementor-for-woocommerce' ), $code ),
				[ 'status_code' => $code ]
			);
		}

		$raw  = $this->normalize_response_body( wp_remote_retrieve_body( $response ) );
		$body = json_decode( $raw, true );

		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $body ) ) {
			return new WP_Error(
				'bew_tl_invalid_response',
				__( 'Invalid JSON from the remote template service.', 'bosa-elementor-for-woocommerce' ),
				[ 'status_code' => $code ]
			);
		}

		if ( isset( $body['data'] ) && is_array( $body['data'] ) ) {
			return $body['data'];
		}

		if ( array_values( $body ) === $body ) {
			return $body;
		}

		return new WP_Error(
			'bew_tl_invalid_response',
			__( 'Invalid response from the remote template service.', 'bosa-elementor-for-woocommerce' ),
			[ 'status_code' => $code ]
		);
	}

	/**
	 * Strip BOM / whitespace so json_decode succeeds on hub responses.
	 *
	 * @param string $body Raw HTTP body.
	 * @return string
	 */
	private function normalize_response_body( $body ) {
		$body = is_string( $body ) ? $body : '';

		// Loop rather than a single check -- a misconfigured upstream file
		// can concatenate more than one BOM (with or without whitespace
		// between them), and a single pass only strips whatever is
		// immediately at the very start.
		while ( true ) {
			$body = ltrim( $body );

			if ( 0 === strpos( $body, "\xEF\xBB\xBF" ) ) {
				$body = substr( $body, 3 );
				continue;
			}

			if ( 0 === strpos( $body, "\xFE\xFF" ) || 0 === strpos( $body, "\xFF\xFE" ) ) {
				$body = substr( $body, 2 );
				continue;
			}

			break;
		}

		return $body;
	}
}
