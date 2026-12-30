<?php
/**
 * WordPress Admin UI and action handlers for Employee Digital Folders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDF_Admin {

	/**
	 * Register admin hooks.
	 */
	public static function register_hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_edf_create_folder', array( __CLASS__, 'handle_create_folder' ) );
		add_action( 'admin_post_edf_upload_file', array( __CLASS__, 'handle_upload_file' ) );
		add_action( 'admin_post_edf_delete_file', array( __CLASS__, 'handle_delete_file' ) );
		add_action( 'admin_post_edf_delete_folder', array( __CLASS__, 'handle_delete_folder' ) );
	}

	/**
	 * Register top-level admin menu.
	 */
	public static function add_menu() {
		add_menu_page(
			__( 'Employee Digital Folders', 'employee-digital-folders' ),
			__( 'Employee Folders', 'employee-digital-folders' ),
			'manage_options',
			'employee-digital-folders',
			array( __CLASS__, 'render_page' ),
			'dashicons-portfolio',
			26
		);
	}

	/**
	 * Enqueue plugin stylesheet on our admin page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		if ( 'toplevel_page_employee-digital-folders' !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style(
			'edf-style',
			EDF_PLUGIN_URL . 'assets/css/edf-style.css',
			array(),
			EDF_VERSION
		);
	}

	/**
	 * Build admin page URL for a given folder and optional status message.
	 *
	 * @param int    $folder_id Folder ID.
	 * @param string $notice Optional notice key.
	 * @return string
	 */
	private static function page_url( $folder_id = 0, $notice = '' ) {
		$args = array( 'page' => 'employee-digital-folders' );
		if ( $folder_id > 0 ) {
			$args['folder_id'] = absint( $folder_id );
		}
		if ( ! empty( $notice ) ) {
			$args['edf_notice'] = sanitize_key( $notice );
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Handle folder creation POST request.
	 */
	public static function handle_create_folder() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'employee-digital-folders' ), 403 );
		}
		check_admin_referer( 'edf_create_folder' );

		$parent_id     = isset( $_POST['parent_id'] ) ? absint( $_POST['parent_id'] ) : 0;
		$name          = isset( $_POST['folder_name'] ) ? wp_unslash( $_POST['folder_name'] ) : '';
		$department    = isset( $_POST['department'] ) ? wp_unslash( $_POST['department'] ) : '';
		$owner_user_id = isset( $_POST['owner_user_id'] ) ? absint( $_POST['owner_user_id'] ) : 0;

		if ( empty( trim( $name ) ) ) {
			wp_safe_redirect( self::page_url( $parent_id, 'folder_empty' ) );
			exit;
		}

		$created = EDF_DB::create_folder( $name, $parent_id, $owner_user_id, $department, get_current_user_id() );
		wp_safe_redirect( self::page_url( $parent_id, $created ? 'folder_created' : 'error' ) );
		exit;
	}

	/**
	 * Handle file upload POST request.
	 */
	public static function handle_upload_file() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'employee-digital-folders' ), 403 );
		}
		check_admin_referer( 'edf_upload_file' );

		$folder_id = isset( $_POST['folder_id'] ) ? absint( $_POST['folder_id'] ) : 0;
		$title     = isset( $_POST['file_title'] ) ? wp_unslash( $_POST['file_title'] ) : '';
		$file      = isset( $_FILES['edf_file'] ) ? $_FILES['edf_file'] : array();

		if ( $folder_id <= 0 || ! EDF_DB::get_folder( $folder_id ) ) {
			wp_safe_redirect( self::page_url( $folder_id, 'invalid_folder' ) );
			exit;
		}

		$result = EDF_Storage::store_uploaded_file( $folder_id, $file, $title, get_current_user_id() );
		$notice = is_wp_error( $result ) ? 'upload_error' : 'file_uploaded';
		wp_safe_redirect( self::page_url( $folder_id, $notice ) );
		exit;
	}

	/**
	 * Handle file deletion request.
	 */
	public static function handle_delete_file() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'employee-digital-folders' ), 403 );
		}
		$file_id   = isset( $_GET['file_id'] ) ? absint( $_GET['file_id'] ) : 0;
		$folder_id = isset( $_GET['folder_id'] ) ? absint( $_GET['folder_id'] ) : 0;
		check_admin_referer( 'edf_delete_file_' . $file_id );

		$file = EDF_DB::get_file( $file_id );
		if ( $file ) {
			EDF_Storage::delete_physical_file( $file );
			EDF_DB::delete_file_record( $file_id );
			$folder_id = (int) $file->folder_id;
		}

		wp_safe_redirect( self::page_url( $folder_id, 'file_deleted' ) );
		exit;
	}

	/**
	 * Handle recursive folder deletion request.
	 */
	public static function handle_delete_folder() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'employee-digital-folders' ), 403 );
		}
		$folder_id = isset( $_GET['folder_id'] ) ? absint( $_GET['folder_id'] ) : 0;
		check_admin_referer( 'edf_delete_folder_' . $folder_id );

		$folder    = EDF_DB::get_folder( $folder_id );
		$parent_id = $folder ? (int) $folder->parent_id : 0;

		if ( $folder ) {
			$deleted_files = EDF_DB::delete_folder_recursive( $folder_id );
			foreach ( $deleted_files as $file ) {
				EDF_Storage::delete_physical_file( $file );
			}
		}

		wp_safe_redirect( self::page_url( $parent_id, 'folder_deleted' ) );
		exit;
	}

	/**
	 * Render admin page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$current_folder_id = isset( $_GET['folder_id'] ) ? absint( $_GET['folder_id'] ) : 0;
		$current_folder    = $current_folder_id > 0 ? EDF_DB::get_folder( $current_folder_id ) : null;
		if ( $current_folder_id > 0 && ! $current_folder ) {
			$current_folder_id = 0;
		}

		$breadcrumbs = EDF_DB::get_breadcrumbs( $current_folder_id );
		$subfolders  = EDF_DB::get_folders( $current_folder_id );
		$files       = $current_folder_id > 0 ? EDF_DB::get_files( $current_folder_id ) : array();
		$users       = get_users( array( 'fields' => array( 'ID', 'display_name', 'user_email' ) ) );
		$notice      = isset( $_GET['edf_notice'] ) ? sanitize_key( $_GET['edf_notice'] ) : '';
		?>
		<div class="wrap edf-wrap">
			<h1><?php esc_html_e( 'Employee Digital Folders', 'employee-digital-folders' ); ?></h1>

			<?php self::render_notice( $notice ); ?>

			<nav class="edf-breadcrumbs" aria-label="<?php esc_attr_e( 'Folder breadcrumbs', 'employee-digital-folders' ); ?>">
				<a href="<?php echo esc_url( self::page_url( 0 ) ); ?>"><?php esc_html_e( 'Root Directory', 'employee-digital-folders' ); ?></a>
				<?php foreach ( $breadcrumbs as $crumb ) : ?>
					<span class="edf-sep">/</span>
					<a href="<?php echo esc_url( self::page_url( (int) $crumb->id ) ); ?>"><?php echo esc_html( $crumb->name ); ?></a>
				<?php endforeach; ?>
			</nav>

			<div class="edf-grid">
				<div class="edf-card">
					<h2><?php esc_html_e( 'Create Digital Folder', 'employee-digital-folders' ); ?></h2>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="edf_create_folder" />
						<input type="hidden" name="parent_id" value="<?php echo esc_attr( $current_folder_id ); ?>" />
						<?php wp_nonce_field( 'edf_create_folder' ); ?>

						<p>
							<label for="edf_folder_name"><strong><?php esc_html_e( 'Folder Name', 'employee-digital-folders' ); ?></strong></label><br />
							<input type="text" id="edf_folder_name" name="folder_name" class="regular-text" required placeholder="<?php esc_attr_e( 'e.g. John Doe - HR Docs', 'employee-digital-folders' ); ?>" />
						</p>
						<p>
							<label for="edf_department"><strong><?php esc_html_e( 'Department', 'employee-digital-folders' ); ?></strong></label><br />
							<input type="text" id="edf_department" name="department" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Finance, Engineering, HR', 'employee-digital-folders' ); ?>" />
						</p>
						<p>
							<label for="edf_owner_user_id"><strong><?php esc_html_e( 'Assign Employee', 'employee-digital-folders' ); ?></strong></label><br />
							<select id="edf_owner_user_id" name="owner_user_id">
								<option value="0"><?php esc_html_e( '— Unassigned / Admin Only —', 'employee-digital-folders' ); ?></option>
								<?php foreach ( $users as $user ) : ?>
									<option value="<?php echo esc_attr( $user->ID ); ?>">
										<?php echo esc_html( $user->display_name . ' (' . $user->user_email . ')' ); ?>
									</option>
								<?php endforeach; ?>
							</select>
						</p>
						<p>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Create Folder', 'employee-digital-folders' ); ?></button>
						</p>
					</form>
				</div>

				<div class="edf-card">
					<h2><?php esc_html_e( 'Upload Document', 'employee-digital-folders' ); ?></h2>
					<?php if ( $current_folder_id > 0 ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
							<input type="hidden" name="action" value="edf_upload_file" />
							<input type="hidden" name="folder_id" value="<?php echo esc_attr( $current_folder_id ); ?>" />
							<?php wp_nonce_field( 'edf_upload_file' ); ?>

							<p>
								<label for="edf_file_title"><strong><?php esc_html_e( 'Document Title (optional)', 'employee-digital-folders' ); ?></strong></label><br />
								<input type="text" id="edf_file_title" name="file_title" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Employment Contract 2026', 'employee-digital-folders' ); ?>" />
							</p>
							<p>
								<label for="edf_file"><strong><?php esc_html_e( 'Select File', 'employee-digital-folders' ); ?></strong></label><br />
								<input type="file" id="edf_file" name="edf_file" required />
							</p>
							<p>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Upload to Folder', 'employee-digital-folders' ); ?></button>
							</p>
						</form>
					<?php else : ?>
						<p class="description"><?php esc_html_e( 'Open a folder below to upload files into it.', 'employee-digital-folders' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<h2><?php esc_html_e( 'Folders', 'employee-digital-folders' ); ?></h2>
			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Folder Name', 'employee-digital-folders' ); ?></th>
						<th><?php esc_html_e( 'Department', 'employee-digital-folders' ); ?></th>
						<th><?php esc_html_e( 'Assigned Employee', 'employee-digital-folders' ); ?></th>
						<th><?php esc_html_e( 'Created', 'employee-digital-folders' ); ?></th>
						<th><?php esc_html_e( 'Actions', 'employee-digital-folders' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $subfolders ) ) : ?>
						<tr><td colspan="5"><?php esc_html_e( 'No folders found in this directory.', 'employee-digital-folders' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $subfolders as $folder ) : ?>
							<?php
							$owner      = $folder->owner_user_id ? get_userdata( (int) $folder->owner_user_id ) : null;
							$delete_url = wp_nonce_url(
								add_query_arg(
									array(
										'action'    => 'edf_delete_folder',
										'folder_id' => (int) $folder->id,
									),
									admin_url( 'admin-post.php' )
								),
								'edf_delete_folder_' . (int) $folder->id
							);
							?>
							<tr>
								<td>
									<span class="dashicons dashicons-category"></span>
									<a href="<?php echo esc_url( self::page_url( (int) $folder->id ) ); ?>"><strong><?php echo esc_html( $folder->name ); ?></strong></a>
								</td>
								<td><?php echo esc_html( $folder->department ? $folder->department : '—' ); ?></td>
								<td><?php echo esc_html( $owner ? $owner->display_name : __( 'Admin Only', 'employee-digital-folders' ) ); ?></td>
								<td><?php echo esc_html( $folder->created_at ); ?></td>
								<td>
									<a href="<?php echo esc_url( self::page_url( (int) $folder->id ) ); ?>" class="button button-small"><?php esc_html_e( 'Open', 'employee-digital-folders' ); ?></a>
									<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-small button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this folder and all its contents?', 'employee-digital-folders' ) ); ?>');"><?php esc_html_e( 'Delete', 'employee-digital-folders' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<?php if ( $current_folder_id > 0 ) : ?>
				<h2 class="edf-section-title"><?php esc_html_e( 'Files in This Folder', 'employee-digital-folders' ); ?></h2>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Title', 'employee-digital-folders' ); ?></th>
							<th><?php esc_html_e( 'File Name', 'employee-digital-folders' ); ?></th>
							<th><?php esc_html_e( 'Size', 'employee-digital-folders' ); ?></th>
							<th><?php esc_html_e( 'Uploaded', 'employee-digital-folders' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'employee-digital-folders' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $files ) ) : ?>
							<tr><td colspan="5"><?php esc_html_e( 'No files in this folder yet.', 'employee-digital-folders' ); ?></td></tr>
						<?php else : ?>
							<?php foreach ( $files as $file ) : ?>
								<?php
								$download_url = wp_nonce_url(
									add_query_arg(
										array(
											'action'  => 'edf_download_file',
											'file_id' => (int) $file->id,
										),
										admin_url( 'admin-post.php' )
									),
									'edf_download_' . (int) $file->id
								);
								$delete_url   = wp_nonce_url(
									add_query_arg(
										array(
											'action'    => 'edf_delete_file',
											'file_id'   => (int) $file->id,
											'folder_id' => $current_folder_id,
										),
										admin_url( 'admin-post.php' )
									),
									'edf_delete_file_' . (int) $file->id
								);
								?>
								<tr>
									<td><strong><?php echo esc_html( $file->title ); ?></strong></td>
									<td><?php echo esc_html( $file->file_name ); ?></td>
									<td><?php echo esc_html( size_format( (int) $file->file_size ) ); ?></td>
									<td><?php echo esc_html( $file->created_at ); ?></td>
									<td>
										<a href="<?php echo esc_url( $download_url ); ?>" class="button button-small"><?php esc_html_e( 'Download', 'employee-digital-folders' ); ?></a>
										<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-small button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'Delete this file?', 'employee-digital-folders' ) ); ?>');"><?php esc_html_e( 'Delete', 'employee-digital-folders' ); ?></a>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render status notice banner.
	 *
	 * @param string $notice Notice key.
	 */
	private static function render_notice( $notice ) {
		$messages = array(
			'folder_created' => array( 'success', __( 'Folder created successfully.', 'employee-digital-folders' ) ),
			'folder_deleted' => array( 'success', __( 'Folder and its contents were deleted.', 'employee-digital-folders' ) ),
			'file_uploaded'  => array( 'success', __( 'File uploaded and stored securely.', 'employee-digital-folders' ) ),
			'file_deleted'   => array( 'success', __( 'File deleted.', 'employee-digital-folders' ) ),
			'folder_empty'   => array( 'error', __( 'Please enter a folder name.', 'employee-digital-folders' ) ),
			'invalid_folder' => array( 'error', __( 'Invalid target folder.', 'employee-digital-folders' ) ),
			'upload_error'   => array( 'error', __( 'File upload failed or file type is not allowed.', 'employee-digital-folders' ) ),
			'error'          => array( 'error', __( 'An unexpected database error occurred.', 'employee-digital-folders' ) ),
		);

		if ( empty( $notice ) || ! isset( $messages[ $notice ] ) ) {
			return;
		}

		list( $type, $text ) = $messages[ $notice ];
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( $text )
		);
	}
}
