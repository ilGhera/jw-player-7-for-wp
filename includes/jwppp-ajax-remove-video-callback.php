<?php
/**
 * Remove video callback
 *
 * @author ilGhera
 * @package jw-player-7-for-wp/includes
 *
 * @since 2.0.0
 */
function jwppp_ajax_remove_video_callback() {

	if ( ! isset( $_POST['hidden-nonce-remove-video'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-remove-video'] ) ), 'jwppp-nonce-remove-video' ) ) {
		exit();
	}

	$post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : '';
	$number  = isset( $_POST['number'] ) ? intval( $_POST['number'] ) : '';
	$rebase  = isset( $_POST['rebase'] ) ? intval( $_POST['rebase'] ) : '';

	if ( ! $post_id || ! $number ) {
		exit();
	}

	// Verifica che l'utente abbia i permessi per modificare questo post specifico
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		exit();
	}

	jwppp_db_delete_video( $post_id, $number );

	if ( $rebase ) {
		jwppp_rebase_post_videos( $post_id, $number );
		$post = get_post( $post_id );
		jwppp_meta_box_callback( $post );
	} else {
		echo esc_html( wp_unslash( $number ) );
	}

	exit();
}
add_action( 'wp_ajax_jwppp_ajax_remove', 'jwppp_ajax_remove_video_callback' );

