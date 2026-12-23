<?php
/**
 * Hauptklasse des Plugins.
 *
 * @package BulkAltTextEditor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registriert Hooks und rendert die Verwaltungsseite.
 */
final class Bulk_Alt_Text_Editor {

	/**
	 * Transient-Schlüssel für die globalen Bildzähler.
	 */
	public const IMAGE_COUNTS_TRANSIENT = 'bulk_alt_text_editor_image_counts';

	/**
	 * Standardoptionen.
	 *
	 * @var array<string, int>
	 */
	private const DEFAULT_OPTIONS = array(
		'per_page'        => 50,
		'usage_cache_ttl' => 12 * HOUR_IN_SECONDS,
	);

	/**
	 * Singleton-Instanz.
	 *
	 * @var Bulk_Alt_Text_Editor|null
	 */
	private static $instance = null;

	/**
	 * Hook-Suffix der Verwaltungsseite.
	 *
	 * @var string
	 */
	private $page_hook = '';

	/**
	 * Bereinigte Optionen.
	 *
	 * @var array<string, int>
	 */
	private $options;

	/**
	 * Nutzungssuche.
	 *
	 * @var Bulk_Alt_Text_Editor_Usage_Lookup
	 */
	private $usage_lookup;

	/**
	 * REST-Controller.
	 *
	 * @var Bulk_Alt_Text_Editor_REST
	 */
	private $rest_controller;

