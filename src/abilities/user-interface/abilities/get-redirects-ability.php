<?php

// phpcs:disable Yoast.NamingConventions.NamespaceName.TooLong -- Needed in the folder structure.
namespace Yoast\WP\SEO\Premium\Abilities\User_Interface\Abilities;

use stdClass;
use WPSEO_Redirect_Formats;
use WPSEO_Redirect_Types;
use Yoast\WP\SEO\Abilities\Domain\Ability_Interface;
use Yoast\WP\SEO\Abilities\User_Interface\Ability_Categories_Integration;
use Yoast\WP\SEO\Helpers\Capability_Helper;
use Yoast\WP\SEO\Premium\Abilities\Application\Redirects_Collector;
use Yoast\WP\SEO\Premium\Abilities\Infrastructure\Redirects_Provider;

/**
 * The ability that lists the redirects configured on the site.
 */
class Get_Redirects_Ability implements Ability_Interface {

	/**
	 * The capability helper.
	 *
	 * @var Capability_Helper
	 */
	private $capability_helper;

	/**
	 * The redirects collector.
	 *
	 * @var Redirects_Collector
	 */
	private $redirects_collector;

	/**
	 * The redirects provider.
	 *
	 * @var Redirects_Provider
	 */
	private $redirects_provider;

	/**
	 * Constructor.
	 *
	 * @param Capability_Helper   $capability_helper   The capability helper.
	 * @param Redirects_Collector $redirects_collector The redirects collector.
	 * @param Redirects_Provider  $redirects_provider  The redirects provider.
	 */
	public function __construct(
		Capability_Helper $capability_helper,
		Redirects_Collector $redirects_collector,
		Redirects_Provider $redirects_provider
	) {
		$this->capability_helper   = $capability_helper;
		$this->redirects_collector = $redirects_collector;
		$this->redirects_provider  = $redirects_provider;
	}

	/**
	 * Returns the fully qualified ability name.
	 *
	 * @return string The ability name.
	 */
	public function get_name(): string {
		return Ability_Categories_Integration::CATEGORY_SLUG . '/get-redirects';
	}

	/**
	 * Returns whether the ability is available.
	 *
	 * @return bool Whether the ability is available.
	 */
	public function is_available(): bool {
		return true;
	}

	/**
	 * Checks whether the current user can manage redirects.
	 *
	 * @return bool Whether the current user can manage redirects.
	 */
	public function can_manage_redirects(): bool {
		return $this->capability_helper->current_user_can( 'wpseo_manage_redirects' );
	}

	// phpcs:disable SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint -- The JSON schema arrays are heterogeneous by nature.

	/**
	 * Returns the arguments to register the ability with.
	 *
	 * @return array<string, mixed> The registration arguments.
	 */
	public function get_args(): array {
		return [
			'label'               => \__( 'Get Redirects', 'wordpress-seo-premium' ),
			'description'         => $this->get_description(),
			'category'            => Ability_Categories_Integration::CATEGORY_SLUG,
			'input_schema'        => $this->get_input_schema(),
			'output_schema'       => $this->get_output_schema(),
			'execute_callback'    => [ $this->redirects_collector, 'get_redirects' ],
			'permission_callback' => [ $this, 'can_manage_redirects' ],
			'meta'                => [
				'show_in_rest' => true,
				'annotations'  => [
					'readonly'    => true,
					'destructive' => false,
					'idempotent'  => true,
				],
				'mcp'          => [
					'public' => true,
				],
			],
		];
	}

	/**
	 * Returns the description of the ability, noting when the web server serves the redirects.
	 *
	 * @return string The description.
	 */
	private function get_description(): string {
		$description = \__( 'List the redirects configured on this site, optionally filtered by origin URL, destination URL, redirect type, or format. Results are paginated; the response includes the total number of matching redirects.', 'wordpress-seo-premium' );

		if ( ! $this->redirects_provider->is_served_by_web_server() ) {
			return $description;
		}

		return $description . ' ' . \__( 'Redirects are served by the web server, not PHP; request an origin URL to confirm a redirect is in effect, as the redirect file may need to be included in the server configuration. Relative origins and targets resolve from the domain root: the actual URL is the domain + "/" + the stored value, which may differ from origin_url and target_url. Origin filters may therefore miss redirects, so to find one by origin, list without that filter and compare the stored origins; destination filters may return extra matches to discard.', 'wordpress-seo-premium' );
	}

