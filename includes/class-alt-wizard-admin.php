<?php
/**
 * Admin page: menu registration, asset enqueueing, and page rendering.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Alt_Wizard_Admin {

	/** Valid per-page options; -1 means "all". */
	private const PER_PAGE_OPTIONS = [ 80, 200, 500, 1000, -1 ];

	/** Valid filter slugs. */
	private const FILTER_OPTIONS = [ 'all', 'no-alt', 'has-alt' ];

	public function __construct() {
		add_action( 'admin_menu',            [ $this, 'register_menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
	}

	// -------------------------------------------------------------------------
	// Menu
	// -------------------------------------------------------------------------

	public function register_menu(): void {
		add_management_page(
			__( 'Alt Wizard For WordPress', 'alt-wizard-wp' ),
			__( 'Alt Wizard', 'alt-wizard-wp' ),
			'upload_files',
			'alt-wizard-wp',
			[ $this, 'render_page' ]
		);
	}

	// -------------------------------------------------------------------------
	// Assets
	// -------------------------------------------------------------------------

	public function enqueue_assets( string $hook ): void {
		if ( 'tools_page_alt-wizard-wp' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'alt-wizard-admin',
			ALT_WIZARD_PLUGIN_URL . 'assets/css/admin.css',
			[],
			ALT_WIZARD_VERSION
		);

		wp_enqueue_script(
			'alt-wizard-admin',
			ALT_WIZARD_PLUGIN_URL . 'assets/js/admin.js',
			[ 'jquery' ],
			ALT_WIZARD_VERSION,
			true
		);

		wp_localize_script( 'alt-wizard-admin', 'AltWizard', [
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'alt_wizard_nonce' ),
			'i18n'    => [
				'saving'      => __( 'Saving…', 'alt-wizard-wp' ),
				'saved'       => __( 'Saved', 'alt-wizard-wp' ),
				'saveError'   => __( 'Save failed', 'alt-wizard-wp' ),
				'noSelection' => __( 'No images selected.', 'alt-wizard-wp' ),
				'bulkSaving'  => __( 'Saving selected…', 'alt-wizard-wp' ),
				'bulkSaved'   => __( 'Bulk save complete.', 'alt-wizard-wp' ),
				'bulkError'   => __( 'Some saves failed — check the highlighted rows.', 'alt-wizard-wp' ),
				'reverted'    => __( 'Reverted', 'alt-wizard-wp' ),
				'bulkReverted'=> __( 'Selection reverted.', 'alt-wizard-wp' ),
			],
		] );
	}

	// -------------------------------------------------------------------------
	// Page render
	// -------------------------------------------------------------------------

	public function render_page(): void {
		if ( ! current_user_can( 'upload_files' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'alt-wizard-wp' ) );
		}

		// --- Sanitise query params ---
		$filter   = $this->sanitise_filter( $_GET['filter']   ?? 'all' );
		$attached = ! empty( $_GET['attached'] );
		$per_page = $this->sanitise_per_page( $_GET['per_page'] ?? 80 );
		$paged    = max( 1, (int) ( $_GET['paged'] ?? 1 ) );

		// --- Run query ---
		[ $images, $total, $total_pages ] = $this->query_images( $filter, $attached, $per_page, $paged );

		// --- Build base URL for filter/pagination links ---
		$base_url = add_query_arg(
			array_filter( [
				'page'     => 'alt-wizard-wp',
				'filter'   => $filter !== 'all'  ? $filter   : false,
				'attached' => $attached           ? '1'       : false,
				'per_page' => $per_page !== 80    ? $per_page : false,
			] ),
			admin_url( 'tools.php' )
		);

		// --- Render ---
		?>
		<div class="wrap alt-wizard-wrap">

			<h1><?php esc_html_e( 'Alt Wizard For WordPress', 'alt-wizard-wp' ); ?></h1>

			<!-- ============================================================
				 Filter bar
			============================================================ -->
			<form method="get" action="<?php echo esc_url( admin_url( 'tools.php' ) ); ?>" class="aw-filter-bar">
				<input type="hidden" name="page" value="alt-wizard-wp">

				<fieldset class="aw-filter-group">
					<legend><?php esc_html_e( 'Alt text', 'alt-wizard-wp' ); ?></legend>
					<?php
					$filter_labels = [
						'all'     => __( 'All images', 'alt-wizard-wp' ),
						'no-alt'  => __( 'Missing alt', 'alt-wizard-wp' ),
						'has-alt' => __( 'Has alt', 'alt-wizard-wp' ),
					];
					foreach ( $filter_labels as $value => $label ) :
						?>
						<label class="aw-radio-label<?php echo $filter === $value ? ' is-active' : ''; ?>">
							<input type="radio" name="filter" value="<?php echo esc_attr( $value ); ?>"
								<?php checked( $filter, $value ); ?>>
							<?php echo esc_html( $label ); ?>
						</label>
					<?php endforeach; ?>
				</fieldset>

				<fieldset class="aw-filter-group">
					<legend><?php esc_html_e( 'Attachment', 'alt-wizard-wp' ); ?></legend>
					<label class="aw-checkbox-label">
						<input type="checkbox" name="attached" value="1" <?php checked( $attached ); ?>>
						<?php esc_html_e( 'Attached to a post/page only', 'alt-wizard-wp' ); ?>
					</label>
				</fieldset>

				<fieldset class="aw-filter-group">
					<legend><?php esc_html_e( 'Per page', 'alt-wizard-wp' ); ?></legend>
					<select name="per_page">
						<?php
						$per_page_labels = [
							80   => '80',
							200  => '200',
							500  => '500',
							1000 => '1 000',
							-1   => __( 'All', 'alt-wizard-wp' ),
						];
						foreach ( $per_page_labels as $val => $lbl ) :
							?>
							<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $per_page, $val ); ?>>
								<?php echo esc_html( $lbl ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</fieldset>

				<input type="hidden" name="paged" value="1">
				<button type="submit" class="button button-secondary">
					<?php esc_html_e( 'Apply filters', 'alt-wizard-wp' ); ?>
				</button>
			</form>

			<!-- ============================================================
				 Summary + bulk action bar
			============================================================ -->
			<div class="aw-toolbar">
				<span class="aw-summary">
					<?php
					printf(
						/* translators: %d = total image count */
						esc_html( _n( '%d image found', '%d images found', $total, 'alt-wizard-wp' ) ),
						(int) $total
					);
					?>
				</span>

				<div class="aw-bulk-actions">
					<label class="aw-select-all-label">
						<input type="checkbox" id="aw-select-all">
						<?php esc_html_e( 'Select all on page', 'alt-wizard-wp' ); ?>
					</label>
					<button type="button" id="aw-bulk-save"   class="button button-primary" disabled>
						<?php esc_html_e( 'Bulk Save Selected', 'alt-wizard-wp' ); ?>
					</button>
					<button type="button" id="aw-bulk-revert" class="button button-secondary" disabled>
						<?php esc_html_e( 'Bulk Revert Selected', 'alt-wizard-wp' ); ?>
					</button>
					<span id="aw-bulk-status" class="aw-bulk-status" aria-live="polite"></span>
				</div>
			</div>

			<!-- ============================================================
				 Image table
			============================================================ -->
			<?php if ( empty( $images ) ) : ?>
				<p class="aw-no-results">
					<?php esc_html_e( 'No images match the selected filters.', 'alt-wizard-wp' ); ?>
				</p>
			<?php else : ?>
				<table class="widefat aw-table" cellspacing="0">
					<thead>
						<tr>
							<th class="aw-col-check"></th>
							<th class="aw-col-thumb"><?php esc_html_e( 'Image', 'alt-wizard-wp' ); ?></th>
							<th class="aw-col-info"><?php esc_html_e( 'File / Info', 'alt-wizard-wp' ); ?></th>
							<th class="aw-col-alt"><?php esc_html_e( 'Alt text', 'alt-wizard-wp' ); ?></th>
							<th class="aw-col-actions"><?php esc_html_e( 'Actions', 'alt-wizard-wp' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $images as $image ) : ?>
							<?php $this->render_row( $image ); ?>
						<?php endforeach; ?>
					</tbody>
				</table>

				<!-- Pagination -->
				<?php if ( $per_page !== -1 && $total_pages > 1 ) : ?>
					<div class="aw-pagination tablenav">
						<div class="tablenav-pages">
							<?php
							echo wp_kses_post( paginate_links( [
								'base'      => add_query_arg( 'paged', '%#%', $base_url ),
								'format'    => '',
								'current'   => $paged,
								'total'     => $total_pages,
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
							] ) );
							?>
						</div>
					</div>
				<?php endif; ?>

			<?php endif; ?>

		</div><!-- .alt-wizard-wrap -->
		<?php
	}

	// -------------------------------------------------------------------------
	// Single row
	// -------------------------------------------------------------------------

	private function render_row( WP_Post $image ): void {
		$alt         = (string) get_post_meta( $image->ID, '_wp_attachment_image_alt', true );
		$thumb       = wp_get_attachment_image( $image->ID, [ 80, 80 ], false, [ 'class' => 'aw-thumb' ] );
		$filename    = basename( get_attached_file( $image->ID ) );
		$edit_url    = get_edit_post_link( $image->ID );
		$meta        = wp_get_attachment_metadata( $image->ID );
		$dimensions  = ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) )
						? $meta['width'] . ' × ' . $meta['height'] . 'px'
						: '';
		$has_alt     = $alt !== '';
		$badge_class = $has_alt ? 'aw-badge aw-badge--ok' : 'aw-badge aw-badge--missing';
		$badge_label = $has_alt
						? __( 'Has alt', 'alt-wizard-wp' )
						: __( 'Missing alt', 'alt-wizard-wp' );
		?>
		<tr class="aw-row" data-id="<?php echo esc_attr( $image->ID ); ?>">

			<td class="aw-col-check">
				<input type="checkbox" class="aw-row-check" aria-label="<?php esc_attr_e( 'Select image', 'alt-wizard-wp' ); ?>">
			</td>

			<td class="aw-col-thumb">
				<?php echo $thumb; // wp_get_attachment_image is safe ?>
			</td>

			<td class="aw-col-info">
				<strong class="aw-filename">
					<?php if ( $edit_url ) : ?>
						<a href="<?php echo esc_url( $edit_url ); ?>" target="_blank" rel="noopener">
							<?php echo esc_html( $filename ); ?>
						</a>
					<?php else : ?>
						<?php echo esc_html( $filename ); ?>
					<?php endif; ?>
				</strong>
				<?php if ( $dimensions ) : ?>
					<span class="aw-dimensions"><?php echo esc_html( $dimensions ); ?></span>
				<?php endif; ?>
				<span class="<?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $badge_label ); ?></span>
			</td>

			<td class="aw-col-alt">
				<textarea
					class="aw-alt-input"
					rows="2"
					data-original="<?php echo esc_attr( $alt ); ?>"
					aria-label="<?php esc_attr_e( 'Alt text', 'alt-wizard-wp' ); ?>"
				><?php echo esc_textarea( $alt ); ?></textarea>
				<span class="aw-row-status" aria-live="polite"></span>
			</td>

			<td class="aw-col-actions">
				<button type="button" class="button button-primary aw-save-btn">
					<?php esc_html_e( 'Save', 'alt-wizard-wp' ); ?>
				</button>
				<button type="button" class="button button-secondary aw-revert-btn">
					<?php esc_html_e( 'Revert', 'alt-wizard-wp' ); ?>
				</button>
			</td>

		</tr>
		<?php
	}

	// -------------------------------------------------------------------------
	// Query helper
	// -------------------------------------------------------------------------

	/**
	 * @return array{ 0: WP_Post[], 1: int, 2: int }
	 */
	private function query_images( string $filter, bool $attached, int $per_page, int $paged ): array {
		$args = [
			'post_type'      => 'attachment',
			'post_mime_type' => 'image',
			'post_status'    => 'inherit',
			'posts_per_page' => $per_page,
			'paged'          => $per_page === -1 ? 1 : $paged,
			'orderby'        => 'date',
			'order'          => 'DESC',
			'no_found_rows'  => false,
		];

		if ( 'no-alt' === $filter ) {
			$args['meta_query'] = [
				'relation' => 'OR',
				[
					'key'     => '_wp_attachment_image_alt',
					'compare' => 'NOT EXISTS',
				],
				[
					'key'     => '_wp_attachment_image_alt',
					'value'   => '',
					'compare' => '=',
				],
			];
		} elseif ( 'has-alt' === $filter ) {
			$args['meta_query'] = [
				[
					'key'     => '_wp_attachment_image_alt',
					'value'   => '',
					'compare' => '!=',
				],
			];
		}

		if ( $attached ) {
			add_filter( 'posts_where', [ $this, '_where_attached' ] );
		}

		$q = new WP_Query( $args );

		if ( $attached ) {
			remove_filter( 'posts_where', [ $this, '_where_attached' ] );
		}

		return [ $q->posts, (int) $q->found_posts, (int) $q->max_num_pages ];
	}

	/** WHERE clause extension to restrict to attached images only. */
	public function _where_attached( string $where ): string {
		global $wpdb;
		return $where . " AND {$wpdb->posts}.post_parent > 0";
	}

	// -------------------------------------------------------------------------
	// Sanitisers
	// -------------------------------------------------------------------------

	private function sanitise_filter( $raw ): string {
		$value = sanitize_key( (string) $raw );
		return in_array( $value, self::FILTER_OPTIONS, true ) ? $value : 'all';
	}

	private function sanitise_per_page( $raw ): int {
		$value = (int) $raw;
		return in_array( $value, self::PER_PAGE_OPTIONS, true ) ? $value : 80;
	}
}
