<?php
/**
 * Author profile in the author archive header.
 *
 * One checkbox, off by default. When it's on, author archive pages show the
 * author's profile (photo, bio, website, post count) in the archive header.
 * The theme keeps its layout, post list, and pagination; nothing but the
 * header area changes.
 *
 * Block themes: the archive heading is a core Query Title block. On author
 * archives it's replaced by the full profile header, with the author's name
 * as the page heading. Templates without a Query Title get the header just
 * above the main Query Loop instead.
 *
 * Classic themes: the theme's archive heading becomes just the author's
 * name, and the profile takes the place of the plain author bio in the
 * archive description. Themes that don't print an archive description get
 * the profile just before the post list. Themes with a dedicated author.php
 * usually print their own author bio, so they get only what their template
 * asks for through the archive description.
 *
 * A page never gets more than one profile header, whichever placement
 * (this setting, the Author Archive Header block, or the template tag)
 * comes first. Themes that place the header themselves can opt out of the
 * automatic placement with add_theme_support( 'citekit-author-archive' ).
 *
 * @package AuthorBoxCitation
 */
defined( 'ABSPATH' ) || exit;

class CITEKIT_ABC_Author_Archive {

	/** Theme support flag: the theme places the header itself. */
	const THEME_SUPPORT = 'citekit-author-archive';

	/** Whether a profile header has been output on this request. */
	private static $rendered = false;

	public static function init() {
		// Block themes.
		add_filter( 'render_block_core/query-title', array( __CLASS__, 'replace_query_title' ), 10, 2 );
		add_filter( 'render_block_core/query', array( __CLASS__, 'before_query' ), 10, 2 );

		// Classic themes.
		add_filter( 'get_the_archive_title', array( __CLASS__, 'title_as_name' ), 99 );
		add_filter( 'get_the_archive_description', array( __CLASS__, 'replace_description' ) );
		add_action( 'loop_start', array( __CLASS__, 'before_loop' ) );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/* ------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	public static function defaults() {
		return array( 'author_archive_header' => 0 );
	}

	public static function sanitize( array $input, array $available_post_types ) {
		return array( 'author_archive_header' => empty( $input['author_archive_header'] ) ? 0 : 1 );
	}

	/**
	 * "Author archives" settings section.
	 *
	 * @param array $options    Saved options.
	 * @param array $post_types Public post types (unused).
	 */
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

	/* ------------------------------------------------------------------
	 * State
	 * ------------------------------------------------------------------ */

	/**
	 * Single gate point for the feature, in case it moves to premium.
	 *
	 * @return bool
	 */
	public static function available() {
		return (bool) apply_filters( 'citekit_abc_author_archive_available', true );
	}

	/**
	 * Whether automatic placement applies on this request.
	 *
	 * @return bool
	 */
	public static function active() {
		if ( ! self::available() || ! is_author() || is_feed() || current_theme_supports( self::THEME_SUPPORT ) ) {
			return false;
		}
		$options = wp_parse_args( get_option( CITEKIT_ABC_Admin::OPTION_KEY, array() ), CITEKIT_ABC_Admin::defaults() );
		return ! empty( $options['author_archive_header'] );
	}

	/** @return bool Whether a profile header has been output on this request. */
	public static function rendered() {
		return self::$rendered;
	}

	/**
	 * Record that a profile header has been output on this request.
	 */
	public static function mark_rendered() {
		self::$rendered = true;
	}

	/**
	 * Render the profile header unless one is already on the page. The slot
	 * is only taken once something has actually been output, so a placement
	 * that renders nothing never blocks a later one.
	 *
	 * Shared by the automatic placement and the template tag; the block uses
	 * rendered()/mark_rendered() directly because it adds a wrapper.
	 *
	 * @param array $args Renderer args.
	 * @return string
	 */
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

	/* ------------------------------------------------------------------
	 * Block themes
	 * ------------------------------------------------------------------ */

	/**
	 * Replace the archive's Query Title with the profile header, keeping the
	 * block's heading level.
	 *
	 * @param string $content Rendered block.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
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

	/**
	 * Fallback for templates with no Query Title: put the header above the
	 * Query Loop that shows the archive's posts.
	 *
	 * @param string $content Rendered block.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public static function before_query( $content, $block ) {
		if ( ! self::active() || empty( $block['attrs']['query']['inherit'] ) ) {
			return $content;
		}
		return self::render_once( array( 'show_name' => true ) ) . $content;
	}

	/* ------------------------------------------------------------------
	 * Classic themes
	 * ------------------------------------------------------------------ */

	/**
	 * Make the theme's archive heading just the author's name. Runs late so
	 * it also covers themes that build their own "Author Archives:" wording
	 * in this filter, not only the core "Author:" prefix.
	 *
	 * @param string $title Archive title.
	 * @return string
	 */
	public static function title_as_name( $title ) {
		if ( ! self::active() || self::is_block_theme() ) {
			return $title;
		}
		$author = CITEKIT_ABC_Authors::archive_author();
		return ! empty( $author['display_name'] ) ? esc_html( $author['display_name'] ) : $title;
	}

	/**
	 * Replace the archive description (the plain author bio) with the
	 * profile. The theme's heading already shows the name, so the name is
	 * left out here.
	 *
	 * Not before wp_head has finished: some themes and plugins read the
	 * archive description in the head to build meta descriptions.
	 *
	 * @param string $description Archive description.
	 * @return string
	 */
	public static function replace_description( $description ) {
		if ( ! self::active() || self::is_block_theme() || ! did_action( 'wp_head' ) || doing_action( 'wp_head' ) ) {
			return $description;
		}
		$html = self::render_once( array( 'show_name' => false ) );
		return '' !== $html ? $html : $description;
	}

	/**
	 * Fallback for classic themes that don't print an archive description:
	 * the profile goes just before the post list.
	 *
	 * Skipped for dedicated author templates (author.php, author-{name}.php).
	 * Those usually print their own author bio, and older ones call
	 * the_post() inside their heading before rewinding, which would put the
	 * profile inside the <h1>.
	 *
	 * @param WP_Query $query Query whose loop is starting.
	 */
	public static function before_loop( $query ) {
		if ( ! self::active() || self::is_block_theme() || ! $query instanceof WP_Query || ! $query->is_main_query() || self::dedicated_author_template() ) {
			return;
		}
		echo self::render_once( array( 'show_name' => false ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Whether the theme is rendering this archive with its own author template.
	 *
	 * @return bool
	 */
	private static function dedicated_author_template() {
		global $template;
		return is_string( $template ) && (bool) preg_match( '/^author(-.+)?\.php$/', basename( $template ) );
	}

	/* ------------------------------------------------------------------
	 * Front end
	 * ------------------------------------------------------------------ */

	/**
	 * Enqueue up front, so classic themes get the stylesheet in the head
	 * rather than printed late in the footer.
	 */
	public static function enqueue() {
		if ( self::active() ) {
			wp_enqueue_style( 'citekit-abc-style' );
		}
	}
}
