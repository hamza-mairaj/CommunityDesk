<?php

namespace CommunityDesk\Tests;

use CommunityDesk\Settings;
use CommunityDesk\Tickets;
use CommunityDesk\Uploads;

/**
 * Attachments: limits, file names, folder protection and cleanup.
 */
class UploadsTest extends TestCase {

	public function set_up() {
		parent::set_up();
		// WordPress refuses files that did not arrive over HTTP. Pass them on to
		// wp_handle_sideload() with the plugin's own rules, which runs the same checks.
		add_filter(
			'wp_handle_upload_overrides',
			function ( $rules ) {
				return array(
					'test_form'            => false,
					'upload_error_handler' => function ( $file ) use ( $rules ) {
						return wp_handle_sideload( $file, $rules );
					},
				);
			}
		);
	}

	public function tear_down() {
		if ( is_dir( $this->folder() ) ) {
			$this->rmdir( $this->folder() );
		}
		parent::tear_down();
	}

	private function folder() {
		return wp_upload_dir()['basedir'] . '/communitydesk';
	}

	private function upload( $names, $portal = false ) {
		$files = array();
		foreach ( (array) $names as $name ) {
			$tmp = wp_tempnam( $name );
			file_put_contents( $tmp, 'Plain text' );
			$files['name'][]     = $name;
			$files['type'][]     = 'text/plain';
			$files['tmp_name'][] = $tmp;
			$files['error'][]    = UPLOAD_ERR_OK;
			$files['size'][]     = 10;
		}
		$request = new \WP_REST_Request( 'POST', '/' );
		$request->set_file_params( array( 'attachments' => $files ) );
		return Uploads::from_request( $request, 'attachments', $portal );
	}

	private function path( $file ) {
		return str_replace( wp_upload_dir()['baseurl'], wp_upload_dir()['basedir'], $file['url'] );
	}

	private function assertRejected( $reason, $result ) {
		$this->assertWPError( $result );
		$this->assertStringContainsString( $reason, $result->get_error_message() );
	}

	public function test_upload_is_stored_under_a_random_name() {
		$file = $this->upload( 'log.txt' )[0];
		$this->assertSame( 'log.txt', $file['name'] );
		$this->assertMatchesRegularExpression( '#/communitydesk/.*/[a-z0-9]{16}-log\.txt$#', $file['url'] );
		$this->assertFileExists( $this->path( $file ) );
	}

	public function test_scripts_are_rejected() {
		$this->assertRejected( 'file type', $this->upload( 'shell.php' ) );
	}

	public function test_customer_limits_apply_to_the_portal_only() {
		Settings::update( array_merge( Settings::get(), array( 'portal_max_files' => 1, 'portal_file_types' => 'pdf' ) ) );
		$this->assertRejected( 'You can attach 1 file', $this->upload( array( 'a.txt', 'b.txt' ), true ) );
		$this->assertRejected( 'file type', $this->upload( 'a.txt', true ) );
		$this->assertCount( 2, $this->upload( array( 'a.txt', 'b.txt' ) ) );
	}

	/**
	 * Fixed in 1.3.0. With an SVG plugin active, an admin could allow customers to upload SVG
	 * files, which can hold scripts that run on the site.
	 *
	 * @group regression
	 */
	public function test_file_types_that_can_hold_scripts_cannot_be_allowed() {
		add_filter(
			'mime_types',
			function ( $mimes ) {
				return $mimes + array( 'svg|svgz' => 'image/svg+xml', 'xml' => 'text/xml', 'xhtml' => 'application/xhtml+xml', 'php' => 'text/x-php' );
			}
		);
		$this->assertSame( 'pdf,docx,wmv', Uploads::sanitize_types( 'svg, svgz, xml, xhtml, dfxp, html, js, php, exe, pdf, docx, wmv' ) );
	}

	public function test_deleting_a_ticket_deletes_its_files() {
		$files  = $this->upload( 'log.txt' );
		$ticket = $this->ticket( array( 'attachments' => $files ) );
		Tickets::delete( $ticket->id );
		$this->assertFileDoesNotExist( $this->path( $files[0] ) );
	}

	public function test_files_outside_the_plugin_folder_are_never_deleted() {
		$outside = wp_upload_dir()['basedir'] . '/keep.txt';
		file_put_contents( $outside, 'x' );
		wp_mkdir_p( $this->folder() );
		Uploads::delete_file( wp_upload_dir()['baseurl'] . '/communitydesk/../keep.txt' );
		$this->assertFileExists( $outside );
		unlink( $outside );
	}

	/**
	 * Fixed in 1.2.0. Files were saved as name.txt.txt.
	 *
	 * @group regression
	 */
	public function test_extension_is_added_once() {
		$this->assertMatchesRegularExpression( '/^[a-z0-9]{16}-photo\.jpg$/', Uploads::random_filename( '', 'photo.jpg', '.jpg' ) );
		$this->assertMatchesRegularExpression( '/^[a-z0-9]{16}-photo\.JPG$/', Uploads::random_filename( '', 'photo.JPG', '.JPG' ) );
	}

	/**
	 * Fixed in 1.2.2. Only the top folder was protected, so the year and month folders could be listed.
	 *
	 * @group regression
	 */
	public function test_every_attachment_folder_has_an_index_file() {
		$dir = dirname( $this->path( $this->upload( 'log.txt' )[0] ) );
		$this->assertNotSame( $this->folder(), $dir );
		for ( ; strlen( $dir ) >= strlen( $this->folder() ); $dir = dirname( $dir ) ) {
			$this->assertFileExists( $dir . '/index.php' );
		}
		$this->assertStringContainsString( 'Options -Indexes', file_get_contents( $this->folder() . '/.htaccess' ) );
	}
}
