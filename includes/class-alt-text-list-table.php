<?php
/**
 * Tabelle der Medienbilder.
 *
 * @package BulkAltTextEditor
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Stellt Bilder, Filter, Suche und Paginierung bereit.
 */
final class Bulk_Alt_Text_Editor_List_Table extends WP_List_Table {

	/**
	 * Nutzungssuche.
	 *
	 * @var Bulk_Alt_Text_Editor_Usage_Lookup
	 */
	private $usage_lookup;

	/**
	 * Plugin-Optionen.
	 *
	 * @var array<string, int>
	 */
	private $options;

	/**
	 * Aktiver Alt-Text-Filter.
	 *
	 * @var string
	 */
	private $status_filter = 'all';

	/**
	 * Aktiver Suchbegriff.
	 *
	 * @var string
	 */
	private $search_term = '';

	/** @var array<string, string>|null */
	private $filtered_bulk_actions = null;

	/**
	 * Initialisiert die Tabelle.
	 *
	 * @param Bulk_Alt_Text_Editor_Usage_Lookup $usage_lookup Nutzungssuche.
	 * @param array<string, int>                 $options      Plugin-Optionen.
	 */
	public function __construct( $usage_lookup, $options ) {
		$this->usage_lookup = $usage_lookup;
		$this->options      = $options;

		parent::__construct(
			array(
				'singular' => 'bulk-alt-text-editor-image',
				'plural'   => 'bulk-alt-text-editor-images',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Definiert Tabellenspalten.
	 *
	 * @return array<string, string>
	 */
	public function get_columns() {
		$columns = array(
			'thumbnail' => __( 'Preview', 'inventivo-bulk-alt-text-editor' ),
			'filename'  => __( 'Filename', 'inventivo-bulk-alt-text-editor' ),
			'alt_text'  => __( 'Alt text', 'inventivo-bulk-alt-text-editor' ),
			'usage'     => __( 'Usage', 'inventivo-bulk-alt-text-editor' ),
		);

		if ( ! $this->can_view_usage() ) {
			unset( $columns['usage'] );
		}

		$filtered = apply_filters( 'bulk_alt_text_editor_columns', $columns );
		$columns  = is_array( $filtered ) ? $filtered : $columns;

		if ( $this->get_bulk_actions() ) {
			$columns = array( 'cb' => '<input type="checkbox" />' ) + $columns;
		} else {
			unset( $columns['cb'] );
		}

		return $columns;
	}

	/**
	 * Der Zähler umfasst auch fremde Entwürfe und private Beiträge.
	 *
	 * @return bool
	 */
	private function can_view_usage() {
		return current_user_can( 'edit_others_posts' );
	}

	/**
	 * Returns extension bulk actions, or an empty list by default.
	 *
	 * @return array<string, string>
	 */
	public function get_bulk_actions() {
		if ( null === $this->filtered_bulk_actions ) {
			$actions = apply_filters( 'bulk_alt_text_editor_bulk_actions', array() );
			$this->filtered_bulk_actions = array();
			if ( is_array( $actions ) ) {
				foreach ( $actions as $key => $label ) {
					if ( is_string( $key ) && is_string( $label ) ) {
						$this->filtered_bulk_actions[ sanitize_key( $key ) ] = esc_html( $label ); // Core prints bulk action labels unescaped.
					}
				}
			}
		}

		return $this->filtered_bulk_actions;
	}

	/**
	 * Renders a checkbox only when bulk actions are available.
	 *
	 * @param WP_Post $item Attachment.
	 * @return string
	 */
	public function column_cb( $item ) {
		if ( ! $this->get_bulk_actions() || ! current_user_can( 'edit_post', $item->ID ) ) {
			return '';
		}

		return sprintf( '<input type="checkbox" name="attachment_ids[]" value="%d" />', absint( $item->ID ) );
	}

	/**
	 * Legt den Dateinamen als primäre responsive Spalte fest.
	 *
	 * @return string
	 */
	protected function get_primary_column_name() {
		return 'filename';
	}

	/**
	 * Bereitet eine paginierte Bildabfrage vor.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$this->status_filter = $this->get_requested_status();
		$this->search_term   = $this->get_requested_search();

		$args = array(
			'post_type'                    => 'attachment',
			'post_status'                  => 'inherit',
			'post_mime_type'               => 'image',
			'posts_per_page'               => $this->options['per_page'],
			'paged'                        => max( 1, $this->get_pagenum() ),
			'orderby'                      => 'date',
			'order'                        => 'DESC',
			'no_found_rows'                => false,
			'suppress_filters'             => false,
			'bulk_alt_text_editor_search'  => $this->search_term,
		);

		if ( 'without' === $this->status_filter ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Finding images without alt text is the purpose of this screen and cannot be expressed without a meta query. The list is paginated at 50 rows.
			$args['meta_query'] = array(
				'relation' => 'OR',
				array(
					'key'     => '_wp_attachment_image_alt',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_wp_attachment_image_alt',
					'value'   => '^[[:space:]]*$',
					'compare' => 'REGEXP',
				),
			);
		} elseif ( 'with' === $this->status_filter ) {
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Same as above, paginated at 50 rows.
			$args['meta_query'] = array(
				array(
					'key'     => '_wp_attachment_image_alt',
					'value'   => '[^[:space:]]',
					'compare' => 'REGEXP',
				),
			);
		}

		if ( '' !== $this->search_term ) {
			add_filter( 'posts_search', array( $this, 'filter_posts_search' ), 10, 2 );
		}

		$filtered_args = apply_filters( 'bulk_alt_text_editor_query_args', $args, $this->status_filter, $this->search_term );
		$args = is_array( $filtered_args ) ? $filtered_args : $args;
		$args['post_type']      = 'attachment';
		$args['post_mime_type'] = 'image';
		$args['post_status']    = 'inherit';
		unset( $args['fields'] ); // The list table needs full WP_Post objects.

		$query = new WP_Query( $args );

		if ( '' !== $this->search_term ) {
			remove_filter( 'posts_search', array( $this, 'filter_posts_search' ), 10 );
		}

		$this->items = $query->posts;

		if ( $this->can_view_usage() ) {
			$this->usage_lookup->preload_usage_counts( wp_list_pluck( $this->items, 'ID' ) );
		}

		$this->_column_headers = array( $this->get_columns(), array(), array() );

		$this->set_pagination_args(
			array(
				'total_items' => (int) $query->found_posts,
				'per_page'    => $this->options['per_page'],
				'total_pages' => (int) $query->max_num_pages,
			)
		);
	}

	/**
	 * Erweitert die Suche um Titel und gespeicherten Dateipfad.
	 *
	 * @param string   $search Bestehendes Such-SQL.
	 * @param WP_Query $query  Aktuelle Abfrage.
	 * @return string
	 */
	public function filter_posts_search( $search, $query ) {
		global $wpdb;

		$term = $query->get( 'bulk_alt_text_editor_search' );

		if ( ! is_string( $term ) || '' === $term ) {
			return $search;
		}

		$like = '%' . $wpdb->esc_like( $term ) . '%';

		return $wpdb->prepare(
			" AND ({$wpdb->posts}.post_title LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} AS bulk_alt_text_editor_filemeta WHERE bulk_alt_text_editor_filemeta.post_id = {$wpdb->posts}.ID AND bulk_alt_text_editor_filemeta.meta_key = '_wp_attached_file' AND bulk_alt_text_editor_filemeta.meta_value LIKE %s))",
			$like,
			$like
		);
	}

	/**
	 * Gibt globale Bildzähler zurück.
	 *
	 * @return array<string, int>
	 */
	public function get_image_counts() {
		global $wpdb;

		$cached_counts = get_transient( Bulk_Alt_Text_Editor::IMAGE_COUNTS_TRANSIENT );

		if (
			is_array( $cached_counts )
			&& isset( $cached_counts['total'], $cached_counts['without_alt'] )
		) {
			return array(
				'total'       => absint( $cached_counts['total'] ),
				'without_alt' => absint( $cached_counts['without_alt'] ),
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Counting attachments without alt text is not available through WP_Query without loading every row. The result is cached in a transient, see the early return above.
		$total = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_type = %s AND post_status = %s AND post_mime_type LIKE %s",
				'attachment',
				'inherit',
				'image/%'
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Same as above: cached in a transient, and not expressible as a WP_Query count.
		$without_alt = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT posts.ID) FROM {$wpdb->posts} AS posts LEFT JOIN {$wpdb->postmeta} AS altmeta ON altmeta.post_id = posts.ID AND altmeta.meta_key = %s WHERE posts.post_type = %s AND posts.post_status = %s AND posts.post_mime_type LIKE %s AND (altmeta.meta_id IS NULL OR altmeta.meta_value NOT REGEXP %s)",
				'_wp_attachment_image_alt',
				'attachment',
				'inherit',
				'image/%',
				'[^[:space:]]'
			)
		);

		$counts = array(
			'total'       => absint( $total ),
			'without_alt' => absint( $without_alt ),
		);

		set_transient( Bulk_Alt_Text_Editor::IMAGE_COUNTS_TRANSIENT, $counts, 5 * MINUTE_IN_SECONDS );

		return $counts;
	}

	/**
	 * Rendert die Vorschau.
	 *
	 * @param WP_Post $item Anhang.
	 * @return string
	 */
	public function column_thumbnail( $item ) {
		$image = wp_get_attachment_image(
			$item->ID,
			'thumbnail',
			false,
			array(
				'class' => 'bulk-alt-text-editor-thumbnail',
			)
		);

		return wp_kses_post( $image );
	}

	/**
	 * Rendert Dateiname und Bearbeitungslink.
	 *
	 * @param WP_Post $item Anhang.
	 * @return string
	 */
	public function column_filename( $item ) {
		$relative_path = get_post_meta( $item->ID, '_wp_attached_file', true );
		$filename      = is_string( $relative_path ) ? wp_basename( $relative_path ) : '';
		$filename      = '' !== $filename ? $filename : $item->post_title;
		$edit_url      = get_edit_post_link( $item->ID, 'raw' );

		$content = $edit_url ? sprintf(
			'<a href="%1$s"><strong>%2$s</strong></a>',
			esc_url( $edit_url ),
			esc_html( $filename )
		) : esc_html( $filename );
		$actions = apply_filters( 'bulk_alt_text_editor_row_actions', array(), $item );

		if ( is_array( $actions ) && $actions ) {
			$actions = array_filter( $actions, 'is_string' );
			if ( $actions ) {
				$content .= $this->row_actions( array_map( 'wp_kses_post', $actions ) );
			}
		}

		return $content;
	}

	/**
	 * Rendert das editierbare Alt-Text-Feld.
	 *
	 * @param WP_Post $item Anhang.
	 * @return string
	 */
	public function column_alt_text( $item ) {
		$alt_text = get_post_meta( $item->ID, '_wp_attachment_image_alt', true );
		$alt_text = is_string( $alt_text ) ? $alt_text : '';
		$label    = sprintf(
			/* translators: %s: Attachment title. */
			__( 'Alt text for %s', 'inventivo-bulk-alt-text-editor' ),
			$item->post_title
		);

		if ( ! current_user_can( 'edit_post', $item->ID ) ) {
			return sprintf(
				'<div class="bulk-alt-text-editor-field"><label class="screen-reader-text" for="bulk-alt-text-editor-alt-%1$d">%2$s</label><input class="regular-text bulk-alt-text-editor-input" id="bulk-alt-text-editor-alt-%1$d" type="text" value="%3$s" disabled /><span class="bulk-alt-text-editor-status">%4$s</span></div>',
				absint( $item->ID ),
				esc_html( $label ),
				esc_attr( $alt_text ),
				esc_html__( 'You are not allowed to edit this image.', 'inventivo-bulk-alt-text-editor' )
			);
		}

		return sprintf(
			'<div class="bulk-alt-text-editor-field" data-attachment-id="%1$d"><label class="screen-reader-text" for="bulk-alt-text-editor-alt-%1$d">%2$s</label><input class="regular-text bulk-alt-text-editor-input" id="bulk-alt-text-editor-alt-%1$d" type="text" value="%3$s" data-saved-value="%3$s" /><button class="button button-secondary bulk-alt-text-editor-save" type="button">%4$s</button><span class="bulk-alt-text-editor-status" role="status" aria-live="polite"></span></div>',
			absint( $item->ID ),
			esc_html( $label ),
			esc_attr( $alt_text ),
			esc_html__( 'Save', 'inventivo-bulk-alt-text-editor' )
		);
	}

	/**
	 * Gibt den aktiven Alt-Text-Filter zurück.
	 *
	 * @return string
	 */
	public function get_status_filter() {
		return $this->status_filter;
	}

	/**
	 * Gibt den aktiven Suchbegriff zurück.
	 *
	 * @return string
	 */
	public function get_search_term() {
		return $this->search_term;
	}

	/**
	 * Rendert den gecachten Verwendungszähler.
	 *
	 * @param WP_Post $item Anhang.
	 * @return string
	 */
	public function column_usage( $item ) {
		if ( ! $this->can_view_usage() ) {
			return '';
		}

		$count = $this->usage_lookup->get_usage_count( $item->ID );

		return esc_html(
			sprintf(
				/* translators: %d: Number of posts that contain the image. */
				_n( '%d post', '%d posts', $count, 'inventivo-bulk-alt-text-editor' ),
				$count
			)
		);
	}

	/**
	 * Fallback für unbekannte Spalten.
	 *
	 * @param WP_Post $item        Anhang.
	 * @param string  $column_name Spaltenname.
	 * @return string
	 */
	public function column_default( $item, $column_name ) {
		$content = apply_filters( 'bulk_alt_text_editor_column_content', '', $column_name, $item );
		return wp_kses_post( is_string( $content ) ? $content : '' );
	}

	/**
	 * Definiert die Filteransichten.
	 *
	 * @return array<string, string>
	 */
	protected function get_views() {
		$base_url = admin_url( 'upload.php?page=bulk-alt-text-editor-alt-text' );
		$views    = array();

		$filters = array(
			'all'     => __( 'All images', 'inventivo-bulk-alt-text-editor' ),
			'without' => __( 'Without alt text', 'inventivo-bulk-alt-text-editor' ),
			'with'    => __( 'With alt text', 'inventivo-bulk-alt-text-editor' ),
		);

		foreach ( $filters as $status => $label ) {
			$url             = 'all' === $status ? $base_url : add_query_arg( 'alt_status', $status, $base_url );
			$url             = '' !== $this->search_term ? add_query_arg( 's', rawurlencode( $this->search_term ), $url ) : $url;
			$class           = $this->get_requested_status() === $status ? ' class="current" aria-current="page"' : '';
			$views[ $status ] = sprintf( '<a href="%1$s"%2$s>%3$s</a>', esc_url( $url ), $class, esc_html( $label ) );
		}

		$filtered = apply_filters( 'bulk_alt_text_editor_views', $views );
		if ( ! has_filter( 'bulk_alt_text_editor_views' ) ) {
			return $views;
		}

		$views    = is_array( $filtered ) ? $filtered : $views;

		return array_map( 'wp_kses_post', array_filter( $views, 'is_string' ) );
	}

	/**
	 * Gibt die Nachricht bei einer leeren Abfrage aus.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No images found.', 'inventivo-bulk-alt-text-editor' );
	}

	/**
	 * Liest und validiert den Filter aus der URL.
	 *
	 * @return string
	 */
	private function get_requested_status() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter, the same pattern core uses for WP_List_Table views. The value is sanitized here and checked against a fixed whitelist below, and nothing is written.
		$status = isset( $_GET['alt_status'] ) ? sanitize_key( wp_unslash( $_GET['alt_status'] ) ) : 'all';

		return in_array( $status, array( 'all', 'without', 'with' ), true ) ? $status : 'all';
	}

	/**
	 * Liest und bereinigt den Suchbegriff aus der URL.
	 *
	 * @return string
	 */
	private function get_requested_search() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search term for the list view, sanitized here and never written.
		return isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
	}
}
