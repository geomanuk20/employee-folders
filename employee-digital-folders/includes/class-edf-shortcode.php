<?php
/**
 * Front-end shortcode [employee_digital_folders] for employees to browse and download assigned folders.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDF_Shortcode {

	/**
	 * Register shortcode and frontend styles.
	 */
	public static function register_hooks() {
		add_shortcode( 'employee_digital_folders', array( __CLASS__, 'render_shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
	}

	/**
	 * Register stylesheet so it can be enqueued only when shortcode is used.
	 */
	public static function register_assets() {
		wp_register_style(
			'edf-style',
			EDF_PLUGIN_URL . 'assets/css/edf-style.css',
			array(),
			EDF_VERSION
		);
	}

	/**
	 * Render the employee digital folders portal.
	 *
	 * @return string
	 */
	public static function render_shortcode() {
		if ( ! is_user_logged_in() ) {
			return '<div class="edf-portal-notice">' . esc_html__( 'Please log in to view your digital folders.', 'employee-digital-folders' ) . '</div>';
		}

		wp_enqueue_style( 'edf-style' );

		$user_id           = get_current_user_id();
		$is_admin          = current_user_can( 'manage_options' );
		$current_folder_id = isset( $_GET['edf_folder'] ) ? absint( $_GET['edf_folder'] ) : 0;

		if ( $current_folder_id > 0 && ! EDF_Storage::user_can_access_folder( $current_folder_id, $user_id ) ) {
			return '<div class="edf-portal-notice">' . esc_html__( 'You do not have permission to view this folder.', 'employee-digital-folders' ) . '</div>';
		}

		$owner_filter = $is_admin ? null : $user_id;
		$folders      = EDF_DB::get_folders( $current_folder_id, $owner_filter );
		$files        = $current_folder_id > 0 ? EDF_DB::get_files( $current_folder_id ) : array();
		$breadcrumbs  = EDF_DB::get_breadcrumbs( $current_folder_id );
		$base_url     = remove_query_arg( 'edf_folder' );

		ob_start();
		?>
		<div class="edf-portal">
			<nav class="edf-breadcrumbs" aria-label="<?php esc_attr_e( 'Folder breadcrumbs', 'employee-digital-folders' ); ?>">
				<a href="<?php echo esc_url( $base_url ); ?>"><?php esc_html_e( 'My Folders', 'employee-digital-folders' ); ?></a>
				<?php foreach ( $breadcrumbs as $crumb ) : ?>
					<?php if ( $is_admin || (int) $crumb->owner_user_id === $user_id ) : ?>
						<span class="edf-sep">/</span>
						<a href="<?php echo esc_url( add_query_arg( 'edf_folder', (int) $crumb->id, $base_url ) ); ?>"><?php echo esc_html( $crumb->name ); ?></a>
					<?php endif; ?>
				<?php endforeach; ?>
			</nav>

			<div class="edf-portal-section">
				<h3><?php esc_html_e( 'Folders', 'employee-digital-folders' ); ?></h3>
				<?php if ( empty( $folders ) ) : ?>
					<p class="edf-muted"><?php esc_html_e( 'No folders available.', 'employee-digital-folders' ); ?></p>
				<?php else : ?>
					<ul class="edf-list">
						<?php foreach ( $folders as $folder ) : ?>
							<li>
								<a href="<?php echo esc_url( add_query_arg( 'edf_folder', (int) $folder->id, $base_url ) ); ?>">
									<strong><?php echo esc_html( $folder->name ); ?></strong>
								</a>
								<?php if ( ! empty( $folder->department ) ) : ?>
									<span class="edf-badge"><?php echo esc_html( $folder->department ); ?></span>
								<?php endif; ?>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>

			<?php if ( $current_folder_id > 0 ) : ?>
				<div class="edf-portal-section">
					<h3><?php esc_html_e( 'Files', 'employee-digital-folders' ); ?></h3>
					<?php if ( empty( $files ) ) : ?>
						<p class="edf-muted"><?php esc_html_e( 'No files in this folder.', 'employee-digital-folders' ); ?></p>
					<?php else : ?>
						<ul class="edf-list">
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
								?>
								<li class="edf-file-row">
									<span>
										<strong><?php echo esc_html( $file->title ); ?></strong>
										<small class="edf-muted">(<?php echo esc_html( $file->file_name ); ?> — <?php echo esc_html( size_format( (int) $file->file_size ) ); ?>)</small>
									</span>
									<a class="edf-btn" href="<?php echo esc_url( $download_url ); ?>"><?php esc_html_e( 'Download', 'employee-digital-folders' ); ?></a>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