	/**
	 * Returns the input schema of the ability.
	 *
	 * @return array<string, mixed> The input schema.
	 */
	private function get_input_schema(): array {
		// The default lets a call without input pass validation, and is an object so that it serializes to `{}`
		// where the schema is output as is, like in the REST API.
		return [
			'type'                 => 'object',
			'default'              => new stdClass(),
			'additionalProperties' => false,
			'properties'           => [
				'origins'      => [
					'type'        => 'array',
					'items'       => [
						'type'      => 'string',
						'minLength' => 1,
					],
					'minItems'    => 1,
					'description' => \__( 'Origin URLs to filter by; a redirect is returned when its origin matches any of the values. Provide full permalinks; they are normalized to the site-relative form redirects are stored in. Regex-format redirects only match when a value equals the stored pattern exactly.', 'wordpress-seo-premium' ),
				],
				'destinations' => [
					'type'        => 'array',
					'items'       => [ 'type' => 'string' ],
					'minItems'    => 1,
					'description' => \__( 'Destination URLs to filter by; a redirect is returned when its target matches any of the values. Provide full permalinks for destinations on this site, or absolute URLs for external destinations. Use an empty string to match redirects without a destination (410 and 451 redirects).', 'wordpress-seo-premium' ),
				],
				'types'        => [
					'type'        => 'array',
					'items'       => [
						'type' => 'integer',
						'enum' => [
							WPSEO_Redirect_Types::PERMANENT,
							WPSEO_Redirect_Types::FOUND,
							WPSEO_Redirect_Types::TEMPORARY,
							WPSEO_Redirect_Types::DELETED,
							WPSEO_Redirect_Types::UNAVAILABLE,
						],
					],
					'minItems'    => 1,
					'description' => \__( 'HTTP redirect types to filter by: 301 (moved permanently), 302 (found), 307 (temporary redirect), 410 (content deleted), 451 (unavailable for legal reasons).', 'wordpress-seo-premium' ),
				],
				'format'       => [
					'type'        => 'string',
					'enum'        => [
						WPSEO_Redirect_Formats::PLAIN,
						WPSEO_Redirect_Formats::REGEX,
					],
					'description' => \__( 'The redirect format to filter by. Plain redirects match a single origin URL; regex redirects match origins by regular expression.', 'wordpress-seo-premium' ),
				],
				'per_page'     => [
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => Redirects_Collector::MAX_PER_PAGE,
					'default'     => Redirects_Collector::DEFAULT_PER_PAGE,
					'description' => \sprintf(
						/* translators: %1$d expands to the default number of redirects per page, %2$d to the maximum. */
						\__( 'The number of redirects to return per page. Defaults to %1$d, maximum %2$d.', 'wordpress-seo-premium' ),
						Redirects_Collector::DEFAULT_PER_PAGE,
						Redirects_Collector::MAX_PER_PAGE,
					),
				],
				'page'         => [
					'type'        => 'integer',
					'minimum'     => 1,
					'default'     => 1,
					'description' => \__( 'The page of results to return; the first page is 1. Use together with per_page and the total in the response to iterate over all matching redirects.', 'wordpress-seo-premium' ),
				],
			],
		];
	}

	/**
	 * Returns the output schema of the ability.
	 *
	 * @return array<string, mixed> The output schema.
	 */
	private function get_output_schema(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'redirects' => [
					'type'        => 'array',
					'description' => \__( 'The redirects on the requested page of results.', 'wordpress-seo-premium' ),
					'items'       => [
						'type'       => 'object',
						'properties' => [
							'origin'     => [
								'type'        => 'string',
								'description' => \__( 'The origin as stored: a site-relative path for plain redirects, or the regular expression pattern for regex redirects.', 'wordpress-seo-premium' ),
							],
							'origin_url' => [
								'type'        => [ 'string', 'null' ],
								'description' => \__( 'The absolute origin URL for plain redirects; null for regex redirects as their origin is a pattern.', 'wordpress-seo-premium' ),
							],
							'target'     => [
								'type'        => 'string',
								'description' => \__( 'The target as stored: site-relative when it points to this site, absolute when external, and empty when the redirect has no target (410 and 451 redirects).', 'wordpress-seo-premium' ),
							],
							'target_url' => [
								'type'        => [ 'string', 'null' ],
								'description' => \__( 'The absolute target URL; null when the redirect has no target (410 and 451 redirects).', 'wordpress-seo-premium' ),
							],
							'type'       => [
								'type'        => 'integer',
								'enum'        => [
									WPSEO_Redirect_Types::PERMANENT,
									WPSEO_Redirect_Types::FOUND,
									WPSEO_Redirect_Types::TEMPORARY,
									WPSEO_Redirect_Types::DELETED,
									WPSEO_Redirect_Types::UNAVAILABLE,
								],
								'description' => \__( 'The HTTP redirect type.', 'wordpress-seo-premium' ),
							],
							'format'     => [
								'type'        => 'string',
								'enum'        => [
									WPSEO_Redirect_Formats::PLAIN,
									WPSEO_Redirect_Formats::REGEX,
								],
								'description' => \__( 'The redirect format.', 'wordpress-seo-premium' ),
							],
						],
					],
				],
				'total'     => [
					'type'        => 'integer',
					'description' => \__( 'The total number of redirects matching the filters, across all pages.', 'wordpress-seo-premium' ),
				],
				'page'      => [
					'type'        => 'integer',
					'description' => \__( 'The returned page of results.', 'wordpress-seo-premium' ),
				],
				'per_page'  => [
					'type'        => 'integer',
					'description' => \__( 'The number of redirects per page used for this response.', 'wordpress-seo-premium' ),
				],
			],
		];
	}

	// phpcs:enable SlevomatCodingStandard.TypeHints.DisallowMixedTypeHint.DisallowedMixedTypeHint
}