	/**
	 * Gibt die Singleton-Instanz zurück.
	 *
	 * @return Bulk_Alt_Text_Editor
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialisiert Abhängigkeiten und Hooks.
	 */
	private function __construct() {
		$this->options         = $this->get_options();
		$this->usage_lookup    = new Bulk_Alt_Text_Editor_Usage_Lookup( $this->options['usage_cache_ttl'] );
		$this->rest_controller = new Bulk_Alt_Text_Editor_REST();

		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'rest_api_init', array( $this->rest_controller, 'register_routes' ) );
		add_action( 'pre_post_update', array( $this->usage_lookup, 'capture_previous_usage' ), 10, 2 );
		add_action( 'save_post', array( $this->usage_lookup, 'invalidate_post_usage' ), 10, 3 );
		add_action( 'before_delete_post', array( $this->usage_lookup, 'invalidate_deleted_post_usage' ), 10, 2 );
		add_action( 'delete_attachment', array( $this->usage_lookup, 'invalidate_attachment_usage' ) );
		add_action( 'save_post', array( __CLASS__, 'invalidate_image_counts' ) );
		add_action( 'add_attachment', array( __CLASS__, 'invalidate_image_counts' ) );
		add_action( 'delete_attachment', array( __CLASS__, 'invalidate_image_counts' ) );
		self::$instance = $this;
		do_action( 'bulk_alt_text_editor_loaded', $this );
	}

	/**
	 * Verwirft den kurzlebigen globalen Bildzähler.
	 *
	 * @return void
	 */
	public static function invalidate_image_counts() {
		delete_transient( self::IMAGE_COUNTS_TRANSIENT );
	}

	/**
	 * Registriert die Seite unter Media.
	 *
	 * @return void
	 */
	public function register_admin_page() {
		$this->page_hook = add_media_page(
			__( 'Alt Text', 'inventivo-bulk-alt-text-editor' ),
			__( 'Alt Text', 'inventivo-bulk-alt-text-editor' ),
			'upload_files',
			'bulk-alt-text-editor-alt-text',
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Lädt Assets ausschließlich auf der Plugin-Seite.
	 *
	 * @param string $hook_suffix Aktueller Admin-Hook.
	 * @return void
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		if ( $this->page_hook !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'bulk-alt-text-editor-admin',
			plugins_url( 'assets/css/admin.css', BULK_ALT_TEXT_EDITOR_FILE ),
			array(),
			BULK_ALT_TEXT_EDITOR_VERSION
		);

		wp_enqueue_script(
			'bulk-alt-text-editor-admin',
			plugins_url( 'assets/js/admin.js', BULK_ALT_TEXT_EDITOR_FILE ),
			array( 'wp-api-fetch' ),
			BULK_ALT_TEXT_EDITOR_VERSION,
			true
		);

		wp_localize_script(
			'bulk-alt-text-editor-admin',
			'bulkAltTextEditorAdmin',
			array(
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'actionNonce' => wp_create_nonce( Bulk_Alt_Text_Editor_REST::NONCE_ACTION ),
				'routeBase'   => '/bulk-alt-text-editor/v1/attachments/',
				'strings'     => array(
					'saving' => __( 'Saving...', 'inventivo-bulk-alt-text-editor' ),
					'saved'  => __( 'Saved.', 'inventivo-bulk-alt-text-editor' ),
					'error'  => __( 'Could not save the alt text.', 'inventivo-bulk-alt-text-editor' ),
					/* translators: 1: number of images without alt text, 2: total number of images. */
					'counter' => __( '%1$d of %2$d images have no alt text.', 'inventivo-bulk-alt-text-editor' ),
				),
			)
		);
	}

	/**
	 * Rendert die Verwaltungsseite.
	 *
	 * @return void
	 */
	public function render_admin_page() {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'inventivo-bulk-alt-text-editor' ) );
		}

		require_once dirname( BULK_ALT_TEXT_EDITOR_FILE ) . '/includes/class-alt-text-list-table.php';

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only search term, core prints it and expects a string.
		if ( isset( $_REQUEST['s'] ) && ! is_string( $_REQUEST['s'] ) ) {
			unset( $_REQUEST['s'] );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$table  = new Bulk_Alt_Text_Editor_List_Table( $this->usage_lookup, $this->options );
		$this->handle_bulk_action( $table );
		$counts = $table->get_image_counts();
		$table->prepare_items();
		?>
		<div class="wrap bulk-alt-text-editor-page">
			<h1><?php echo esc_html__( 'Alt Text', 'inventivo-bulk-alt-text-editor' ); ?></h1>

			<p class="bulk-alt-text-editor-counter" data-without-alt="<?php echo esc_attr( $counts['without_alt'] ); ?>" data-total="<?php echo esc_attr( $counts['total'] ); ?>">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: Images without alt text, 2: Total images. */
						__( '%1$d of %2$d images have no alt text.', 'inventivo-bulk-alt-text-editor' ),
						$counts['without_alt'],
						$counts['total']
					)
				);
				?>
			</p>

			<div class="notice notice-info inline bulk-alt-text-editor-notice">
				<p><?php echo esc_html__( 'Alt attributes written directly into post content override the alt text stored in the Media Library on the front end. If a change made here is not visible, edit the image block or HTML in the post.', 'inventivo-bulk-alt-text-editor' ); ?></p>
			</div>

			<form method="get" class="bulk-alt-text-editor-form">
				<input type="hidden" name="page" value="bulk-alt-text-editor-alt-text" />
				<?php if ( 'all' !== $table->get_status_filter() ) : ?>
					<input type="hidden" name="alt_status" value="<?php echo esc_attr( $table->get_status_filter() ); ?>" />
				<?php endif; ?>
				<?php $table->views(); ?>
				<?php $table->search_box( __( 'Search images', 'inventivo-bulk-alt-text-editor' ), 'bulk-alt-text-editor-search' ); ?>
			</form>

			<?php // Own form, so that a new search does not submit the page number of the old list. ?>
			<form method="get" class="bulk-alt-text-editor-form">
				<?php // Without a submit button, the enter key would not work in the page number field. ?>
				<button type="submit" hidden></button>
				<input type="hidden" name="page" value="bulk-alt-text-editor-alt-text" />
				<?php if ( 'all' !== $table->get_status_filter() ) : ?>
					<input type="hidden" name="alt_status" value="<?php echo esc_attr( $table->get_status_filter() ); ?>" />
				<?php endif; ?>
				<?php if ( '' !== $table->get_search_term() ) : ?>
					<input type="hidden" name="s" value="<?php echo esc_attr( $table->get_search_term() ); ?>" />
				<?php endif; ?>
				<?php do_action( 'bulk_alt_text_editor_before_table', $table ); ?>
				<?php $table->display(); ?>
				<?php do_action( 'bulk_alt_text_editor_after_table', $table ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Passes an authorized selection to an extension without modifying data.
	 *
	 * @param Bulk_Alt_Text_Editor_List_Table $table List table.
	 * @return void
	 */
	private function handle_bulk_action( $table ) {
		$actions = $table->get_bulk_actions();
		if ( ! $actions ) {
			return;
		}

		$action = $table->current_action();
		if ( ! is_string( $action ) || ! array_key_exists( $action, $actions ) || ! current_user_can( 'upload_files' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified below before dispatch.
		$nonce = isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'bulk-bulk-alt-text-editor-images' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce and capability were verified above.
		$submitted_ids = isset( $_REQUEST['attachment_ids'] ) && is_array( $_REQUEST['attachment_ids'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_REQUEST['attachment_ids'] ) ) : array();
		$attachment_ids = array();
		foreach ( $submitted_ids as $submitted_id ) {
			if ( ! is_scalar( $submitted_id ) ) {
				continue;
			}

			$id   = absint( $submitted_id );
			$post = get_post( $id );
			if ( ! $post || 'attachment' !== $post->post_type || ! is_string( $post->post_mime_type ) || 0 !== strpos( $post->post_mime_type, 'image/' ) || ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}

			$attachment_ids[ $id ] = $id;
		}

		do_action( 'bulk_alt_text_editor_handle_bulk_action', $action, array_values( $attachment_ids ) );
	}

	/**
	 * Liest Plugin-Optionen mit sicheren Standardwerten.
	 *
	 * @return array<string, int>
	 */
	private function get_options() {
		$stored_options = get_option( 'bulk_alt_text_editor_options', array() );

		if ( ! is_array( $stored_options ) ) {
			$stored_options = array();
		}

		$options = wp_parse_args( $stored_options, self::DEFAULT_OPTIONS );

		$options['per_page']        = max( 1, absint( $options['per_page'] ) );
		$options['usage_cache_ttl'] = max( HOUR_IN_SECONDS, absint( $options['usage_cache_ttl'] ) );

		return $options;
	}
}
