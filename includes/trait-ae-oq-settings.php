<?php
/**
 * A&E Trophy: Settings: defaults, reading settings, the Settings page and saving it, log clean-up.
 * Part of AE_Order_Queue (used as a trait, so self:: calls work exactly as before).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AE_OQ_Settings {

	/* ------------------------------------------------------------------ *
	 * Settings
	 * ------------------------------------------------------------------ */

	private static function defaults() {
		return array(
			'queue_statuses' => self::STATUSES,
			'due_statuses'   => self::DUE_SORT_STATUSES,
			'reminder_on'    => 1,
			'app_icon'       => 'https://www.aetrophy.com/wp-content/uploads/2024/11/logo-with-white-back-new.png', // home screen / app icon (square PNG)
			'tidio_url'      => 'https://www.tidio.com/panel/', // Tidio chat dashboard shown in the panel on the board
			'tidio_users'    => 'all', // who sees the Tidio button: 'all' or a list of user IDs
			'req_notify_email' => 'fig@aetrophy.com', // 3:45 PM weekday reminder about outstanding Item Requests ('' = off)
			'claim_tint'     => 1, // tint the whole row in the claimer's color
			'col_lines'      => 0, // vertical lines between columns on the board (desktop)
			'order_click'    => 'tab', // clicking the order number: 'tab' = open order page in a new tab, 'preview' = open the preview pop-up
			'reminder_text'  => 'Review order and all info/notes before continuing',
			'log_days'       => 0, // 0 = keep forever
			'soon_days'      => 3,
			'color_overdue'  => '#d63638',
			'color_today'    => '#d63638',
			'color_soon'     => '#b26200',
			'per_page'       => 25,
			'refresh_secs'   => 15,
			'undo_on'        => 1,  // status changes: hold their emails so they can be undone
			'undo_secs'      => 15, // how long the Undo button is offered (seconds)
			'view_cols'      => array( 'production' => array(), 'admin' => array() ), // hidden columns per view
		);
	}

	/** Read-only access to a setting for the plugin's other classes. */
	public static function get_setting( $key ) {
		return self::setting( $key );
	}

	private static function setting( $key ) {
		static $opts = null;
		if ( null === $opts ) {
			$saved = get_option( 'ae_oq_settings', array() );
			$opts  = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return isset( $opts[ $key ] ) ? $opts[ $key ] : null;
	}

	private static function queue_statuses() {
		$v = self::setting( 'queue_statuses' );
		return ( is_array( $v ) && $v ) ? array_values( $v ) : self::STATUSES;
	}

	private static function due_statuses() {
		$v = self::setting( 'due_statuses' );
		return ( is_array( $v ) && $v ) ? array_values( $v ) : self::DUE_SORT_STATUSES;
	}

	/** Board columns that can be hidden per person (key => label). */
	private static function hideable_columns() {
		return array(
			'working'  => 'Working',
			'claim'    => 'Claim buttons',
			'order'    => 'Order',
			'due'      => 'Due',
			'customer' => 'Customer',
			'status'   => 'Status',
			'log'      => 'Log',
			'items'    => 'Items',
			'info'     => 'Info',
			'total'    => 'Total',
			'creator'  => 'Creator',
			'proof'    => 'Proof',
			'workedby' => 'Worked by',
			'invoice'  => 'Invoice',
			'edit'     => 'Edit',
		);
	}

	/** Columns hidden for everyone in a view ('production' or 'admin'), set in Settings > Columns per view. */
	private static function view_hidden_columns( $view ) {
		$all = self::setting( 'view_cols' );
		$v   = ( is_array( $all ) && isset( $all[ $view ] ) && is_array( $all[ $view ] ) ) ? $all[ $view ] : array();
		return array_values( array_intersect( $v, array_keys( self::hideable_columns() ) ) );
	}

	/**
	 * Columns one person has hidden in a view ('production' or 'admin'). Until a view has its own saved
	 * list for them, the old single list (which applied to both views) is used.
	 */
	private static function hidden_columns( $user_id, $view ) {
		$v = get_user_meta( $user_id, 'ae_oq_hidden_cols_' . $view, true );
		if ( ! is_array( $v ) ) {
			$v = get_user_meta( $user_id, 'ae_oq_hidden_cols', true );
		}
		return is_array( $v ) ? array_values( array_intersect( $v, array_keys( self::hideable_columns() ) ) ) : array();
	}

	/** Statuses offered as checkboxes: every registered status plus unfinished admin drafts. */
	private static function status_choices() {
		$out = array();
		foreach ( wc_get_order_statuses() as $k => $label ) {
			$out[ substr( $k, 3 ) ] = 'checkout-draft' === substr( $k, 3 ) ? 'Draft (unfinished web checkout)' : $label;
		}
		$out['draft'] = 'Draft (unfinished admin / Phone Orders order)';
		return $out;
	}

	/** Daily log cleanup, only when a retention period is set. */
	public static function schedule_cleanup() {
		if ( ! wp_next_scheduled( 'ae_oq_log_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ae_oq_log_cleanup' );
		}
	}

	public static function log_cleanup() {
		$days = (int) self::setting( 'log_days' );
		if ( $days <= 0 ) {
			return;
		}
		global $wpdb;
		$t = self::log_table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t} WHERE created_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore
	}

	/** Saves the Settings form (runs before any page output so it can redirect). */
	public static function handle_settings_save() {
		if ( ! isset( $_POST['ae_oq_save'], $_GET['page'] ) || self::SET_SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sorry, you are not allowed to change these settings.' );
		}
		self::bump_board();
		check_admin_referer( 'ae_oq_settings' );

		$choices = self::status_choices();
		$staff   = get_users( array( 'capability' => self::CAP, 'fields' => array( 'ID' ) ) );
		$errors  = array();

		$in   = wp_unslash( $_POST );
		$pick = function ( $key ) use ( $in, $choices ) {
			$vals = isset( $in[ $key ] ) && is_array( $in[ $key ] ) ? array_map( 'sanitize_key', $in[ $key ] ) : array();
			return array_values( array_intersect( $vals, array_keys( $choices ) ) );
		};
		$opts = array(
			'queue_statuses' => $pick( 'queue_statuses' ),
			'due_statuses'   => $pick( 'due_statuses' ),
			'reminder_on'    => empty( $in['reminder_on'] ) ? 0 : 1,
			'app_icon'       => isset( $in['app_icon'] ) ? esc_url_raw( trim( (string) $in['app_icon'] ) ) : '',
			'tidio_users'    => isset( $in['tidio_users_set'] ) ? array_values( array_intersect( array_map( 'absint', (array) ( isset( $in['tidio_users'] ) ? $in['tidio_users'] : array() ) ), array_map( function ( $u ) { return (int) $u->ID; }, $staff ) ) ) : 'all',
			'tidio_url'      => isset( $in['tidio_url'] ) && '' !== trim( (string) $in['tidio_url'] ) ? esc_url_raw( trim( (string) $in['tidio_url'] ), array( 'https' ) ) : 'https://www.tidio.com/panel/',
			'req_notify_email' => isset( $in['req_notify_email'] ) ? sanitize_email( trim( (string) $in['req_notify_email'] ) ) : '',
			'claim_tint'     => empty( $in['claim_tint'] ) ? 0 : 1,
			'col_lines'      => empty( $in['col_lines'] ) ? 0 : 1,
			'order_click'    => ( isset( $in['order_click'] ) && 'preview' === $in['order_click'] ) ? 'preview' : 'tab',
			'reminder_text'  => sanitize_text_field( isset( $in['reminder_text'] ) ? $in['reminder_text'] : '' ),
			'log_days'       => in_array( (int) ( $in['log_days'] ?? 0 ), array( 0, 90, 180, 365 ), true ) ? (int) $in['log_days'] : 0,
			'soon_days'      => max( 0, min( 30, (int) ( $in['soon_days'] ?? 3 ) ) ),
			'color_overdue'  => sanitize_hex_color( $in['color_overdue'] ?? '' ) ?: '#d63638',
			'color_today'    => sanitize_hex_color( $in['color_today'] ?? '' ) ?: '#d63638',
			'color_soon'     => sanitize_hex_color( $in['color_soon'] ?? '' ) ?: '#b26200',
			'per_page'       => in_array( (int) ( $in['per_page'] ?? 25 ), array( 25, 50, 100 ), true ) ? (int) $in['per_page'] : 25,
			'refresh_secs'   => in_array( (int) ( $in['refresh_secs'] ?? 15 ), array( 10, 15, 30, 60 ), true ) ? (int) $in['refresh_secs'] : 15,
			'undo_on'        => empty( $in['undo_on'] ) ? 0 : 1,
			'undo_secs'      => max( 5, min( 120, (int) ( $in['undo_secs'] ?? 15 ) ) ),
			'view_cols'      => array(
				'production' => array_values( array_diff( array_keys( self::hideable_columns() ), isset( $in['vcols']['production'] ) && is_array( $in['vcols']['production'] ) ? array_map( 'sanitize_key', $in['vcols']['production'] ) : array() ) ),
				'admin'      => array_values( array_diff( array_keys( self::hideable_columns() ), isset( $in['vcols']['admin'] ) && is_array( $in['vcols']['admin'] ) ? array_map( 'sanitize_key', $in['vcols']['admin'] ) : array() ) ),
			),
		);
		if ( ! $opts['queue_statuses'] ) {
			$errors[]               = 'Pick at least one queue status — the previous list was kept.';
			$opts['queue_statuses'] = self::queue_statuses();
		}
		if ( ! $opts['due_statuses'] ) {
			$errors[]             = 'Pick at least one active status for due-date sorting — the previous list was kept.';
			$opts['due_statuses'] = self::due_statuses();
		}
		if ( '' === $opts['reminder_text'] ) {
			$opts['reminder_text'] = self::defaults()['reminder_text'];
		}
		update_option( 'ae_oq_settings', $opts, false );

		// Staff colors (stored per person, same place as their own "My color" picker).
		$cols = array_keys( self::hideable_columns() );
		foreach ( $staff as $u ) {
			// Default view: '' = whatever they used last, or always Production / always Admin.
			$dv = isset( $in['default_view'][ $u->ID ] ) ? sanitize_key( $in['default_view'][ $u->ID ] ) : '';
			update_user_meta( $u->ID, 'ae_oq_default_view', in_array( $dv, array( 'production', 'admin' ), true ) ? $dv : '' );
			// Columns, per view: checked = shown, so hidden = everything not checked.
			foreach ( array( 'production', 'admin' ) as $vk ) {
				$shown = isset( $in[ 'cols_' . $vk ][ $u->ID ] ) && is_array( $in[ 'cols_' . $vk ][ $u->ID ] ) ? array_map( 'sanitize_key', $in[ 'cols_' . $vk ][ $u->ID ] ) : array();
				update_user_meta( $u->ID, 'ae_oq_hidden_cols_' . $vk, array_values( array_diff( $cols, $shown ) ) );
			}
			delete_user_meta( $u->ID, 'ae_oq_hidden_cols' ); // old both-views list, now split
		}
		foreach ( $staff as $u ) {
			$c = sanitize_hex_color( $in['staff_color'][ $u->ID ] ?? '' );
			if ( $c ) {
				update_user_meta( $u->ID, self::COLOR_META, $c );
			}
		}
		AE_OQ_Rush::save( $in );
		delete_transient( 'ae_oq_counts' );
		// Reload values for display.
		wp_safe_redirect( add_query_arg( 'saved', count( $errors ) ? 'partial' : '1', admin_url( 'admin.php?page=' . self::SET_SLUG ) ) );
		exit;
	}

	/** Whether the current user should see the Tidio button (Settings, General: "Who sees the Tidio button"). */
	private static function tidio_visible() {
		$u = self::setting( 'tidio_users' );
		if ( ! is_array( $u ) ) {
			return true; // 'all' until the list is saved
		}
		return in_array( get_current_user_id(), array_map( 'intval', $u ), true );
	}

	/** The saved Tidio dashboard address (https only; falls back to Tidio's own). */
	private static function tidio_url() {
		$url = (string) self::setting( 'tidio_url' );
		return ( '' === $url || 0 !== strpos( $url, 'https://' ) ) ? 'https://www.tidio.com/panel/' : $url;
	}

	public static function settings_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sorry, you are not allowed to view this page.' );
		}
		$choices = self::status_choices();
		$staff   = get_users( array( 'capability' => self::CAP, 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name' ) ) );

		$q = self::queue_statuses();
		$d = self::due_statuses();
		$notice = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="wrap ae-oq-settings">
			<h1>A&amp;E Trophy Settings</h1>
			<?php if ( '1' === $notice ) : ?>
				<div class="notice notice-success is-dismissible"><p>Settings saved.</p></div>
			<?php elseif ( 'partial' === $notice ) : ?>
				<div class="notice notice-warning is-dismissible"><p>Settings saved, but at least one status list was left empty, so its previous choices were kept.</p></div>
			<?php endif; ?>

			<form method="post">
				<?php wp_nonce_field( 'ae_oq_settings' ); ?>

				<nav class="nav-tab-wrapper ae-oq-tabs" role="tablist">
					<a href="#tab-general" class="nav-tab" role="tab" data-tab="general">General</a>
					<a href="#tab-statuses" class="nav-tab" role="tab" data-tab="statuses">Statuses</a>
					<a href="#tab-display" class="nav-tab" role="tab" data-tab="display">Display</a>
					<a href="#tab-columns" class="nav-tab" role="tab" data-tab="columns">Columns</a>
					<a href="#tab-people" class="nav-tab" role="tab" data-tab="people">People</a>
					<a href="#tab-reminders" class="nav-tab" role="tab" data-tab="reminders">Reminders</a>
					<a href="#tab-drive" class="nav-tab" role="tab" data-tab="drive">Google Drive</a>
					<a href="#tab-rush" class="nav-tab" role="tab" data-tab="rush">Rush Fee</a>
				</nav>

				<div class="ae-oq-tabpanel" id="tab-general" data-tab="general" role="tabpanel">
				<h2>Refresh speed</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row"><label for="ae-oq-rs">Check for changes every</label></th><td>
						<select id="ae-oq-rs" name="refresh_secs">
							<?php foreach ( array( 10, 15, 30, 60 ) as $n ) : ?>
								<option value="<?php echo (int) $n; ?>" <?php selected( (int) self::setting( 'refresh_secs' ), $n ); ?>><?php echo (int) $n; ?> seconds</option>
							<?php endforeach; ?>
						</select>
						<p class="description">Open boards check a tiny "changed?" file this often (10 seconds at most), which costs the server almost nothing, and only load new data when something changed. They also do a full refresh every 2 minutes. If that file can't be used, the board loads data from WordPress at this interval instead, as before.</p>
					</td></tr>
				</tbody></table>

				<h2>History cleanup</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row"><label for="ae-oq-ld">Keep History entries for</label></th><td>
						<select id="ae-oq-ld" name="log_days">
							<?php foreach ( array( 0 => 'Forever', 90 => '3 months', 180 => '6 months', 365 => '12 months' ) as $k => $label ) : ?>
								<option value="<?php echo (int) $k; ?>" <?php selected( (int) self::setting( 'log_days' ), $k ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">Older entries are removed automatically once a day.</p>
					</td></tr>
				</tbody></table>

				<h2>Home screen app (phones)</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row"><label for="ae-oq-appicon">App icon (image URL)</label></th><td>
						<input type="url" id="ae-oq-appicon" class="large-text" name="app_icon" value="<?php echo esc_attr( self::setting( 'app_icon' ) ); ?>" placeholder="https://…/logo.png">
						<p class="description">A square PNG, 180 px or larger. Leave blank to use the site icon. On an iPhone: open the Orders board in Safari, tap Share, then Add to Home Screen. On Android: Chrome menu, then Install app.</p>
					</td></tr>
				</tbody></table>

				<h2>Tidio chat dashboard</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row"><label for="ae-oq-tidio">Dashboard address</label></th><td>
						<input type="url" id="ae-oq-tidio" class="large-text" name="tidio_url" value="<?php echo esc_attr( self::setting( 'tidio_url' ) ); ?>" placeholder="https://www.tidio.com/panel/">
						<p class="description">Shown in the Tidio panel on the Orders board. Use the address you open to reach your Tidio conversations (it must start with https://).</p>
					</td></tr>
					<tr><th scope="row">Who sees the Tidio button</th><td>
						<input type="hidden" name="tidio_users_set" value="1">
						<?php $tu = self::setting( 'tidio_users' ); ?>
						<div class="ae-oq-checks">
							<?php foreach ( $staff as $u ) : ?>
								<label><input type="checkbox" name="tidio_users[]" value="<?php echo (int) $u->ID; ?>" <?php checked( ! is_array( $tu ) || in_array( (int) $u->ID, array_map( 'intval', $tu ), true ) ); ?>> <?php echo self::initials_badge( (int) $u->ID ); // phpcs:ignore ?> <?php echo esc_html( $u->display_name ); ?></label>
							<?php endforeach; ?>
						</div>
						<p class="description">Only the checked people get the Tidio button on the Orders board.</p>
					</td></tr>
				</tbody></table>

				</div>

				<div class="ae-oq-tabpanel" id="tab-statuses" data-tab="statuses" role="tabpanel">
				<h2>Production queue statuses</h2>
				<p class="description">Orders in these statuses appear on the Production board.</p>
				<div class="ae-oq-checks">
					<?php foreach ( $choices as $slug => $label ) : ?>
						<label><input type="checkbox" name="queue_statuses[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $q, true ) ); ?>> <span class="ae-oq-pill"<?php echo self::status_style( $slug ); // phpcs:ignore ?>><?php echo esc_html( $label ); ?></span></label>
					<?php endforeach; ?>
				</div>

				<h2>Active statuses for "sort by Due" (Admin view, All tab)</h2>
				<p class="description">When you sort the Admin view's All tab by due date, only these statuses are included.</p>
				<div class="ae-oq-checks">
					<?php foreach ( $choices as $slug => $label ) : ?>
						<label><input type="checkbox" name="due_statuses[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $d, true ) ); ?>> <span class="ae-oq-pill"<?php echo self::status_style( $slug ); // phpcs:ignore ?>><?php echo esc_html( $label ); ?></span></label>
					<?php endforeach; ?>
				</div>

				</div>

				<div class="ae-oq-tabpanel" id="tab-display" data-tab="display" role="tabpanel">
				<h2>Order number click</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row">Clicking an order number</th><td>
						<label><input type="radio" name="order_click" value="tab" <?php checked( 'preview' !== self::setting( 'order_click' ) ); ?>> Opens the WooCommerce order page in a new tab</label><br>
						<label><input type="radio" name="order_click" value="preview" <?php checked( 'preview' === self::setting( 'order_click' ) ); ?>> Opens the order preview pop-up (same as the eye icon)</label>
					</td></tr>
				</tbody></table>

				<h2>Claimed rows</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row">Row highlight</th><td><label><input type="checkbox" name="claim_tint" value="1" <?php checked( self::setting( 'claim_tint' ) ); ?>> Tint the whole row in the claimer's color when an order is claimed</label>
						<p class="description">Turn off to keep the claimer's initials and the colored edge on the row, but leave the row background plain.</p></td></tr>
				</tbody></table>

				<h2>Column lines</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row">Vertical lines</th><td><label><input type="checkbox" name="col_lines" value="1" <?php checked( self::setting( 'col_lines' ) ); ?>> Show thin vertical lines between the columns on the board</label></td></tr>
				</tbody></table>

				<h2>Undo status changes</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row">Undo button</th><td><label><input type="checkbox" name="undo_on" value="1" <?php checked( self::setting( 'undo_on' ) ); ?>> Hold the emails from a status change so it can be undone</label>
						<p class="description">When you change an order's status from the board or the order preview, a red Undo button with a countdown shows at the bottom right of the screen. Undo puts the status back and nothing is emailed. Turned off: emails go out right away and there's no Undo.</p></td></tr>
					<tr><th scope="row"><label for="ae-oq-undo-secs">Undo time</label></th><td><input type="number" id="ae-oq-undo-secs" name="undo_secs" min="5" max="120" step="1" class="small-text" value="<?php echo (int) self::setting( 'undo_secs' ); ?>"> seconds
						<p class="description">How long the Undo button stays, and how long the emails wait (5 to 120).</p></td></tr>
				</tbody></table>

				<h2>Admin view</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row"><label for="ae-oq-pp">Orders per page (default)</label></th><td>
						<select id="ae-oq-pp" name="per_page">
							<?php foreach ( array( 25, 50, 100 ) as $n ) : ?>
								<option value="<?php echo (int) $n; ?>" <?php selected( (int) self::setting( 'per_page' ), $n ); ?>><?php echo (int) $n; ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description">Where each person starts, in both views. Anyone can change their own number in the "Show … per page" box at the bottom left of the board.</p>
					</td></tr>
				</tbody></table>

				<h2>Due-date warnings</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row"><label for="ae-oq-sd">"Due soon" window</label></th><td><input type="number" id="ae-oq-sd" name="soon_days" min="0" max="30" value="<?php echo (int) self::setting( 'soon_days' ); ?>" class="small-text"> days after today</td></tr>
					<tr><th scope="row">Overdue color</th><td><input type="color" name="color_overdue" value="<?php echo esc_attr( self::setting( 'color_overdue' ) ); ?>"> <span class="ae-oq-due" style="color:<?php echo esc_attr( self::setting( 'color_overdue' ) ); ?>">November 3, 2026</span></td></tr>
					<tr><th scope="row">Due today color</th><td><input type="color" name="color_today" value="<?php echo esc_attr( self::setting( 'color_today' ) ); ?>"> <span class="ae-oq-due" style="text-decoration:underline;color:<?php echo esc_attr( self::setting( 'color_today' ) ); ?>">Today's date</span></td></tr>
					<tr><th scope="row">Due soon color</th><td><input type="color" name="color_soon" value="<?php echo esc_attr( self::setting( 'color_soon' ) ); ?>"> <span class="ae-oq-due" style="color:<?php echo esc_attr( self::setting( 'color_soon' ) ); ?>">In a couple of days</span></td></tr>
				</tbody></table>

				</div>

				<div class="ae-oq-tabpanel" id="tab-columns" data-tab="columns" role="tabpanel">
				<h2>Columns per view</h2>
				<p class="description">Uncheck a column to hide it for everyone in that view. (The per-person lists below can hide more for specific people, separately for each view.)</p>
				<div class="ae-oq-colgrid-wrap">
				<table class="widefat striped ae-oq-colgrid">
					<thead><tr><th>View</th>
						<?php foreach ( self::hideable_columns() as $key => $label ) : ?>
							<th><?php echo esc_html( $label ); ?></th>
						<?php endforeach; ?>
					</tr></thead>
					<tbody>
					<?php foreach ( array( 'production' => 'Production', 'admin' => 'Admin' ) as $vk => $vl ) : $vh = self::view_hidden_columns( $vk ); ?>
						<tr>
							<td><strong><?php echo esc_html( $vl ); ?></strong></td>
							<?php foreach ( self::hideable_columns() as $key => $label ) : ?>
								<td><input type="checkbox" name="vcols[<?php echo esc_attr( $vk ); ?>][]" value="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $vl . ': ' . $label ); ?>" <?php checked( ! in_array( $key, $vh, true ) ); ?>></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>

				<?php foreach ( array( 'production' => array( '11', 'Production' ), 'admin' => array( '12', 'Admin' ) ) as $vk => $vinfo ) : ?>
				<h2>Columns per person &mdash; <?php echo esc_html( $vinfo[1] ); ?> view</h2>
				<p class="description">Uncheck a column to hide it for that person in the <?php echo esc_html( $vinfo[1] ); ?> view only. Changes show the next time they load the page.</p>
				<div class="ae-oq-colgrid-wrap">
				<table class="widefat striped ae-oq-colgrid">
					<thead><tr><th>Person</th>
						<?php foreach ( self::hideable_columns() as $key => $label ) : ?>
							<th><?php echo esc_html( $label ); ?></th>
						<?php endforeach; ?>
					</tr></thead>
					<tbody>
					<?php foreach ( $staff as $u ) : $hidden = self::hidden_columns( (int) $u->ID, $vk ); ?>
						<tr>
							<td class="ae-oq-nowrap"><?php echo self::initials_badge( (int) $u->ID ); // phpcs:ignore ?> <?php echo esc_html( $u->display_name ); ?></td>
							<?php foreach ( self::hideable_columns() as $key => $label ) : ?>
								<td><input type="checkbox" name="cols_<?php echo esc_attr( $vk ); ?>[<?php echo (int) $u->ID; ?>][]" value="<?php echo esc_attr( $key ); ?>" aria-label="<?php echo esc_attr( $u->display_name . ' (' . $vinfo[1] . '): ' . $label ); ?>" <?php checked( ! in_array( $key, $hidden, true ) ); ?>></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				</div>
				<?php endforeach; ?>

				</div>

				<div class="ae-oq-tabpanel" id="tab-people" data-tab="people" role="tabpanel">
				<h2>Staff colors</h2>
				<p class="description">Each person's color for their initials, claimed rows and badges.</p>
				<table class="form-table ae-oq-staff"><tbody>
					<?php foreach ( $staff as $u ) : ?>
						<tr>
							<th scope="row"><?php echo self::initials_badge( (int) $u->ID ); // phpcs:ignore ?> <?php echo esc_html( $u->display_name ); ?></th>
							<td><input type="color" name="staff_color[<?php echo (int) $u->ID; ?>]" value="<?php echo esc_attr( self::user_color( (int) $u->ID ) ); ?>"></td>
						</tr>
					<?php endforeach; ?>
				</tbody></table>

				<h2>Default view per person</h2>
				<p class="description">Which view each person's Order Queue opens in. They can still switch with the Production / Admin toggle.</p>
				<table class="form-table ae-oq-staff"><tbody>
					<?php foreach ( $staff as $u ) : $dv = get_user_meta( (int) $u->ID, 'ae_oq_default_view', true ); ?>
						<tr>
							<th scope="row"><?php echo self::initials_badge( (int) $u->ID ); // phpcs:ignore ?> <?php echo esc_html( $u->display_name ); ?></th>
							<td><select name="default_view[<?php echo (int) $u->ID; ?>]">
								<option value="" <?php selected( $dv, '' ); ?>>Last one they used</option>
								<option value="production" <?php selected( $dv, 'production' ); ?>>Production</option>
								<option value="admin" <?php selected( $dv, 'admin' ); ?>>Admin</option>
							</select></td>
						</tr>
					<?php endforeach; ?>
				</tbody></table>

				</div>

				<div class="ae-oq-tabpanel" id="tab-reminders" data-tab="reminders" role="tabpanel">
				<h2>Claim reminder</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row">Show reminder</th><td><label><input type="checkbox" name="reminder_on" value="1" <?php checked( self::setting( 'reminder_on' ) ); ?>> Show a pop-up after someone claims an order</label></td></tr>
					<tr><th scope="row"><label for="ae-oq-rt">Reminder text</label></th><td><input type="text" id="ae-oq-rt" class="large-text" name="reminder_text" value="<?php echo esc_attr( self::setting( 'reminder_text' ) ); ?>"></td></tr>
				</tbody></table>

				<h2>Item Request reminder</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row"><label for="ae-oq-reqmail">Send reminder to</label></th><td>
						<input type="email" id="ae-oq-reqmail" class="regular-text" name="req_notify_email" value="<?php echo esc_attr( self::setting( 'req_notify_email' ) ); ?>" placeholder="name@example.com"> <button type="button" class="button" id="ae-oq-reqtest">Test</button> <span id="ae-oq-reqtest-msg" class="ae-oq-reqtest-msg" role="status"></span>
						<p class="description">Use Test to send a sample to the address typed above (no need to save first). Every weekday at 3:45 PM (site time), if anything is still outstanding on the Item Request list, an email listing it is sent here. Leave blank to turn the reminder off.</p>
					</td></tr>
				</tbody></table>

				</div>

				<?php $gd = AE_OQ_GDrive::status(); ?>
				<div class="ae-oq-tabpanel" id="tab-drive" data-tab="drive" role="tabpanel">
				<h2>Google Drive (customer proofs)</h2>
				<table class="form-table"><tbody>
					<tr><th scope="row">Key file</th><td>
						<?php if ( $gd['ok'] ) : ?>
							<strong style="color:#00a32a">Found</strong> &mdash; <code><?php echo esc_html( $gd['file'] ); ?></code>
						<?php else : ?>
							<strong style="color:#d63638">Not found</strong> &mdash; upload the key to a <code>private</code> folder next to <code>public_html</code> (named <code>ae-proofs-&hellip;.json</code>), or set <code>AE_OQ_GDRIVE_KEY</code> in wp-config.php.
						<?php endif; ?>
					</td></tr>
					<tr><th scope="row">Service account</th><td><?php echo $gd['email'] ? '<code>' . esc_html( $gd['email'] ) . '</code>' : '<span class="description">Shown once the key file is found.</span>'; ?></td></tr>
					<tr><th scope="row">Shared drive</th><td><code><?php echo esc_html( $gd['drive'] ); ?></code> <span class="description">A&amp;E Proofs</span></td></tr>
					<tr><th scope="row">Connection test</th><td>
						<button type="button" class="button" id="ae-oq-gdtest">Test connection</button>
						<ul id="ae-oq-gdtest-out" class="ae-oq-gdtest-out"></ul>
						<p class="description">Signs in to Google, opens the shared drive, adds a small test file, reads it back and moves it to the trash. Nothing is changed in your orders.</p>
					</td></tr>
				</tbody></table>
				</div>

				<div class="ae-oq-tabpanel" id="tab-rush" data-tab="rush" role="tabpanel">
				<?php echo AE_OQ_Rush::settings_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside ?>
				<style>.ae-rush-week td{padding:3px 14px 3px 0}.ae-rush-week label{display:inline-block;min-width:110px}</style>
				</div>

				<p class="submit"><button type="submit" name="ae_oq_save" value="1" class="button button-primary">Save settings</button></p>
			</form>
		</div>
		<script>
		(function () {
			// Settings tabs: every panel stays inside the one form, so "Save settings" saves all of them.
			var tabs = document.querySelectorAll('.ae-oq-tabs .nav-tab'), panels = document.querySelectorAll('.ae-oq-tabpanel');
			if (!tabs.length) return;
			function show(slug) {
				var found = false;
				tabs.forEach(function (t) { if (t.dataset.tab === slug) found = true; });
				if (!found) slug = tabs[0].dataset.tab;
				tabs.forEach(function (t) { var on = t.dataset.tab === slug; t.classList.toggle('nav-tab-active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
				panels.forEach(function (p) { p.hidden = p.dataset.tab !== slug; });
				try { sessionStorage.setItem('aeOqSetTab', slug); } catch (e) {}
			}
			tabs.forEach(function (t) {
				t.addEventListener('click', function (e) { e.preventDefault(); show(t.dataset.tab); if (history.replaceState) history.replaceState(null, '', '#tab-' + t.dataset.tab); });
			});
			var start = (location.hash || '').replace('#tab-', '');
			if (!start) { try { start = sessionStorage.getItem('aeOqSetTab') || ''; } catch (e) {} }
			show(start);
		})();
		(function () {
			var btn = document.getElementById('ae-oq-reqtest'), inp = document.getElementById('ae-oq-reqmail'), msg = document.getElementById('ae-oq-reqtest-msg');
			if (!btn || !inp) return;
			btn.addEventListener('click', function () {
				var to = inp.value.trim();
				if (!to) { msg.className = 'ae-oq-reqtest-msg is-bad'; msg.textContent = 'Enter an email address first.'; return; }
				btn.disabled = true; msg.className = 'ae-oq-reqtest-msg'; msg.textContent = 'Sending\u2026';
				var fd = new FormData();
				fd.append('action', 'ae_oq_req_test'); fd.append('nonce', <?php echo wp_json_encode( wp_create_nonce( 'ae_oq_req_test' ) ); ?>); fd.append('to', to);
				fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
					.then(function (r) { return r.json(); })
					.then(function (res) {
						var ok = res && res.success;
						msg.className = 'ae-oq-reqtest-msg ' + (ok ? 'is-ok' : 'is-bad');
						msg.textContent = (res && res.data && res.data.message) || (ok ? 'Sent.' : 'Could not send.');
					})
					.catch(function () { msg.className = 'ae-oq-reqtest-msg is-bad'; msg.textContent = 'Could not reach the server.'; })
					.then(function () { btn.disabled = false; });
			});
		})();
		</script>
		<script>
		(function () {
			var btn = document.getElementById('ae-oq-gdtest'), out = document.getElementById('ae-oq-gdtest-out');
			if (!btn || !out) return;
			function line(ok, text) { var li = document.createElement('li'); li.className = ok ? 'is-ok' : 'is-bad'; li.textContent = (ok ? '\u2713 ' : '\u2717 ') + text; out.appendChild(li); }
			btn.addEventListener('click', function () {
				btn.disabled = true; out.innerHTML = ''; var wait = document.createElement('li'); wait.textContent = 'Testing\u2026'; out.appendChild(wait);
				var fd = new FormData();
				fd.append('action', 'ae_oq_gd_test'); fd.append('nonce', <?php echo wp_json_encode( wp_create_nonce( AE_OQ_GDrive::NONCE ) ); ?>);
				fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
					.then(function (r) { return r.json(); })
					.then(function (res) {
						out.innerHTML = '';
						if (!res || !res.success) { line(false, (res && res.data && res.data.message) || 'The test could not run.'); return; }
						res.data.steps.forEach(function (st) { line(st.ok, st.text); });
						if (res.data.ok) line(true, 'Everything works.');
					})
					.catch(function () { out.innerHTML = ''; line(false, 'Could not reach the server.'); })
					.then(function () { btn.disabled = false; });
			});
		})();
		</script>
		<style>
			.ae-oq-reqtest-msg{margin-left:6px;font-weight:600}
			.ae-oq-reqtest-msg.is-ok{color:#00a32a}
			.ae-oq-reqtest-msg.is-bad{color:#d63638}
			.ae-oq-gdtest-out{margin:10px 0 0;padding:0;list-style:none}
			.ae-oq-gdtest-out li{margin:3px 0;font-weight:600}
			.ae-oq-gdtest-out li.is-ok{color:#00a32a}
			.ae-oq-gdtest-out li.is-bad{color:#d63638}
			.ae-oq-settings h2{margin-top:28px;padding-top:16px;border-top:1px solid #dcdcde}
			.ae-oq-tabs{margin:14px 0 4px}
			.ae-oq-tabpanel[hidden]{display:none}
			.ae-oq-tabpanel > h2:first-child{margin-top:18px;padding-top:0;border-top:0}
			.ae-oq-checks{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:6px 16px;margin:10px 0}
			.ae-oq-checks label{display:flex;align-items:center;gap:6px}
			.ae-oq-pill{display:inline-block;padding:2px 8px;border-radius:4px;background:#f0f0f1;border:1px solid #dcdcde;font-size:12px;font-weight:600;white-space:nowrap}
			.ae-oq-ini{display:inline-block;min-width:22px;padding:1px 5px;border-radius:4px;font-size:11px;font-weight:700;line-height:1.6;text-align:center}
			.ae-oq-staff th{width:260px}
			.ae-oq-colgrid-wrap{overflow-x:auto;margin-top:10px}
			.ae-oq-colgrid th,.ae-oq-colgrid td{text-align:center;white-space:nowrap;font-size:12px}
			.ae-oq-colgrid th:first-child,.ae-oq-colgrid td:first-child{text-align:left}
			.ae-oq-nowrap{white-space:nowrap}
			.ae-oq-due{font-weight:600;margin-left:8px}
		</style>
		<?php
	}
}
