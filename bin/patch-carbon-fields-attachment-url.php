<?php
/**
 * Encode the arguments of Carbon Fields' attachment preview request.
 *
 * The file and image fields build `carbon-fields/v1/attachment?type=...&value=...` from
 * the field's value without encoding it, so a value holding `&` or `=` is read as more
 * arguments. Wrap both in encodeURIComponent() in the minified bundles that WPUM loads.
 *
 * Exits with an error when a bundle that requests the route isn't patched, so a Carbon
 * Fields update that changes the code fails the build instead of shipping unpatched.
 */

parse_str( $argv[1], $args );

$build = './release/' . $args['version'] . '/vendor-dist/htmlburger/carbon-fields/build';
$files = glob( $build . '/*/*.min.js' );

if ( ! $files ) {
	fwrite( STDERR, "No Carbon Fields bundles found in $build\n" );
	exit( 1 );
}

$patched = 0;

foreach ( $files as $file ) {
	$contents = file_get_contents( $file );

	if ( false === strpos( $contents, 'carbon-fields/v1/attachment' ) ) {
		continue;
	}

	if ( false !== strpos( $contents, '&value=${encodeURIComponent(' ) ) {
		++$patched;
		continue;
	}

	$contents = preg_replace(
		'/(carbon-fields\/v1\/attachment[?&]type=\$\{)([\w$.]+)(\}&value=\$\{)([\w$.]+)(\})/',
		'$1encodeURIComponent($2)$3encodeURIComponent($4)$5',
		$contents,
		-1,
		$count
	);

	// The route is requested twice: with pretty permalinks, and with ?rest_route.
	if ( 2 !== $count ) {
		fwrite( STDERR, "Carbon Fields attachment URL patch did not apply to $file ($count of 2)\n" );
		exit( 1 );
	}

	file_put_contents( $file, $contents );
	++$patched;
}

if ( ! $patched ) {
	fwrite( STDERR, "No Carbon Fields bundle requests the attachment route\n" );
	exit( 1 );
}
