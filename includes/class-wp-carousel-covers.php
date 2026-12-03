<?php
/**
 * Local cache for covers served by TADL Lists.
 *
 * @package WP_Carousel
 */

defined( 'ABSPATH' ) || exit;

final class WP_Carousel_Covers {
	private const DIRECTORY   = 'wp-carousel-covers';
	private const WARM_EVENT  = 'wp_carousel_warm_covers';
	private const CLEAN_EVENT = 'wp_carousel_clean_covers';

	public static function register(): void {
		add_action( self::WARM_EVENT, array( self::class, 'warm' ), 10, 2 );
		add_action( self::CLEAN_EVENT, array( self::class, 'clean' ) );
	}

	public static function deactivate(): void {
		wp_unschedule_hook( self::WARM_EVENT );
		wp_unschedule_hook( self::CLEAN_EVENT );
	}

	public static function queue( string $list_url ): void {
		wp_schedule_single_event( time(), self::WARM_EVENT, array( $list_url, 0 ) );
		if ( ! wp_next_scheduled( self::CLEAN_EVENT ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CLEAN_EVENT );
		}
	}

	private static function is_list_image( $image ): bool {
		return is_string( $image ) && (bool) preg_match( '~\Ahttps://lists\.tadl\.org/aspen_images/[a-zA-Z0-9_-]+\.(?:jpe?g|png)\z~', $image );
	}

	public static function url( string $image ): string {
		if ( ! self::is_list_image( $image ) ) {
			return $image;
		}

		$uploads = wp_get_upload_dir();
		if ( $uploads['error'] ) {
			return $image;
		}

		$cover = self::local_cover( $uploads['basedir'] . '/' . self::DIRECTORY, $image );
		return $cover ? $uploads['baseurl'] . '/' . self::DIRECTORY . '/' . $cover['name'] . '?v=' . $cover['modified'] : $image;
	}

	public static function warm( string $list_url, int $offset = 0 ): void {
		$feed   = WP_Carousel_Lists::cached( $list_url );
		$images = array_column( $feed['items'] ?? array(), 'image' );
		$images = array_filter( $images, array( self::class, 'is_list_image' ) );
		$images = array_values( array_unique( $images ) );
		if ( ! isset( $images[ $offset ] ) ) {
			return;
		}

		$uploads   = wp_get_upload_dir();
		$directory = $uploads['basedir'] . '/' . self::DIRECTORY;
		if ( $uploads['error'] || ! wp_mkdir_p( $directory ) ) {
			return;
		}

		$deadline = microtime( true ) + 10;
		$cutoff   = time() - 30 * DAY_IN_SECONDS;
		$count    = count( $images );
		for ( $index = $offset; $index < $count; ++$index ) {
			$image = $images[ $index ];
			$cover = self::local_cover( $directory, $image );
			if ( ( $cover['modified'] ?? 0 ) >= $cutoff ) {
				continue;
			}

			if ( microtime( true ) + 2 >= $deadline ) {
				// Resume after this batch so slow covers cannot starve later items.
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::WARM_EVENT, array( $list_url, $index ) );
				return;
			}
			self::download( $directory, $image );
		}
	}

	public static function clean(): void {
		$uploads = wp_get_upload_dir();
		if ( $uploads['error'] ) {
			return;
		}

		$directory = $uploads['basedir'] . '/' . self::DIRECTORY;
		$cutoff    = time() - 90 * DAY_IN_SECONDS;
		$paths     = glob( $directory . '/*' );
		if ( false === $paths ) {
			return;
		}
		foreach ( $paths as $path ) {
			if ( ! preg_match( '/\A[a-f0-9]{64}\.(?:jpg|png)\z/', basename( $path ) ) || ! is_file( $path ) ) {
				continue;
			}
			$modified = @filemtime( $path );
			if ( false !== $modified && $modified < $cutoff ) {
				wp_delete_file( $path );
			}
		}
	}

	private static function local_cover( string $directory, string $image ): ?array {
		$hash   = hash( 'sha256', $image );
		$latest = null;
		foreach ( array( 'jpg', 'png' ) as $extension ) {
			$name     = $hash . '.' . $extension;
			$path     = $directory . '/' . $name;
			$modified = is_file( $path ) ? @filemtime( $path ) : false;
			if ( false !== $modified && $modified > ( $latest['modified'] ?? 0 ) ) {
				$latest = array(
					'name'     => $name,
					'modified' => $modified,
				);
			}
		}
		return $latest;
	}

	private static function download( string $directory, string $image ): void {
		$response = WP_Carousel_Lists::fetch( $image, 2, MB_IN_BYTES );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return;
		}

		$body = wp_remote_retrieve_body( $response );
		if ( '' === $body || strlen( $body ) >= MB_IN_BYTES ) {
			return;
		}

		// The Lists service sometimes serves PNG bytes at a JPG URL.
		$metadata = @getimagesizefromstring( $body );
		if ( IMAGETYPE_JPEG === ( $metadata[2] ?? null ) && "\xFF\xD9" === substr( $body, -2 ) ) {
			$extension = 'jpg';
		} elseif ( IMAGETYPE_PNG === ( $metadata[2] ?? null ) && "IEND\xAE\x42\x60\x82" === substr( $body, -8 ) ) {
			$extension = 'png';
		} else {
			return;
		}

		$temporary = @tempnam( $directory, '.cover-' );
		if ( false === $temporary ) {
			return;
		}

		$destination = $directory . '/' . hash( 'sha256', $image ) . '.' . $extension;
		if ( dirname( $temporary ) !== realpath( $directory ) || @file_put_contents( $temporary, $body ) !== strlen( $body )
			|| ! @chmod( $temporary, 0644 ) || ! @rename( $temporary, $destination ) ) {
			@unlink( $temporary );
		}
		clearstatcache( true, $destination );
	}
}
