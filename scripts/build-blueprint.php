<?php
/**
 * Write blueprints/blueprint.json from blueprints/seed.php.
 *
 *   php scripts/build-blueprint.php          write the file
 *   php scripts/build-blueprint.php --print  print it
 *
 * @package NonprofitManager
 */

/**
 * The blueprint as JSON.
 *
 * @param string $root Repo root.
 * @return string
 */
function npmp_build_blueprint( $root ) {
	$mu = <<<'MU'
<?php
/**
 * Demo only: keep email on this Playground site and say so.
 */
add_filter( 'pre_wp_mail', '__return_true' );
add_action(
	'admin_notices',
	static function () {
		$screen = get_current_screen();
		if ( $screen && false !== strpos( $screen->id, 'npmp' ) ) {
			echo '<div class="notice notice-info"><p>You\'re in a private demo with made-up people. We send no email and charge no card here. <a href="' . esc_url( home_url( '/donate/' ) ) . '">See the donation page</a>, <a href="' . esc_url( home_url( '/events-calendar/' ) ) . '">the calendar</a>, and <a href="' . esc_url( home_url( '/join/' ) ) . '">the signup form</a>.</p></div>';
		}
	}
);
MU;

	$blueprint = array(
		'$schema'           => 'https://playground.wordpress.net/blueprint-schema.json',
		'meta'              => array(
			'title'       => 'Nonprofit Manager demo',
			'description' => 'The free plugin with a made-up neighborhood group: contacts, donations, events, and newsletters.',
			'author'      => 'eric1985',
		),
		'landingPage'       => '/wp-admin/admin.php?page=npmp_membership',
		'preferredVersions' => array(
			'php' => '8.3',
			'wp'  => 'latest',
		),
		'features'          => array( 'networking' => true ),
		'steps'             => array(
			array(
				'step'     => 'login',
				'username' => 'admin',
			),
			array(
				'step'    => 'writeFile',
				'path'    => '/wordpress/wp-content/mu-plugins/npmp-demo.php',
				'data'    => $mu,
			),
			array(
				'step'       => 'installPlugin',
				'pluginData' => array(
					'resource' => 'wordpress.org/plugins',
					'slug'     => 'nonprofit-manager',
				),
				'options'    => array( 'activate' => true ),
			),
			// Every feature on before the next request loads the modules.
			array(
				'step'    => 'setSiteOptions',
				'options' => array(
					'npmp_enabled_features' => array(
						'members'     => true,
						'newsletters' => true,
						'donations'   => true,
						'calendar'    => true,
						'social'      => true,
					),
				),
			),
			array(
				'step' => 'runPHP',
				'code' => file_get_contents( $root . '/blueprints/seed.php' ),
			),
		),
	);

	return json_encode( $blueprint, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
}

if ( isset( $argv[0] ) && realpath( $argv[0] ) === __FILE__ ) {
	$npmp_root = dirname( __DIR__ );
	$npmp_json = npmp_build_blueprint( $npmp_root );
	if ( in_array( '--print', $argv, true ) ) {
		echo $npmp_json;
	} else {
		file_put_contents( $npmp_root . '/blueprints/blueprint.json', $npmp_json );
		echo "wrote blueprints/blueprint.json\n";
	}
}
