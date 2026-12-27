<?php
/**
 * Shared WordPress stand-ins for the PHP verifiers in tools/.
 *
 * Minimal, deterministic versions of the WordPress functions the plugin calls,
 * so a verifier can drive the plugin's real classes without loading WordPress.
 * Verifiers assert what the plugin decides, never what these stand-ins do.
 *
 * State a verifier may set or read:
 *   $GLOBALS['pm_wp']['options'][ name ] = value   (get_option)
 *   $GLOBALS['pm_wp']['caps']            = array()  (current_user_can)
 *   $GLOBALS['pm_wp']['routes']          REST routes registered (register_rest_route)
 *   $GLOBALS['pm_wp']['post_types']      post types registered (register_post_type)
 *   $GLOBALS['pm_wp']['posts']           posts inserted (wp_insert_post)
 *   $GLOBALS['pm_wp']['kses']            true: post titles and content are filtered as wp_filter_kses does for a user
 *                                        without unfiltered_html (tags stripped, a bare & saved as &amp;)
 *   $GLOBALS['pm_wp']['insert_fails']    true: wp_insert_post returns a WP_Error
 *   $GLOBALS['pm_wp']['meta_fails']      true: wp_insert_post saves the post but not its meta_input
 *   $GLOBALS['pm_wp']['transients']      transients (get/set/delete_transient), and their lifetimes in ['transient_expiry']
 *   $GLOBALS['pm_wp']['meta'][ id ][ key ] list of values (get/add/update_post_meta)
 *   $GLOBALS['pm_wp']['meta_boxes']      meta boxes added, and removed ones as 'removed:<id>'
 *   $GLOBALS['pm_wp']['user']            current user: array( 'id' => int, 'name' => string )
 *   $GLOBALS['pm_wp']['roles'][ role ]   capabilities added to a role (get_role()->add_cap)
 *   $GLOBALS['pm_wp']['actions']         actions fired: list of array( hook, args )
 *   $GLOBALS['pm_wp']['http']            callable( $url, $args ): array|WP_Error that wp_remote_get answers with;
 *                                        responses are array( 'code' => int, 'body' => string, 'headers' => array )
 *   $GLOBALS['pm_wp']['http_calls']      every wp_remote_get made: list of array( url, args )
 *   $GLOBALS['pm_wp']['settings_errors'] add_settings_error calls: list of array( setting, code, message )
 *   $GLOBALS['pm_wp']['redirects']       wp_safe_redirect targets; the stand-in then throws RuntimeException( 'redirect' )
 *   $GLOBALS['pm_wp']['meta_primed']     update_meta_cache calls: list of array( type, ids )
 *   $GLOBALS['pm_wp']['hooks'][ hook ]   callbacks added (add_action/add_filter): array( callback, accepted_args );
 *                                        do_action runs them, as WordPress does
 *   $GLOBALS['pm_wp']['mail']            emails sent: list of array( to, subject, message, headers )
 *   $GLOBALS['pm_wp']['cron']            scheduled events: hook => list of array( time, recurrence ) (duplicates kept, as in WordPress);
 *                                        a single event has recurrence 'single'
 *   $GLOBALS['pm_wp']['shortcodes']      add_shortcode calls: tag => callback
 *   $GLOBALS['pm_wp']['is_admin']        true: is_admin() answers true
 *   $GLOBALS['pm_wp']['screen']          admin screen id for get_current_screen() ('' for none)
 *   $GLOBALS['pm_wp']['query']           the request: array( 'singular' => post type|'', 'id' => int, 'loop' => bool ) for is_singular/get_the_ID
 *   $GLOBALS['pm_wp']['styles']          stylesheets enqueued: list of handles
 *   $GLOBALS['pm_wp']['policy']          privacy-policy text added: plugin name => text
 *   $GLOBALS['pm_wp']['deactivate']      what the plugin does when it is turned off (register_deactivation_hook)
 *   $GLOBALS['wpdb']                     PM_WP_Options_Table: the lock's statements, on ['options']
 *   $GLOBALS['pm_wp']['posts_primed']    _prime_post_caches calls: list of array( ids, terms, meta )
 *   get_posts() understands post_type, post_status ('any' leaves out trash and
 *   auto-draft, as WordPress does; or a list), fields ids, posts_per_page, paged,
 *   has_password, orderby as array( 'title' or a clause name => 'ASC'|'DESC' ),
 *   and a meta_query of array( key, value, compare '=', 'IN' or 'EXISTS' ) clauses (AND).
 *   $GLOBALS['pm_wp']['delete_fails']    true: wp_delete_post refuses (returns false)
 *   $GLOBALS['pm_wp']['mail_fails']      list of recipients wp_mail fails for ('*': every one; 'throw': it throws)
 * Nonces: wp_nonce_field( $action ) prints "nonce:<action>", the only value
 * wp_verify_nonce( $value, $action ) accepts for that action.
 *
 * No verifier defines a WordPress function itself.
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

$GLOBALS['pm_wp'] = array(
	'options'      => array(),
	'caps'         => array(),
	'routes'       => array(),
	'post_types'   => array(),
	'posts'        => array(),
	'insert_fails' => false,
	'meta_fails'   => false,
	'transients'   => array(),
	'meta'         => array(),
	'meta_boxes'   => array(),
	'user'         => array( 'id' => 0, 'name' => '' ),
	'roles'        => array( 'administrator' => array() ),
	'actions'      => array(),
	'hooks'        => array(),
	'styles'       => array(),
	'http'         => null,
	'http_calls'   => array(),
	'redirects'    => array(),
	'settings_errors' => array(),
	'mail'         => array(),
	'mail_fails'   => array(),
	'cron'         => array(),
	'delete_fails' => false,
	'policy'       => array(),
);

if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		public $data;
		public $status;
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}
		public $headers = array();
		public function header( $name, $value ) {
			$this->headers[ $name ] = $value;
		}
	}
}
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;
		public function __construct( $code = '', $message = '', $data = array() ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}
	}
}
if ( ! class_exists( 'PM_WP_Request' ) ) {
	/** A REST request carrying JSON-style params. */
	class PM_WP_Request {
		private $params;
		public function __construct( array $params = array() ) {
			$this->params = $params;
		}
		public function get_param( $key ) {
			return array_key_exists( $key, $this->params ) ? $this->params[ $key ] : null;
		}
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}
if ( ! function_exists( 'register_rest_route' ) ) {
	function register_rest_route( $namespace, $route, $args ) {
		$GLOBALS['pm_wp']['routes'][ $namespace . $route ] = $args;
	}
}
if ( ! function_exists( 'register_post_type' ) ) {
	function register_post_type( $type, $args ) {
		$GLOBALS['pm_wp']['post_types'][ $type ] = $args;
	}
}
if ( ! function_exists( 'pm_wp_kses_fields' ) ) {
	/** What kses does to a post's title and content when it is on (see the header). */
	function pm_wp_kses_fields( array $postarr ) {
		if ( empty( $GLOBALS['pm_wp']['kses'] ) ) {
			return $postarr;
		}
		foreach ( array( 'post_title', 'post_content' ) as $field ) {
			if ( isset( $postarr[ $field ] ) ) {
				$value              = preg_replace( '/<[^>]*>?/', '', (string) $postarr[ $field ] );
				$postarr[ $field ] = preg_replace( '/&(?![A-Za-z][A-Za-z0-9]*;|#[0-9]+;|#x[0-9A-Fa-f]+;)/', '&amp;', $value );
			}
		}
		return $postarr;
	}
}
if ( ! function_exists( 'wp_insert_post' ) ) {
	function wp_insert_post( $postarr, $wp_error = false ) {
		if ( isset( $GLOBALS['pm_wp']['on_insert'] ) ) {
			call_user_func( $GLOBALS['pm_wp']['on_insert'] ); // What another request sees meanwhile.
		}
		if ( $GLOBALS['pm_wp']['insert_fails'] ) {
			return $wp_error ? new WP_Error( 'db_insert_error', 'Could not insert post into the database.' ) : 0;
		}
		$id = $GLOBALS['pm_wp']['posts'] ? max( array_keys( $GLOBALS['pm_wp']['posts'] ) ) + 1 : 1;
		if ( $GLOBALS['pm_wp']['meta_fails'] ) {
			$postarr['meta_input'] = array();
		}
		// As core does: the post fields are unslashed on the way in, and each meta value
		// is unslashed again by update_post_meta (so callers must wp_slash() both).
		$meta                             = isset( $postarr['meta_input'] ) ? $postarr['meta_input'] : array();
		unset( $postarr['meta_input'] );
		$postarr                          = pm_wp_kses_fields( wp_unslash( $postarr ) );
		$postarr['meta_input']            = $meta;
		$GLOBALS['pm_wp']['posts'][ $id ] = $postarr;
		$GLOBALS['pm_wp']['meta'][ $id ]  = array();
		foreach ( $meta as $key => $value ) {
			$GLOBALS['pm_wp']['meta'][ $id ][ $key ] = array( wp_unslash( $value ) );
		}
		return $id;
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key, $single = false ) {
		$values = isset( $GLOBALS['pm_wp']['meta'][ $id ][ $key ] ) ? $GLOBALS['pm_wp']['meta'][ $id ][ $key ] : array();
		return $single ? ( $values ? $values[0] : '' ) : $values;
	}
}
if ( ! function_exists( 'add_post_meta' ) ) {
	function add_post_meta( $id, $key, $value ) {
		$GLOBALS['pm_wp']['meta'][ $id ][ $key ][] = wp_unslash( $value ); // As core: callers wp_slash().
		return true;
	}
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $id, $key, $value ) {
		$GLOBALS['pm_wp']['meta'][ $id ][ $key ] = array( wp_unslash( $value ) ); // As core: callers wp_slash().
		return true;
	}
}
if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $id, $key ) {
		unset( $GLOBALS['pm_wp']['meta'][ $id ][ $key ] );
		return true;
	}
}
if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $postarr ) {
		$id = (int) $postarr['ID'];
		unset( $postarr['ID'] );
		if ( ! isset( $GLOBALS['pm_wp']['posts'][ $id ] ) ) {
			return 0;
		}
		$GLOBALS['pm_wp']['posts'][ $id ] = array_merge( $GLOBALS['pm_wp']['posts'][ $id ], pm_wp_kses_fields( wp_unslash( $postarr ) ) ); // As core: callers wp_slash().
		return $id;
	}
}
if ( ! function_exists( 'wp_delete_post' ) ) {
	function wp_delete_post( $id ) {
		if ( $GLOBALS['pm_wp']['delete_fails'] ) {
			return false;
		}
		do_action( 'before_delete_post', $id );
		unset( $GLOBALS['pm_wp']['posts'][ $id ], $GLOBALS['pm_wp']['meta'][ $id ] );
		return true;
	}
}
if ( ! function_exists( 'add_meta_box' ) ) {
	function add_meta_box( $id, $title, $callback ) {
		$GLOBALS['pm_wp']['meta_boxes'][ $id ] = array( 'title' => $title, 'callback' => $callback );
	}
}
if ( ! function_exists( 'remove_meta_box' ) ) {
	function remove_meta_box( $id ) {
		$GLOBALS['pm_wp']['meta_boxes'][ 'removed:' . $id ] = true;
	}
}
if ( ! function_exists( 'add_settings_error' ) ) {
	function add_settings_error( $setting, $code, $message ) {
		$GLOBALS['pm_wp']['settings_errors'][] = array( $setting, $code, $message );
	}
}
if ( ! function_exists( 'wp_remote_get' ) ) {
	function wp_remote_get( $url, $args = array() ) {
		$GLOBALS['pm_wp']['http_calls'][] = array( $url, $args );
		$handler                          = $GLOBALS['pm_wp']['http'];
		return $handler ? call_user_func( $handler, $url, $args ) : new WP_Error( 'http_request_failed', 'No HTTP stand-in set.' );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $response ) {
		return is_array( $response ) && isset( $response['code'] ) ? (int) $response['code'] : '';
	}
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $response ) {
		return is_array( $response ) && isset( $response['body'] ) ? (string) $response['body'] : '';
	}
}
if ( ! function_exists( 'wp_remote_retrieve_header' ) ) {
	function wp_remote_retrieve_header( $response, $header ) {
		$headers = is_array( $response ) && isset( $response['headers'] ) ? array_change_key_case( $response['headers'] ) : array();
		return isset( $headers[ strtolower( $header ) ] ) ? $headers[ strtolower( $header ) ] : '';
	}
}
if ( ! function_exists( 'wp_safe_redirect' ) ) {
	function wp_safe_redirect( $location ) {
		$GLOBALS['pm_wp']['redirects'][] = $location;
		throw new RuntimeException( 'redirect' );
	}
}
if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $name ) {
		unset( $GLOBALS['pm_wp']['transients'][ $name ] );
		return true;
	}
}
if ( ! function_exists( 'update_meta_cache' ) ) {
	function update_meta_cache( $type, $ids ) {
		$GLOBALS['pm_wp']['meta_primed'][] = array( $type, $ids );
		return true;
	}
}
if ( ! function_exists( '_prime_post_caches' ) ) {
	function _prime_post_caches( $ids, $terms = true, $meta = true ) {
		$GLOBALS['pm_wp']['posts_primed'][] = array( $ids, $terms, $meta );
	}
}
if ( ! function_exists( 'wp_nonce_url' ) ) {
	function wp_nonce_url( $url, $action ) {
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . '_wpnonce=' . rawurlencode( 'nonce:' . $action );
	}
}
if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( $message = '', $title = '', $args = array() ) {
		throw new RuntimeException( (string) $message );
	}
}
if ( ! function_exists( 'nocache_headers' ) ) {
	function nocache_headers() {}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action, $name ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( 'nonce:' . $action ) . '">';
	}
}
if ( ! function_exists( 'wp_verify_nonce' ) ) {
	function wp_verify_nonce( $nonce, $action ) {
		return 'nonce:' . $action === $nonce ? 1 : false;
	}
}
if ( ! class_exists( 'PM_WP_Role' ) ) {
	class PM_WP_Role {
		private $name;
		public function __construct( $name ) {
			$this->name = $name;
		}
		public function add_cap( $cap ) {
			$GLOBALS['pm_wp']['roles'][ $this->name ][] = $cap;
		}
	}
}
if ( ! function_exists( 'get_role' ) ) {
	function get_role( $name ) {
		return array_key_exists( $name, $GLOBALS['pm_wp']['roles'] ) ? new PM_WP_Role( $name ) : null;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value ) {
		$GLOBALS['pm_wp']['options'][ $name ] = $value;
		return true;
	}
}
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, $subject, $message, $headers = array() ) {
		$GLOBALS['pm_wp']['mail'][] = array(
			'to'      => $to,
			'subject' => $subject,
			'message' => $message,
			'headers' => $headers,
		);
		$fails = $GLOBALS['pm_wp']['mail_fails'];
		if ( in_array( 'throw', $fails, true ) ) {
			throw new RuntimeException( 'mailer down' );
		}
		return ! ( in_array( '*', $fails, true ) || array_intersect( (array) $to, $fails ) );
	}
}
if ( ! function_exists( 'wp_specialchars_decode' ) ) {
	function wp_specialchars_decode( $text ) {
		return htmlspecialchars_decode( (string) $text, ENT_QUOTES );
	}
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( $show = '' ) {
		return 'name' === $show ? 'Example Rescue' : '';
	}
}
if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $email ) {
		return preg_replace( '/[^a-z0-9+_.@-]/i', '', (string) $email );
	}
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args ) {
		$ids = array();
		foreach ( $GLOBALS['pm_wp']['posts'] as $id => $post ) {
			if ( isset( $args['post_type'] ) && $post['post_type'] !== $args['post_type'] ) {
				continue;
			}
			$status = isset( $post['post_status'] ) ? $post['post_status'] : 'publish';
			$wanted = isset( $args['post_status'] ) ? $args['post_status'] : 'publish';
			if ( 'any' === $wanted ? in_array( $status, array( 'trash', 'auto-draft' ), true ) : ! in_array( $status, (array) $wanted, true ) ) {
				continue;
			}
			if ( isset( $args['has_password'] ) && ! empty( $post['post_password'] ) !== $args['has_password'] ) {
				continue;
			}
			$match = true;
			foreach ( isset( $args['meta_query'] ) ? $args['meta_query'] : array() as $clause ) {
				if ( ! is_array( $clause ) ) {
					continue;
				}
				$values  = get_post_meta( $id, $clause['key'] );
				$compare = isset( $clause['compare'] ) ? $clause['compare'] : '=';
				if ( 'EXISTS' === $compare ) {
					if ( ! $values ) {
						$match = false;
					}
					continue;
				}
				$wanted  = 'IN' === $compare ? (array) $clause['value'] : array( $clause['value'] );
				if ( ! array_intersect( array_map( 'strval', $values ), array_map( 'strval', $wanted ) ) ) {
					$match = false;
				}
			}
			if ( $match ) {
				$ids[] = $id;
			}
		}
		if ( isset( $args['orderby'] ) && is_array( $args['orderby'] ) ) {
			// By title, or by a named meta_query clause.
			usort(
				$ids,
				function ( $a, $b ) use ( $args ) {
					foreach ( $args['orderby'] as $by => $order ) {
						list( $x, $y ) = array_map(
							function ( $id ) use ( $args, $by ) {
								return 'title' === $by ? $GLOBALS['pm_wp']['posts'][ $id ]['post_title'] : (string) get_post_meta( $id, $args['meta_query'][ $by ]['key'], true );
							},
							array( $a, $b )
						);
						if ( $x !== $y ) {
							return 'DESC' === $order ? strcmp( $y, $x ) : strcmp( $x, $y );
						}
					}
					return 0;
				}
			);
		}
		$per  = isset( $args['posts_per_page'] ) ? (int) $args['posts_per_page'] : 5;
		$page = isset( $args['paged'] ) ? max( 1, (int) $args['paged'] ) : 1;
		return $per > 0 ? array_slice( $ids, ( $page - 1 ) * $per, $per ) : $ids;
	}
}
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) {
		if ( ! isset( $GLOBALS['pm_wp']['posts'][ $id ] ) ) {
			return null;
		}
		$post = $GLOBALS['pm_wp']['posts'][ $id ];
		return (object) array(
			'ID'            => $id,
			'post_type'     => $post['post_type'],
			'post_title'    => isset( $post['post_title'] ) ? $post['post_title'] : '',
			'post_content'  => isset( $post['post_content'] ) ? $post['post_content'] : '',
			'post_status'   => isset( $post['post_status'] ) ? $post['post_status'] : 'publish',
			'post_name'     => isset( $post['post_name'] ) ? $post['post_name'] : '',
			'post_excerpt'  => isset( $post['post_excerpt'] ) ? $post['post_excerpt'] : '',
			'post_password' => isset( $post['post_password'] ) ? $post['post_password'] : '',
			'post_date_gmt' => isset( $post['post_date_gmt'] ) ? $post['post_date_gmt'] : gmdate( 'Y-m-d H:i:s' ),
		);
	}
}
if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( $id ) {
		return isset( $GLOBALS['pm_wp']['posts'][ $id ] ) ? $GLOBALS['pm_wp']['posts'][ $id ]['post_type'] : false;
	}
}
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook ) {
		return ! empty( $GLOBALS['pm_wp']['cron'][ $hook ] ) ? $GLOBALS['pm_wp']['cron'][ $hook ][0][0] : false;
	}
}
if ( ! function_exists( 'wp_schedule_event' ) ) {
	function wp_schedule_event( $time, $recurrence, $hook ) {
		$GLOBALS['pm_wp']['cron'][ $hook ][] = array( $time, $recurrence );
		return true;
	}
}
if ( ! function_exists( 'wp_schedule_single_event' ) ) {
	function wp_schedule_single_event( $time, $hook ) {
		$GLOBALS['pm_wp']['cron'][ $hook ][] = array( $time, 'single' );
		return true;
	}
}
if ( ! function_exists( 'add_option' ) ) {
	function add_option( $name, $value = '', $deprecated = '', $autoload = 'yes' ) {
		if ( array_key_exists( $name, $GLOBALS['pm_wp']['options'] ) ) {
			return false; // As core: add_option never overwrites.
		}
		$GLOBALS['pm_wp']['options'][ $name ] = $value;
		return true;
	}
}
if ( ! function_exists( 'post_password_required' ) ) {
	// $GLOBALS['pm_wp']['password_given'] true: the visitor has entered it.
	function post_password_required( $post = null ) {
		$post = is_object( $post ) ? $post : get_post( $post );
		return $post && ! empty( $post->post_password ) && empty( $GLOBALS['pm_wp']['password_given'] );
	}
}
/**
 * The options table, for the few statements the plugin sends it directly.
 * Set $on_read to run something between reading a lock and taking it over.
 */
