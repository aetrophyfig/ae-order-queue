<?php
/**
 * Rush fee for website orders.
 *
 * Each product's "DELIVERY BY?" date (a Gravity Forms date field on the product add-on form) is checked in the cart.
 * Items wanted within the rush window (N business days) add a surcharge: one fee line, a percentage of those items'
 * prices. Business days skip closed weekdays and the closed dates list. Once today's start time has passed, today no
 * longer counts and the window starts on the next business day.
 *
 * Only the website cart is charged: orders created in the backend (Phone Orders) are never touched.
 * Settings: A&E Trophy > Settings > Rush Fee (option ae_oq_rush).
 */

defined( 'ABSPATH' ) || exit;

final class AE_OQ_Rush {

	const OPT = 'ae_oq_rush';
	const DAYS = array( 1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday' );

	private static $notice_used = false;

	public static function init() {
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'add_fee' ) );
		add_action( 'woocommerce_widget_shopping_cart_total', array( __CLASS__, 'mini_cart_line' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'item_data' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_item_meta' ), 20, 3 );
		add_filter( 'gform_field_content', array( __CLASS__, 'field_notice' ), 20, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'footer_script' ) );
		add_action( 'wp_ajax_ae_oq_rush_cutoff', array( __CLASS__, 'ajax_cutoff' ) );
		add_action( 'wp_ajax_nopriv_ae_oq_rush_cutoff', array( __CLASS__, 'ajax_cutoff' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Settings
	 * ------------------------------------------------------------------ */

	public static function defaults() {
		$open = array();
		foreach ( self::DAYS as $n => $name ) {
			$open[ $n ] = array( 'open' => $n <= 5 ? 1 : 0, 'start' => '09:30' );
		}
		return array(
			'enabled' => 0,
			'days'    => 2,
			'pct'     => 20,
			'min_on'  => 0,
			'min'     => 15,
			'max_on'  => 0,
			'max'     => 100,
			'week'    => $open,
			'label'   => 'Rush Fee',
			'taxable' => 1,
			'closed'  => array(),
			'notice'  => 'Need it sooner? Items due within {days} business days have a {percent}% rush fee.',
			'skip_text'  => 'business days for production', // forms with this text get no rush notice or fee
			'skip_forms' => array(),                         // more forms to leave out (IDs)
			'live_text' => 'This is a rush date: a {percent}% rush fee will be added for this item.',
			'pop_title' => 'Rush date selected',
			'pop_text'  => '{date} is within {days} business days, so a {percent}% rush fee will be added for this item. Pick a later date to avoid it.',
			'pop_keep'  => 'Keep date and add {percent}% fee',
			'pop_back'  => 'Change date',
		);
	}

	public static function opts() {
		$o = get_option( self::OPT, array() );
		$o = is_array( $o ) ? array_merge( self::defaults(), $o ) : self::defaults();
		foreach ( self::DAYS as $n => $name ) {
			if ( ! isset( $o['week'][ $n ] ) || ! is_array( $o['week'][ $n ] ) ) {
				$o['week'][ $n ] = self::defaults()['week'][ $n ];
			}
		}
		return $o;
	}

	/** Called from the Settings page save (already permission- and nonce-checked). $in = unslashed $_POST. */
	public static function save( array $in ) {
		$r = isset( $in['rush'] ) && is_array( $in['rush'] ) ? $in['rush'] : array();
		$o = self::defaults();
		$o['enabled'] = empty( $r['enabled'] ) ? 0 : 1;
		$o['days']    = max( 1, min( 30, absint( $r['days'] ?? 2 ) ) );
		$o['pct']     = max( 0, min( 500, round( (float) ( $r['pct'] ?? 20 ), 2 ) ) );
		$o['min_on']  = empty( $r['min_on'] ) ? 0 : 1;
		$o['min']     = max( 0, round( (float) ( $r['min'] ?? 15 ), 2 ) );
		$o['max_on']  = empty( $r['max_on'] ) ? 0 : 1;
		$o['max']     = max( 0, round( (float) ( $r['max'] ?? 100 ), 2 ) );
		foreach ( self::DAYS as $n => $name ) {
			$st = isset( $r['week'][ $n ]['start'] ) ? (string) $r['week'][ $n ]['start'] : '09:30';
			$o['week'][ $n ] = array(
				'open'  => empty( $r['week'][ $n ]['open'] ) ? 0 : 1,
				'start' => preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $st ) ? $st : '09:30',
			);
		}
		$label        = trim( sanitize_text_field( $r['label'] ?? '' ) );
		$o['label']   = '' !== $label ? $label : 'Rush Fee';
		$o['taxable'] = empty( $r['taxable'] ) ? 0 : 1;
		$o['notice']  = trim( sanitize_textarea_field( self::html_links( $r['notice'] ?? '' ) ) );
		$o['skip_text']  = trim( sanitize_text_field( $r['skip_text'] ?? '' ) );
		$o['skip_forms'] = array_values( array_filter( array_map( 'absint', (array) ( $r['skip_forms'] ?? array() ) ) ) );
		foreach ( array( 'live_text', 'pop_title', 'pop_text', 'pop_keep', 'pop_back' ) as $k ) {
			$v       = trim( in_array( $k, array( 'pop_text', 'live_text' ), true ) ? sanitize_textarea_field( self::html_links( $r[ $k ] ?? '' ) ) : sanitize_text_field( $r[ $k ] ?? '' ) );
			$o[ $k ] = '' !== $v ? $v : self::defaults()[ $k ];
		}
		$closed       = array();
		foreach ( preg_split( '/[\r\n,]+/', (string) ( $r['closed'] ?? '' ) ) as $line ) {
			$d = self::parse_date( trim( $line ) );
			if ( $d ) {
				$closed[] = $d;
			}
		}
		$closed = array_values( array_unique( $closed ) );
		sort( $closed );
		$o['closed'] = $closed;
		update_option( self::OPT, $o, false );
	}

	/** The "Rush Fee" tab on the Settings page. */
	public static function settings_html() {
		$o      = self::opts();
		$closed = array_map(
			function ( $d ) {
				return wp_date( 'm/d/Y', strtotime( $d . ' 12:00:00' ), wp_timezone() );
			},
			$o['closed']
		);
		ob_start();
		?>
		<h2>Rush fee (website orders)</h2>
		<p class="description" style="max-width:760px">Checks each item's &ldquo;DELIVERY BY?&rdquo; date in the website cart. Items wanted within the rush window get a surcharge, added as one fee line at the cart and checkout. Orders created in the backend (Phone Orders) are never charged.</p>
		<table class="form-table"><tbody>
			<tr><th scope="row">Rush fee</th><td><label><input type="checkbox" name="rush[enabled]" value="1" <?php checked( $o['enabled'] ); ?>> On</label>
				<p class="description">Turn off to stop charging it right away. Your settings are kept.</p></td></tr>
			<tr><th scope="row"><label for="ae-rush-days">Rush window</label></th><td><input type="number" id="ae-rush-days" name="rush[days]" min="1" max="30" value="<?php echo (int) $o['days']; ?>" class="small-text"> business days
				<p class="description">Dates within this many business days are rush. With 2: ordered Wednesday after the start time, a Thursday or Friday date is rush; Monday is not.</p></td></tr>
			<tr><th scope="row"><label for="ae-rush-pct">Surcharge</label></th><td><input type="number" id="ae-rush-pct" name="rush[pct]" min="0" max="500" step="0.01" value="<?php echo esc_attr( $o['pct'] ); ?>" class="small-text"> % of the rush items' price</td></tr>
			<tr><th scope="row">Minimum fee</th><td><label><input type="checkbox" name="rush[min_on]" value="1" <?php checked( $o['min_on'] ); ?>> On</label>
				&nbsp; $<input type="number" name="rush[min]" min="0" step="0.01" value="<?php echo esc_attr( $o['min'] ); ?>" class="small-text" style="width:90px">
				<p class="description">If the percentage comes to less than this, the fee is this amount instead (one minimum per order, not per item).</p></td></tr>
			<tr><th scope="row">Maximum fee</th><td><label><input type="checkbox" name="rush[max_on]" value="1" <?php checked( $o['max_on'] ); ?>> On</label>
				&nbsp; $<input type="number" name="rush[max]" min="0" step="0.01" value="<?php echo esc_attr( $o['max'] ); ?>" class="small-text" style="width:90px">
				<p class="description">The fee never goes above this, however large the rush order.</p></td></tr>
			<tr><th scope="row">Business days and start times</th><td>
				<table class="ae-rush-week"><tbody>
				<?php foreach ( self::DAYS as $n => $name ) : ?>
					<tr><td><label><input type="checkbox" name="rush[week][<?php echo (int) $n; ?>][open]" value="1" <?php checked( $o['week'][ $n ]['open'] ); ?>> <?php echo esc_html( $name ); ?></label></td>
						<td><input type="time" name="rush[week][<?php echo (int) $n; ?>][start]" value="<?php echo esc_attr( $o['week'][ $n ]['start'] ); ?>"></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<p class="description">Ticked days are business days. After that day's start time, the day no longer counts toward the rush window.</p></td></tr>
			<tr><th scope="row"><label for="ae-rush-closed">Closed dates</label></th><td><textarea id="ae-rush-closed" name="rush[closed]" rows="5" cols="20" placeholder="12/25/2026"><?php echo esc_textarea( implode( "\n", $closed ) ); ?></textarea>
				<p class="description">Holidays and other days off, one per line (12/25/2026). These don't count as business days.</p></td></tr>
			<tr><th scope="row"><label for="ae-rush-skip">Leave out products</label></th><td>
				<input type="text" id="ae-rush-skip" name="rush[skip_text]" value="<?php echo esc_attr( $o['skip_text'] ); ?>" class="regular-text">
				<p class="description">Products whose order form contains this text (for example &ldquo;5 business days for production&rdquo;) get no rush notice, no popup and no rush fee. Leave empty to turn this off.</p>
				<?php
				$forms = class_exists( 'GFAPI' ) ? GFAPI::get_forms() : array();
				$rows  = '';
				foreach ( (array) $forms as $fm ) {
					$has = false;
					foreach ( (array) ( $fm['fields'] ?? array() ) as $f ) {
						if ( 'date' === $f->type && false !== stripos( (string) $f->label, 'deliver' ) ) {
							$has = true;
							break;
						}
					}
					if ( ! $has ) {
						continue;
					}
					$by_text = '' !== $o['skip_text'] && false !== stripos( self::form_text( $fm ), $o['skip_text'] );
					$rows   .= '<label style="display:block;margin:3px 0"><input type="checkbox" name="rush[skip_forms][]" value="' . (int) $fm['id'] . '" ' . checked( in_array( (int) $fm['id'], (array) $o['skip_forms'], true ), true, false ) . '> '
						. esc_html( $fm['title'] ) . ( $by_text ? ' <em style="color:#787c82">(left out by the text above)</em>' : '' ) . '</label>';
				}
				if ( $rows ) {
					echo '<p style="margin-top:10px"><strong>Also leave out these forms:</strong></p>' . $rows; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above
				}
				?>
			</td></tr>
			<tr><th scope="row"><label for="ae-rush-label">Fee name</label></th><td><input type="text" id="ae-rush-label" name="rush[label]" value="<?php echo esc_attr( $o['label'] ); ?>" class="regular-text">
				<p class="description">What customers see on the cart, checkout, emails and invoices.</p></td></tr>
			<tr><th scope="row">Tax</th><td><label><input type="checkbox" name="rush[taxable]" value="1" <?php checked( $o['taxable'] ); ?>> Charge sales tax on the rush fee</label></td></tr>
			<tr><th scope="row"><label for="ae-rush-notice">Customer notice</label></th><td><textarea id="ae-rush-notice" name="rush[notice]" rows="3" class="large-text"><?php echo esc_textarea( $o['notice'] ); ?></textarea>
				<p class="description">Shown under the &ldquo;DELIVERY BY?&rdquo; date picker on product pages. <code>{days}</code> and <code>{percent}</code> are filled in. Leave empty to show nothing. To add a link: <code>[More info](https://www.aetrophy.com/faq/)</code>. When a customer picks a rush date, a line under it also says the fee will be added. Your site cache may keep showing the old text for a while after you change it.</p></td></tr>
			<tr><th scope="row"><label for="ae-rush-live">Rush date notice</label></th><td><textarea id="ae-rush-live" name="rush[live_text]" rows="2" class="large-text"><?php echo esc_textarea( $o['live_text'] ); ?></textarea>
				<p class="description">Replaces the customer notice above once a rush date is picked (shown in red). <code>{date}</code>, <code>{days}</code>, <code>{percent}</code> and <code>{fee}</code> are filled in. To add a link: <code>[More info](https://www.aetrophy.com/faq/)</code>. Leave empty to go back to the original text.</p></td></tr>
			<tr><th scope="row"><label for="ae-rush-ptitle">Rush date popup</label></th><td>
				<p><label for="ae-rush-ptitle">Title</label><br><input type="text" id="ae-rush-ptitle" name="rush[pop_title]" value="<?php echo esc_attr( $o['pop_title'] ); ?>" class="large-text"></p>
				<p><label for="ae-rush-ptext">Message</label><br><textarea id="ae-rush-ptext" name="rush[pop_text]" rows="3" class="large-text"><?php echo esc_textarea( $o['pop_text'] ); ?></textarea></p>
				<p><label for="ae-rush-pkeep">Keep button</label><br><input type="text" id="ae-rush-pkeep" name="rush[pop_keep]" value="<?php echo esc_attr( $o['pop_keep'] ); ?>" class="regular-text"></p>
				<p><label for="ae-rush-pback">Change button</label><br><input type="text" id="ae-rush-pback" name="rush[pop_back]" value="<?php echo esc_attr( $o['pop_back'] ); ?>" class="regular-text"></p>
				<p class="description">The window customers see when they pick a rush date. <code>{date}</code> (e.g. Tuesday, December 22), <code>{days}</code>, <code>{percent}</code> and <code>{fee}</code> (the fee name) are filled in. To add a link in the message: <code>[More info](https://www.aetrophy.com/faq/)</code>. Leave a box empty to go back to the original text.</p></td></tr>
		</tbody></table>
		<?php
		return ob_get_clean();
	}

	/* ------------------------------------------------------------------ *
	 * Business days
	 * ------------------------------------------------------------------ */

	private static function parse_date( $s ) {
		$s = trim( (string) $s );
		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $s, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return sprintf( '%04d-%02d-%02d', $m[1], $m[2], $m[3] );
		}
		if ( preg_match( '#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{2}|\d{4})$#', $s, $m ) ) {
			$y = strlen( $m[3] ) === 2 ? 2000 + (int) $m[3] : (int) $m[3];
			if ( checkdate( (int) $m[1], (int) $m[2], $y ) ) {
				return sprintf( '%04d-%02d-%02d', $y, $m[1], $m[2] );
			}
		}
		return '';
	}

	private static function is_business_day( DateTimeImmutable $d, array $o ) {
		return ! empty( $o['week'][ (int) $d->format( 'N' ) ]['open'] ) && ! in_array( $d->format( 'Y-m-d' ), $o['closed'], true );
	}

	/**
	 * The last date that counts as rush (Y-m-d), as of $now. Day 1 is today if today is a business day and its start
	 * time hasn't passed yet, otherwise the next business day; the window is days 1..N.
	 */
	public static function cutoff( array $o = null, DateTimeImmutable $now = null ) {
		$o   = $o ? $o : self::opts();
		$now = $now ? $now : new DateTimeImmutable( 'now', wp_timezone() );
		$d   = $now->setTime( 0, 0 );
		$st  = explode( ':', (string) $o['week'][ (int) $d->format( 'N' ) ]['start'] );
		if ( ! self::is_business_day( $d, $o ) || $now >= $d->setTime( (int) $st[0], (int) ( $st[1] ?? 0 ) ) ) {
			$d = $d->modify( '+1 day' );
		}
		$count = 0;
		for ( $i = 0; $i < 400; $i++ ) {
			if ( self::is_business_day( $d, $o ) && ++$count >= (int) $o['days'] ) {
				return $d->format( 'Y-m-d' );
			}
			$d = $d->modify( '+1 day' );
		}
		return $d->format( 'Y-m-d' );
	}

	/* ------------------------------------------------------------------ *
	 * Cart
	 * ------------------------------------------------------------------ */

	/** Backend order screens (Phone Orders and WooCommerce's own) are never charged. */
	private static function is_backend() {
		if ( ! is_admin() ) {
			return false; // the shop, cart, checkout and their wc-ajax calls
		}
		if ( ! wp_doing_ajax() ) {
			return true;
		}
		$ref = (string) wp_get_referer();
		return '' === $ref || false !== strpos( $ref, '/wp-admin/' );
	}

	/** All text a form shows (labels, descriptions, HTML blocks, choices), for the "leave out" check. */
	private static function form_text( $form ) {
		$t = (string) ( $form['title'] ?? '' ) . ' ' . (string) ( $form['description'] ?? '' );
		foreach ( (array) ( $form['fields'] ?? array() ) as $f ) {
			$t .= ' ' . $f->label . ' ' . $f->description . ' ' . ( isset( $f->content ) ? $f->content : '' );
			foreach ( (array) ( $f->choices ?? array() ) as $c ) {
				$t .= ' ' . ( is_array( $c ) ? ( $c['text'] ?? '' ) : '' );
			}
		}
		return wp_strip_all_tags( $t );
	}

	/** Forms left out of the rush fee: ticked in Settings, or showing the "leave out" text (e.g. "5 business days for production"). */
	public static function skip_form( $form_id, $form = null ) {
		static $cache = array();
		$form_id = (int) $form_id;
		if ( isset( $cache[ $form_id ] ) ) {
			return $cache[ $form_id ];
		}
		$o = self::opts();
		if ( in_array( $form_id, (array) $o['skip_forms'], true ) ) {
			return $cache[ $form_id ] = true;
		}
		if ( '' === $o['skip_text'] || ! class_exists( 'GFAPI' ) ) {
			return $cache[ $form_id ] = false;
		}
		$form = $form ? $form : GFAPI::get_form( $form_id );
		return $cache[ $form_id ] = ( $form && false !== stripos( self::form_text( $form ), $o['skip_text'] ) );
	}

	/** The item's "DELIVERY BY?" date (Y-m-d), or ''. */
	private static function item_date( $cart_item ) {
		if ( empty( $cart_item['_gravity_form_data']['id'] ) || empty( $cart_item['_gravity_form_lead'] ) || ! class_exists( 'GFAPI' ) ) {
			return '';
		}
		static $fields = array();
		$fid = (int) $cart_item['_gravity_form_data']['id'];
		if ( self::skip_form( $fid ) ) {
			return ''; // a product with its own production time: never a rush item
		}
		if ( ! isset( $fields[ $fid ] ) ) {
			$fields[ $fid ] = array();
			$form           = GFAPI::get_form( $fid );
			foreach ( (array) ( $form['fields'] ?? array() ) as $f ) {
				if ( 'date' === $f->type && false !== stripos( (string) $f->label, 'deliver' ) ) {
					$fields[ $fid ][] = (string) $f->id;
				}
			}
		}
		foreach ( $fields[ $fid ] as $id ) {
			$v = $cart_item['_gravity_form_lead'][ $id ] ?? '';
			$d = is_string( $v ) ? self::parse_date( $v ) : '';
			if ( $d ) {
				return $d;
			}
		}
		return '';
	}

	private static function is_rush_item( $cart_item, $cutoff ) {
		$d = self::item_date( $cart_item );
		return '' !== $d && $d <= $cutoff;
	}

	public static function add_fee( $cart ) {
		$o = self::opts();
		if ( empty( $o['enabled'] ) || $o['pct'] <= 0 || self::is_backend() ) {
			return;
		}
		$cutoff = self::cutoff( $o );
		$base   = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			if ( self::is_rush_item( $item, $cutoff ) ) {
				$base += (float) ( $item['line_subtotal'] ?? 0 );
			}
		}
		if ( $base > 0 ) {
			$cart->add_fee( $o['label'], self::fee_for( $base, $o ), (bool) $o['taxable'] );
		}
	}

	/** The rush fee the cart has right now (0 when none). */
	private static function cart_fee( $cart ) {
		$o = self::opts();
		if ( empty( $o['enabled'] ) || $o['pct'] <= 0 || self::is_backend() || ! $cart ) {
			return 0;
		}
		$cutoff = self::cutoff( $o );
		$base   = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			if ( self::is_rush_item( $item, $cutoff ) ) {
				$base += (float) ( $item['line_subtotal'] ?? 0 );
			}
		}
		return $base > 0 ? self::fee_for( $base, $o ) : 0;
	}

	/** The slide-out mini cart only shows the subtotal: add the rush fee under it, so it isn't a surprise at checkout. */
	public static function mini_cart_line() {
		$fee = function_exists( 'WC' ) && WC()->cart ? self::cart_fee( WC()->cart ) : 0;
		if ( $fee <= 0 ) {
			return;
		}
		// The mini cart prints this inside its "Subtotal" line: close it and start our own line (its own closing tag ends ours).
		echo '</p><p class="woocommerce-mini-cart__total total ae-rush-mini"><strong>' . esc_html( self::opts()['label'] ) . ':</strong> ' . wp_kses_post( wc_price( $fee ) );
	}

	/** The fee for $base worth of rush items: the percentage, raised to the minimum and capped at the maximum (each if turned on). */
	public static function fee_for( $base, array $o ) {
		$fee = $base * $o['pct'] / 100;
		if ( ! empty( $o['min_on'] ) && $fee < (float) $o['min'] ) {
			$fee = (float) $o['min'];
		}
		if ( ! empty( $o['max_on'] ) && (float) $o['max'] > 0 && $fee > (float) $o['max'] ) {
			$fee = (float) $o['max'];
		}
		return round( $fee, function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2 );
	}

	/** Cart / checkout: a "Rush" line under each rush item. */
	public static function item_data( $data, $cart_item ) {
		$o = self::opts();
		if ( ! empty( $o['enabled'] ) && $o['pct'] > 0 && ! self::is_backend() && self::is_rush_item( $cart_item, self::cutoff( $o ) ) ) {
			$data[] = array( 'key' => $o['label'], 'value' => wc_format_decimal( $o['pct'], '', true ) . '%' );
		}
		return $data;
	}

	/** The order keeps which items were rush (shown on the order, emails and invoices). */
	public static function order_item_meta( $order_item, $cart_key, $values ) {
		$o = self::opts();
		if ( ! empty( $o['enabled'] ) && $o['pct'] > 0 && self::is_rush_item( $values, self::cutoff( $o ) ) ) {
			$order_item->add_meta_data( $o['label'], wc_format_decimal( $o['pct'], '', true ) . '%', true );
		}
	}

	/* ------------------------------------------------------------------ *
	 * Product page notice
	 * ------------------------------------------------------------------ */

	/** Links in the customer texts are written [words](address). Someone may paste an HTML link instead: turn it into that before tags are stripped. */
	private static function html_links( $text ) {
		return preg_replace( '/<a\s[^>]*?href\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)<\/a>/is', '[$3]($2)', (string) $text );
	}

	/** Safe HTML for a customer text, with [words](address) as a link that opens in a new tab. The page script's setText() does the same. */
	private static function link_html( $text ) {
		return preg_replace(
			'~\[([^\]]+)\]\((https?://[^\s)]+|/[^\s)]*)\)~i',
			'<a href="$2" target="_blank" rel="noopener">$1</a>',
			esc_html( $text )
		);
	}

	public static function field_notice( $content, $field ) {
		if ( is_admin() || 'date' !== $field->type || false === stripos( (string) $field->label, 'deliver' ) ) {
			return $content;
		}
		$o = self::opts();
		if ( empty( $o['enabled'] ) || self::skip_form( $field->formId ) ) {
			return $content;
		}
		self::$notice_used = true;
		$text = strtr( (string) $o['notice'], array( '{days}' => (int) $o['days'], '{percent}' => wc_format_decimal( $o['pct'], '', true ) ) );
		return $content
			. '<div class="ae-rush-note" data-form="' . (int) $field->formId . '" data-field="' . (int) $field->id . '">'
			. ( '' !== $text ? '<p class="ae-rush-text">' . self::link_html( $text ) . '</p>' : '' )
			. '<p class="ae-rush-live" hidden></p></div>';
	}

	/** The rush cutoff right now (asked by the product page, so a cached page still gets today's answer). */
	public static function ajax_cutoff() {
		nocache_headers();
		$o = self::opts();
		wp_send_json_success(
			array(
				'on'     => ! empty( $o['enabled'] ) && $o['pct'] > 0,
				'cutoff' => self::cutoff( $o ),
				'pct'    => wc_format_decimal( $o['pct'], '', true ),
				'days'   => (int) $o['days'],
				'live'   => $o['live_text'],
				'pop'    => array( 'title' => $o['pop_title'], 'text' => $o['pop_text'], 'keep' => $o['pop_keep'], 'back' => $o['pop_back'] ),
				'label'  => $o['label'],
			)
		);
	}

	public static function footer_script() {
		if ( ! self::$notice_used ) {
			return;
		}
		?>
		<style>.ae-rush-note p{margin:6px 0 0;font-size:.9em;line-height:1.4}.ae-rush-text{color:#555}.ae-rush-live{color:#b32d2e;font-weight:600}.ae-rush-live[hidden],.ae-rush-text[hidden]{display:none}
		.ae-rush-modal{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(0,0,0,.5)}
		.ae-rush-box{position:relative;width:440px;max-width:100%;padding:22px 22px 18px;background:#fff;border-radius:10px;box-shadow:0 12px 40px rgba(0,0,0,.3);text-align:left;font-size:15px;line-height:1.5;color:#333;animation:aeRushIn .2s ease-out}
		.ae-rush-box h3{margin:0 0 8px;padding-right:30px;font-size:19px;line-height:1.3;color:#1d2327}
		.ae-rush-box p{margin:0 0 18px}.ae-rush-box p a,.ae-rush-note a{color:inherit;text-decoration:underline}
		.ae-rush-modal .ae-rush-x{position:absolute;top:12px;right:12px;display:flex;align-items:center;justify-content:center;box-sizing:border-box;width:32px;height:32px;min-width:0;min-height:0;margin:0;padding:0;border:0;border-radius:50%;background:#f1f1f1;color:#555;line-height:1;box-shadow:none;cursor:pointer;transition:background .15s,color .15s}
		.ae-rush-modal .ae-rush-x:hover{background:#b32d2e;color:#fff}
		.ae-rush-modal .ae-rush-x svg{display:block}
		.ae-rush-btns{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:10px}
		.ae-rush-btns button{margin:0;padding:10px 16px;border-radius:6px;font-size:14px;font-weight:600;line-height:1.2;text-transform:none;letter-spacing:0;cursor:pointer}
		.ae-rush-back{background:#fff;border:1px solid #bbb;color:#333}
		.ae-rush-ok{background:#b32d2e;border:1px solid #b32d2e;color:#fff}
		@keyframes aeRushIn{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}}
		</style>
		<script>
		(function () {
			var notes = document.querySelectorAll('.ae-rush-note'); if (!notes.length) return;
			var info = null;
			var fd = new FormData(); fd.append('action', 'ae_oq_rush_cutoff');
			fetch(<?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (res) { if (res && res.success) { info = res.data; notes.forEach(check); } })
				.catch(function () {});
			function ymd(v) { // the picker shows mm/dd/yyyy
				var m = String(v || '').trim().match(/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/);
				if (m) return m[3] + '-' + ('0' + m[1]).slice(-2) + '-' + ('0' + m[2]).slice(-2);
				m = String(v || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})$/);
				return m ? m[0] : '';
			}
			function input(n) { return document.getElementById('input_' + n.dataset.form + '_' + n.dataset.field); }
			function check(n, picked) {
				var live = n.querySelector('.ae-rush-live'), el = input(n);
				if (!live || !el || !info) return;
				var d = ymd(el.value), base = n.querySelector('.ae-rush-text');
				if (info.on && d && d <= info.cutoff) {
					setText(live, fillText(info.live || 'This is a rush date: a {percent}% rush fee will be added for this item.', d)); live.hidden = false;
					if (base) base.hidden = true; // the rush notice takes the general notice's place
					if (picked && el.dataset.aeRushAsked !== d) { el.dataset.aeRushAsked = d; ask(el, d); } // ask once per date picked
				} else { live.hidden = true; if (base) base.hidden = false; }
			}
			function niceDate(d) { return new Date(d + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' }); }
			function fillText(t, d) { return String(t || '').replace(/\{date\}/g, niceDate(d)).replace(/\{days\}/g, info.days).replace(/\{percent\}/g, info.pct).replace(/\{fee\}/g, info.label); }
			function setText(el, t) { // plain text, with [words](address) as a link in a new tab (so the order form isn't lost)
				var re = /\[([^\]]+)\]\((https?:\/\/[^\s)]+|\/[^\s)]*)\)/gi, at = 0, m;
				el.textContent = '';
				while ((m = re.exec(t))) {
					el.appendChild(document.createTextNode(t.slice(at, m.index)));
					var a = document.createElement('a'); a.href = m[2]; a.target = '_blank'; a.rel = 'noopener'; a.textContent = m[1];
					el.appendChild(a); at = re.lastIndex;
				}
				el.appendChild(document.createTextNode(t.slice(at)));
			}
			/* A rush date was just picked: say so in a window, with "Keep this date" or "Change date". */
			function ask(el, d) {
				if (document.querySelector('.ae-rush-modal')) return;
				var nice = new Date(d + 'T12:00:00').toLocaleDateString(undefined, { weekday: 'long', month: 'long', day: 'numeric' });
				var ov = document.createElement('div'); ov.className = 'ae-rush-modal';
				var pop = info.pop || {};
				function fill(t) { return fillText(t, d); }
				ov.innerHTML = '<div class="ae-rush-box" role="dialog" aria-modal="true" aria-labelledby="ae-rush-t">'
					+ '<button type="button" class="ae-rush-x" aria-label="Close"><svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" fill="none"/></svg></button>'
					+ '<h3 id="ae-rush-t"></h3><p></p>'
					+ '<div class="ae-rush-btns"><button type="button" class="ae-rush-back"></button><button type="button" class="ae-rush-ok"></button></div></div>';
				ov.querySelector('h3').textContent = fill(pop.title || 'Rush date selected');
				setText(ov.querySelector('p'), fill(pop.text || '{date} is within {days} business days, so a {percent}% rush fee will be added for this item. Pick a later date to avoid it.'));
				ov.querySelector('.ae-rush-ok').textContent = fill(pop.keep || 'Keep date and add {percent}% fee');
				ov.querySelector('.ae-rush-back').textContent = fill(pop.back || 'Change date');
				document.body.appendChild(ov);
				function close() { ov.remove(); document.removeEventListener('keydown', onKey, true); }
				function onKey(e) { if (e.key === 'Escape') { e.preventDefault(); close(); } }
				document.addEventListener('keydown', onKey, true);
				ov.querySelector('.ae-rush-x').addEventListener('click', close);
				ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
				ov.querySelector('.ae-rush-ok').addEventListener('click', close);
				ov.querySelector('.ae-rush-back').addEventListener('click', function () {
					close();
					el.value = ''; delete el.dataset.aeRushAsked;
					try { el.dispatchEvent(new Event('change', { bubbles: true })); } catch (x) {}
					if (window.jQuery) { var $el = window.jQuery(el); $el.trigger('change'); }
					setTimeout(function () {
						el.focus();
						if (window.jQuery && window.jQuery.fn.datepicker && window.jQuery(el).hasClass('hasDatepicker')) { try { window.jQuery(el).datepicker('show'); } catch (x) {} }
					}, 50);
				});
				ov.querySelector('.ae-rush-ok').focus();
			}
			function onChange(e) { notes.forEach(function (n) { if (e.target === input(n)) check(n, e.type === 'change'); }); }
			document.addEventListener('change', onChange); document.addEventListener('input', onChange);
			if (window.jQuery) window.jQuery(document).on('change', '.datepicker, .gfield input', onChange);
		})();
		</script>
		<?php
	}
}
