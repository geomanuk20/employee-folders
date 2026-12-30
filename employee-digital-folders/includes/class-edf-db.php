<?php
/**
 * Database schema and MySQL/MariaDB CRUD operations for Employee Digital Folders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDF_DB {

	/**
	 * Return the folders table name.
	 *
	 * @return string
	 */
	public static function folders_table() {
		global $wpdb;
		return $wpdb->prefix . 'edf_folders';
	}

	/**
	 * Return the files table name.
	 *
	 * @return string
	 */
	public static function files_table() {
		global $wpdb;
		return $wpdb->prefix . 'edf_files';
	}

	/**
	 * Create or update custom MySQL/MariaDB tables via dbDelta.
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$folders_table   = self::folders_table();
		$files_table     = self::files_table();

		$sql_folders = "CREATE TABLE {$folders_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(191) NOT NULL,
			parent_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			owner_user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			department VARCHAR(120) NOT NULL DEFAULT '',
			created_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY parent_id (parent_id),
			KEY owner_user_id (owner_user_id)
		) {$charset_collate};";

		$sql_files = "CREATE TABLE {$files_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			folder_id BIGINT(20) UNSIGNED NOT NULL,
			title VARCHAR(255) NOT NULL,
			file_name VARCHAR(255) NOT NULL,
			stored_name VARCHAR(255) NOT NULL,
			file_path VARCHAR(500) NOT NULL,
			mime_type VARCHAR(120) NOT NULL DEFAULT 'application/octet-stream',
			file_size BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			uploaded_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY folder_id (folder_id),
			KEY uploaded_by (uploaded_by)
		) {$charset_collate};";

		dbDelta( $sql_folders );
		dbDelta( $sql_files );
	}

	/**
	 * Create a new digital folder.
	 *
	 * @param string $name Folder name.
	 * @param int    $parent_id Parent folder ID (0 for root).
	 * @param int    $owner_user_id Assigned employee WP user ID (0 for shared/unassigned).
	 * @param string $department Department label.
	 * @param int    $created_by Creator WP user ID.
	 * @return int|false Inserted folder ID or false on failure.
	 */
	public static function create_folder( $name, $parent_id, $owner_user_id, $department, $created_by ) {
		global $wpdb;

		$inserted = $wpdb->insert(
			self::folders_table(),
			array(
				'name'          => sanitize_text_field( $name ),
				'parent_id'     => absint( $parent_id ),
				'owner_user_id' => absint( $owner_user_id ),
				'department'    => sanitize_text_field( $department ),
				'created_by'    => absint( $created_by ),
			),
			array( '%s', '%d', '%d', '%s', '%d' )
		);

		return $inserted ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Get a single folder by ID.
	 *
	 * @param int $folder_id Folder ID.
	 * @return object|null
	 */
	public static function get_folder( $folder_id ) {
		global $wpdb;
		$table = self::folders_table();

		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $folder_id ) )
		);
	}

	/**
	 * List folders inside a parent folder, optionally filtered by owner user ID.
	 *
	 * @param int      $parent_id Parent folder ID.
	 * @param int|null $owner_user_id If provided (non-null), restricts to folders owned by this user.
	 * @return array
	 */
	public static function get_folders( $parent_id = 0, $owner_user_id = null ) {
		global $wpdb;
		$table     = self::folders_table();
		$parent_id = absint( $parent_id );

		if ( null !== $owner_user_id ) {
			return $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM {$table} WHERE parent_id = %d AND owner_user_id = %d ORDER BY name ASC",
					$parent_id,
					absint( $owner_user_id )
				)
			);
		}

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE parent_id = %d ORDER BY name ASC",
				$parent_id
			)
		);
	}

	/**
	 * Build breadcrumb trail from root to the given folder ID.
	 *
	 * @param int $folder_id Current folder ID.
	 * @return array
	 */
	public static function get_breadcrumbs( $folder_id ) {
		$trail   = array();
		$current = absint( $folder_id );
		$visited = array();

		while ( $current > 0 && ! isset( $visited[ $current ] ) ) {
			$visited[ $current ] = true;
			$folder              = self::get_folder( $current );
			if ( ! $folder ) {
				break;
			}
			array_unshift( $trail, $folder );
			$current = (int) $folder->parent_id;
		}

		return $trail;
	}

	/**
	 * Insert a file metadata record.
	 *
	 * @param array $data File record fields.
	 * @return int|false
	 */
	public static function insert_file( $data ) {
		global $wpdb;

		$inserted = $wpdb->insert(
			self::files_table(),
			array(
				'folder_id'   => absint( $data['folder_id'] ),
				'title'       => sanitize_text_field( $data['title'] ),
				'file_name'   => sanitize_file_name( $data['file_name'] ),
				'stored_name' => sanitize_file_name( $data['stored_name'] ),
				'file_path'   => sanitize_text_field( $data['file_path'] ),
				'mime_type'   => sanitize_text_field( $data['mime_type'] ),
				'file_size'   => absint( $data['file_size'] ),
				'uploaded_by' => absint( $data['uploaded_by'] ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%d' )
		);

		return $inserted ? (int) $wpdb->insert_id : false;
	}

	/**
	 * Get a single file record by ID.
	 *
	 * @param int $file_id File ID.
	 * @return object|null
	 */
	public static function get_file( $file_id ) {
		global $wpdb;
		$table = self::files_table();

		return $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $file_id ) )
		);
	}

	/**
	 * List files in a folder.
	 *
	 * @param int $folder_id Folder ID.
	 * @return array
	 */
	public static function get_files( $folder_id ) {
		global $wpdb;
		$table = self::files_table();

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE folder_id = %d ORDER BY created_at DESC",
				absint( $folder_id )
			)
		);
	}

	/**
	 * Delete a file record by ID.
	 *
	 * @param int $file_id File ID.
	 * @return int|false
	 */
	public static function delete_file_record( $file_id ) {
		global $wpdb;
		return $wpdb->delete(
			self::files_table(),
			array( 'id' => absint( $file_id ) ),
			array( '%d' )
		);
	}

	/**
	 * Recursively delete a folder, its child folders, and its file records.
	 *
	 * @param int $folder_id Folder ID.
	 * @return array List of deleted file records (so physical files can be unlinked).
	 */
	public static function delete_folder_recursive( $folder_id ) {
		global $wpdb;
		$folder_id     = absint( $folder_id );
		$deleted_files = array();

		$children = self::get_folders( $folder_id );
		foreach ( $children as $child ) {
			$deleted_files = array_merge( $deleted_files, self::delete_folder_recursive( (int) $child->id ) );
		}

		$files = self::get_files( $folder_id );
		foreach ( $files as $file ) {
			$deleted_files[] = $file;
			self::delete_file_record( (int) $file->id );
		}

		$wpdb->delete(
			self::folders_table(),
			array( 'id' => $folder_id ),
			array( '%d' )
		);

		return $deleted_files;
	}
}
