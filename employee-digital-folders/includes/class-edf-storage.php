<?php
/**
 * Protected file storage, upload handling, and authenticated downloads.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDF_Storage {

	/**
	 * Register download handler hooks.
	 */
	public static function register_hooks() {
		add_action( 'admin_post_edf_download_file', array( __CLASS__, 'handle_download' ) );
	}

	/**
	 * Return the base directory path for protected employee digital folders.
	 *
	 * @return string
	 */
	public static function get_base_dir() {
		$upload_dir = wp_upload_dir();
		return trailingslashit( $upload_dir['basedir'] ) . 'employee-digital-folders';
	}

	/**
	 * Ensure the protected storage directory exists with .htaccess and index.php guards.
	 */
	public static function ensure_protected_directory() {
		$base_dir = self::get_base_dir();

		if ( ! file_exists( $base_dir ) ) {
			wp_mkdir_p( $base_dir );
		}

		$htaccess = trailingslashit( $base_dir ) . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			file_put_contents( $htaccess, "Order deny,allow\nDeny from all\n" );
		}

		$index_file = trailingslashit( $base_dir ) . 'index.php';
		if ( ! file_exists( $index_file ) ) {
			file_put_contents( $index_file, "<?php\n// Silence is golden.\n" );
		}
	}

	/**
	 * Check whether a user is allowed to access a given folder.
	 *
	 * @param int $folder_id Folder ID.
	 * @param int $user_id WP user ID.
	 * @return bool
	 */
	public static function user_can_access_folder( $folder_id, $user_id ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return true;
		}

		$folder = EDF_DB::get_folder( $folder_id );
		if ( ! $folder ) {
			return false;
		}

		return (int) $folder->owner_user_id === (int) $user_id;
	}

	/**
	 * Store an uploaded file inside the protected directory and record it in MySQL.
	 *
	 * @param int    $folder_id Target folder ID.
	 * @param array  $file_array Entry from $_FILES.
	 * @param string $title Optional display title.
	 * @param int    $user_id Uploader WP user ID.
	 * @return int|WP_Error Inserted file ID or WP_Error.
	 */
	public static function store_uploaded_file( $folder_id, $file_array, $title, $user_id ) {
		if ( empty( $file_array ) || ! isset( $file_array['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $file_array['error'] ) {
			return new WP_Error( 'edf_upload_error', __( 'File upload failed or no file was selected.', 'employee-digital-folders' ) );
		}

		self::ensure_protected_directory();

		$original_name = sanitize_file_name( $file_array['name'] );
		$checked       = wp_check_filetype_and_ext( $file_array['tmp_name'], $original_name );

		if ( empty( $checked['ext'] ) || empty( $checked['type'] ) ) {
			return new WP_Error( 'edf_invalid_type', __( 'This file type is not permitted by WordPress security rules.', 'employee-digital-folders' ) );
		}

		$sub_dir = trailingslashit( self::get_base_dir() ) . 'folder-' . absint( $folder_id );
		if ( ! file_exists( $sub_dir ) ) {
			wp_mkdir_p( $sub_dir );
		}

		$stored_name = wp_unique_filename( $sub_dir, wp_generate_uuid4() . '-' . $original_name );
		$dest_path   = trailingslashit( $sub_dir ) . $stored_name;

		if ( ! @move_uploaded_file( $file_array['tmp_name'], $dest_path ) ) {
			return new WP_Error( 'edf_move_failed', __( 'Could not move uploaded file to protected storage.', 'employee-digital-folders' ) );
		}

		$relative_path = 'folder-' . absint( $folder_id ) . '/' . $stored_name;
		$display_title = ! empty( $title ) ? sanitize_text_field( $title ) : $original_name;

		$file_id = EDF_DB::insert_file(
			array(
				'folder_id'   => absint( $folder_id ),
				'title'       => $display_title,
				'file_name'   => $original_name,
				'stored_name' => $stored_name,
				'file_path'   => $relative_path,
				'mime_type'   => $checked['type'],
				'file_size'   => filesize( $dest_path ),
				'uploaded_by' => absint( $user_id ),
			)
		);

		if ( ! $file_id ) {
			@unlink( $dest_path );
			return new WP_Error( 'edf_db_error', __( 'Failed to save file metadata to database.', 'employee-digital-folders' ) );
		}

		return $file_id;
	}

	/**
	 * Delete a physical file from protected storage.
	 *
	 * @param object $file_record File DB row.
	 */
	public static function delete_physical_file( $file_record ) {
		if ( empty( $file_record->file_path ) ) {
			return;
		}
		$full_path = trailingslashit( self::get_base_dir() ) . ltrim( $file_record->file_path, '/' );
		if ( file_exists( $full_path ) && is_file( $full_path ) ) {
			@unlink( $full_path );
		}
	}

	/**
	 * Stream a protected file to an authorized, logged-in user.
	 */
	public static function handle_download() {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'Authentication required.', 'employee-digital-folders' ), 403 );
		}

		$file_id = isset( $_GET['file_id'] ) ? absint( $_GET['file_id'] ) : 0;
		check_admin_referer( 'edf_download_' . $file_id );

		$file = EDF_DB::get_file( $file_id );
		if ( ! $file ) {
			wp_die( esc_html__( 'File not found.', 'employee-digital-folders' ), 404 );
		}

		if ( ! self::user_can_access_folder( (int) $file->folder_id, get_current_user_id() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this file.', 'employee-digital-folders' ), 403 );
		}

		$full_path = trailingslashit( self::get_base_dir() ) . ltrim( $file->file_path, '/' );
		if ( ! file_exists( $full_path ) || ! is_file( $full_path ) ) {
			wp_die( esc_html__( 'File is missing from server storage.', 'employee-digital-folders' ), 404 );
		}

		nocache_headers();
		header( 'Content-Type: ' . $file->mime_type );
		header( 'Content-Disposition: attachment; filename="' . basename( $file->file_name ) . '"' );
		header( 'Content-Length: ' . filesize( $full_path ) );
		readfile( $full_path );
		exit;
	}
}
