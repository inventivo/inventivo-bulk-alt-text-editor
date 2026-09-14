<?php
/**
 * Gecachte Ermittlung der Bildverwendung.
 *
 * @package BulkAltTextEditor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Zählt wp-image-ID-Vorkommen und verwaltet deren Transients.
 */
final class Bulk_Alt_Text_Editor_Usage_Lookup {

	/**
	 * Cache-Laufzeit.
	 *
	 * @var int
	 */
	private $cache_ttl;

	/**
	 * Bereits geladene Verwendungszahlen.
	 *
	 * @var array<int, int>
	 */
	private $usage_counts = array();

	/**
	 * Bild-IDs aus dem Inhalt vor einer Aktualisierung.
	 *
	 * @var array<int, array<int, int>>
	 */
	private $previous_attachment_ids = array();

	/**
	 * Setzt die Cache-Laufzeit.
	 *
	 * @param int $cache_ttl Laufzeit in Sekunden.
	 */
	public function __construct( $cache_ttl ) {
		$this->cache_ttl = max( HOUR_IN_SECONDS, absint( $cache_ttl ) );
	}

	/**
	 * Liefert die Anzahl verwendender Beiträge aus Cache oder Datenbank.
	 *
	 * @param int $attachment_id Bild-ID.
	 * @return int
	 */
	public function get_usage_count( $attachment_id ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $attachment_id ) {
			return 0;
		}

		if ( ! array_key_exists( $attachment_id, $this->usage_counts ) ) {
			$this->preload_usage_counts( array( $attachment_id ) );
		}

