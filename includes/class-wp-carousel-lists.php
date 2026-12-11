<?php
/**
 * Load and cache public lists from lists.tadl.org.
 *
 * @package WP_Carousel
 */

defined( 'ABSPATH' ) || exit;

final class WP_Carousel_Lists {
	public const REFRESH_EVENT = 'wp_carousel_refresh_list';
	private const ORIGIN          = 'https://lists.tadl.org';
	private const MAX_ITEMS       = 100;
	private const ASPEN_HOSTS     = array( 'discover.tadl.org', 'discover.sbbdl.org', 'discover.kalkaskalibrary.org' );
	private const EVERGREEN_HOSTS = array( 'catalog.tadl.org', 'old.catalog.tadl.org', 'catalog.kalkaskalibrary.org' );
	private const GROUPED_WORK_ID = '/\A[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}-[a-z]{3}\z/i';
	private const EMPTY_LIST      = array(
		'name'       => '',
		'search'     => '',
		'items'      => array(),
		'fetched_at' => 0,
	);

	public static function normalize_url( string $url ): string {
		$parts = self::https_parts( trim( $url ) );
		if ( 'lists.tadl.org' !== ( $parts['host'] ?? '' ) ) {
			return '';
		}

		$path = $parts['path'] ?? '';
		if ( preg_match( '~\A/([a-z0-9][a-z0-9-]*/lists/[0-9]+)(?:/feed(?:\.json)?)?/?\z~', $path, $matches ) ) {
			return self::ORIGIN . '/' . $matches[1];
		}
		if ( ! in_array( $path, array( '/show_list', '/show_list.json', '/lists/show_slider' ), true ) ) {
			return '';
		}

		$codes   = array();
		$shuffle = false;
		foreach ( explode( '&', $parts['query'] ?? '' ) as $pair ) {
			list( $key, $value ) = array_pad( explode( '=', $pair, 2 ), 2, '' );
			$key                 = urldecode( $key );
			if ( 'code' === $key ) {
				$codes[] = urldecode( $value );
			} elseif ( 'shuffle' === $key ) {
				$shuffle = 'true' === urldecode( $value );
			}
		}
		return 1 === count( $codes ) ? self::from_key( $codes[0], $shuffle ) : '';
	}

	public static function from_key( string $key, bool $shuffle = false ): string {
		if ( '' === trim( $key ) || ! preg_match( '/\A[^\p{Cc}]{1,128}\z/u', $key ) ) {
			return '';
		}
		return self::ORIGIN . '/show_list.json?code=' . rawurlencode( $key ) . ( $shuffle ? '&shuffle=true' : '' );
	}

	public static function public_url( string $url ): string {
		$url = self::normalize_url( $url );
		if ( self::is_legacy( $url ) ) {
			return self::ORIGIN . '/lists/show_slider?' . wp_parse_url( self::endpoint( $url ), PHP_URL_QUERY );
		}
		return $url;
	}

	/**
	 * Retrieve a normalized list from the local cache, without making an HTTP request.
	 */
	public static function cached( string $url ): array {
		$url = self::normalize_url( $url );
		if ( '' === $url ) {
			return self::with_status( false );
		}
		$key = self::cache_key( $url );
		return self::with_status( get_transient( $key ), (float) get_transient( $key . '_failure' ) );
	}

	/**
	 * Share each source across carousels and retain the last good response during an outage.
	 */
	public static function get( string $url, bool $force = false ): array {
		$url = self::normalize_url( $url );
		if ( '' === $url ) {
			return self::with_status( false );
		}

		$key     = self::cache_key( $url );
		$failure = (float) get_transient( $key . '_failure' );
		$cached  = self::with_status( get_transient( $key ), $failure );
		if ( ! $force && ( 'fresh' === $cached['status'] || $failure + MINUTE_IN_SECONDS > microtime( true ) ) ) {
			return $cached;
		}

		if ( ! $force && 'stale' === $cached['status'] ) {
			if ( ! wp_next_scheduled( self::REFRESH_EVENT, array( $url ) ) ) {
				wp_schedule_single_event( time(), self::REFRESH_EVENT, array( $url ) );
			}
			return $cached;
		}
		return self::refresh( $url, $force, false );
	}

