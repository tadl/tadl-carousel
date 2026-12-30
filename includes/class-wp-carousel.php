<?php
/**
 * Carousel records, shortcodes and rendering.
 */

defined( 'ABSPATH' ) || exit;

final class WP_Carousel {
	const POST_TYPE   = 'wp_carousel';
	const META_KEY    = '_wp_carousel_settings';
	const MIN_VISIBLE = 1;
	const MAX_VISIBLE = 8;

	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ) );
		add_action( 'init', array( self::class, 'register_legacy_shortcodes' ), 20 );
		add_action( WP_Carousel_Lists::REFRESH_EVENT, array( WP_Carousel_Lists::class, 'refresh_scheduled' ) );
		add_action( 'update_post_meta', array( self::class, 'forget_changed_source' ), 10, 4 );
		add_action( 'delete_post_meta', array( self::class, 'forget_changed_source' ), 10, 3 );
		add_action( 'transition_post_status', static function ( $new, $old, $post ): void {
			if ( self::POST_TYPE === $post->post_type && 'publish' === $old && 'publish' !== $new ) {
				self::release_source( $post->ID );
			}
		}, 10, 3 );
	}

	public static function forget_changed_source( $meta_id, $post_id, $key, $next = array() ): void {
		if ( self::META_KEY !== $key || ! $post_id ) {
			return;
		}
		self::release_source( $post_id, $next['source'] ?? '' );
	}

	private static function release_source( int $post_id, string $next = '' ): void {
		$source = WP_Carousel_Lists::normalize_url( self::settings( $post_id )['source'] );
		// Key-based shortcodes can live in widgets and templates without a saved carousel.
		// Leave their shared cache to expire normally.
		if ( '' === $source || WP_Carousel_Lists::is_legacy( $source ) || $source === WP_Carousel_Lists::normalize_url( $next ) ) {
			return;
		}

		// Narrow the candidates by path, then compare normalized URLs to handle feed aliases.
		$others = get_posts( array(
			'post_type'              => self::POST_TYPE,
			'post_status'            => 'publish',
			'exclude'                => array( $post_id ),
			'numberposts'            => -1,
			'orderby'                => 'none',
			'update_post_term_cache' => false,
			'meta_key'               => self::META_KEY,
			'meta_value'             => wp_parse_url( $source, PHP_URL_PATH ),
			'meta_compare'           => 'LIKE',
		) );
		foreach ( $others as $other ) {
			if ( $source === WP_Carousel_Lists::normalize_url( self::settings( $other->ID )['source'] ) ) {
				return;
			}
		}
		WP_Carousel_Lists::forget( $source );
	}

	public static function init(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Carousels', 'wp-carousel' ),
					'singular_name' => __( 'Carousel', 'wp-carousel' ),
					'add_new_item'  => __( 'Add New Carousel', 'wp-carousel' ),
					'edit_item'     => __( 'Edit Carousel', 'wp-carousel' ),
					'all_items'     => __( 'All Carousels', 'wp-carousel' ),
				),
				'public'            => false,
				'show_ui'           => true,
				'show_in_nav_menus' => false,
				'menu_icon'         => 'dashicons-images-alt2',
				'capability_type'   => 'post',
				'map_meta_cap'      => true,
				'supports'          => array( 'title' ),
				'rewrite'           => false,
				'query_var'         => false,
			)
		);

		wp_register_style( 'wp-carousel', plugins_url( 'assets/carousel.css', WP_CAROUSEL_FILE ), array(), WP_CAROUSEL_VERSION );
		wp_register_script( 'wp-carousel-swiper', plugins_url( 'assets/swiper.js', WP_CAROUSEL_FILE ), array(), WP_CAROUSEL_VERSION, true );
		wp_register_script( 'wp-carousel', plugins_url( 'assets/carousel.js', WP_CAROUSEL_FILE ), array( 'wp-carousel-swiper' ), WP_CAROUSEL_VERSION, true );
		add_shortcode( 'wp_carousel', array( self::class, 'shortcode' ) );
	}

	/**
	 * Take over the known theme callbacks while leaving other shortcode providers alone.
	 */
	public static function register_legacy_shortcodes(): void {
		global $shortcode_tags;

		$theme_callbacks = array(
			'booklist' => 'sbbdl_collection_carousel',
			'kidslist' => 'sbbdl_collection_carousel',
			'catlist'  => 'sc_catlist',
			'carousel' => 'sc_carousel',
		);
		foreach ( $theme_callbacks as $tag => $callback ) {
			if ( ! shortcode_exists( $tag ) || $shortcode_tags[ $tag ] === $callback ) {
				add_shortcode( $tag, array( self::class, 'legacy_shortcode' ) );
			}
		}
	}

	public static function settings( int $id ): array {
		$saved = get_post_meta( $id, self::META_KEY, true );
		return wp_parse_args(
			is_array( $saved ) ? $saved : array(),
			array(
				'source'      => '',
				'heading'     => '',
				'visible'     => 5,
				'appearance'  => 'default',
				'navigation'  => 'bottom',
				'show_titles' => false,
				'view_all'    => true,
			)
		);
	}

	public static function appearance_options(): array {
		return array(
			'default' => __( 'Default', 'wp-carousel' ),
			'kcl'     => __( 'KCL', 'wp-carousel' ),
			'sbbdl'   => __( 'SBBDL', 'wp-carousel' ),
		);
	}

	public static function appearance( $value ): string {
		return is_string( $value ) && isset( self::appearance_options()[ $value ] ) ? $value : 'default';
	}

	public static function navigation_options(): array {
		return array(
			'bottom' => __( 'Previous/Next below covers', 'wp-carousel' ),
			'side'   => __( 'Side arrows', 'wp-carousel' ),
			'dots'   => __( 'Page dots below covers', 'wp-carousel' ),
			'both'   => __( 'Page dots and Previous/Next below covers', 'wp-carousel' ),
			'none'   => __( 'Scroll only', 'wp-carousel' ),
		);
	}

	public static function navigation( $value ): string {
		return is_string( $value ) && isset( self::navigation_options()[ $value ] ) ? $value : 'bottom';
	}

	public static function visible_count( $value, int $fallback = 5 ): int {
		$value = filter_var( $value, FILTER_VALIDATE_INT );
		return false === $value || $value < self::MIN_VISIBLE
			? $fallback
			: min( $value, self::MAX_VISIBLE );
	}

	public static function shortcode( $attributes ): string {
		$attributes = shortcode_atts( array( 'id' => '', 'heading_level' => '2' ), $attributes, 'wp_carousel' );
		$id         = filter_var( $attributes['id'], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		$post       = $id ? get_post( $id ) : null;
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return '';
		}

		return self::render( self::settings( $id ), false, $attributes['heading_level'] );
	}

	public static function legacy_shortcode( $attributes, $content, string $tag ): string {
		$defaults              = array(
			'booklist' => array( 'a627', 6 ),
			'kidslist' => array( 'SBBDLNewJandYA', 4 ),
			'catlist'  => array( '', 5 ),
			'carousel' => array( '', 5 ),
		);
		list( $key, $visible ) = $defaults[ $tag ];
		$attributes            = shortcode_atts(
			array(
				'list_key'      => $key,
				'display_count' => $visible,
				'banner_title'  => '',
				'slider_title'  => '',
				'heading_level' => '2',
			),
			$attributes,
			$tag
		);
		$heading               = 'carousel' === $tag ? $attributes['slider_title'] : $attributes['banner_title'];
		$shuffle                = in_array( $tag, array( 'carousel', 'catlist' ), true );

		return self::render(
			array(
				'source'      => WP_Carousel_Lists::from_key( (string) $attributes['list_key'], $shuffle ),
				'heading'     => sanitize_text_field( $heading ),
				'visible'     => self::visible_count( $attributes['display_count'], $visible ),
				'appearance'  => 'carousel' === $tag ? 'kcl' : 'sbbdl',
				'navigation'  => 'bottom',
				'show_titles' => false,
				'view_all'    => 'catlist' !== $tag,
			),
			'carousel' === $tag,
			$attributes['heading_level']
		);
	}

	private static function render( array $settings, bool $use_list_name, $heading_level ): string {
		if ( '' === $settings['source'] ) {
			return '';
		}

		$feed        = WP_Carousel_Lists::get( $settings['source'] );
		$items       = $feed['items'];
		$heading     = $settings['heading'];
		$level       = filter_var( $heading_level, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 2, 'max_range' => 6 ) ) );
		$heading_tag = 'h' . ( $level ?: 2 );
		if ( '' === $heading && $use_list_name ) {
			$heading = $feed['name'];
		}
		$browse = '';
		if ( $settings['view_all'] ) {
			$browse = '' !== $feed['search'] ? $feed['search'] : WP_Carousel_Lists::public_url( $settings['source'] );
		}
		if ( '' === $heading && '' === $browse && ! $items ) {
			return '';
		}

		wp_enqueue_style( 'wp-carousel' );
		$navigation = self::navigation( $settings['navigation'] );
		if ( $items && 'none' !== $navigation ) {
			wp_enqueue_script( 'wp-carousel' );
		}

		$id           = wp_unique_id( 'wp-carousel-' );
		$visible      = self::visible_count( $settings['visible'] );
		$appearance   = self::appearance( $settings['appearance'] );
		$themed       = 'default' !== $appearance;
		$text_buttons = $themed && in_array( $navigation, array( 'bottom', 'both' ), true );
		$previous     = __( 'Prev', 'wp-carousel' );
		$next         = __( 'Next', 'wp-carousel' );
		/* translators: %s: The visible Prev or Next button label. */
		$button_name  = __( '%s books', 'wp-carousel' );
		$region_label = '' !== $heading ? $heading : $feed['name'];
		if ( '' === $region_label ) {
			$region_label = __( 'Books', 'wp-carousel' );
		}
		ob_start();
		?>
		<section class="wp-carousel" style="--wp-carousel-visible:<?php echo esc_attr( (string) $visible ); ?>"
			data-navigation="<?php echo esc_attr( $navigation ); ?>" data-appearance="<?php echo esc_attr( $appearance ); ?>"
			<?php if ( '' !== $heading ) : ?>
				aria-labelledby="<?php echo esc_attr( $id . '-title' ); ?>"
			<?php else : ?>
				aria-label="<?php echo esc_attr( $region_label ); ?>"
			<?php endif; ?>>
			<?php if ( '' !== $heading || '' !== $browse ) : ?>
				<div class="wp-carousel__header">
					<?php if ( '' !== $heading ) : ?>
						<<?php echo $heading_tag; ?> class="wp-carousel__title" id="<?php echo esc_attr( $id . '-title' ); ?>"><?php echo esc_html( $heading ); ?></<?php echo $heading_tag; ?>>
					<?php endif; ?>
					<?php if ( '' !== $browse ) : ?>
						<a class="wp-carousel__view-all" href="<?php echo esc_url( $browse ); ?>">
							<?php if ( $themed ) : ?>
								<?php esc_html_e( 'View All', 'wp-carousel' ); ?> <span aria-hidden="true">»</span>
							<?php else : ?>
								<?php esc_html_e( 'View all', 'wp-carousel' ); ?>
							<?php endif; ?>
							<span class="wp-carousel__screen-reader-text">: <?php echo esc_html( $region_label ); ?></span>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $items ) : ?>
				<div class="wp-carousel__body">
					<?php if ( 'none' !== $navigation ) : ?>
						<button class="wp-carousel__prev" type="button" hidden aria-controls="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $text_buttons ? sprintf( $button_name, $previous ) : __( 'Previous books', 'wp-carousel' ) ); ?>">
							<?php if ( $text_buttons ) : ?>
								<span class="wp-carousel__control-label"><span aria-hidden="true">&lt;</span> <?php echo esc_html( $previous ); ?></span>
							<?php endif; ?>
						</button>
						<button class="wp-carousel__next" type="button" hidden aria-controls="<?php echo esc_attr( $id ); ?>" aria-label="<?php echo esc_attr( $text_buttons ? sprintf( $button_name, $next ) : __( 'Next books', 'wp-carousel' ) ); ?>">
							<?php if ( $text_buttons ) : ?>
								<span class="wp-carousel__control-label"><?php echo esc_html( $next ); ?> <span aria-hidden="true">&gt;</span></span>
							<?php endif; ?>
						</button>
						<?php if ( in_array( $navigation, array( 'dots', 'both' ), true ) ) : ?>
							<?php /* translators: %d: page number. */ ?>
							<div class="wp-carousel__dots" role="group" aria-label="<?php esc_attr_e( 'Carousel pages', 'wp-carousel' ); ?>" data-page-label="<?php esc_attr_e( 'Go to page %d', 'wp-carousel' ); ?>" hidden></div>
						<?php endif; ?>
						<?php /* translators: %1$d: current carousel page, %2$d: total pages. */ ?>
						<div class="wp-carousel__status" role="status" data-page-status="<?php esc_attr_e( 'Page %1$d of %2$d', 'wp-carousel' ); ?>"></div>
					<?php endif; ?>
					<div class="wp-carousel__viewport" id="<?php echo esc_attr( $id ); ?>" tabindex="0" role="group" aria-label="<?php esc_attr_e( 'Book covers', 'wp-carousel' ); ?>">
						<ul class="wp-carousel__list" role="list">
							<?php foreach ( $items as $item ) : ?>
								<?php self::render_item( $item, (bool) $settings['show_titles'] ); ?>
							<?php endforeach; ?>
						</ul>
					</div>
				</div>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	private static function render_item( array $item, bool $show_title ): void {
		$label = $item['title'];
		if ( '' !== $item['author'] ) {
			/* translators: %1$s: book title, %2$s: author. */
			$label = sprintf( __( '%1$s by %2$s', 'wp-carousel' ), $item['title'], $item['author'] );
		}
		$image = WP_Carousel_Covers::url( $item['image'] );
		?>
		<li class="wp-carousel__item">
			<a class="wp-carousel__link" href="<?php echo esc_url( $item['url'] ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
				<span class="wp-carousel__cover<?php echo '' === $image ? ' wp-carousel__cover--missing' : ''; ?>">
					<?php if ( '' !== $image ) : ?>
						<img src="<?php echo esc_url( $image ); ?>" alt="" loading="lazy" decoding="async">
					<?php elseif ( ! $show_title ) : ?>
						<span class="wp-carousel__label"><?php echo esc_html( $item['title'] ); ?></span>
					<?php endif; ?>
				</span>
				<?php if ( $show_title ) : ?>
					<span class="wp-carousel__label"><?php echo esc_html( $item['title'] ); ?></span>
				<?php endif; ?>
			</a>
		</li>
		<?php
	}
}
