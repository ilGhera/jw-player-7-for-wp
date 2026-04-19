<?php
/**
 * Add video callback
 * @author ilGhera
 * @package jw-player-7-for-wp/includes
 * @since 2.0.0
 * @return mixed   a new video box
 */
function jwppp_ajax_add_video_callback() {

	if ( ! isset( $_POST['hidden-nonce-add-video'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['hidden-nonce-add-video'] ) ), 'jwppp-nonce-add-video' ) ) {
		exit();
	}

	$number = isset( $_POST['number'] ) ? intval( $_POST['number'] ) : '';
	$post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : '';

	if ( ! $number || ! $post_id ) {
		exit();
	}

	// Verifica che l'utente abbia i permessi per modificare questo post specifico
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		exit();
	}

	update_post_meta( $post_id, '_jwppp-video-url-' . $number, 1 );
	include( JWPPP_INCLUDES . 'jwppp-single-video-box.php' );

	exit();
}
