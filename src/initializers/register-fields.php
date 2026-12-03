<?php

namespace Yoast\WP\SEO\Premium\Initializers;

use Yoast\WP\SEO\Conditionals\No_Conditionals;
use Yoast\WP\SEO\Initializers\Initializer_Interface;

/**
 * Add extra meta fields to be registered in Yoast SEO.
 */
class Register_Fields implements Initializer_Interface {

	use No_Conditionals;

	/**
	 * Hooks into wpseo meta class to add extra fields.
	 *
	 * @return void
	 */
	public function initialize() {
		// Calls to add_filter must be made before plugins_loaded prio 14.
		\add_filter( 'add_extra_wpseo_meta_fields', [ $this, 'add_meta_fields' ], 13 );
	}

	/**
	 * Callback function to add extra meta fields.
	 *
	 * @param array<string,array<string,array<string,string>>> $fields The current extra fields definitions.
	 * @return array<string,array<string,array<string,string>>> $fields Field definitions with our added fields.
	 */
	public function add_meta_fields( $fields ) {
		$fields['general']['focuskeywords']     = [ 'type' => 'hidden' ];
		$fields['general']['keywordsynonyms']   = [ 'type' => 'hidden' ];
		$fields['general']['words_for_linking'] = [ 'type' => 'hidden' ];

		return $fields;
	}
}
