<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Admin;

use NowOpenSeo\Data\NotFoundStore;
use NowOpenSeo\Data\RedirectStore;
use NowOpenSeo\Data\Sanitize;
use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Feature\BrokenLinks;
use NowOpenSeo\Integration\MetadataCsv;
use NowOpenSeo\Integration\RedirectCsv;
use NowOpenSeo\Integration\SearchConsole\SearchConsole;
use NowOpenSeo\Integration\Transfer;
use NowOpenSeo\Mcp\OauthStore;

defined( 'ABSPATH' ) || exit;

/**
 * Form submissions of the admin pages. One entry point checks permission and
 * nonce, runs the action and returns to the page with a notice.
 */
final class Actions {

	private const HOOK            = 'now_open_seo';
	private const MAX_UPLOAD_SIZE = 5242880; // 5 MB.

	public static function register(): void {
		add_action( 'admin_post_' . self::HOOK, array( self::class, 'handle' ) );
	}

	/**
	 * Open a form that runs an action. The caller prints the fields and closes it.
	 */
	public static function open_form( string $action, string $attributes = '' ): void {
		printf( '<form method="post" action="%s" %s>', esc_url( admin_url( 'admin-post.php' ) ), $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Literal attributes from this plugin.
		printf( '<input type="hidden" name="action" value="%s" /><input type="hidden" name="run" value="%s" />', esc_attr( self::HOOK ), esc_attr( $action ) );
		wp_nonce_field( self::HOOK . '_' . $action );
	}

	public static function handle(): void {
		$action = isset( $_POST['run'] ) ? sanitize_key( $_POST['run'] ) : '';
		check_admin_referer( self::HOOK . '_' . $action );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'now-open-seo' ), '', array( 'response' => 403 ) );
		}

		$result = match ( $action ) {
			'redirect_save'      => self::save_redirect(),
			'redirect_bulk'      => self::bulk_redirects(),
			'redirects_export'   => self::export_redirects(),
			'redirects_import'   => self::import_redirects(),
			'metadata_export'    => self::export_metadata(),
			'metadata_import'    => self::import_metadata(),
			'broken_links_start' => self::broken_links_start(),
			'broken_links_stop'  => self::broken_links_stop(),
			'broken_links_clear' => self::broken_links_clear(),
			'log_clear'          => self::clear_log(),
			'export'             => self::export(),
			'import_file'        => self::import_file(),
			'gsc_connect'        => self::connect_search_console(),
			'gsc_disconnect'     => self::disconnect_search_console(),
			'gsc_sitemap'        => self::submit_sitemap(),
			'oauth_revoke'       => self::revoke_oauth_connection(),
			default              => new \WP_Error( 'unknown', __( 'Unknown action.', 'now-open-seo' ) ),
		};

		$failed = is_wp_error( $result );
		add_settings_error( self::HOOK, 'result', $failed ? $result->get_error_message() : $result, $failed ? 'error' : 'success' );
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		$back = wp_get_referer() ?: Menu::url();
		if ( ! $failed ) {
			// The form was prefilled for one redirect; it is saved now.
			$back = remove_query_arg( array( 'edit', 'source' ), $back );
		}
		wp_safe_redirect( add_query_arg( 'settings-updated', '1', $back ) );
		exit;
	}

	public static function redirect_error( string $code ): string {
		return match ( $code ) {
			'source_invalid' => __( 'Enter a source path. A pattern must not match the whole site.', 'now-open-seo' ),
			'regex_invalid'  => __( 'The regular expression is not valid.', 'now-open-seo' ),
			'target_missing' => __( 'Enter a target address.', 'now-open-seo' ),
			'invalid'        => __( 'Enter a valid path or http(s) address.', 'now-open-seo' ),
			'loop'           => __( 'The target leads back to the source.', 'now-open-seo' ),
			default          => __( 'The redirect could not be saved.', 'now-open-seo' ),
		};
	}

	// phpcs:disable WordPress.Security.NonceVerification.Missing -- handle() verified the nonce.

	private static function save_redirect(): string|\WP_Error {
		$match      = sanitize_key( $_POST['match'] ?? 'exact' );
		$raw_source = (string) wp_unslash( $_POST['source'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized below; regex keeps named groups like (?<slug>...).
		$source     = 'regex' === $match ? trim( (string) preg_replace( '/[\x00-\x1f\x7f]/', '', $raw_source ) ) : Sanitize::line( $raw_source );
		$target     = Sanitize::line( wp_unslash( $_POST['target'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$id         = absint( $_POST['id'] ?? 0 );
		$enabled    = $id > 0 ? ( RedirectStore::find( $id )->enabled ?? true ) : true;
		$error      = RedirectStore::save( new RedirectRule( $source, $target, absint( $_POST['status'] ?? 301 ), $match, $id, $enabled ) );
		if ( null !== $error ) {
			return new \WP_Error( $error, self::redirect_error( $error ) );
		}

		return __( 'Redirect saved.', 'now-open-seo' );
	}

	private static function bulk_redirects(): string|\WP_Error {
		$ids  = array_values( array_filter( array_map( 'absint', (array) ( $_POST['ids'] ?? array() ) ) ) );
		$bulk = sanitize_key( $_POST['bulk'] ?? '' );
		if ( isset( $_POST['row'] ) ) {
			// A button in one row, such as "delete:12".
			list( $bulk, $id ) = array_pad( explode( ':', sanitize_text_field( wp_unslash( $_POST['row'] ) ), 2 ), 2, 0 );
			$ids               = array_values( array_filter( array( absint( $id ) ) ) );
		}
		if ( ! $ids ) {
			return new \WP_Error( 'empty', __( 'Choose at least one redirect.', 'now-open-seo' ) );
		}
		switch ( $bulk ) {
			case 'delete':
				RedirectStore::delete( $ids );
				break;
			case 'enable':
				RedirectStore::set_enabled( $ids, true );
				break;
			case 'disable':
				RedirectStore::set_enabled( $ids, false );
				break;
			default:
				return new \WP_Error( 'bulk', __( 'Choose an action.', 'now-open-seo' ) );
		}

		return __( 'Redirects updated.', 'now-open-seo' );
	}

	private static function clear_log(): string {
		NotFoundStore::clear();

		return __( 'The log is empty.', 'now-open-seo' );
	}

	private static function export_redirects(): never {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="now-open-seo-redirects-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo RedirectCsv::export(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A CSV download, not HTML.
		exit;
	}

	private static function import_redirects(): string|\WP_Error {
		$contents = self::read_upload( __( 'Choose a CSV file.', 'now-open-seo' ) );
		if ( is_wp_error( $contents ) ) {
			return $contents;
		}
		$result = RedirectCsv::import( $contents );
		if ( ! $result['failed'] ) {
			/* translators: %d: number of redirects. */
			return sprintf( __( 'Imported %d redirects.', 'now-open-seo' ), $result['saved'] );
		}

		return sprintf(
			/* translators: 1: number of redirects, 2: row numbers of the file. */
			__( 'Imported %1$d redirects. These rows were skipped: %2$s', 'now-open-seo' ),
			$result['saved'],
			implode( ', ', array_slice( $result['failed'], 0, 20 ) ) . ( count( $result['failed'] ) > 20 ? '…' : '' )
		);
	}

	private static function export(): never {
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="now-open-seo-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( Transfer::export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		exit;
	}

	private static function import_file(): string|\WP_Error {
		$contents = self::read_upload( __( 'Choose a JSON file exported by NOW Open SEO.', 'now-open-seo' ) );
		if ( is_wp_error( $contents ) ) {
			return $contents;
		}
		$data = json_decode( $contents, true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'file', __( 'Choose a JSON file exported by NOW Open SEO.', 'now-open-seo' ) );
		}
		$result = Transfer::import( $data );

		return is_wp_error( $result ) ? $result : sprintf(
			/* translators: 1: number of settings, 2: number of redirects, 3: number of skipped redirects. */
			__( 'Imported %1$d settings and %2$d redirects; skipped %3$d.', 'now-open-seo' ),
			$result['settings'],
			$result['redirects'],
			$result['skipped']
		);
	}

	private static function read_upload( string $missing_message, int $max_size = self::MAX_UPLOAD_SIZE ): string|\WP_Error {
		$upload = $_FILES['file'] ?? null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Checked with is_uploaded_file(), error code and size limit.
		if ( ! is_array( $upload ) || UPLOAD_ERR_OK !== (int) ( $upload['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
			return new \WP_Error( 'file', $missing_message );
		}
		$file = $upload['tmp_name'] ?? '';
		if ( ! is_string( $file ) || ! is_uploaded_file( $file ) ) {
			return new \WP_Error( 'file', $missing_message );
		}
		$size = filesize( $file );
		if ( false === $size || $size > $max_size ) {
			/* translators: %s: file size limit, such as "5 MB". */
			return new \WP_Error( 'file_too_large', sprintf( __( 'The uploaded file is too large (maximum %s).', 'now-open-seo' ), size_format( $max_size ) ) );
		}
		$contents = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local temporary upload.

		return false === $contents ? new \WP_Error( 'file', $missing_message ) : $contents;
	}

	private static function connect_search_console(): string|\WP_Error {
		$result = SearchConsole::connect( (string) wp_unslash( $_POST['key'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Parsed and validated as a key file.

		return is_wp_error( $result ) ? $result : __( 'Search Console is connected.', 'now-open-seo' );
	}

	private static function disconnect_search_console(): string {
		SearchConsole::disconnect();

		return __( 'Search Console is disconnected and the key is deleted.', 'now-open-seo' );
	}

	private static function submit_sitemap(): string|\WP_Error {
		$result = SearchConsole::submit_sitemap();

		return is_wp_error( $result ) ? $result : __( 'The sitemap was submitted to Google.', 'now-open-seo' );
	}

	private static function export_metadata(): never {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="now-open-seo-metadata-' . gmdate( 'Y-m-d' ) . '.csv"' );
		MetadataCsv::export( fopen( 'php://output', 'w' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- The download itself.
		exit;
	}

	private static function import_metadata(): string|\WP_Error {
		$contents = self::read_upload( __( 'Choose a CSV file.', 'now-open-seo' ), wp_max_upload_size() );
		if ( is_wp_error( $contents ) ) {
			return $contents;
		}
		$result = MetadataCsv::import( $contents );

		return sprintf(
			/* translators: 1: updated items, 2: skipped items, 3: failed row count. */
			__( 'Updated %1$d items, skipped %2$d, failed %3$d rows.', 'now-open-seo' ),
			$result['saved'],
			$result['skipped'],
			count( $result['failed'] )
		);
	}

	private static function revoke_oauth_connection(): string|\WP_Error {
		if ( ! OauthStore::revoke_connection( absint( $_POST['user_id'] ?? 0 ), sanitize_text_field( wp_unslash( $_POST['conn_id'] ?? '' ) ) ) ) {
			return new \WP_Error( 'oauth_revoke', __( 'The connection was not revoked. Check the list below and try again.', 'now-open-seo' ) );
		}

		return __( 'Connection revoked.', 'now-open-seo' );
	}

	private static function broken_links_start(): string {
		BrokenLinks::start();

		return __( 'Broken link scan started in the background.', 'now-open-seo' );
	}

	private static function broken_links_stop(): string {
		BrokenLinks::stop();

		return __( 'Broken link scan stopped.', 'now-open-seo' );
	}

	private static function broken_links_clear(): string {
		BrokenLinks::clear();

		return __( 'Broken links cleared.', 'now-open-seo' );
	}
}
