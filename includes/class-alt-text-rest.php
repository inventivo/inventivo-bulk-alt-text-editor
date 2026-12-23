<?php
/**
 * REST-Route für Alt-Texte.
 *
 * @package BulkAltTextEditor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Speichert ausschließlich das Alt-Text-Metafeld eines Bildanhangs.
 */
final class Bulk_Alt_Text_Editor_REST {

	/**
	 * Plugin-eigene Nonce-Aktion für Alt-Text-Änderungen.
	 */
	public const NONCE_ACTION = 'bulk_alt_text_editor_update_alt_text';

	/**
	 * REST-Namensraum.
	 */
	private const REST_NAMESPACE = 'bulk-alt-text-editor/v1';

	/**
	 * Registriert die Route.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/attachments/(?P<id>\d+)/alt-text',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'update_alt_text' ),
				'permission_callback' => array( $this, 'check_permissions' ),
				'args'                => array(
					'id'       => array(
						'required'          => true,
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					),
					'alt_text' => array(
						'required'          => true,
						'type'              => 'string',
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => array( $this, 'sanitize_alt_text' ),
					),
				),
			)
		);
	}

	/**
	 * Removes markup and surrounding whitespace. Idempotent, runs no filters.
	 *
	 * @param mixed $value Input value.
	 * @return string
	 */
	private function strip_alt_text( $value ) {
		return trim( wp_strip_all_tags( is_string( $value ) ? $value : '' ) );
	}

	/**
	 * Entfernt Markup, ohne einzelne Zeichen zu kodieren.
	 *
	 * @param mixed $value Eingabewert.
	 * @return string
	 */
	public function sanitize_alt_text( $value ) {
		$alt_text = $this->strip_alt_text( $value );
		$filtered = apply_filters( 'bulk_alt_text_editor_rest_sanitize_alt_text', $alt_text );
		if ( ! has_filter( 'bulk_alt_text_editor_rest_sanitize_alt_text' ) ) {
			return $alt_text;
		}

		return sanitize_text_field( is_string( $filtered ) ? $filtered : $alt_text );
	}

	/**
	 * Prüft Capability und REST-Nonce.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 * @return true|WP_Error
	 */
	public function check_permissions( $request ) {
		if ( ! current_user_can( 'upload_files' ) ) {
			return new WP_Error(
				'bulk_alt_text_editor_forbidden',
				__( 'You are not allowed to edit image alt text.', 'inventivo-bulk-alt-text-editor' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$nonce = $request->get_header( 'X-Bulk-Alt-Text-Editor-Nonce' );
		$nonce = is_string( $nonce ) ? sanitize_text_field( wp_unslash( $nonce ) ) : '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return new WP_Error(
				'bulk_alt_text_editor_invalid_nonce',
				__( 'The security check failed. Reload the page and try again.', 'inventivo-bulk-alt-text-editor' ),
				array( 'status' => 403 )
			);
		}

		$attachment_id = absint( $request->get_param( 'id' ) );

		if ( ! current_user_can( 'edit_post', $attachment_id ) ) {
			return new WP_Error(
				'bulk_alt_text_editor_attachment_forbidden',
				__( 'You are not allowed to edit this image.', 'inventivo-bulk-alt-text-editor' ),
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Aktualisiert das Alt-Text-Metafeld.
	 *
	 * @param WP_REST_Request $request Anfrage.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_alt_text( $request ) {
		$attachment_id = absint( $request->get_param( 'id' ) );
		$attachment    = get_post( $attachment_id );

		if (
			! $attachment
			|| 'attachment' !== $attachment->post_type
			|| ! is_string( $attachment->post_mime_type )
			|| 0 !== strpos( $attachment->post_mime_type, 'image/' )
		) {
			return new WP_Error(
				'bulk_alt_text_editor_invalid_attachment',
				__( 'The selected attachment is not an image.', 'inventivo-bulk-alt-text-editor' ),
				array( 'status' => 404 )
			);
		}

		$alt_text    = $this->strip_alt_text( $request->get_param( 'alt_text' ) ); // Already passed sanitize_callback; strip again without re-running the extension filter.
		$current_alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		$current_alt = is_string( $current_alt ) ? $current_alt : '';

		if ( $current_alt !== $alt_text ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $alt_text ) );
		}

		$saved_alt = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		$saved_alt = is_string( $saved_alt ) ? $saved_alt : '';

		if ( $saved_alt !== $alt_text ) {
			return new WP_Error(
				'bulk_alt_text_editor_update_failed',
				__( 'The alt text could not be saved.', 'inventivo-bulk-alt-text-editor' ),
				array( 'status' => 500 )
			);
		}

		Bulk_Alt_Text_Editor::invalidate_image_counts();
		do_action( 'bulk_alt_text_editor_alt_text_updated', $attachment_id, $saved_alt, $current_alt );

		return rest_ensure_response(
			array(
				'success'  => true,
				'alt_text' => $saved_alt,
				'message'  => __( 'Saved.', 'inventivo-bulk-alt-text-editor' ),
			)
		);
	}
}
