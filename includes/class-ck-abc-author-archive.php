<?php

defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Author_Archive {
	const THEME_SUPPORT = 'citekit-author-archive';

	private static $rendered = false;

	public static function init() {
		add_filter( 'render_block_core/query-title', array( __CLASS__, 'replace_query_title' ), 10, 2 );
		add_filter( 'render_block_core/query', array( __CLASS__, 'before_query' ), 10, 2 );

		add_filter( 'get_the_archive_title', array( __CLASS__, 'title_as_name' ), 99 );
		add_filter( 'get_the_archive_description', array( __CLASS__, 'replace_description' ) );
		add_action( 'loop_start', array( __CLASS__, 'before_loop' ) );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function defaults() {
		return array( 'author_archive_header' => 0 );
	}

	public static function sanitize( array $input, array $available_post_types ) {
		return array( 'author_archive_header' => empty( $input['author_archive_header'] ) ? 0 : 1 );
	}

	public static function render_settings( array $options, array $post_types = array() ) {
		if ( ! self::available() ) {
			return;
		}
		?>
		<h2><?php esc_html_e( 'Author archives', 'author-box-citation' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Archive header', 'author-box-citation' ); ?></th>
				<td>
					<label><input type="checkbox" name="<?php echo esc_attr( CITEKIT_ABC_Admin::OPTION_KEY ); ?>[author_archive_header]" value="1" <?php checked( ! empty( $options['author_archive_header'] ) ); ?> /> <?php esc_html_e( 'Show the author profile in the author archive header', 'author-box-citation' ); ?></label>
					<p class="description"><?php esc_html_e( 'On each author’s archive page, the “Author: Name” heading becomes the author’s name, with their photo, bio, website, and post count. Your theme’s post list and layout stay as they are.', 'author-box-citation' ); ?></p>
					<?php if ( current_theme_supports( self::THEME_SUPPORT ) ) : ?>
						<p class="description"><?php esc_html_e( 'Your theme places the author profile itself, so this setting has no effect with it.', 'author-box-citation' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	public static function available() {
		return (bool) apply_filters( 'citekit_abc_author_archive_available', true );
	}

	public static function active() {
		if ( ! self::available() || ! is_author() || is_feed() || current_theme_supports( self::THEME_SUPPORT ) ) {
			return false;
		}
		$options = wp_parse_args( get_option( CITEKIT_ABC_Admin::OPTION_KEY, array() ), CITEKIT_ABC_Admin::defaults() );
		return ! empty( $options['author_archive_header'] );
	}

	public static function rendered() {
		return self::$rendered;
	}

	public static function mark_rendered() {
		self::$rendered = true;
	}

	public static function render_once( array $args = array() ) {
		if ( self::$rendered || ! self::available() ) {
			return '';
		}
		$html = CITEKIT_ABC_Renderer::render_archive_header( $args );
		if ( '' !== $html ) {
			self::$rendered = true;
			CITEKIT_ABC_Assets::mark_used();
		}
		return $html;
	}

	private static function is_block_theme() {
		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();
	}

	public static function replace_query_title( $content, $block ) {
		if ( ! self::active() ) {
			return $content;
		}
		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		$type  = isset( $attrs['type'] ) ? $attrs['type'] : 'archive';
		if ( 'archive' !== $type ) {
			return $content;
		}
		$html = self::render_once(
			array(
				'show_name' => true,
				'level'     => isset( $attrs['level'] ) ? (int) $attrs['level'] : 1,
			)
		);
		return '' !== $html ? $html : $content;
	}

	public static function before_query( $content, $block ) {
		if ( ! self::active() || empty( $block['attrs']['query']['inherit'] ) ) {
			return $content;
		}
		return self::render_once( array( 'show_name' => true ) ) . $content;
	}

	public static function title_as_name( $title ) {
		if ( ! self::active() || self::is_block_theme() ) {
			return $title;
		}
		$author = CITEKIT_ABC_Authors::archive_author();
		return ! empty( $author['display_name'] ) ? esc_html( $author['display_name'] ) : $title;
	}

	public static function replace_description( $description ) {
		if ( ! self::active() || self::is_block_theme() || ! did_action( 'wp_head' ) || doing_action( 'wp_head' ) ) {
			return $description;
		}
		$html = self::render_once( array( 'show_name' => false ) );
		return '' !== $html ? $html : $description;
	}

	public static function before_loop( $query ) {
		if ( ! self::active() || self::is_block_theme() || ! $query instanceof WP_Query || ! $query->is_main_query() || self::dedicated_author_template() ) {
			return;
		}
		echo self::render_once( array( 'show_name' => false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	private static function dedicated_author_template() {
		global $template;
		return is_string( $template ) && (bool) preg_match( '/^author(-.+)?\.php$/', basename( $template ) );
	}

	public static function enqueue() {
		if ( self::active() ) {
			wp_enqueue_style( 'citekit-abc-style' );
		}
	}
}
