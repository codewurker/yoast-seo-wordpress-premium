<?php
// phpcs:disable Yoast.NamingConventions.NamespaceName.TooLong -- Needed in the folder structure.

namespace Yoast\WP\SEO\Premium\Abilities\Infrastructure;

use WPSEO_Redirect;
use WPSEO_Redirect_Formats;
use WPSEO_Redirect_Manager;
use WPSEO_Redirect_Util;
use Yoast\WP\SEO\Helpers\Home_Url_Helper;
use Yoast\WP\SEO\Helpers\Options_Helper;

/**
 * Provides access to the stored redirects and to the URL normalization the redirect store applies.
 */
class Redirects_Provider {

	/**
	 * The options helper.
	 *
	 * @var Options_Helper
	 */
	private $options_helper;

	/**
	 * The redirect manager.
	 *
	 * @var WPSEO_Redirect_Manager|null
	 */
	private $redirect_manager;

	/**
	 * The home URL helper.
	 *
	 * @var Home_Url_Helper|null
	 */
	private $home_url_helper;

	/**
	 * Constructor.
	 *
	 * @param Options_Helper              $options_helper   The options helper.
	 * @param WPSEO_Redirect_Manager|null $redirect_manager The redirect manager. Left null in production so it is
	 *                                                      created lazily, as instantiating it reads the redirects
	 *                                                      option.
	 */
	public function __construct( Options_Helper $options_helper, ?WPSEO_Redirect_Manager $redirect_manager = null ) {
		$this->options_helper   = $options_helper;
		$this->redirect_manager = $redirect_manager;
	}

	/**
	 * Returns whether the redirects are served by the web server, from a generated redirect file, instead of by PHP.
	 *
	 * @return bool Whether the redirects are served by the web server.
	 */
	public function is_served_by_web_server(): bool {
		return $this->options_helper->get( 'disable_php_redirect' ) === 'on';
	}

	/**
	 * Returns all stored redirects, regardless of format.
	 *
	 * @return WPSEO_Redirect[] The redirects.
	 */
	public function get_all_redirects(): array {
		return $this->get_redirect_manager()->get_all_redirects();
	}

	/**
	 * Normalizes a URL to the form origins are stored in: relative to the home URL, without surrounding slashes.
	 *
	 * @param string $url The URL to normalize.
	 *
	 * @return string The normalized origin.
	 */
	public function normalize_origin( string $url ): string {
		return ( new WPSEO_Redirect( $url ) )->get_origin();
	}

	/**
	 * Normalizes a URL to the form targets are stored in: relative when pointing to this site, absolute otherwise.
	 *
	 * @param string $url The URL to normalize.
	 *
	 * @return string The normalized target.
	 */
	public function normalize_target( string $url ): string {
		return ( new WPSEO_Redirect( '', $url ) )->get_target();
	}

	/**
	 * Builds the absolute URL of a redirect's origin.
	 *
	 * @param WPSEO_Redirect $redirect The redirect.
	 *
	 * @return string|null The absolute origin URL, or null for regex redirects as their origin is a pattern.
	 */
	public function get_absolute_origin_url( WPSEO_Redirect $redirect ): ?string {
		if ( $redirect->get_format() !== WPSEO_Redirect_Formats::PLAIN ) {
			return null;
		}

		$origin = $redirect->get_origin();
		// Origins on this site are stored site-relative, so an absolute origin points elsewhere; return it as-is
		// instead of prefixing it with the home URL.
		if ( ! WPSEO_Redirect_Util::is_relative_url( $origin ) ) {
			return $origin;
		}

		return \home_url( '/' . \ltrim( $origin, '/' ) );
	}

	/**
	 * Builds the absolute URL of a redirect's target.
	 *
	 * @param WPSEO_Redirect $redirect The redirect.
	 *
	 * @return string|null The absolute target URL, or null when the redirect has no target (410 and 451 redirects).
	 */
	public function get_absolute_target_url( WPSEO_Redirect $redirect ): ?string {
		$target = $this->resolve_target( $redirect->get_target() );
		if ( $target === '' ) {
			return null;
		}

		if ( ! WPSEO_Redirect_Util::is_relative_url( $target ) ) {
			return $target;
		}

		return \home_url( $target );
	}

	/**
	 * Resolves a stored target to the destination it effectively redirects to.
	 *
	 * On sites whose home URL has a path, a relative target is stored either with or without that path,
	 * depending on how it was entered; the redirect handler strips it before redirecting, so both forms
	 * lead to the same destination. Resolving strips it the same way, so equal destinations compare equal.
	 *
	 * @param string $target The stored target.
	 *
	 * @return string The path relative to the home URL with a leading slash for targets on this site, the
	 *                target unchanged when it is absolute, or an empty string when there is no target.
	 */
	public function resolve_target( string $target ): string {
		if ( $target === '' || ! WPSEO_Redirect_Util::is_relative_url( $target ) ) {
			return $target;
		}

		// The helper caches the home URL, as this runs once per stored redirect when filtering by destination.
		$this->home_url_helper ??= new Home_Url_Helper();
		$path                    = WPSEO_Redirect_Util::strip_base_url_path_from_url( $this->home_url_helper->get(), $target );

		return '/' . \ltrim( $path, '/' );
	}

	/**
	 * Returns the redirect manager, creating it on first use as instantiating it reads the redirects option.
	 *
	 * @return WPSEO_Redirect_Manager The redirect manager.
	 */
	private function get_redirect_manager(): WPSEO_Redirect_Manager {
		$this->redirect_manager ??= new WPSEO_Redirect_Manager();

		return $this->redirect_manager;
	}
}
