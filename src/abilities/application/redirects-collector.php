<?php
// phpcs:disable Yoast.NamingConventions.NamespaceName.TooLong -- Needed in the folder structure.

namespace Yoast\WP\SEO\Premium\Abilities\Application;

use stdClass;
use WPSEO_Redirect;
use WPSEO_Redirect_Formats;
use Yoast\WP\SEO\Premium\Abilities\Infrastructure\Redirects_Provider;

/**
 * Collects redirects for the get-redirects ability, applying the requested filters and pagination.
 *
 * URL filters are normalized to the stored form, destinations further resolved to the path they effectively
 * redirect to, and compared with strict equality: the typical caller is an agent asking whether a redirect
 * exists for a specific URL, so an exact yes/no without false positives beats substring matching, and
 * normalizing spares the caller from knowing how redirects are stored.
 */
class Redirects_Collector {

	/**
	 * The default number of redirects per page.
	 *
	 * @var int
	 */
	public const DEFAULT_PER_PAGE = 25;

	/**
	 * The maximum number of redirects per page.
	 *
	 * @var int
	 */
	public const MAX_PER_PAGE = 100;

	/**
	 * The redirects provider.
	 *
	 * @var Redirects_Provider
	 */
	private $redirects_provider;

	/**
	 * Constructor.
	 *
	 * @param Redirects_Provider $redirects_provider The redirects provider.
	 */
	public function __construct( Redirects_Provider $redirects_provider ) {
		$this->redirects_provider = $redirects_provider;
	}

	// phpcs:disable SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint -- The ability input is heterogeneous by nature.

	/**
	 * Returns the redirects matching the given filters, paginated.
	 *
	 * This is the execute callback of the get-redirects ability. The Abilities API validates the input
	 * against the input schema before invoking this callback, so the shape and ranges are guaranteed;
	 * filters that match no stored redirect simply produce an empty result.
	 *
	 * @param array<string, mixed>|stdClass $input The schema-valid ability input; the schema default object when none was given.
	 *
	 * @return array<string, mixed> The paginated redirects with a total count.
	 */
	public function get_redirects( $input ): array {
		// phpcs:enable SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
		$input    = (array) $input;
		$page     = (int) ( $input['page'] ?? 1 );
		$per_page = (int) ( $input['per_page'] ?? self::DEFAULT_PER_PAGE );
		// REST GET query strings deliver integers as numeric strings, which pass validation uncast.
		$types  = \array_map( 'intval', ( $input['types'] ?? [] ) );
		$format = ( $input['format'] ?? null );

		$origin_needles      = $this->build_origin_needles( ( $input['origins'] ?? [] ) );
		$destination_needles = $this->build_destination_needles( ( $input['destinations'] ?? [] ) );

		$matching = [];
		foreach ( $this->redirects_provider->get_all_redirects() as $redirect ) {
			if ( $this->matches_filters( $redirect, $origin_needles, $destination_needles, $types, $format ) ) {
				$matching[] = $redirect;
			}
		}

		$page_redirects = \array_slice( $matching, ( ( $page - 1 ) * $per_page ), $per_page );

		return [
			'redirects' => \array_map( [ $this, 'to_output_row' ], $page_redirects ),
			'total'     => \count( $matching ),
			'page'      => $page,
			'per_page'  => $per_page,
		];
	}

	/**
	 * Builds the comparison values for the origins filter.
	 *
	 * Plain redirects are matched on the normalized form; regex redirects only on the raw input, as their
	 * origin is a pattern the normalization does not apply to.
	 *
	 * @param array<string> $origins The origin URLs from the input.
	 *
	 * @return array<array<string, string>> The raw and normalized comparison value per origin.
	 */
	private function build_origin_needles( array $origins ): array {
		$needles = [];
		foreach ( $origins as $origin ) {
			$normalized = $this->redirects_provider->normalize_origin( $origin );

			$needles[] = [
				'raw'        => $origin,
				// The home URL without a trailing slash normalizes to an empty string; home origins are
				// stored as a slash, and no stored plain redirect has an empty origin.
				'normalized' => ( $normalized === '' ) ? '/' : $normalized,
			];
		}

		return $needles;
	}

