/**
 * Retake the eight wordpress.org screenshots (1280x900) from the preview demo.
 *
 * Boots blueprints/blueprint.json (the released free plugin and its made-up
 * data) in Playground's CLI, adds what only a screenshot needs, and writes
 * screenshot-1.png to screenshot-8.png in the order readme.txt captions them.
 *
 *   npm i --prefix /tmp/shoot playwright && npx --prefix /tmp/shoot playwright install chromium
 *   NODE_PATH=/tmp/shoot/node_modules node scripts/shoot-wporg.cjs <output folder>
 */
const { chromium } = require( 'playwright' );
const { spawn } = require( 'child_process' );
const fs = require( 'fs' );
const os = require( 'os' );
const path = require( 'path' );

const out = path.resolve( process.argv[ 2 ] || 'wporg-shots' );
const port = process.env.NPMP_BLUEPRINT_PORT || '9462';
const base = `http://127.0.0.1:${ port }`;

// Screenshot-only setup: no demo notice, Stripe's button on the form with
// placeholder test keys that call nothing, and a Membership Manager.
const extra = `<?php
require_once '/wordpress/wp-load.php';
unlink( WPMU_PLUGIN_DIR . '/npmp-demo.php' );
add_filter( 'pre_wp_mail', '__return_true' );
update_option( 'npmp_enabled_payment_gateways', array( 'paypal_link', 'stripe' ) );
update_option( 'npmp_stripe_mode', 'test' );
update_option( 'npmp_stripe_test_publishable_key', 'pk_test_screenshot_placeholder' );
update_option( 'npmp_stripe_test_secret_key', 'sk_test_screenshot_placeholder' );
$id = wp_insert_user( array( 'user_login' => 'dana', 'user_pass' => 'screenshot-only', 'display_name' => 'Dana Whitfield', 'user_email' => 'dana@example.org', 'role' => NPMP_STAFF_ROLE ) );
$draft = get_posts( array( 'post_type' => 'npmp_newsletter', 'post_status' => 'draft', 'numberposts' => 1 ) );
file_put_contents( ABSPATH . 'shoot.json', wp_json_encode( array( 'draft' => $draft[0]->ID ) ) );
`;

( async () => {
	const work = fs.mkdtempSync( path.join( os.tmpdir(), 'npmp-shoot-' ) );
	const blueprint = JSON.parse( fs.readFileSync( path.join( __dirname, '../blueprints/blueprint.json' ) ) );
	blueprint.steps.push( { step: 'runPHP', code: extra } );
	fs.writeFileSync( path.join( work, 'blueprint.json' ), JSON.stringify( blueprint ) );

	const server = spawn( 'npx', [ '--yes', '@wp-playground/cli@latest', 'server', '--port=' + port, '--blueprint=' + path.join( work, 'blueprint.json' ) ], { detached: true, stdio: 'ignore' } );
	const browser = await chromium.launch();
	try {
		let draft;
		for ( let i = 0; i < 180 && ! draft; i++ ) {
			await new Promise( ( r ) => setTimeout( r, 2000 ) );
			draft = await fetch( base + '/shoot.json' ).then( ( r ) => r.json() ).then( ( j ) => j.draft ).catch( () => null );
		}
		if ( ! draft ) {
			throw new Error( 'the demo never booted' );
		}
		fs.mkdirSync( out, { recursive: true } );

		const open = async () => ( await browser.newContext( { viewport: { width: 1280, height: 900 } } ) ).newPage();
		const shot = async ( page, n, url ) => {
			if ( url ) {
				await page.goto( base + url, { waitUntil: 'load' } );
			}
			await page.waitForTimeout( 2500 );
			await page.screenshot( { path: path.join( out, `screenshot-${ n }.png` ) } );
			console.log( 'screenshot-' + n, page.url().replace( base, '' ) );
		};

		const admin = await open();
		await shot( admin, 1, '/wp-admin/admin.php?page=npmp_membership' );
		await shot( admin, 2, '/wp-admin/admin.php?page=npmp_members' );
		await shot( admin, 5, '/wp-admin/admin.php?page=npmp-events' );
		await shot( admin, 6, '/wp-admin/admin.php?page=npmp_setup_wizard' );
		await shot( admin, 8, '/wp-admin/admin.php?page=npmp_payment_settings' );

		await admin.goto( `${ base }/wp-admin/post.php?post=${ draft }&action=edit` );
		await admin.waitForFunction( () => window.wp && window.wp.data && window.wp.data.select( 'core/editor' ).getCurrentPostId() );
		await admin.evaluate( () => {
			const prefs = window.wp.data.dispatch( 'core/preferences' );
			prefs.set( 'core/edit-post', 'welcomeGuide', false );
			prefs.set( 'core/edit-post', 'fullscreenMode', true );
			window.wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/document' );
		} );
		await shot( admin, 4 );

		// A visitor's view of the form: empty name and email, no admin bar.
		const visitor = await open();
		await visitor.context().addCookies( [ { name: 'playground_auto_login_already_happened', value: '1', url: base } ] );
		await shot( visitor, 3, '/donate/' );

		const staff = await open();
		await staff.context().addCookies( [ { name: 'playground_auto_login_already_happened', value: '1', url: base } ] );
		await staff.goto( base + '/wp-login.php' );
		await staff.fill( '#user_login', 'dana' );
		await staff.fill( '#user_pass', 'screenshot-only' );
		await staff.click( '#wp-submit' );
		await shot( staff, 7, '/wp-admin/admin.php?page=npmp_members' );
	} finally {
		await browser.close();
		process.kill( -server.pid );
		fs.rmSync( work, { recursive: true, force: true } );
	}
} )();
