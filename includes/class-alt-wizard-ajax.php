<?php
/**
 * AJAX handlers: single save and bulk save.
 * Revert is handled entirely on the client — no DB roundtrip needed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Alt_Wizard_Ajax {

	public function __construct() {
		add_action( 'wp_ajax_alt_wizard_save_single', [ $this, 'save_single' ] );
		add_action( 'wp_ajax_alt_wizard_save_bulk',   [ $this, 'save_bulk' ] );
	}

	// -------------------------------------------------------------------------
	// Single save
	// -------------------------------------------------------------------------

	public function save_single(): void {
		$this->verify_request();

		$attachment_id = (int) ( $_POST['attachment_id'] ?? 0 );
		if ( $attachment_id < 1 ) {
			wp_send_json_error( [ 'message' => __( 'Invalid attachment ID.', 'alt-wizard-wp' ) ], 400 );
		}

		if ( ! $this->user_can_edit( $attachment_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'alt-wizard-wp' ) ], 403 );
		}

		$alt = sanitize_text_field( wp_unslash( $_POST['alt_text'] ?? '' ) );
		$this->update_alt( $attachment_id, $alt );

		wp_send_json_success( [
			'attachment_id' => $attachment_id,
			'alt_text'      => $alt,
		] );
	}

	// -------------------------------------------------------------------------
	// Bulk save
	// -------------------------------------------------------------------------

	public function save_bulk(): void {
		$this->verify_request();

		$raw_items = $_POST['items'] ?? [];
		if ( ! is_array( $raw_items ) || empty( $raw_items ) ) {
			wp_send_json_error( [ 'message' => __( 'No items provided.', 'alt-wizard-wp' ) ], 400 );
		}

		$results = [];

		foreach ( $raw_items as $item ) {
			$attachment_id = (int) ( $item['attachment_id'] ?? 0 );
			if ( $attachment_id < 1 ) {
				$results[] = [
					'attachment_id' => $attachment_id,
					'success'       => false,
					'message'       => __( 'Invalid attachment ID.', 'alt-wizard-wp' ),
				];
				continue;
			}

			if ( ! $this->user_can_edit( $attachment_id ) ) {
				$results[] = [
					'attachment_id' => $attachment_id,
					'success'       => false,
					'message'       => __( 'Permission denied.', 'alt-wizard-wp' ),
				];
				continue;
			}

			$alt = sanitize_text_field( wp_unslash( $item['alt_text'] ?? '' ) );
			$this->update_alt( $attachment_id, $alt );

			$results[] = [
				'attachment_id' => $attachment_id,
				'success'       => true,
				'alt_text'      => $alt,
			];
		}

		$has_errors = count( array_filter( $results, fn( $r ) => ! $r['success'] ) ) > 0;

		if ( $has_errors ) {
			wp_send_json_error( [ 'results' => $results ], 207 ); // 207 Multi-Status
		} else {
			wp_send_json_success( [ 'results' => $results ] );
		}
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	private function verify_request(): void {
		check_ajax_referer( 'alt_wizard_nonce', 'nonce' );

		if ( ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'alt-wizard-wp' ) ], 403 );
		}
	}

	private function user_can_edit( int $attachment_id ): bool {
		$post = get_post( $attachment_id );
		if ( ! $post || $post->post_type !== 'attachment' ) {
			return false;
		}
		return current_user_can( 'edit_post', $attachment_id );
	}

	private function update_alt( int $attachment_id, string $alt ): void {
		if ( $alt === '' ) {
			delete_post_meta( $attachment_id, '_wp_attachment_image_alt' );
		} else {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		}
	}
}