	/**
	 * Builds the comparison values for the destinations filter.
	 *
	 * An empty string is kept as-is: it is the stored target of redirects without a destination
	 * (410 and 451 redirects), and normalization only applies to actual URLs.
	 *
	 * @param array<string> $destinations The destination URLs from the input.
	 *
	 * @return array<string> The resolved comparison value per destination.
	 */
	private function build_destination_needles( array $destinations ): array {
		$needles = [];
		foreach ( $destinations as $destination ) {
			if ( $destination === '' ) {
				$needles[] = '';
				continue;
			}

			$normalized = $this->redirects_provider->normalize_target( $destination );
			// The home URL without a trailing slash normalizes to an empty string; home targets are
			// stored as a slash, and the empty string is reserved for redirects without a destination.
			$needles[] = $this->redirects_provider->resolve_target( ( $normalized === '' ) ? '/' : $normalized );
		}

		return $needles;
	}

	/**
	 * Determines whether a redirect matches all provided filters.
	 *
	 * Filters are combined with AND; the values within one filter with OR. An empty filter matches everything.
	 *
	 * @param WPSEO_Redirect               $redirect            The redirect to check.
	 * @param array<array<string, string>> $origin_needles      The origin comparison values.
	 * @param array<string>                $destination_needles The resolved destination comparison values.
	 * @param array<int>                   $types               The redirect types to match.
	 * @param string|null                  $format              The redirect format to match.
	 *
	 * @return bool Whether the redirect matches.
	 */
	private function matches_filters( WPSEO_Redirect $redirect, array $origin_needles, array $destination_needles, array $types, ?string $format ): bool {
		if ( $format !== null && $redirect->get_format() !== $format ) {
			return false;
		}

		if ( $types !== [] && ! \in_array( $redirect->get_type(), $types, true ) ) {
			return false;
		}

		if ( $origin_needles !== [] && ! $this->matches_origin( $redirect, $origin_needles ) ) {
			return false;
		}

		if ( $destination_needles !== [] && ! \in_array( $this->redirects_provider->resolve_target( $redirect->get_target() ), $destination_needles, true ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Determines whether a redirect's origin matches any of the given comparison values.
	 *
	 * @param WPSEO_Redirect               $redirect       The redirect to check.
	 * @param array<array<string, string>> $origin_needles The origin comparison values.
	 *
	 * @return bool Whether the origin matches.
	 */
	private function matches_origin( WPSEO_Redirect $redirect, array $origin_needles ): bool {
		$is_plain = ( $redirect->get_format() === WPSEO_Redirect_Formats::PLAIN );

		foreach ( $origin_needles as $needle ) {
			$comparison_value = ( $is_plain ) ? $needle['normalized'] : $needle['raw'];
			if ( $redirect->get_origin() === $comparison_value ) {
				return true;
			}
		}

		return false;
	}

	// phpcs:disable SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint -- The output row is heterogeneous by nature.

	/**
	 * Maps a redirect to its output representation.
	 *
	 * @param WPSEO_Redirect $redirect The redirect.
	 *
	 * @return array<string, mixed> The output row.
	 */
	private function to_output_row( WPSEO_Redirect $redirect ): array {
		// phpcs:enable SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
		return [
			'origin'     => $redirect->get_origin(),
			'origin_url' => $this->redirects_provider->get_absolute_origin_url( $redirect ),
			'target'     => $redirect->get_target(),
			'target_url' => $this->redirects_provider->get_absolute_target_url( $redirect ),
			'type'       => $redirect->get_type(),
			'format'     => $redirect->get_format(),
		];
	}
}
