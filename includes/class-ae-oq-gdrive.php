<?php
/**
 * Google Drive connection for the customer proof portal.
 *
 * Talks to the Drive API as a service account (a robot user that has been added to the "A&E Proofs"
 * shared drive). The JSON key file is read from disk and never stored in the database or the plugin.
 *
 * Where the key is found, in order:
 *   1. define( 'AE_OQ_GDRIVE_KEY', '/full/path/to/key.json' ); in wp-config.php
 *   2. private/ae-proofs-*.json in the folder ABOVE the WordPress install (so outside public_html), when exactly one matches
 *
 * The shared drive ID can be overridden with define( 'AE_OQ_GDRIVE_DRIVE_ID', '...' ); in wp-config.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AE_OQ_GDrive {

	const DRIVE_ID = '0AMcsPISqid-YUk9PVA'; // "A&E Proofs" shared drive
	const SCOPE    = 'https://www.googleapis.com/auth/drive';
	const TOKEN    = 'ae_oq_gd_token';
	const NONCE    = 'ae_oq_gd_test';

	public static function init() {
		add_action( 'wp_ajax_ae_oq_gd_test', array( __CLASS__, 'ajax_test' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Configuration
	 * ------------------------------------------------------------------ */

	public static function drive_id() {
		return defined( 'AE_OQ_GDRIVE_DRIVE_ID' ) && AE_OQ_GDRIVE_DRIVE_ID ? (string) AE_OQ_GDRIVE_DRIVE_ID : self::DRIVE_ID;
	}

	/** Full path to the key file, or '' when it can't be found. */
	public static function key_path() {
		if ( defined( 'AE_OQ_GDRIVE_KEY' ) && AE_OQ_GDRIVE_KEY ) {
			return is_readable( AE_OQ_GDRIVE_KEY ) ? (string) AE_OQ_GDRIVE_KEY : '';
		}
		$above = dirname( untrailingslashit( ABSPATH ) ) . '/private';
		$found = glob( $above . '/ae-proofs-*.json' );
		if ( is_array( $found ) && 1 === count( $found ) && is_readable( $found[0] ) ) {
			return $found[0];
		}
		return '';
	}

	/** Reads and checks the key file. Returns the decoded key, or a WP_Error that never contains the key itself. */
	private static function key() {
		$path = self::key_path();
		if ( '' === $path ) {
			return new WP_Error( 'ae_gd_nokey', 'The key file was not found. Put it in a "private" folder next to public_html (named ae-proofs-….json), or set AE_OQ_GDRIVE_KEY in wp-config.php.' );
		}
		$raw = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$k   = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $k ) || empty( $k['client_email'] ) || empty( $k['private_key'] ) || ( $k['type'] ?? '' ) !== 'service_account' ) {
			return new WP_Error( 'ae_gd_badkey', 'The key file could not be read as a Google service account key.' );
		}
		if ( empty( $k['token_uri'] ) || 0 !== strpos( (string) $k['token_uri'], 'https://' ) ) {
			$k['token_uri'] = 'https://oauth2.googleapis.com/token';
		}
		return $k;
	}

	/** Facts for the Settings screen. Reads the key file but makes no network call. */
	public static function status() {
		$path = self::key_path();
		$out  = array( 'path' => $path, 'file' => $path ? basename( $path ) : '', 'email' => '', 'ok' => false, 'drive' => self::drive_id() );
		if ( '' === $path ) {
			return $out;
		}
		$k = self::key();
		if ( ! is_wp_error( $k ) ) {
			$out['email'] = (string) $k['client_email'];
			$out['ok']    = true;
		}
		return $out;
	}

	/* ------------------------------------------------------------------ *
	 * Access token (signed with the key, cached until shortly before it expires)
	 * ------------------------------------------------------------------ */

	private static function b64( $s ) {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	private static function token() {
		$cached = get_transient( self::TOKEN );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		if ( ! function_exists( 'openssl_sign' ) ) {
			return new WP_Error( 'ae_gd_ssl', 'PHP OpenSSL is not available on this server.' );
		}
		$k = self::key();
		if ( is_wp_error( $k ) ) {
			return $k;
		}
		$now    = time();
		$head   = self::b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$claims = self::b64( wp_json_encode( array(
			'iss'   => $k['client_email'],
			'scope' => self::SCOPE,
			'aud'   => $k['token_uri'],
			'iat'   => $now,
			'exp'   => $now + 3600,
		) ) );
		$sig = '';
		if ( ! openssl_sign( $head . '.' . $claims, $sig, $k['private_key'], OPENSSL_ALGO_SHA256 ) ) {
			return new WP_Error( 'ae_gd_sign', 'The key file could not be used to sign a request.' );
		}
		$res = wp_remote_post( $k['token_uri'], array(
			'timeout' => 20,
			'body'    => array(
				'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
				'assertion'  => $head . '.' . $claims . '.' . self::b64( $sig ),
			),
		) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'ae_gd_net', 'Could not reach Google: ' . $res->get_error_message() );
		}
		$body = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) || empty( $body['access_token'] ) ) {
			$why = is_array( $body ) && ! empty( $body['error_description'] ) ? $body['error_description'] : ( is_array( $body ) && ! empty( $body['error'] ) ? $body['error'] : 'unknown error' );
			return new WP_Error( 'ae_gd_auth', 'Google refused the key: ' . sanitize_text_field( $why ) );
		}
		$ttl = max( 60, (int) ( $body['expires_in'] ?? 3600 ) - 120 );
		set_transient( self::TOKEN, (string) $body['access_token'], $ttl );
		return (string) $body['access_token'];
	}

	/**
	 * One Drive API call. $body is sent as-is (a string). Returns the decoded JSON array, the raw body for
	 * downloads ($raw = true), or a WP_Error with Google's own message.
	 */
	private static function call( $method, $url, $headers = array(), $body = null, $raw = false ) {
		$tok = self::token();
		if ( is_wp_error( $tok ) ) {
			return $tok;
		}
		$args = array(
			'method'  => $method,
			'timeout' => 60,
			'headers' => array_merge( array( 'Authorization' => 'Bearer ' . $tok ), $headers ),
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'ae_gd_net', 'Could not reach Google: ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$text = wp_remote_retrieve_body( $res );
		if ( $code >= 400 ) {
			if ( 401 === $code ) {
				delete_transient( self::TOKEN ); // next call signs a fresh token
			}
			$j   = json_decode( $text, true );
			$msg = is_array( $j ) && ! empty( $j['error']['message'] ) ? $j['error']['message'] : 'HTTP ' . $code;
			return new WP_Error( 'ae_gd_api', sanitize_text_field( $msg ), array( 'status' => $code ) );
		}
		if ( $raw ) {
			return $text;
		}
		$j = json_decode( $text, true );
		return is_array( $j ) ? $j : array();
	}

	/* ------------------------------------------------------------------ *
	 * Drive operations the proof portal uses
	 * ------------------------------------------------------------------ */

	/** Details of the shared drive (proves the service account can see it). */
	public static function drive_info() {
		return self::call( 'GET', 'https://www.googleapis.com/drive/v3/drives/' . rawurlencode( self::drive_id() ) . '?fields=id,name' );
	}

	/** Uploads bytes as a new file inside $parent (a folder ID, default the drive root). Returns the file's id and name. */
	public static function upload( $name, $mime, $bytes, $parent = '' ) {
		$parent   = '' !== $parent ? $parent : self::drive_id();
		$boundary = 'aeoq' . wp_generate_password( 16, false, false );
		$meta     = wp_json_encode( array( 'name' => $name, 'parents' => array( $parent ) ) );
		$body     = "--{$boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n{$meta}\r\n"
			. "--{$boundary}\r\nContent-Type: {$mime}\r\n\r\n{$bytes}\r\n--{$boundary}--";
		return self::call(
			'POST',
			'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&supportsAllDrives=true&fields=id,name',
			array( 'Content-Type' => 'multipart/related; boundary=' . $boundary ),
			$body
		);
	}

	/** File contents as a string. */
	public static function download( $file_id ) {
		return self::call( 'GET', 'https://www.googleapis.com/drive/v3/files/' . rawurlencode( $file_id ) . '?alt=media&supportsAllDrives=true', array(), null, true );
	}

	/**
	 * Moves a file to the drive's trash (recoverable). A Content manager can do this; permanently
	 * deleting in a shared drive needs the Manager role, and Google reports that as "File not found".
	 */
	public static function trash( $file_id ) {
		$r = self::call(
			'PATCH',
			'https://www.googleapis.com/drive/v3/files/' . rawurlencode( $file_id ) . '?supportsAllDrives=true&fields=id,trashed',
			array( 'Content-Type' => 'application/json' ),
			wp_json_encode( array( 'trashed' => true ) )
		);
		return is_wp_error( $r ) ? $r : true;
	}

	/* ------------------------------------------------------------------ *
	 * Settings > Google Drive > Test
	 * ------------------------------------------------------------------ */

	/** Runs the connection test: key, sign-in, shared drive, upload, read back, delete. Returns a list of steps. */
	public static function run_test() {
		$steps = array();
		$add   = function ( $ok, $text ) use ( &$steps ) {
			$steps[] = array( 'ok' => (bool) $ok, 'text' => $text );
			return (bool) $ok;
		};

		$st = self::status();
		if ( ! $add( $st['ok'], $st['ok'] ? 'Key file found (' . $st['file'] . ') for ' . $st['email'] . '.' : ( $st['path'] ? 'The key file could not be read as a Google service account key.' : 'The key file was not found. Put it in a "private" folder next to public_html, or set AE_OQ_GDRIVE_KEY in wp-config.php.' ) ) ) {
			return $steps;
		}

		delete_transient( self::TOKEN ); // test with a fresh sign-in
		$tok = self::token();
		if ( ! $add( ! is_wp_error( $tok ), is_wp_error( $tok ) ? $tok->get_error_message() : 'Signed in to Google.' ) ) {
			return $steps;
		}

		$d = self::drive_info();
		if ( ! $add( ! is_wp_error( $d ), is_wp_error( $d ) ? 'Could not open the shared drive: ' . $d->get_error_message() . ' (Is ' . $st['email'] . ' a member of the drive?)' : 'Shared drive found: ' . ( $d['name'] ?? '' ) . '.' ) ) {
			return $steps;
		}

		$sample = 'A&E Trophy connection test ' . gmdate( 'c' );
		$up     = self::upload( 'ae-connection-test.txt', 'text/plain', $sample );
		if ( ! $add( ! is_wp_error( $up ) && ! empty( $up['id'] ), is_wp_error( $up ) ? 'Could not add a file to the drive: ' . $up->get_error_message() . ' (The service account needs to be a Content manager.)' : 'Added a test file to the drive.' ) ) {
			return $steps;
		}

		$back = self::download( $up['id'] );
		$add( ! is_wp_error( $back ) && $back === $sample, is_wp_error( $back ) ? 'Could not read the test file back: ' . $back->get_error_message() : ( $back === $sample ? 'Read the test file back correctly.' : 'The test file came back different from what was uploaded.' ) );

		$del = self::trash( $up['id'] );
		$add( ! is_wp_error( $del ), is_wp_error( $del ) ? 'Could not move the test file to the trash: ' . $del->get_error_message() . ' (Remove "ae-connection-test.txt" from the drive by hand.)' : 'Moved the test file to the trash.' );
		return $steps;
	}

	public static function ajax_test() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
		}
		$steps = self::run_test();
		$ok    = $steps && ! in_array( false, wp_list_pluck( $steps, 'ok' ), true ) && count( $steps ) >= 6;
		wp_send_json_success( array( 'ok' => $ok, 'steps' => $steps ) );
	}
}