class PM_WP_Options_Table {
	public $options = 'wp_options';
	public $on_read = null;
	public function prepare( $query, ...$args ) {
		return array( $query, $args );
	}
	public function get_var( $prepared ) {
		$name  = $prepared[1][0];
		$value = isset( $GLOBALS['pm_wp']['options'][ $name ] ) ? (string) $GLOBALS['pm_wp']['options'][ $name ] : null;
		if ( $this->on_read ) {
			call_user_func( $this->on_read );
		}
		return $value;
	}
	public function query( $prepared ) {
		list( $sql, $args ) = $prepared;
		$rows = &$GLOBALS['pm_wp']['options'];
		if ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) {
			if ( array_key_exists( $args[0], $rows ) ) {
				return 0;
			}
			$rows[ $args[0] ] = $args[1];
			return 1;
		}
		$is_update = 0 === strpos( $sql, 'UPDATE' );
		list( $name, $was ) = $is_update ? array( $args[1], $args[2] ) : $args;
		if ( ! array_key_exists( $name, $rows ) || (string) $rows[ $name ] !== $was ) {
			return 0;
		}
		if ( $is_update ) {
			$rows[ $name ] = $args[0];
		} else {
			unset( $rows[ $name ] );
		}
		return 1;
	}
}
$GLOBALS['wpdb'] = new PM_WP_Options_Table();
if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $name ) {
		unset( $GLOBALS['pm_wp']['options'][ $name ] );
		return true;
	}
}
if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	function wp_clear_scheduled_hook( $hook ) {
		unset( $GLOBALS['pm_wp']['cron'][ $hook ] );
		return 1;
	}
}
if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
	function wp_add_privacy_policy_content( $name, $text ) {
		$GLOBALS['pm_wp']['policy'][ $name ] = $text;
	}
}
if ( ! function_exists( 'wp_kses_post' ) ) {
	function wp_kses_post( $html ) {
		return (string) $html;
	}
}
if ( ! function_exists( 'add_settings_field' ) ) {
	// $GLOBALS['pm_wp']['settings_fields']: the ids on the settings screen, in order.
	function add_settings_field( $id ) {
		$GLOBALS['pm_wp']['settings_fields'][] = $id;
	}
	function add_settings_section() {}
	function register_setting() {}
	function sanitize_html_class( $text ) {
		return preg_replace( '/[^A-Za-z0-9_-]/', '', $text );
	}
}
if ( ! function_exists( 'register_deactivation_hook' ) ) {
	function register_deactivation_hook( $file, $callback ) {
		$GLOBALS['pm_wp']['deactivate'] = $callback;
	}
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook ) {
		$args                          = array_slice( func_get_args(), 1 );
		$GLOBALS['pm_wp']['actions'][] = array( $hook, $args );
		// Run what was hooked, with as many arguments as each asked for.
		foreach ( isset( $GLOBALS['pm_wp']['hooks'][ $hook ] ) ? $GLOBALS['pm_wp']['hooks'][ $hook ] : array() as $hooked ) {
			call_user_func_array( $hooked[0], array_slice( $args, 0, $hooked[1] ) );
		}
	}
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return (int) $GLOBALS['pm_wp']['user']['id'];
	}
}
if ( ! function_exists( 'get_the_author_meta' ) ) {
	function get_the_author_meta( $field, $user_id ) {
		return (int) $user_id === (int) $GLOBALS['pm_wp']['user']['id'] ? $GLOBALS['pm_wp']['user']['name'] : '';
	}
}
if ( ! function_exists( 'wp_date' ) ) {
	function wp_date( $format, $timestamp ) {
		return gmdate( $format, (int) $timestamp );
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, $echo = true ) {
		$result = (string) $selected === (string) $current ? ' selected=\'selected\'' : '';
		if ( $echo ) {
			echo $result;
		}
		return $result;
	}
}
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( array $args, $url ) {
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
	}
}
if ( ! function_exists( 'wp_is_post_autosave' ) ) {
	function wp_is_post_autosave() {
		return false;
	}
}
if ( ! function_exists( 'wp_is_post_revision' ) ) {
	function wp_is_post_revision() {
		return false;
	}
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'wp_unslash', $value );
		}
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}
if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title ) {
		return trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( strip_tags( (string) $title ) ) ), '-' );
	}
}
if ( ! function_exists( 'get_current_screen' ) ) {
	function get_current_screen() {
		return ! empty( $GLOBALS['pm_wp']['screen'] ) ? (object) array( 'id' => $GLOBALS['pm_wp']['screen'] ) : null;
	}
}
if ( ! function_exists( 'esc_attr_x' ) ) {
	function esc_attr_x( $text, $context, $domain = 'default' ) {
		unset( $context, $domain );
		return esc_attr( $text );
	}
}
if ( ! function_exists( 'esc_html_x' ) ) {
	function esc_html_x( $text, $context, $domain = 'default' ) {
		unset( $context, $domain );
		return esc_html( $text );
	}
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $number, $decimals = 0 ) {
		return number_format( (float) $number, (int) $decimals );
	}
}
if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $single, $plural, $number, $domain = 'default' ) {
		unset( $domain );
		return 1 === (int) $number ? $single : $plural;
	}
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $id ) {
		$post = isset( $GLOBALS['pm_wp']['posts'][ $id ] ) ? $GLOBALS['pm_wp']['posts'][ $id ] : array();
		return 'https://example.test/pets/' . ( isset( $post['post_name'] ) ? $post['post_name'] : $id ) . '/';
	}
}
if ( ! function_exists( 'wp_dropdown_pages' ) ) {
	// Published pages only, as in WordPress; '' when there are none.
	function wp_dropdown_pages( $args ) {
		$html = '';
		foreach ( isset( $GLOBALS['pm_wp']['posts'] ) ? $GLOBALS['pm_wp']['posts'] : array() as $id => $post ) {
			if ( 'page' === $post['post_type'] && ( ! isset( $post['post_status'] ) || 'publish' === $post['post_status'] ) ) {
				$html .= '<option value="' . (int) $id . '"' . ( (int) $args['selected'] === (int) $id ? ' selected="selected"' : '' ) . '>' . esc_html( $post['post_title'] ) . '</option>';
			}
		}
		if ( '' === $html ) {
			return '';
		}
		return "<select name='" . esc_attr( $args['name'] ) . "' id='" . esc_attr( $args['id'] ) . "'><option value=\"" . esc_attr( $args['option_none_value'] ) . '">' . $args['show_option_none'] . '</option>' . $html . '</select>';
	}
}
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $id ) {
		return isset( $GLOBALS['pm_wp']['posts'][ $id ]['post_title'] ) ? $GLOBALS['pm_wp']['posts'][ $id ]['post_title'] : '';
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text ) ) );
	}
}
if ( ! function_exists( 'is_singular' ) ) {
	function is_singular( $type = '' ) {
		return ! empty( $GLOBALS['pm_wp']['query']['singular'] ) && ( '' === $type || $type === $GLOBALS['pm_wp']['query']['singular'] );
	}
}
if ( ! function_exists( 'in_the_loop' ) ) {
	function in_the_loop() {
		return ! empty( $GLOBALS['pm_wp']['query']['loop'] );
	}
}
if ( ! function_exists( 'is_main_query' ) ) {
	function is_main_query() {
		return true;
	}
}
if ( ! function_exists( 'get_the_ID' ) ) {
	function get_the_ID() {
		return isset( $GLOBALS['pm_wp']['query']['id'] ) ? $GLOBALS['pm_wp']['query']['id'] : 0;
	}
}
if ( ! function_exists( 'human_time_diff' ) ) {
	function human_time_diff( $from, $to = 0 ) {
		$diff = abs( ( $to ? $to : time() ) - $from );
		return $diff < 60 ? '1 min' : floor( $diff / 60 ) . ' mins';
	}
}
if ( ! function_exists( 'flush_rewrite_rules' ) ) {
	function flush_rewrite_rules() {
		$GLOBALS['pm_wp']['rewrite_flushes'] = isset( $GLOBALS['pm_wp']['rewrite_flushes'] ) ? $GLOBALS['pm_wp']['rewrite_flushes'] + 1 : 1;
	}
}
if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( $value ) {
		if ( is_array( $value ) ) {
			return array_map( 'wp_slash', $value );
		}
		return is_string( $value ) ? addslashes( $value ) : $value;
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $name ) {
		return array_key_exists( $name, $GLOBALS['pm_wp']['transients'] ) ? $GLOBALS['pm_wp']['transients'][ $name ] : false;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $name, $value, $expiration = 0 ) {
		$GLOBALS['pm_wp']['transients'][ $name ]       = $value;
		$GLOBALS['pm_wp']['transient_expiry'][ $name ] = $expiration;
		return true;
	}
}
if ( ! function_exists( 'wp_hash' ) ) {
	function wp_hash( $data, $scheme = 'auth' ) {
		return hash_hmac( 'md5', (string) $data, 'test-salt-' . $scheme );
	}
}
if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) {
		return filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? (string) $email : false;
	}
}
if ( ! function_exists( 'wp_check_invalid_utf8' ) ) {
	function wp_check_invalid_utf8( $text ) {
		return preg_match( '//u', (string) $text ) ? (string) $text : '';
	}
}
if ( ! function_exists( '__return_true' ) ) {
	function __return_true() {
		return true;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		// As WordPress: each filter added for the hook gets the value (and as many extra arguments as it accepts).
		foreach ( isset( $GLOBALS['pm_wp']['hooks'][ $hook ] ) ? $GLOBALS['pm_wp']['hooks'][ $hook ] : array() as $filter ) {
			$value = call_user_func_array( $filter[0], array_slice( array_merge( array( $value ), $args ), 0, max( 1, $filter[1] ) ) );
		}
		return $value;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text ) {
		return $text;
	}
}
if ( ! function_exists( '_x' ) ) {
	function _x( $text ) {
		return $text;
	}
}
if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text ) {
		return esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( $text ) {
		return esc_attr( $text );
	}
}
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text ) {
		echo esc_attr( $text );
	}
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}
if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return esc_attr( esc_url_raw( $url ) );
	}
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url ) {
		$url = trim( (string) $url );
		// As core: a safe-protocol allow-list wider than the web (ftp, mailto, tel…), so callers needing web-only must check themselves.
		return ( '' === $url || preg_match( '#^(https?|ftps?)://#i', $url ) || preg_match( '#^(mailto|tel):#i', $url ) ) ? $url : '';
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ) {
		return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) ) );
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $value ) {
		return abs( (int) $value );
	}
}
if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = array() ) {
		return array_merge( $defaults, is_array( $args ) ? $args : array() );
	}
}
if ( ! function_exists( 'shortcode_atts' ) ) {
	function shortcode_atts( $pairs, $atts ) {
		return array_merge( $pairs, array_intersect_key( is_array( $atts ) ? $atts : array(), $pairs ) );
	}
}
if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' ) . '/';
	}
}
if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' );
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $value, $flags = 0 ) {
		return json_encode( $value, $flags );
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return parse_url( $url, $component );
	}
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://site.example.test' . $path;
	}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '' ) {
		return 'https://site.example.test/wp-admin/' . ltrim( $path, '/' );
	}
}
if ( ! function_exists( 'rest_url' ) ) {
	function rest_url( $path = '' ) {
		return 'https://site.example.test/wp-json/' . ltrim( $path, '/' );
	}
}
if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce() {
		return 'test-nonce';
	}
}
if ( ! function_exists( 'get_current_blog_id' ) ) {
	function get_current_blog_id() {
		return 1;
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return array_key_exists( $name, $GLOBALS['pm_wp']['options'] ) ? $GLOBALS['pm_wp']['options'][ $name ] : $default;
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) {
		return in_array( $cap, $GLOBALS['pm_wp']['caps'], true );
	}
}
if ( ! function_exists( 'plugin_dir_path' ) ) {
	function plugin_dir_path( $file ) {
		return dirname( $file ) . '/';
	}
}
if ( ! function_exists( 'plugin_dir_url' ) ) {
	function plugin_dir_url() {
		return 'https://site.example.test/wp-content/plugins/purrfect-match/';
	}
}
if ( ! function_exists( 'plugin_basename' ) ) {
	function plugin_basename( $file ) {
		return basename( dirname( $file ) ) . '/' . basename( $file );
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['pm_wp']['hooks'][ $hook ][] = array( $callback, (int) $accepted_args );
	}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['pm_wp']['hooks'][ $hook ][] = array( $callback, (int) $accepted_args );
	}
}
if ( ! function_exists( 'add_shortcode' ) ) {
	function add_shortcode( $tag = '', $callback = null ) {
		$GLOBALS['pm_wp']['shortcodes'][ $tag ] = $callback;
	}
}
if ( ! function_exists( 'register_activation_hook' ) ) {
	function register_activation_hook() {}
}
if ( ! function_exists( 'wp_register_style' ) ) {
	function wp_register_style() {}
}
if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script() {}
}
if ( ! function_exists( 'wp_enqueue_style' ) ) {
	function wp_enqueue_style( $handle ) {
		$GLOBALS['pm_wp']['styles'][] = $handle; // Recorded, so a test can tell that a page gets its styles.
	}
}
if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script() {}
}
if ( ! function_exists( 'wp_localize_script' ) ) {
	function wp_localize_script() {}
}
if ( ! function_exists( 'wp_add_inline_style' ) ) {
	function wp_add_inline_style() {}
}
if ( ! function_exists( 'has_shortcode' ) ) {
	function has_shortcode( $content, $tag ) {
		return 1 === preg_match( '/\[' . preg_quote( $tag, '/' ) . '(?![\w-])/', $content );
	}
}
if ( ! function_exists( 'wp_style_is' ) ) {
	function wp_style_is( $handle, $status = 'enqueued' ) {
		return 'registered' === $status || in_array( $handle, isset( $GLOBALS['pm_wp']['styles'] ) ? $GLOBALS['pm_wp']['styles'] : array(), true );
	}
}
if ( ! function_exists( 'wp_script_is' ) ) {
	function wp_script_is() {
		return true;
	}
}
if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() {
		return ! empty( $GLOBALS['pm_wp']['is_admin'] );
	}
}

/** Save options through the plugin's real settings sanitize callback. */
if ( ! function_exists( 'pm_wp_save_settings' ) ) {
	function pm_wp_save_settings( array $submitted ) {
		$settings = new Purrfect_Match_Settings();
		$GLOBALS['pm_wp']['options'][ Purrfect_Match_Settings::OPTION ] = $settings->sanitize( $submitted );
	}
}