		return isset( $this->usage_counts[ $attachment_id ] ) ? absint( $this->usage_counts[ $attachment_id ] ) : 0;
	}

	/**
	 * Lädt Verwendungszahlen für mehrere Bilder in einem Durchgang.
	 *
	 * @param array<int, int|string> $attachment_ids Bild-IDs.
	 * @return void
	 */
	public function preload_usage_counts( $attachment_ids ) {
		global $wpdb;

		$attachment_ids = array_values( array_unique( array_filter( array_map( 'absint', $attachment_ids ) ) ) );
		$attachment_ids = array_values( array_diff( $attachment_ids, array_keys( $this->usage_counts ) ) );

		if ( empty( $attachment_ids ) ) {
			return;
		}

		$cached_counts = $this->get_cached_usage_counts( $attachment_ids );
		$this->usage_counts = $this->usage_counts + $cached_counts;
		$missing_ids        = array_values( array_diff( $attachment_ids, array_keys( $cached_counts ) ) );

		if ( empty( $missing_ids ) ) {
			return;
		}

		$counts  = array_fill_keys( $missing_ids, 0 );
		$pattern = '(^|[^[:alnum:]_])wp-image-(' . implode( '|', $missing_ids ) . ')([^[:alnum:]_]|$)';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Searching post content for wp-image-ID classes is not expressible as a WP_Query. Results are cached in transients, see get_cached_usage_counts() above. $pattern only contains IDs that went through absint().
		$rows    = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_content FROM {$wpdb->posts} WHERE post_content REGEXP %s AND post_type NOT IN (%s, %s, %s) AND post_status NOT IN (%s, %s)",
				$pattern,
				'attachment',
				'revision',
				'nav_menu_item',
				'trash',
				'auto-draft'
			)
		);

		foreach ( $rows as $content ) {
			$content = is_string( $content ) ? $content : '';
			$post_ids = $this->extract_attachment_ids( $content );

			foreach ( array_intersect( $post_ids, $missing_ids ) as $attachment_id ) {
				++$counts[ $attachment_id ];
			}
		}

		$this->usage_counts = $this->usage_counts + $counts;
		$this->set_cached_usage_counts( $counts );
	}

	/**
	 * Merkt sich Bild-IDs aus der alten Beitragsfassung.
	 *
	 * @param int                  $post_id Beitrags-ID.
	 * @param array<string, mixed> $data    Neue Beitragsdaten.
	 * @return void
	 */
	public function capture_previous_usage( $post_id, $data ) {
		unset( $data );

		$post_id = absint( $post_id );

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$content = get_post_field( 'post_content', $post_id, 'raw' );
		$content = is_string( $content ) ? $content : '';

		$this->previous_attachment_ids[ $post_id ] = $this->extract_attachment_ids( $content );
	}

	/**
	 * Verwirft Caches für Bilder der alten und neuen Beitragsfassung.
	 *
	 * @param int          $post_id Beitrags-ID.
	 * @param WP_Post|null $post    Gespeicherter Beitrag.
	 * @param bool         $update  Ob ein bestehender Beitrag aktualisiert wurde.
	 * @return void
	 */
	public function invalidate_post_usage( $post_id, $post, $update ) {
		unset( $update );

		$post_id = absint( $post_id );

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! $post instanceof WP_Post ) {
			return;
		}

		$current_ids  = $this->extract_attachment_ids( $post->post_content );
		$previous_ids = isset( $this->previous_attachment_ids[ $post_id ] ) ? $this->previous_attachment_ids[ $post_id ] : array();
		$affected_ids = array_unique( array_merge( $previous_ids, $current_ids ) );

		foreach ( $affected_ids as $attachment_id ) {
			$this->delete_cached_usage_count( $attachment_id );
		}

		unset( $this->previous_attachment_ids[ $post_id ] );
	}

	/**
	 * Verwirft Caches, bevor ein Beitrag endgültig gelöscht wird.
	 *
	 * @param int     $post_id Beitrags-ID.
	 * @param WP_Post $post    Zu löschender Beitrag.
	 * @return void
	 */
	public function invalidate_deleted_post_usage( $post_id, $post ) {
		if ( ! $post instanceof WP_Post ) {
			return;
		}

		unset( $post_id );
		$affected_ids = $this->extract_attachment_ids( $post->post_content );

		foreach ( array_unique( $affected_ids ) as $attachment_id ) {
			$this->delete_cached_usage_count( $attachment_id );
		}
	}

	/**
	 * Verwirft den Verwendungs-Transient eines gelöschten Anhangs.
	 *
	 * @param int $attachment_id Bild-ID.
	 * @return void
	 */
	public function invalidate_attachment_usage( $attachment_id ) {
		$this->delete_cached_usage_count( $attachment_id );
	}

	/**
	 * Lädt die Transients mehrerer Bilder mit höchstens einer Options-Abfrage.
	 *
	 * @param array<int, int> $attachment_ids Bild-IDs.
	 * @return array<int, int>
	 */
	private function get_cached_usage_counts( $attachment_ids ) {
		$cached_counts = array();
		$cache_keys    = array();

		foreach ( $attachment_ids as $attachment_id ) {
			$cache_keys[ $attachment_id ] = $this->get_cache_key( $attachment_id );
		}

		if ( wp_using_ext_object_cache() ) {
			$cached_values = wp_cache_get_multiple( array_values( $cache_keys ), 'transient' );

			foreach ( $cache_keys as $attachment_id => $cache_key ) {
				if ( isset( $cached_values[ $cache_key ] ) && false !== $cached_values[ $cache_key ] ) {
					$cached_counts[ $attachment_id ] = absint( $cached_values[ $cache_key ] );
				}
			}

			return $cached_counts;
		}

		$option_names = array();

		foreach ( $cache_keys as $cache_key ) {
			$option_names[] = '_transient_' . $cache_key;
			$option_names[] = '_transient_timeout_' . $cache_key;
		}

		wp_prime_option_caches( $option_names );
		$now = time();

		foreach ( $cache_keys as $attachment_id => $cache_key ) {
			$value   = get_option( '_transient_' . $cache_key, false );
			$timeout = get_option( '_transient_timeout_' . $cache_key, false );

			if ( false !== $value && false !== $timeout && $now < (int) $timeout ) {
				$cached_counts[ $attachment_id ] = absint( $value );
			}
		}

		return $cached_counts;
	}

	/**
	 * Schreibt mehrere Verwendungszahlen gebündelt in den Transient-Speicher.
	 *
	 * @param array<int, int> $counts Verwendungszahlen nach Bild-ID.
	 * @return void
	 */
	private function set_cached_usage_counts( $counts ) {
		global $wpdb;

		if ( empty( $counts ) ) {
			return;
		}

		if ( wp_using_ext_object_cache() ) {
			$cache_values = array();

			foreach ( $counts as $attachment_id => $count ) {
				$cache_values[ $this->get_cache_key( $attachment_id ) ] = absint( $count );
			}

			wp_cache_set_multiple( $cache_values, 'transient', $this->cache_ttl );
			return;
		}

		$expires       = time() + $this->cache_ttl;
		$placeholders  = array();
		$query_values  = array();
		$option_values = array();

		foreach ( $counts as $attachment_id => $count ) {
			$cache_key = $this->get_cache_key( $attachment_id );
			$options   = array(
				'_transient_' . $cache_key         => (string) absint( $count ),
				'_transient_timeout_' . $cache_key => (string) $expires,
			);

			foreach ( $options as $option_name => $option_value ) {
				$placeholders[]                = '(%s, %s, %s)';
				$query_values[]                = $option_name;
				$query_values[]                = $option_value;
				$query_values[]                = 'no';
				$option_values[ $option_name ] = $option_value;
			}
		}

		/*
		 * $sql contains no user input. The only interpolated part is $wpdb->options, and
		 * $placeholders is built in the loop above from the fixed literal '(%s, %s, %s)',
		 * one entry per row. Every actual value is passed separately through
		 * $wpdb->prepare() in $query_values.
		 */
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See comment above: the query is prepared, and writing the transients in one statement is the point of this method.
		$sql = "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES " . implode( ', ', $placeholders ) . ' ON DUPLICATE KEY UPDATE option_value = VALUES(option_value), autoload = VALUES(autoload)';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See comment above.
		$wpdb->query( $wpdb->prepare( $sql, $query_values ) );

		$notoptions = wp_cache_get( 'notoptions', 'options' );

		if ( is_array( $notoptions ) ) {
			foreach ( array_keys( $option_values ) as $option_name ) {
				unset( $notoptions[ $option_name ] );
			}
			wp_cache_set( 'notoptions', $notoptions, 'options' );
		}

		wp_cache_set_multiple( $option_values, 'options' );
	}

	/**
	 * Löscht einen Verwendungs-Transient und den lokalen Wert.
	 *
	 * @param int $attachment_id Bild-ID.
	 * @return void
	 */
	private function delete_cached_usage_count( $attachment_id ) {
		$attachment_id = absint( $attachment_id );

		if ( ! $attachment_id ) {
			return;
		}

		delete_transient( $this->get_cache_key( $attachment_id ) );
		unset( $this->usage_counts[ $attachment_id ] );
	}

	/**
	 * Extrahiert Bild-IDs aus wp-image-ID-Klassen.
	 *
	 * @param string $content Beitragsinhalt.
	 * @return array<int, int>
	 */
	private function extract_attachment_ids( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return array();
		}

		preg_match_all( '/\bwp-image-(\d+)\b/', $content, $matches );

		if ( empty( $matches[1] ) || ! is_array( $matches[1] ) ) {
			return array();
		}

		return array_values( array_unique( array_map( 'absint', $matches[1] ) ) );
	}

	/**
	 * Erzeugt einen plugin-eigenen Transient-Schlüssel.
	 *
	 * @param int $attachment_id Bild-ID.
	 * @return string
	 */
	private function get_cache_key( $attachment_id ) {
		return 'bulk_alt_text_editor_usage_' . absint( $attachment_id );
	}
}
