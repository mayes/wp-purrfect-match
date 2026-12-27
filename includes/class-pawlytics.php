<?php
/**
 * The Pawlytics connection: the API key and "Test connection" (ADR 0008,
 * ADR 0010).
 *
 * Pawlytics needs a secret per-organization key and refuses browsers, so it
 * is only ever called from the server. The key is entered in a password box
 * that never prints it back, can be set instead as a wp-config constant, and
 * is never sent to the browser, the REST API, a cache, an export, an error
 * message or a log. It is sent only to api.pawlytics.com, never following a
 * redirect.
 *
 * @package PurrfectMatch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pawlytics key handling and connection test.
 */
class Purrfect_Match_Pawlytics {

	/** The API's address. The key is only ever sent here. */
	const BASE = 'https://api.pawlytics.com/rest';

	/** Pets asked for at a time, and how many pages of one status are read at most (20,000 Pets). */
	const PAGE_SIZE = 100;
	const MAX_PAGES = 200;

	/** The wp-config constant that overrides the saved key. */
	const KEY_CONSTANT = 'PURRFECT_MATCH_PAWLYTICS_KEY';

	/** The admin-post.php action (and nonce action) for Test connection. */
	const TEST_ACTION = 'pm_pawlytics_test';

	/** Prefix of the per-user transient that carries a test result to the next settings page view. */
	const RESULT_TRANSIENT = 'pm_pawlytics_test_';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_post_' . self::TEST_ACTION, array( $this, 'handle' ) );
	}

	/**
	 * The key in effect: the wp-config constant, else the saved one.
	 *
	 * @return string '' when none.
	 */
	public static function key() {
		if ( '' !== self::constant_key() ) {
			return self::constant_key();
		}
		$options = Purrfect_Match_Settings::get_options();
		return isset( $options['pawlytics_key'] ) && is_string( $options['pawlytics_key'] ) ? $options['pawlytics_key'] : '';
	}

	/**
	 * Where the key in effect comes from.
	 *
	 * @return string 'constant', 'option' or ''.
	 */
	public static function key_source() {
		if ( '' !== self::constant_key() ) {
			return 'constant';
		}
		return '' !== self::key() ? 'option' : '';
	}

	/**
	 * The key set in wp-config.php, or ''.
	 *
	 * @return string
	 */
	protected static function constant_key() {
		return defined( self::KEY_CONSTANT ) && is_string( constant( self::KEY_CONSTANT ) ) ? constant( self::KEY_CONSTANT ) : '';
	}

	/**
	 * The last four characters of a key (of a long enough one), to recognise
	 * it by; nothing for a short key.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	protected static function last_four( $key ) {
		return strlen( $key ) >= 8 ? substr( $key, -4 ) : '';
	}

	/**
	 * One GET to the Pawlytics API. The only place the key leaves the site:
	 * sent as a Bearer token to BASE only, never following a redirect, with a
	 * short timeout. The result carries a code and the decoded answer, never
	 * the raw body or the transport error (which can contain the key).
	 *
	 * @param string $path  Path under BASE, e.g. '/organization'.
	 * @param array  $query Query parameters.
	 * @return array { code: string, data: array|null, retry_after: int } code is 'ok', 'no_key',
	 *               'rejected', 'forbidden', 'not_found', 'rate_limited', 'unreachable' or 'unexpected'.
	 */
	public static function request( $path, array $query = array() ) {
		$result = array(
			'code'        => 'unreachable',
			'data'        => null,
			'retry_after' => 0,
		);
		$key    = self::key();
		if ( '' === $key ) {
			$result['code'] = 'no_key';
			return $result;
		}
		$response = wp_remote_get(
			self::BASE . $path . ( $query ? '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) : '' ),
			array(
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array(
					'Authorization' => 'Bearer ' . $key,
					'Accept'        => 'application/json',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $result;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 401 === $status ) {
			$result['code'] = 'rejected';
		} elseif ( 403 === $status ) {
			$result['code'] = 'forbidden';
		} elseif ( 404 === $status ) {
			$result['code'] = 'not_found';
		} elseif ( 429 === $status ) {
			$result['code']        = 'rate_limited';
			$header                = trim( (string) wp_remote_retrieve_header( $response, 'retry-after' ) );
			// Seconds, or an HTTP date.
			$result['retry_after'] = ctype_digit( $header ) ? (int) $header : max( 0, (int) strtotime( $header ) - time() );
		} elseif ( 200 === $status ) {
			$data = json_decode( wp_remote_retrieve_body( $response ), true );
			if ( is_array( $data ) ) {
				$result['code'] = 'ok';
				$result['data'] = $data;
			} else {
				$result['code'] = 'unexpected';
			}
		}
		return $result;
	}

	/**
	 * Read every Pet with these statuses, page by page. The only place that
	 * knows how Pawlytics pages its lists.
	 *
	 * @param string[] $statuses Pawlytics statuses.
	 * @param callable $each     Given each raw record. Keep only allow-listed fields (ADR 0008).
	 * @return array { code: 'ok' only when every page was read, retry_after: int }
	 */
	public static function each_pet( array $statuses, $each ) {
		foreach ( $statuses as $status ) {
			$cursor = '';
			$seen   = array();
			do {
				$query = array( 'status' => $status, 'limit' => self::PAGE_SIZE );
				if ( '' !== $cursor ) {
					$query['cursor'] = $cursor;
				}
				$response = self::request( '/pets', $query );
				if ( 'ok' !== $response['code'] ) {
					return array( 'code' => $response['code'], 'retry_after' => (int) $response['retry_after'] );
				}
				$data = $response['data'];
				if ( ! isset( $data['data'] ) || ! is_array( $data['data'] ) ) {
					return array( 'code' => 'unexpected', 'retry_after' => 0 );
				}
				foreach ( $data['data'] as $record ) {
					call_user_func( $each, $record );
				}
				$more = ! empty( $data['has_more'] );
				if ( $more ) {
					$cursor = isset( $data['next_cursor'] ) && is_string( $data['next_cursor'] ) ? $data['next_cursor'] : '';
					// No way on, going round in circles, or never ending: not a complete read.
					if ( '' === $cursor || isset( $seen[ $cursor ] ) || count( $seen ) + 1 >= self::MAX_PAGES ) {
						return array( 'code' => 'unexpected', 'retry_after' => 0 );
					}
					$seen[ $cursor ] = true;
				}
			} while ( $more );
		}
		return array( 'code' => 'ok', 'retry_after' => 0 );
	}

	/**
	 * The fixed sentence for a request code: never the key, the response or
	 * the transport error.
	 *
	 * @param string $code Result code.
	 * @return string
	 */
	public static function message_for( $code ) {
		switch ( $code ) {
			case 'no_key':
				return __( 'Add your Pawlytics API key first, save, then try again.', 'purrfect-match' );
			case 'rejected':
				return __( 'Pawlytics didn\'t accept this key. Check it was copied in full.', 'purrfect-match' );
			case 'forbidden':
				return __( 'Pawlytics says API access isn\'t available for this key. Ask Pawlytics to turn it on for your organization.', 'purrfect-match' );
			case 'rate_limited':
				return __( 'Pawlytics is busy right now. Try again in a minute.', 'purrfect-match' );
			case 'unexpected':
				return __( 'Pawlytics answered, but not in the shape expected. Try again later.', 'purrfect-match' );
			default:
				return __( 'Couldn\'t reach Pawlytics. Check the site can make outgoing requests, then try again.', 'purrfect-match' );
		}
	}

	/**
	 * Ask Pawlytics for the organization behind the key. One request, to
	 * /organization only.
	 *
	 * @return array { ok: bool, code: string, message: string, name?: string, retry_after?: int }
	 */
	public static function test_connection() {
		$response = self::request( '/organization' );
		if ( 'ok' !== $response['code'] ) {
			$result = self::failure( $response['code'], self::message_for( $response['code'] ) );
			if ( 'rate_limited' === $response['code'] ) {
				$result['retry_after'] = $response['retry_after'];
			}
			return $result;
		}
		$data = $response['data'];
		$name = '';
		if ( isset( $data['name'] ) && is_string( $data['name'] ) ) {
			$name = $data['name'];
		} elseif ( isset( $data['organization']['name'] ) && is_string( $data['organization']['name'] ) ) {
			$name = $data['organization']['name'];
		}
		$name = Purrfect_Match_REST::clean_text( $name, 200 );
		if ( '' === $name ) {
			return self::failure( 'unexpected', self::message_for( 'unexpected' ) );
		}
		return array(
			'ok'      => true,
			'code'    => 'ok',
			/* translators: %s: organization name from Pawlytics. */
			'message' => sprintf( __( 'Connected to %s.', 'purrfect-match' ), $name ),
			'name'    => $name,
		);
	}

	/**
	 * A failed test result.
	 *
	 * @param string $code    Result code.
	 * @param string $message Fixed sentence.
	 * @return array
	 */
	protected static function failure( $code, $message ) {
		return array(
			'ok'      => false,
			'code'    => $code,
			'message' => $message,
		);
	}

	/**
	 * Check a Test connection request (capability, then nonce) and run it.
	 *
	 * @param array $get Request fields (the query string).
	 * @return array|WP_Error
	 */
	public static function test_request( array $get ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'pm_forbidden', __( 'You can\'t test the Pawlytics connection.', 'purrfect-match' ), array( 'status' => 403 ) );
		}
		$nonce = isset( $get['_wpnonce'] ) && is_scalar( $get['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $get['_wpnonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::TEST_ACTION ) ) {
			return new WP_Error( 'pm_bad_nonce', __( 'This link has expired. Go back and try again.', 'purrfect-match' ), array( 'status' => 403 ) );
		}
		return self::test_connection();
	}

	/**
	 * The admin-post.php handler: run the test, keep the result for this
	 * user's next settings page view, and go back there.
	 *
	 * @return void
	 */
	public function handle() {
		$result = self::test_request( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- checked in test_request().
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => (int) $result->data['status'] ) );
		}
		set_transient( self::RESULT_TRANSIENT . get_current_user_id(), $result, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( array( 'page' => Purrfect_Match_Settings::PAGE ), admin_url( 'options-general.php' ) ) . '#pm_section_listing' );
		exit;
	}

	/**
	 * Print the key field: a password box that never shows the key, what's
	 * saved (last four characters), Remove, and Test connection with the
	 * last result. With the wp-config constant set it's a note instead.
	 *
	 * @param string $id          Input id.
	 * @param string $name        Input name.
	 * @param string $describedby Prepared aria-describedby attribute ('' for none).
	 * @return void
	 */
	public static function render_key_field( $id, $name, $describedby ) {
		$source = self::key_source();
		$tail   = self::last_four( self::key() );
		$saved  = '••••' . $tail;

		if ( 'constant' === $source ) {
			/* translators: 1: the wp-config constant's name, 2: the last characters of the key, e.g. ••••1234. */
			$note = sprintf( __( 'The key is set in wp-config.php (%1$s) and ends %2$s. Remove it there to enter a key here.', 'purrfect-match' ), self::KEY_CONSTANT, $saved );
			echo '<p>' . esc_html( $note ) . '</p>';
		} else {
			printf(
				'<input type="password" id="%1$s" name="%2$s" value="" class="regular-text" autocomplete="new-password" spellcheck="false" placeholder="%3$s"%4$s />',
				esc_attr( $id ),
				esc_attr( $name ),
				/* translators: %s: the last characters of the saved key, e.g. ••••1234. */
				esc_attr( 'option' === $source ? sprintf( __( 'Saved: %s. Type to replace.', 'purrfect-match' ), $saved ) : __( 'Paste your Pawlytics API key', 'purrfect-match' ) ),
				$describedby // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute is assembled from an escaped internal ID.
			);
			if ( 'option' === $source ) {
				echo '<p><label><input type="checkbox" name="' . esc_attr( (string) preg_replace( '/\]$/', '_clear]', $name ) ) . '" value="1"> ' . esc_html__( 'Remove the saved key', 'purrfect-match' ) . '</label></p>';
			}
		}

		if ( '' !== $source ) {
			$url = wp_nonce_url( add_query_arg( array( 'action' => self::TEST_ACTION ), admin_url( 'admin-post.php' ) ), self::TEST_ACTION );
			echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Test connection', 'purrfect-match' ) . '</a> ';
			echo '<span class="description">' . esc_html__( 'Tests the saved key; save your changes first.', 'purrfect-match' ) . '</span></p>';
		}

		if ( '' !== $source && Purrfect_Match_Pawlytics_Sync::source_is_pawlytics() ) {
			Purrfect_Match_Pawlytics_Sync::render_sync_controls();
		}

		$kept = get_transient( self::RESULT_TRANSIENT . get_current_user_id() );
		if ( is_array( $kept ) && isset( $kept['message'] ) ) {
			delete_transient( self::RESULT_TRANSIENT . get_current_user_id() );
			echo '<p class="pm-pawlytics-result' . ( ! empty( $kept['ok'] ) ? ' is-ok' : ' is-error' ) . '" role="status"><strong>' . esc_html( (string) $kept['message'] ) . '</strong></p>';
		}
	}
}