	public static function refresh_scheduled( string $url ): void {
		if ( '' !== $url && self::normalize_url( $url ) === $url ) {
			self::refresh( $url, false, true );
		}
	}

	public static function forget( string $url ): void {
		global $wpdb;
		$url = self::normalize_url( $url );
		if ( '' !== $url ) {
			$wpdb->delete( $wpdb->options, array( 'option_name' => self::cache_key( $url ) . '_lock' ) );
			wp_clear_scheduled_hook( self::REFRESH_EVENT, array( $url ) );
			delete_transient( self::cache_key( $url ) );
			delete_transient( self::cache_key( $url ) . '_failure' );
		}
	}

	private static function refresh( string $url, bool $force, bool $scheduled ): array {
		$key = self::cache_key( $url );
		global $wpdb;
		$token = self::acquire_refresh_lock( $key . '_lock' );
		if ( ! $token ) {
			$cached = self::cached( $url );
			if ( $force ) {
				$cached['status'] = 'busy';
			}
			return $cached;
		}
		try {
			$cached = self::cached( $url );
			if ( ! $force && ( 'fresh' === $cached['status'] || ( $scheduled && 'stale' !== $cached['status'] ) ||
				(float) get_transient( $key . '_failure' ) + MINUTE_IN_SECONDS > microtime( true ) ) ) {
				return $cached;
			}
			return self::fetch_list( $url, $key, $token );
		} finally {
			$wpdb->delete( $wpdb->options, array( 'option_name' => $key . '_lock', 'option_value' => $token ) );
		}
	}

