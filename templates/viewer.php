<?php
/**
 * 閲覧画面。
 *
 * @package OD_Admin_Manual
 */

namespace OleinDesign\AdminManual;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap od-admin-manual">
	<h1><?php echo esc_html( $title ); ?></h1>
	<?php if ( ! $can_view ) : ?>
		<p><?php esc_html_e( 'You cannot view this manual.', 'od-admin-manual' ); ?></p>
		<?php if ( $show_settings ) : ?>
			<p><a href="<?php echo esc_url( add_query_arg( 'page', Catalog::SETTINGS_PAGE, admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Manual Settings', 'od-admin-manual' ); ?></a></p>
		<?php endif; ?>
	<?php else : ?>
		<?php if ( $download ) : ?>
			<p class="od-admin-manual-download">
				<a class="button" href="<?php echo esc_url( add_query_arg( 'action', 'od_admin_manual_download', admin_url( 'admin-post.php' ) ) ); ?>">
					<?php echo 'pdf' === $download['format'] ? esc_html__( 'Download PDF', 'od-admin-manual' ) : esc_html__( 'Download ZIP', 'od-admin-manual' ); ?>
				</a>
			</p>
		<?php endif; ?>
		<?php if ( $settings['search'] ) : ?>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="od-admin-manual-search">
				<input type="hidden" name="page" value="<?php echo esc_attr( Catalog::PAGE ); ?>">
				<label class="screen-reader-text" for="od-admin-manual-search"><?php esc_html_e( 'Search the manual', 'od-admin-manual' ); ?></label>
				<input type="search" id="od-admin-manual-search" name="manual_search" value="<?php echo esc_attr( $query ); ?>" maxlength="100" placeholder="<?php esc_attr_e( 'Search the manual', 'od-admin-manual' ); ?>">
				<button type="submit" class="button"><?php esc_html_e( 'Search', 'od-admin-manual' ); ?></button>
			</form>
		<?php endif; ?>

		<div class="od-admin-manual-layout">
			<?php if ( $visible ) : ?>
				<aside class="od-admin-manual-sidebar">
					<details open>
						<summary><?php esc_html_e( 'Contents', 'od-admin-manual' ); ?></summary>
						<nav aria-label="<?php esc_attr_e( 'Manual contents', 'od-admin-manual' ); ?>">
							<?php
							$groups = array();
							foreach ( $visible as $entry_id => $file ) {
								$groups[ $file['document']['category'] ][ $entry_id ] = $file['document']['title'];
							}
							foreach ( $groups as $category => $entries ) :
								?>
								<?php if ( '' !== $category ) : ?>
									<h2><?php echo esc_html( $category ); ?></h2>
								<?php endif; ?>
								<ul>
									<?php foreach ( $entries as $entry_id => $entry_title ) : ?>
										<li><a href="<?php echo esc_url( Catalog::url( $entry_id ) ); ?>"<?php echo '' === $query && $entry_id === $id ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $entry_title ); ?></a></li>
									<?php endforeach; ?>
								</ul>
							<?php endforeach; ?>
						</nav>
					</details>
				</aside>
			<?php endif; ?>

			<div class="od-admin-manual-main">
				<?php if ( '' !== $query ) : ?>
					<h2><?php esc_html_e( 'Search results', 'od-admin-manual' ); ?></h2>
					<?php if ( $results ) : ?>
						<ul class="od-admin-manual-results">
							<?php foreach ( $results as $result_id => $result ) : ?>
								<li>
									<a href="<?php echo esc_url( Catalog::url( $result_id ) ); ?>"><?php echo esc_html( $result['document']['title'] ); ?></a>
									<?php if ( '' !== $result['document']['category'] ) : ?>
										<span><?php echo esc_html( $result['document']['category'] ); ?></span>
									<?php endif; ?>
									<p><?php echo esc_html( $result['excerpt'] ); ?></p>
								</li>
							<?php endforeach; ?>
						</ul>
					<?php else : ?>
						<p><?php esc_html_e( 'No matching pages.', 'od-admin-manual' ); ?></p>
					<?php endif; ?>
				<?php elseif ( $view ) : ?>
					<article>
						<h2 id="<?php echo esc_attr( $view['title_id'] ?: 'od-admin-manual-article' ); ?>" tabindex="-1"><?php echo esc_html( $document['document']['title'] ); ?></h2>
						<?php if ( '' !== $document['document']['description'] ) : ?>
							<p class="od-admin-manual-description"><?php echo esc_html( $document['document']['description'] ); ?></p>
						<?php endif; ?>
						<?php if ( $settings['updated'] && '' !== $document['document']['updated'] ) : ?>
							<p class="od-admin-manual-updated">
								<?php esc_html_e( 'Last updated', 'od-admin-manual' ); ?>
								<?php echo esc_html( $document['document']['updated'] ); ?>
							</p>
						<?php endif; ?>
						<?php if ( $settings['toc'] && $view['toc'] ) : ?>
							<nav class="od-admin-manual-toc" aria-label="<?php esc_attr_e( 'On this page', 'od-admin-manual' ); ?>">
								<strong><?php esc_html_e( 'On this page', 'od-admin-manual' ); ?></strong>
								<ul>
									<?php foreach ( $view['toc'] as $heading ) : ?>
										<li class="od-admin-manual-heading-<?php echo esc_attr( $heading['level'] ); ?>"><a href="<?php echo esc_url( '#' . rawurlencode( $heading['id'] ) ); ?>"><?php echo esc_html( $heading['label'] ); ?></a></li>
									<?php endforeach; ?>
								</ul>
							</nav>
						<?php endif; ?>
						<div class="od-admin-manual-body">
							<?php echo $view['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown::render() が KSES を適用済み。 ?>
						</div>
					</article>
					<?php if ( $settings['navigation'] && ( $previous || $next ) ) : ?>
						<nav class="od-admin-manual-pagination" aria-label="<?php esc_attr_e( 'Adjacent manual pages', 'od-admin-manual' ); ?>">
							<?php if ( $previous ) : ?>
								<a rel="prev" href="<?php echo esc_url( Catalog::url( $previous ) ); ?>"><?php esc_html_e( 'Previous page', 'od-admin-manual' ); ?> · <?php echo esc_html( $visible[ $previous ]['document']['title'] ); ?></a>
							<?php endif; ?>
							<?php if ( $next ) : ?>
								<a rel="next" href="<?php echo esc_url( Catalog::url( $next ) ); ?>"><?php esc_html_e( 'Next page', 'od-admin-manual' ); ?> · <?php echo esc_html( $visible[ $next ]['document']['title'] ); ?></a>
							<?php endif; ?>
						</nav>
					<?php endif; ?>
				<?php else : ?>
					<p><?php echo '' === $id ? esc_html__( 'There are no manual pages to display.', 'od-admin-manual' ) : esc_html__( 'This manual page is unavailable.', 'od-admin-manual' ); ?></p>
					<?php if ( $show_settings ) : ?>
						<p><a href="<?php echo esc_url( add_query_arg( 'page', Catalog::SETTINGS_PAGE, admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Manual Settings', 'od-admin-manual' ); ?></a></p>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</div>
	<?php endif; ?>
</div>
