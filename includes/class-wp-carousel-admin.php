<?php
/**
 * WordPress editor and cache controls for saved carousels.
 */

defined( 'ABSPATH' ) || exit;

final class WP_Carousel_Admin {
	const SAVE_NONCE     = 'wp_carousel_settings_nonce';
	const REFRESH_ACTION = 'wp_carousel_refresh';
	const RESULT         = 'wp_carousel_result';

	public static function register(): void {
		$type = WP_Carousel::POST_TYPE;
		add_action( "add_meta_boxes_{$type}", array( self::class, 'add_metabox' ) );
		add_filter( 'enter_title_here', array( self::class, 'title_placeholder' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( self::class, 'validate_publication' ), 10, 2 );
		add_action( "save_post_{$type}", array( self::class, 'save' ) );
		add_filter( "manage_{$type}_posts_columns", array( self::class, 'columns' ) );
		add_action( "manage_{$type}_posts_custom_column", array( self::class, 'column' ), 10, 2 );
		add_action( 'admin_footer-post.php', array( self::class, 'refresh_form' ) );
		add_action( 'admin_post_' . self::REFRESH_ACTION, array( self::class, 'refresh' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	public static function title_placeholder( string $placeholder, WP_Post $post ): string {
		return WP_Carousel::POST_TYPE === $post->post_type ? __( 'Carousel name (admin only)', 'wp-carousel' ) : $placeholder;
	}

	public static function add_metabox(): void {
		add_meta_box(
			'wp-carousel-settings',
			__( 'Carousel settings', 'wp-carousel' ),
			array( self::class, 'metabox' ),
			WP_Carousel::POST_TYPE,
			'normal',
			'high'
		);
	}

	public static function metabox( WP_Post $post ): void {
		$settings = WP_Carousel::settings( $post->ID );
		$invalid  = 'invalid' === ( $_GET[ self::RESULT ] ?? '' );
		wp_nonce_field( 'wp_carousel_save_' . $post->ID, self::SAVE_NONCE );
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="wp-carousel-source"><?php esc_html_e( 'Lists URL', 'wp-carousel' ); ?></label></th>
				<td>
					<input id="wp-carousel-source" name="wp_carousel[source]" class="large-text" type="url" value="<?php echo esc_attr( $settings['source'] ); ?>" aria-describedby="wp-carousel-source-help<?php echo $invalid ? ' wp-carousel-source-error' : ''; ?>" <?php echo $invalid ? 'aria-invalid="true"' : ''; ?>>
					<p class="description" id="wp-carousel-source-help"><?php esc_html_e( 'Paste a public list, JSON feed or slider URL from lists.tadl.org.', 'wp-carousel' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wp-carousel-heading"><?php esc_html_e( 'Heading', 'wp-carousel' ); ?></label></th>
				<td>
					<input id="wp-carousel-heading" name="wp_carousel[heading]" class="regular-text" type="text" value="<?php echo esc_attr( $settings['heading'] ); ?>" aria-describedby="wp-carousel-heading-help">
					<p class="description" id="wp-carousel-heading-help"><?php esc_html_e( 'Optional heading shown above the covers.', 'wp-carousel' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wp-carousel-visible"><?php esc_html_e( 'Covers per view', 'wp-carousel' ); ?></label></th>
				<td>
					<input id="wp-carousel-visible" name="wp_carousel[visible]" class="small-text" type="number" min="<?php echo esc_attr( (string) WP_Carousel::MIN_VISIBLE ); ?>" max="<?php echo esc_attr( (string) WP_Carousel::MAX_VISIBLE ); ?>" value="<?php echo esc_attr( (string) $settings['visible'] ); ?>" aria-describedby="wp-carousel-visible-help">
					<p class="description" id="wp-carousel-visible-help"><?php esc_html_e( 'Maximum visible at once. Narrow layouts show fewer covers.', 'wp-carousel' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wp-carousel-appearance"><?php esc_html_e( 'Appearance', 'wp-carousel' ); ?></label></th>
				<td>
					<select id="wp-carousel-appearance" name="wp_carousel[appearance]" aria-describedby="wp-carousel-appearance-help">
						<?php foreach ( WP_Carousel::appearance_options() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['appearance'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description" id="wp-carousel-appearance-help"><?php esc_html_e( 'Choose the default style, the KCL gold View All button, or the SBBDL blue heading banner.', 'wp-carousel' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wp-carousel-navigation"><?php esc_html_e( 'Navigation', 'wp-carousel' ); ?></label></th>
				<td>
					<select id="wp-carousel-navigation" name="wp_carousel[navigation]" aria-describedby="wp-carousel-navigation-help">
						<?php foreach ( WP_Carousel::navigation_options() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $settings['navigation'], $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description" id="wp-carousel-navigation-help"><?php esc_html_e( 'Scroll only uses the browser’s native scrolling. All other options also provide page controls.', 'wp-carousel' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Display', 'wp-carousel' ); ?></th>
				<td>
					<label><input type="checkbox" name="wp_carousel[show_titles]" value="1" <?php checked( $settings['show_titles'] ); ?>> <?php esc_html_e( 'Show book titles below the covers', 'wp-carousel' ); ?></label><br>
					<label><input type="checkbox" name="wp_carousel[view_all]" value="1" <?php checked( $settings['view_all'] ); ?>> <?php esc_html_e( 'Show a View all link', 'wp-carousel' ); ?></label>
				</td>
			</tr>
			<?php if ( '' !== $settings['source'] ) : ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'List cache', 'wp-carousel' ); ?></th>
					<td>
						<p><?php echo esc_html( self::cache_summary( WP_Carousel_Lists::cached( $settings['source'] ) ) ); ?></p>
						<button type="submit" class="button" form="wp-carousel-refresh-form" aria-describedby="wp-carousel-refresh-help"><?php esc_html_e( 'Refresh list', 'wp-carousel' ); ?></button>
						<p class="description" id="wp-carousel-refresh-help"><?php esc_html_e( 'Refresh uses the saved URL. Save your edits first.', 'wp-carousel' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>
			<tr>
				<th scope="row"><label for="wp-carousel-shortcode"><?php esc_html_e( 'Shortcode', 'wp-carousel' ); ?></label></th>
				<td>
					<input id="wp-carousel-shortcode" class="large-text code" type="text" readonly value="<?php echo htmlspecialchars( self::shortcode_text( $post->ID ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true ); ?>" aria-describedby="wp-carousel-shortcode-help">
					<p class="description" id="wp-carousel-shortcode-help"><?php esc_html_e( 'Publish this carousel, then paste the shortcode into a page, post or Shortcode block.', 'wp-carousel' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	private static function can_save( int $id ): bool {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return false;
		}

		$nonce = $_POST[ self::SAVE_NONCE ] ?? '';
		return $id > 0 && is_string( $nonce ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $nonce ) ), 'wp_carousel_save_' . $id )
			&& current_user_can( 'edit_post', $id ) && ! wp_is_post_autosave( $id ) && ! wp_is_post_revision( $id );
	}

	private static function submitted_settings(): array {
		$input = isset( $_POST['wp_carousel'] ) && is_array( $_POST['wp_carousel'] ) ? wp_unslash( $_POST['wp_carousel'] ) : array();
		return array(
			'source'      => WP_Carousel_Lists::normalize_url( is_string( $input['source'] ?? null ) ? $input['source'] : '' ),
			'heading'     => sanitize_text_field( $input['heading'] ?? '' ),
			'visible'     => WP_Carousel::visible_count( $input['visible'] ?? '' ),
			'appearance'  => WP_Carousel::appearance( $input['appearance'] ?? '' ),
			'navigation'  => WP_Carousel::navigation( $input['navigation'] ?? '' ),
			'show_titles' => '1' === ( $input['show_titles'] ?? '' ),
			'view_all'    => '1' === ( $input['view_all'] ?? '' ),
		);
	}

	public static function validate_publication( array $data, array $postarr ): array {
		$id = (int) ( $postarr['ID'] ?? 0 );
		if ( WP_Carousel::POST_TYPE === $data['post_type'] && in_array( $data['post_status'], array( 'publish', 'future' ), true )
			&& self::can_save( $id ) && '' === self::submitted_settings()['source'] && '' === WP_Carousel::settings( $id )['source'] ) {
			$data['post_status'] = 'draft';
		}

		return $data;
	}

	public static function save( int $id ): void {
		if ( ! self::can_save( $id ) ) {
			return;
		}

		$settings = self::submitted_settings();
		if ( '' === $settings['source'] ) {
			add_filter(
				'redirect_post_location',
				static function ( $location ) {
					return add_query_arg( self::RESULT, 'invalid', $location );
				}
			);
			return;
		}

		// A failed first attempt can leave a draft without saved carousel settings.
		$first_save = '' === WP_Carousel::settings( $id )['source'];
		$saved      = update_post_meta( $id, WP_Carousel::META_KEY, wp_slash( $settings ) );
		if ( $first_save && $saved ) {
			add_filter(
				'redirect_post_location',
				static function ( $location, $post_id ) use ( $id ) {
					if ( $id !== $post_id ) {
						return $location;
					}
					return add_query_arg(
						array(
							'post_type'  => WP_Carousel::POST_TYPE,
							self::RESULT => 'saved',
						),
						admin_url( 'edit.php' )
					);
				},
				10,
				2
			);
		}
	}

	private static function shortcode_text( int $id ): string {
		$title = get_post_field( 'post_title', $id, 'raw' );
		$title = wp_strip_all_tags( html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' ), true );
		if ( '' === $title ) {
			return sprintf( '[wp_carousel id="%d"]', $id );
		}

		// Quote shortcode delimiters. The admin HTML must escape these entities again.
		$title = strtr(
			$title,
			array(
				'"'  => '&quot;',
				'['  => '&#91;',
				']'  => '&#93;',
				'<'  => '&lt;',
				'>'  => '&gt;',
				'\\' => '&#92;',
			)
		);

		return sprintf( '[wp_carousel id="%d" title="%s"]', $id, $title );
	}

	public static function columns( array $columns ): array {
		return array(
			'cb'                    => $columns['cb'],
			'title'                 => $columns['title'],
			'wp_carousel_shortcode' => __( 'Shortcode', 'wp-carousel' ),
		) + $columns;
	}

	public static function column( string $column, int $id ): void {
		if ( 'wp_carousel_shortcode' === $column ) {
			echo '<code>' . htmlspecialchars( self::shortcode_text( $id ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', true ) . '</code>';
		}
	}

	private static function cache_summary( array $feed ): string {
		if ( ! $feed['fetched_at'] ) {
			return __( 'No list data is currently cached. WordPress will try to fetch the list when it renders this carousel.', 'wp-carousel' );
		}

		$when    = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $feed['fetched_at'] );
		$summary = sprintf(
			/* translators: %1$s: number of books, %2$s: last refresh date and time. */
			_n( '%1$s book. Last refreshed %2$s.', '%1$s books. Last refreshed %2$s.', count( $feed['items'] ), 'wp-carousel' ),
			number_format_i18n( count( $feed['items'] ) ),
			$when
		);
		if ( 'stale' === $feed['status'] ) {
			$summary .= ' ' . __( 'Serving cached results until the next successful refresh.', 'wp-carousel' );
		}
		return $summary;
	}

	public static function refresh_form(): void {
		global $post;
		if ( ! $post instanceof WP_Post || WP_Carousel::POST_TYPE !== $post->post_type || '' === WP_Carousel::settings( $post->ID )['source'] ) {
			return;
		}
		?>
		<form id="wp-carousel-refresh-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
			<input type="hidden" name="action" value="<?php echo esc_attr( self::REFRESH_ACTION ); ?>">
			<input type="hidden" name="post_id" value="<?php echo esc_attr( (string) $post->ID ); ?>">
			<?php wp_nonce_field( self::REFRESH_ACTION . '_' . $post->ID ); ?>
		</form>
		<?php
	}

	public static function refresh(): void {
		$id = (int) filter_var( $_POST['post_id'] ?? '', FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		if ( ! $id || WP_Carousel::POST_TYPE !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You cannot refresh this carousel.', 'wp-carousel' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::REFRESH_ACTION . '_' . $id );

		$feed   = WP_Carousel_Lists::get( WP_Carousel::settings( $id )['source'], true );
		$result = 'fresh' === $feed['status'] ? 'refreshed' : $feed['status'];
		wp_safe_redirect( add_query_arg( self::RESULT, $result, get_edit_post_link( $id, 'raw' ) ) );
		exit;
	}

	public static function notice(): void {
		$screen = get_current_screen();
		$result = $_GET[ self::RESULT ] ?? '';
		if ( ! $screen || WP_Carousel::POST_TYPE !== $screen->post_type || ! is_string( $result ) ) {
			return;
		}
		$messages = array(
			'saved'     => __( 'Carousel saved.', 'wp-carousel' ),
			'busy'      => __( 'A refresh of this list is already running.', 'wp-carousel' ),
			'refreshed' => __( 'The list cache was refreshed.', 'wp-carousel' ),
			'stale'     => __( 'The refresh failed. The carousel is using its last successful list.', 'wp-carousel' ),
			'error'     => __( 'The list could not be loaded. Check the saved URL and try again.', 'wp-carousel' ),
		);
		if ( 'invalid' === $result ) {
			echo '<div class="notice notice-error"><p><a id="wp-carousel-source-error" href="#wp-carousel-source">' . esc_html__( 'Enter a valid lists.tadl.org URL to save carousel settings.', 'wp-carousel' ) . '</a></p></div>';
			return;
		}
		if ( isset( $messages[ $result ] ) ) {
			$class = in_array( $result, array( 'saved', 'refreshed' ), true ) ? 'notice-success' : 'notice-warning';
			echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $messages[ $result ] ) . '</p></div>';
		}
	}
}
