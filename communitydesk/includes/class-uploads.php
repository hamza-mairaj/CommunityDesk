<?php
/**
 * Attachment uploads.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Stores attachments under uploads/communitydesk with random file names.
 */
class Uploads {

	/**
	 * Delete an attachment by its URL. Only files inside the plugin's upload folder are touched.
	 *
	 * @param string $url File URL.
	 */
	public static function delete_file( $url ) {
		$dirs = wp_upload_dir();
		$base = trailingslashit( $dirs['baseurl'] ) . 'communitydesk/';
		if ( ! is_string( $url ) || 0 !== strpos( $url, $base ) ) {
			return;
		}
		$root = realpath( $dirs['basedir'] . '/communitydesk' );
		$path = realpath( $dirs['basedir'] . '/communitydesk/' . substr( $url, strlen( $base ) ) );
		if ( $root && $path && 0 === strpos( $path, $root . DIRECTORY_SEPARATOR ) && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * File types customers may attach on the support page. The default list unless
	 * the Customer attachments setting names its own extensions.
	 *
	 * @return array Mime types keyed by extension pattern.
	 */
	public static function portal_mimes() {
		$types = Settings::get()['portal_file_types'];
		$mimes = array();
		if ( '' === $types ) {
			$mimes = self::allowed_mimes();
		} else {
			$known = self::known_mimes();
			foreach ( explode( ',', $types ) as $ext ) {
				if ( isset( $known[ $ext ] ) ) {
					$mimes[ $ext ] = $known[ $ext ];
				}
			}
		}

		/**
		 * Filters the file types customers may attach on the support page.
		 *
		 * @param array $mimes Mime types keyed by extension pattern.
		 */
		return apply_filters( 'communitydesk_portal_mimes', $mimes );
	}

	/**
	 * Extensions the support page accepts, for the file picker and the hint.
	 *
	 * @return string[]
	 */
	public static function portal_extensions() {
		$out = array();
		foreach ( array_keys( self::portal_mimes() ) as $pattern ) {
			$out = array_merge( $out, explode( '|', $pattern ) );
		}
		return $out;
	}

	/**
	 * Every extension WordPress knows, one per key, minus types that could run in a browser.
	 *
	 * @return array Mime types keyed by extension.
	 */
	private static function known_mimes() {
		$out = array();
		foreach ( wp_get_mime_types() as $pattern => $mime ) {
			// SVG and other XML can hold scripts too. Plugins can add these types to WordPress.
			if ( preg_match( '~[+/]xml|html|script|php|java|flash|x-msdownload~', $mime ) ) {
				continue;
			}
			foreach ( explode( '|', $pattern ) as $ext ) {
				$out[ $ext ] = $mime;
			}
		}
		unset( $out['htm'], $out['html'], $out['js'], $out['swf'], $out['class'], $out['exe'] );
		return $out;
	}

	/**
	 * Clean a list of extensions typed in the settings. Unknown ones are dropped.
	 *
	 * @param string $value For example "pdf, .png jpg".
	 * @return string Comma separated extensions, empty for the default list.
	 */
	public static function sanitize_types( $value ) {
		$known = self::known_mimes();
		$exts  = preg_split( '/[\s,]+/', strtolower( (string) $value ), -1, PREG_SPLIT_NO_EMPTY );
		$exts  = array_map(
			function ( $ext ) {
				return ltrim( $ext, '.' );
			},
			$exts
		);
		return implode( ',', array_unique( array_filter( $exts, function ( $ext ) use ( $known ) {
			return isset( $known[ $ext ] );
		} ) ) );
	}

	/**
	 * File types allowed as attachments.
	 *
	 * @return array
	 */
	public static function allowed_mimes() {
		/**
		 * Filters the file types customers and agents may attach, as WordPress mime types.
		 *
		 * @param array $mimes Mime types keyed by extension pattern.
		 */
		return apply_filters( 'communitydesk_allowed_mimes', array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'webp'         => 'image/webp',
			'pdf'          => 'application/pdf',
			'txt|log'      => 'text/plain',
			'csv'          => 'text/csv',
			'zip'          => 'application/zip',
			'doc'          => 'application/msword',
			'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'          => 'application/vnd.ms-excel',
			'xlsx'         => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		) );
	}

	/**
	 * Save files from a REST request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string           $field   Field name.
	 * @return array|\WP_Error List of array( name, url, size ).
	 */
	public static function from_request( $request, $field = 'attachments', $portal = false ) {
		$files = $request->get_file_params();
		if ( empty( $files[ $field ] ) || empty( $files[ $field ]['name'] ) ) {
			return array();
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';

		$settings = Settings::get();
		if ( $portal && ! $settings['portal_uploads'] ) {
			return new \WP_Error( 'cdesk_upload', __( 'Attachments are not accepted.', 'communitydesk' ), array( 'status' => 400 ) );
		}
		$files     = self::normalize( $files[ $field ] );
		$max_files = $portal ? (int) $settings['portal_max_files'] : 10;
		if ( count( $files ) > $max_files ) {
			/* translators: %d: number of files */
			return new \WP_Error( 'cdesk_upload', sprintf( _n( 'You can attach %d file.', 'You can attach up to %d files.', $max_files, 'communitydesk' ), $max_files ), array( 'status' => 400 ) );
		}
		$max_mb = (int) ( $portal ? $settings['portal_max_mb'] : $settings['max_upload_mb'] );
		$mimes  = $portal ? self::portal_mimes() : self::allowed_mimes();

		add_filter( 'upload_dir', array( __CLASS__, 'upload_dir' ) );
		$out   = array();
		$error = null;
		foreach ( $files as $file ) {
			if ( UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
				continue;
			}
			if ( $file['size'] > $max_mb * MB_IN_BYTES ) {
				/* translators: 1: file name, 2: size in MB */
				$error = new \WP_Error( 'cdesk_upload', sprintf( __( '%1$s is larger than %2$d MB.', 'communitydesk' ), sanitize_file_name( $file['name'] ), $max_mb ), array( 'status' => 400 ) );
				break;
			}
			$result = wp_handle_upload(
				$file,
				array(
					'test_form'                => false,
					'mimes'                    => $mimes,
					'unique_filename_callback' => array( __CLASS__, 'random_filename' ),
				)
			);
			if ( isset( $result['error'] ) ) {
				$error = new \WP_Error( 'cdesk_upload', sanitize_file_name( $file['name'] ) . ': ' . $result['error'], array( 'status' => 400 ) );
				break;
			}
			$out[] = array(
				'name' => sanitize_file_name( $file['name'] ),
				'url'  => esc_url_raw( $result['url'] ),
				'size' => (int) $file['size'],
			);
		}
		remove_filter( 'upload_dir', array( __CLASS__, 'upload_dir' ) );
		return $error ? $error : $out;
	}

	/**
	 * Save the files of an email. The rules are those for customers on the support page.
	 *
	 * @param array $files Files with name, content and inline.
	 * @return array Saved files, and the reasons why others were not saved.
	 */
	public static function from_email( $files ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$settings = Settings::get();
		$mimes    = self::portal_mimes();
		$saved    = array();
		$refused  = array();
		add_filter( 'upload_dir', array( __CLASS__, 'upload_dir' ) );
		foreach ( $files as $file ) {
			$name = sanitize_file_name( $file['name'] );
			$size = strlen( $file['content'] );
			// Logos and icons of an email signature.
			if ( ! empty( $file['inline'] ) && $size < 10 * KB_IN_BYTES ) {
				continue;
			}
			if ( ! $settings['portal_uploads'] ) {
				/* translators: %s: file name */
				$refused[] = sprintf( __( '%s, attachments are turned off.', 'communitydesk' ), $name );
				continue;
			}
			if ( count( $saved ) >= (int) $settings['portal_max_files'] ) {
				/* translators: %s: file name */
				$refused[] = sprintf( __( '%s, too many files.', 'communitydesk' ), $name );
				continue;
			}
			if ( $size > (int) $settings['portal_max_mb'] * MB_IN_BYTES ) {
				/* translators: %s: file name */
				$refused[] = sprintf( __( '%s, too large.', 'communitydesk' ), $name );
				continue;
			}
			$tmp = wp_tempnam( $name );
			file_put_contents( $tmp, $file['content'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$data   = array(
				'name'     => $name,
				'tmp_name' => $tmp,
				'size'     => $size,
				'error'    => UPLOAD_ERR_OK,
			);
			$result = wp_handle_sideload(
				$data,
				array(
					'test_form'                => false,
					'mimes'                    => $mimes,
					'unique_filename_callback' => array( __CLASS__, 'random_filename' ),
				)
			);
			if ( isset( $result['error'] ) ) {
				wp_delete_file( $tmp );
				$refused[] = $name . ': ' . $result['error'];
				continue;
			}
			$saved[] = array(
				'name' => $name,
				'url'  => esc_url_raw( $result['url'] ),
				'size' => $size,
			);
		}
		remove_filter( 'upload_dir', array( __CLASS__, 'upload_dir' ) );
		return array( $saved, $refused );
	}

	/**
	 * Turn a multi file field into a list of single files.
	 *
	 * @param array $field File field.
	 * @return array
	 */
	private static function normalize( $field ) {
		if ( ! is_array( $field['name'] ) ) {
			return array( $field );
		}
		$out = array();
		foreach ( array_keys( $field['name'] ) as $i ) {
			$out[] = array(
				'name'     => $field['name'][ $i ],
				'type'     => $field['type'][ $i ],
				'tmp_name' => $field['tmp_name'][ $i ],
				'error'    => $field['error'][ $i ],
				'size'     => $field['size'][ $i ],
			);
		}
		return $out;
	}

	/**
	 * Put attachments in their own folder.
	 *
	 * @param array $dirs Upload dirs.
	 * @return array
	 */
	public static function upload_dir( $dirs ) {
		$dirs['subdir'] = '/communitydesk' . $dirs['subdir'];
		$dirs['path']   = $dirs['basedir'] . $dirs['subdir'];
		$dirs['url']    = $dirs['baseurl'] . $dirs['subdir'];
		// Every folder, including the year and month folders, gets an index file so no folder can be listed.
		$base = $dirs['basedir'] . '/communitydesk';
		self::protect( $base, true );
		for ( $dir = $dirs['path']; strlen( $dir ) > strlen( $base ); $dir = dirname( $dir ) ) {
			self::protect( $dir );
		}
		return $dirs;
	}

	/**
	 * Make a folder unlistable. The top folder also gets rules that stop Apache from listing
	 * folders or running scripts. Attachment links stay unguessable through the random file names.
	 *
	 * @param string $dir   Folder.
	 * @param bool   $rules Also write the .htaccess rules.
	 */
	private static function protect( $dir, $rules = false ) {
		wp_mkdir_p( $dir );
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( $rules && ! file_exists( $dir . '/.htaccess' ) ) {
			$htaccess = "Options -Indexes\n"
				. "<FilesMatch \"\\.(php[0-9]?|phtml|phar|pl|py|cgi)$\">\n"
				. "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n"
				. "</FilesMatch>\n";
			file_put_contents( $dir . '/.htaccess', $htaccess ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
	}

	/**
	 * Random prefix so attachment URLs cannot be guessed.
	 *
	 * @param string $dir  Directory.
	 * @param string $name File name without extension.
	 * @param string $ext  Extension with leading dot.
	 * @return string
	 */
	public static function random_filename( $dir, $name, $ext ) {
		// WordPress passes the full name with its extension. Clean the full name first, which
		// also defuses names like file.php.jpg, then drop the extension so it is added once.
		$name = sanitize_file_name( $name );
		if ( $ext && strtolower( substr( $name, -strlen( $ext ) ) ) === strtolower( $ext ) ) {
			$name = substr( $name, 0, -strlen( $ext ) );
		}
		return strtolower( wp_generate_password( 16, false ) ) . '-' . $name . $ext;
	}
}
