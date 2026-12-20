<?php
/**
 * Change signals: a tiny file per page ("board", "requests") whose contents change whenever something on that
 * page changes. Open pages fetch the file every few seconds instead of asking WordPress. Fetching a small file
 * costs the server almost nothing, while each WordPress request loads WordPress and every plugin. They only
 * call WordPress when the file says something changed (plus a full refresh every couple of minutes).
 *
 * Files live in uploads/ae-oq-live/ under a random name. Each holds only a random code and a timestamp; no
 * order or customer details. If the folder can't be written, pages fall back to asking WordPress as before.
 */

defined( 'ABSPATH' ) || exit;

final class AE_OQ_Signal {

	const OPT_KEY = 'ae_oq_signal_key'; // random part of the file names
	const DIR     = 'ae-oq-live';

	private static $pending = array();

	private static function key() {
		$k = (string) get_option( self::OPT_KEY, '' );
		if ( ! preg_match( '/^[a-z0-9]{16}$/', $k ) ) {
			$k = strtolower( wp_generate_password( 16, false, false ) );
			update_option( self::OPT_KEY, $k, true );
		}
		return $k;
	}

	private static function dir() {
		$up = wp_upload_dir( null, false );
		return empty( $up['error'] ) ? trailingslashit( $up['basedir'] ) . self::DIR : '';
	}

	private static function path( $which ) {
		$d = self::dir();
		return $d ? $d . '/' . sanitize_key( $which ) . '-' . self::key() . '.json' : '';
	}

	/** Makes the folder (with no-cache and no-listing files) if needed. */
	private static function ensure_dir() {
		$d = self::dir();
		if ( ! $d ) {
			return false;
		}
		if ( ! is_dir( $d ) && ! wp_mkdir_p( $d ) ) {
			return false;
		}
		if ( ! file_exists( $d . '/index.html' ) ) {
			@file_put_contents( $d . '/index.html', '' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		}
		if ( ! file_exists( $d . '/.htaccess' ) ) {
			@file_put_contents( // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
				$d . '/.htaccess',
				"<IfModule mod_headers.c>\n\tHeader set Cache-Control \"no-store, no-cache, must-revalidate, max-age=0\"\n\tHeader set CDN-Cache-Control \"no-store\"\n</IfModule>\n<IfModule mod_expires.c>\n\tExpiresActive Off\n</IfModule>\n"
			);
		}
		return true;
	}

	/** Changes the signal now. Returns false if the file can't be written. */
	public static function touch( $which ) {
		$p = self::path( $which );
		if ( ! $p || ! self::ensure_dir() ) {
			return false;
		}
		$body = wp_json_encode( array( 'v' => strtolower( wp_generate_password( 10, false, false ) ), 't' => time() ) );
		return false !== @file_put_contents( $p, $body, LOCK_EX ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
	}

	/** Changes the signal once at the end of this request (several changes in one request = one write). */
	public static function touch_later( $which ) {
		if ( empty( self::$pending ) ) {
			add_action( 'shutdown', array( __CLASS__, 'flush' ), 1 );
		}
		self::$pending[ $which ] = true;
	}

	public static function flush() {
		foreach ( array_keys( self::$pending ) as $w ) {
			self::touch( $w );
		}
		self::$pending = array();
	}

	/**
	 * For the page: the file's URL and its current contents, or url '' when the file can't be used
	 * (the page then keeps asking WordPress the old way).
	 */
	public static function client( $which ) {
		$p = self::path( $which );
		if ( ! $p ) {
			return array( 'url' => '', 'now' => '' );
		}
		if ( ! file_exists( $p ) && ! self::touch( $which ) ) {
			return array( 'url' => '', 'now' => '' );
		}
		$now = (string) @file_get_contents( $p ); // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		$up  = wp_upload_dir( null, false );
		$url = set_url_scheme( trailingslashit( $up['baseurl'] ) . self::DIR . '/' . basename( $p ) );
		return array( 'url' => $url, 'now' => $now );
	}
}