	/** Claim an expiring lease using the unique option name, independently of the object cache. */
	private static function acquire_refresh_lock( string $name ): ?string {
		global $wpdb;
		$table = $wpdb->options;
		$token = ( time() + MINUTE_IN_SECONDS ) . ':' . wp_generate_uuid4();
		$inserted = $wpdb->query(
			$wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $table, $name, $token, 'no' )
		);
		if ( 1 !== $inserted ) {
			$old = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $table, $name ) );
			if ( ! is_string( $old ) || (int) $old >= time() ||
				1 !== $wpdb->update( $table, array( 'option_value' => $token ), array( 'option_name' => $name, 'option_value' => $old ) ) ) {
				return null;
			}
		}
		return $token;
	}

	private static function fetch_list( string $url, string $key, string $token ): array {
		global $wpdb;
		$started = microtime( true );
		$limit   = 2 * MB_IN_BYTES;
		$result  = self::fetch( self::endpoint( $url ), 3, $limit + 1 );
		$body    = 200 === wp_remote_retrieve_response_code( $result ) ? wp_remote_retrieve_body( $result ) : '';
		$list    = strlen( $body ) <= $limit ? self::parse( $body, self::is_legacy( $url ) ) : null;
		// A changed source revokes its lease, even when the worker still has the old list in memory.
		if ( $token !== $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, $key . '_lock' ) ) ) {
			return self::with_status( false );
		}
		if ( null === $list ) {
			// A failed request cannot replace a good response from another worker.
			$failure = max( $started, (float) get_transient( $key . '_failure' ) );
			set_transient( $key . '_failure', $failure, WEEK_IN_SECONDS );
			return self::with_status( get_transient( $key ), $failure );
		}

		$list['fetched_at']    = time();
		$list['fetch_started'] = $started;
		set_transient( $key, $list, WEEK_IN_SECONDS );
		if ( array_filter( array_column( $list['items'], 'image' ), array( self::class, 'is_warmable_cover' ) ) ) {
			WP_Carousel_Covers::queue( $url );
		}
		return self::with_status( $list, (float) get_transient( $key . '_failure' ) );
	}

	/**
	 * Issue a bounded, nonredirecting request to an expected Lists endpoint.
	 *
	 * @return array|WP_Error
	 */
	public static function fetch( string $url, int $timeout, int $max_bytes ) {
		$normalized = self::normalize_url( $url );
		if ( ! self::is_warmable_cover( $url ) && ( '' === $normalized || self::endpoint( $normalized ) !== $url ) ) {
			return new WP_Error( 'wp_carousel_invalid_request' );
		}

		// Some themes relax these checks globally. Scope the strict behavior to this request.
		$verify_ssl        = static function ( $verified, $requested_url ) use ( $url ) {
			return $url === $requested_url && ! $verified ? ABSPATH . WPINC . '/certificates/ca-bundle.crt' : $verified;
		};
		$reject_local_host = static function ( $external, $host, $requested_url ) use ( $url ) {
			return $url === $requested_url ? false : $external;
		};
		add_filter( 'https_ssl_verify', $verify_ssl, PHP_INT_MAX, 2 );
		add_filter( 'http_request_host_is_external', $reject_local_host, PHP_INT_MAX, 3 );
		try {
			return wp_safe_remote_get(
				$url,
				array(
					'redirection'         => 0,
					'sslverify'           => true,
					'timeout'             => $timeout,
					'limit_response_size' => $max_bytes,
				)
			);
		} finally {
			remove_filter( 'https_ssl_verify', $verify_ssl, PHP_INT_MAX );
			remove_filter( 'http_request_host_is_external', $reject_local_host, PHP_INT_MAX );
		}
	}

	private static function is_legacy( string $url ): bool {
		return 0 === strpos( $url, self::ORIGIN . '/show_list.json?' );
	}

	private static function endpoint( string $url ): string {
		if ( ! self::is_legacy( $url ) ) {
			return $url . '/feed?per_page=' . self::MAX_ITEMS;
		}
		return false === strpos( $url, '&shuffle=true' ) ? $url . '&shuffle=false' : $url;
	}

	private static function cache_key( string $url ): string {
		return 'wp_carousel_list_' . hash( 'sha256', $url );
	}

	private static function with_status( $cached, float $failure = 0.0 ): array {
		if ( ! is_array( $cached ) || ( $cached['fetched_at'] ?? 0 ) + WEEK_IN_SECONDS <= time() ) {
			return self::EMPTY_LIST + array( 'status' => 'error' );
		}

		$fresh = $failure <= ( $cached['fetch_started'] ?? $cached['fetched_at'] ) && $cached['fetched_at'] + 15 * MINUTE_IN_SECONDS > time();
		unset( $cached['fetch_started'] );
		return $cached + array( 'status' => $fresh ? 'fresh' : 'stale' );
	}

	private static function parse( string $body, bool $legacy ): ?array {
		$payload = json_decode( $body, false, 64, JSON_BIGINT_AS_STRING );
		if ( $legacy ) {
			$rows   = $payload->items ?? null;
			$name   = $payload->list_name ?? '';
			$search = self::search_url( $payload->search_url ?? '' );
		} else {
			if ( isset( $payload->pagination->error ) ) {
				return null;
			}
			$list   = $payload->list ?? null;
			$rows   = $list->titles ?? null;
			$name   = $list->title ?? '';
			$search = self::search_url( $list->catalog_url ?? '' );
		}
		if ( ! is_array( $rows ) ) {
			return null;
		}

		$catalog_host = wp_parse_url( $search, PHP_URL_HOST );
		$items        = array();
		foreach ( $rows as $row ) {
			if ( is_object( $row ) ) {
				$item = self::normalize_item( $row, is_string( $catalog_host ) ? strtolower( $catalog_host ) : '' );
				if ( null !== $item ) {
					$items[] = $item;
				}
			}
			if ( self::MAX_ITEMS === count( $items ) ) {
				break;
			}
		}
		if ( $rows && ! $items ) {
			return null;
		}

		return array(
			'name'   => is_string( $name ) ? wp_strip_all_tags( $name, true ) : '',
			'search' => $search,
			'items'  => $items,
		);
	}

	private static function normalize_item( object $row, string $catalog_host ): ?array {
		$title = is_string( $row->title ?? null ) ? wp_strip_all_tags( $row->title, true ) : '';
		if ( '' === $title ) {
			return null;
		}

		$fields = (array) $row;
		$link   = self::item_url( $fields['titleURL'] ?? '' );
		$key    = $row->key ?? '';
		$id     = is_string( $key ) && preg_match( self::GROUPED_WORK_ID, $key ) ? $key : ( $row->id ?? $row->record_id ?? '' );
		$id     = is_string( $id ) || is_int( $id ) ? (string) $id : '';
		if ( '' !== $link ) {
			$catalog_host = strtolower( wp_parse_url( $link, PHP_URL_HOST ) );
		}

		$cover          = self::item_image( $row->image ?? '' );
		$fallback_url   = '';
		$fallback_cover = '';
		if ( preg_match( self::GROUPED_WORK_ID, $id ) ) {
			$host           = in_array( $catalog_host, self::ASPEN_HOSTS, true ) ? $catalog_host : 'discover.tadl.org';
			$fallback_url   = 'https://' . $host . '/GroupedWork/' . $id;
			$fallback_cover = 'https://' . $host . '/bookcover.php?id=' . $id . '&size=medium&type=grouped_work';
		} elseif ( preg_match( '/\A[0-9]+\z/', $id ) ) {
			if ( in_array( $catalog_host, self::ASPEN_HOSTS, true ) ) {
				$fallback_url   = 'https://' . $catalog_host . '/Record/' . $id;
				$fallback_cover = 'https://' . $catalog_host . '/bookcover.php?id=' . $id . '&size=medium&type=ils';
			} else {
				$host           = in_array( $catalog_host, self::EVERGREEN_HOSTS, true ) ? $catalog_host : 'catalog.tadl.org';
				$fallback_url   = 'https://' . $host . '/main/details?id=' . $id;
				$fallback_cover = 'https://' . $host . '/opac/extras/ac/jacket/medium/r/' . $id;
			}
		}
		$link = '' !== $link ? $link : $fallback_url;
		if ( '' === $link ) {
			return null;
		}

		return array(
			'title'  => $title,
			'author' => is_string( $row->author ?? null ) ? wp_strip_all_tags( $row->author, true ) : '',
			'url'    => $link,
			'image'  => '' !== $cover ? $cover : $fallback_cover,
		);
	}

	private static function search_url( $url ): string {
		$parts = self::https_parts( $url );
		$host  = $parts['host'] ?? '';
		$path  = $parts['path'] ?? '';
		if ( in_array( $host, self::ASPEN_HOSTS, true ) && preg_match( '~\A/(?:Search/Results|MyAccount/MyList/[0-9]+)/?\z~i', $path ) ) {
			return $url;
		}
		if ( in_array( $host, self::EVERGREEN_HOSTS, true ) && preg_match( '~\A/(?:main/(?:view_list|search)|search)(?:\.json)?/?\z~', $path ) ) {
			return $url;
		}
		return '';
	}

	private static function item_url( $url ): string {
		$parts = self::https_parts( $url );
		if ( in_array( $parts['host'] ?? '', self::ASPEN_HOSTS, true ) && preg_match( '~\A/(?:GroupedWork|Record)/[A-Za-z0-9_-]+(?:/Home)?/?\z~i', $parts['path'] ?? '' ) ) {
			return $url;
		}
		return '';
	}

	private static function item_image( $url ): string {
		if ( is_string( $url ) && self::is_list_cover( $url ) ) {
			return $url;
		}
		$parts = self::https_parts( $url );
		$host  = $parts['host'] ?? '';
		$path  = $parts['path'] ?? '';
		if ( in_array( $host, self::ASPEN_HOSTS, true ) && '/bookcover.php' === $path ) {
			return $url;
		}
		if ( in_array( $host, self::EVERGREEN_HOSTS, true ) && preg_match( '~\A/opac/extras/ac/jacket/(?:small|medium|large)/r/[0-9]+\z~', $path ) ) {
			return $url;
		}
		return '';
	}

	private static function is_list_cover( string $url ): bool {
		return (bool) preg_match( '~\Ahttps://lists\.tadl\.org/aspen_images/[A-Za-z0-9_-]+\.(?:jpe?g|png|gif|webp)\z~i', $url );
	}

	private static function is_warmable_cover( string $url ): bool {
		return self::is_list_cover( $url ) && (bool) preg_match( '/\.(?:jpe?g|png)\z/', $url );
	}

	private static function https_parts( $url ): array {
		if ( ! is_string( $url ) || '' === $url || strlen( $url ) > 8192 || false !== strpos( $url, '\\' ) || preg_match( '/[\x00-\x20\x7f]/', $url ) ) {
			return array();
		}
		$parts = wp_parse_url( $url );
		if ( 'https' !== strtolower( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || 443 !== ( $parts['port'] ?? 443 ) ) {
			return array();
		}
		$parts['host'] = strtolower( $parts['host'] );
		return $parts;
	}
}
