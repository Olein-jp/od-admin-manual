<?php
/**
 * 設定とインポートの管理画面。
 *
 * @package OD_Admin_Manual
 */

namespace OleinDesign\AdminManual;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$messages = array(
	'imported'         => __( 'The manual was imported.', 'od-admin-manual' ),
	'deleted'          => __( 'The manual was deleted.', 'od-admin-manual' ),
	'confirm_delete'   => __( 'Confirm deletion before continuing.', 'od-admin-manual' ),
	'stale'            => __( 'The manual changed or the preview expired. Create a new preview and try again.', 'od-admin-manual' ),
	'upload'           => __( 'Choose valid files within the upload limit.', 'od-admin-manual' ),
	'archive'          => __( 'The ZIP archive could not be read or has invalid entries.', 'od-admin-manual' ),
	'size'             => __( 'The package exceeds a file, size, or depth limit.', 'od-admin-manual' ),
	'format'           => __( 'The package contains an unsupported file or image format.', 'od-admin-manual' ),
	'path'             => __( 'The package contains an invalid or duplicate path.', 'od-admin-manual' ),
	'read'             => __( 'A package file could not be read.', 'od-admin-manual' ),
	'yaml'             => __( 'A Markdown file contains invalid YAML front matter.', 'od-admin-manual' ),
	'empty'            => __( 'There are no Markdown pages in this package.', 'od-admin-manual' ),
	'storage'          => __( 'The manual could not be saved. Check the database limits and try again.', 'od-admin-manual' ),
	'export'           => __( 'The manual could not be exported.', 'od-admin-manual' ),
	'download_saved'   => __( 'The download file was saved.', 'od-admin-manual' ),
	'download_deleted' => __( 'The download file was removed.', 'od-admin-manual' ),
	'download_upload'  => __( 'Choose one non-empty file within the download upload limit.', 'od-admin-manual' ),
	'download_format'  => __( 'Choose a valid PDF or ZIP file with the matching extension.', 'od-admin-manual' ),
	'download_storage' => __( 'The download file could not be saved or removed. Check the database and try again.', 'od-admin-manual' ),
);
$warnings = array(
	'title'             => __( 'The title must be a string.', 'od-admin-manual' ),
	'description'       => __( 'The description must be a string.', 'od-admin-manual' ),
	'updated'           => __( 'The updated value must be a string.', 'od-admin-manual' ),
	'category'          => __( 'The category must be a string.', 'od-admin-manual' ),
	'order'             => __( 'The page order must be a non-negative integer.', 'od-admin-manual' ),
	'category_order'    => __( 'The category order must be a non-negative integer.', 'od-admin-manual' ),
	'capability'        => __( 'The capability is invalid. This page will be hidden.', 'od-admin-manual' ),
	'category_conflict' => __( 'Conflicting category order. The smallest valid order will be used.', 'od-admin-manual' ),
	'images'            => __( 'An image is missing or its path is not allowed.', 'od-admin-manual' ),
	'links'             => __( 'A linked page or path is unavailable.', 'od-admin-manual' ),
);
?>
<div class="wrap od-admin-manual od-admin-manual-settings">
	<h1><?php esc_html_e( 'Manual Settings', 'od-admin-manual' ); ?></h1>
	<?php settings_errors(); ?>
	<?php if ( isset( $messages[ $message ] ) || ( '' !== $draft && ! $preview ) ) : ?>
		<div class="notice <?php echo in_array( $message, array( 'imported', 'deleted', 'download_saved', 'download_deleted' ), true ) ? 'notice-success' : 'notice-error'; ?>">
			<p><?php echo esc_html( $messages[ $message ] ?? $messages['stale'] ); ?></p>
		</div>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Manage the manual', 'od-admin-manual' ); ?></h2>
	<dl class="od-admin-manual-stats">
		<dt><?php esc_html_e( 'Pages', 'od-admin-manual' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $pages ) ); ?></dd>
		<dt><?php esc_html_e( 'Images', 'od-admin-manual' ); ?></dt><dd><?php echo esc_html( number_format_i18n( $images ) ); ?></dd>
		<dt><?php esc_html_e( 'Last import', 'od-admin-manual' ); ?></dt><dd><?php echo esc_html( $updated ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $updated ) : '—' ); ?></dd>
	</dl>

	<?php if ( $pages ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="od_admin_manual_export">
			<?php wp_nonce_field( 'od_admin_manual_export' ); ?>
			<?php submit_button( __( 'Export a ZIP backup', 'od-admin-manual' ), 'secondary' ); ?>
		</form>
	<?php endif; ?>

	<h3><?php esc_html_e( 'Import', 'od-admin-manual' ); ?></h3>
	<p><?php esc_html_e( 'Upload a ZIP to replace the manual, or select Markdown files to add or update matching paths.', 'od-admin-manual' ); ?></p>
	<?php if ( $pages ) : ?>
		<p><?php esc_html_e( 'Export a backup before replacing or updating the manual.', 'od-admin-manual' ); ?></p>
	<?php endif; ?>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="od_admin_manual_import">
		<?php wp_nonce_field( 'od_admin_manual_import' ); ?>
		<label for="od-admin-manual-files"><?php esc_html_e( 'Manual files', 'od-admin-manual' ); ?></label>
		<input type="file" id="od-admin-manual-files" name="manual_files[]" accept=".md,.markdown,.zip" multiple required>
		<p class="description">
			<?php
			/* translators: %s: effective ZIP upload size. */
			printf( esc_html__( 'Maximum ZIP upload: %s', 'od-admin-manual' ), esc_html( size_format( $limit ) ) );
			?>
		</p>
		<?php submit_button( __( 'Preview import', 'od-admin-manual' ), 'secondary' ); ?>
	</form>

	<?php if ( $preview ) : ?>
		<section class="od-admin-manual-preview">
			<h3><?php esc_html_e( 'Import preview', 'od-admin-manual' ); ?></h3>
			<p>
				<?php
				/* translators: 1: pages added, 2: pages changed, 3: pages removed. */
				printf( esc_html__( 'Added: %1$s · Changed: %2$s · Removed: %3$s', 'od-admin-manual' ), esc_html( number_format_i18n( $preview['added'] ) ), esc_html( number_format_i18n( $preview['changed'] ) ), esc_html( number_format_i18n( $preview['deleted'] ) ) );
				?>
			</p>
			<ul>
				<?php foreach ( $preview['paths'] as $manual_path ) : ?>
					<li><code><?php echo esc_html( $manual_path ); ?></code></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $preview['warning'] ) : ?>
				<h4><?php esc_html_e( 'Warnings', 'od-admin-manual' ); ?></h4>
				<ul>
					<?php foreach ( $preview['warning'] as list( $manual_path, $code ) ) : ?>
						<li><code><?php echo esc_html( $manual_path ); ?></code> <?php echo esc_html( $warnings[ $code ] ?? '' ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="od_admin_manual_confirm">
				<input type="hidden" name="draft" value="<?php echo esc_attr( $draft ); ?>">
				<?php wp_nonce_field( 'od_admin_manual_confirm' ); ?>
				<?php submit_button( __( 'Confirm import', 'od-admin-manual' ) ); ?>
			</form>
		</section>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Download file', 'od-admin-manual' ); ?></h2>
	<p><?php esc_html_e( 'Upload one PDF or a ZIP of PDFs that can be shared with everyone who can view the manual.', 'od-admin-manual' ); ?></p>
	<?php if ( $download ) : ?>
		<p>
			<?php
			/* translators: 1: download file name, 2: file format (PDF or ZIP). */
			printf( esc_html__( 'Current file: %1$s (%2$s)', 'od-admin-manual' ), esc_html( $download['name'] ), esc_html( strtoupper( $download['format'] ) ) );
			?>
		</p>
	<?php endif; ?>
	<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="od_admin_manual_save_download">
		<?php wp_nonce_field( 'od_admin_manual_save_download' ); ?>
		<label for="od-admin-manual-download-file"><?php esc_html_e( 'PDF or ZIP file', 'od-admin-manual' ); ?></label>
		<input type="file" id="od-admin-manual-download-file" name="manual_download" accept=".pdf,.zip" aria-describedby="od-admin-manual-download-limit" required>
		<p class="description" id="od-admin-manual-download-limit">
			<?php
			/* translators: %s: effective download file upload size. */
			printf( esc_html__( 'Maximum download file upload: %s', 'od-admin-manual' ), esc_html( size_format( $download_limit ) ) );
			?>
		</p>
		<?php submit_button( $download ? __( 'Replace download file', 'od-admin-manual' ) : __( 'Save download file', 'od-admin-manual' ), 'secondary' ); ?>
	</form>
	<?php if ( $download ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="od_admin_manual_delete_download">
			<?php wp_nonce_field( 'od_admin_manual_delete_download' ); ?>
			<?php submit_button( __( 'Remove download file', 'od-admin-manual' ), 'delete' ); ?>
		</form>
	<?php endif; ?>

	<h2><?php esc_html_e( 'Display and permissions', 'od-admin-manual' ); ?></h2>
	<form method="post" action="options.php">
		<?php settings_fields( 'od_admin_manual' ); ?>
		<?php
		$text_fields = array(
			'menu'       => __( 'Menu name', 'od-admin-manual' ),
			'title'      => __( 'Manual title', 'od-admin-manual' ),
			'capability' => __( 'Viewing capability', 'od-admin-manual' ),
		);
		$toggles     = array(
			'toc'        => __( 'Show on-page contents', 'od-admin-manual' ),
			'navigation' => __( 'Show previous and next links', 'od-admin-manual' ),
			'search'     => __( 'Show search', 'od-admin-manual' ),
			'updated'    => __( 'Show the last updated value', 'od-admin-manual' ),
			'uninstall'  => __( 'Delete manual data when uninstalling the plugin', 'od-admin-manual' ),
		);
		?>
		<table class="form-table" role="presentation">
			<?php foreach ( $text_fields as $name => $label ) : ?>
				<tr>
					<th scope="row"><label for="od-admin-manual-<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $label ); ?></label></th>
					<td>
						<input type="text" class="regular-text" id="od-admin-manual-<?php echo esc_attr( $name ); ?>" name="<?php echo esc_attr( Catalog::OPTION . '[' . $name . ']' ); ?>" value="<?php echo esc_attr( $settings[ $name ] ); ?>">
						<?php if ( 'capability' === $name ) : ?>
							<p class="description"><?php esc_html_e( 'Use edit_posts for authors and editors, or read to include subscribers.', 'od-admin-manual' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Options', 'od-admin-manual' ); ?></th>
				<td>
					<?php foreach ( $toggles as $name => $label ) : ?>
						<p><label><input type="checkbox" name="<?php echo esc_attr( Catalog::OPTION . '[' . $name . ']' ); ?>" value="1" <?php checked( $settings[ $name ] ); ?>> <?php echo esc_html( $label ); ?></label></p>
					<?php endforeach; ?>
				</td>
			</tr>
		</table>
		<?php submit_button(); ?>
	</form>

	<?php if ( $pages ) : ?>
		<h2><?php esc_html_e( 'Delete the manual', 'od-admin-manual' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="od_admin_manual_delete">
			<?php wp_nonce_field( 'od_admin_manual_delete' ); ?>
			<p><label><input type="checkbox" name="confirm_delete" value="1" required> <?php esc_html_e( 'I confirm removal of all manual pages and images.', 'od-admin-manual' ); ?></label></p>
			<?php submit_button( __( 'Delete the manual', 'od-admin-manual' ), 'delete' ); ?>
		</form>
	<?php endif; ?>
</div>
