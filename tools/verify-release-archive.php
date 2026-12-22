<?php
/**
 * CLI check of the release ZIP built by bin/build.sh, runnable anywhere PHP
 * runs (the PowerShell gate tools/verify-release-archive.ps1 does the same on
 * Windows).
 *
 * Fails unless:
 * - every file in the archive sits under one purrfect-match/ folder and matches
 *   the approved shipped set below (so a dev-only file can never ship);
 * - every committed file in the approved set that .gitattributes doesn't
 *   export-ignore is in the archive (so nothing shipped goes missing);
 * - each archived file is byte-identical to the committed file at HEAD
 *   (ignoring only CRLF vs LF line endings);
 * - the readme Stable tag, plugin header Version and PURRFECT_MATCH_VERSION
 *   inside the archive agree.
 *
 * Usage: php tools/verify-release-archive.php [path/to/purrfect-match.zip]
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 2 );
}

// The approved shipped set: what WordPress needs at runtime. Anything else in
// the archive is a packaging bug (fix .gitattributes export-ignore).
$approved = array(
	'#^LICENSE$#',
	'#^readme\.txt$#',
	'#^purrfect-match\.php$#',
	'#^uninstall\.php$#',
	'#^includes/[^/]+\.php$#',
	'#^templates/[^/]+\.php$#',
	'#^assets/css/[^/]+\.css$#',
	'#^assets/js/[^/]+\.js$#',
);

$root   = dirname( __DIR__ );
$prefix = 'purrfect-match/';
$zip    = isset( $argv[1] ) ? $argv[1] : $root . '/dist/purrfect-match.zip';

function pm_zip_fail( $message ) {
	fwrite( STDERR, 'RELEASE ARCHIVE FAILURE: ' . $message . "\n" );
	exit( 1 );
}

function pm_zip_approved( $path, array $approved ) {
	foreach ( $approved as $pattern ) {
		if ( preg_match( $pattern, $path ) ) {
			return true;
		}
	}
	return false;
}

/** Raw bytes of a committed file at HEAD (exec() would trim line endings). */
function pm_zip_blob( $root, $path ) {
	$bytes = shell_exec( 'git -C ' . escapeshellarg( $root ) . ' cat-file blob ' . escapeshellarg( 'HEAD:' . $path ) . ' 2>/dev/null' );
	if ( ! is_string( $bytes ) ) {
		pm_zip_fail( 'cannot read HEAD:' . $path );
	}
	return $bytes;
}

/** Whether .gitattributes marks a path export-ignore (deliberately not shipped). */
function pm_zip_export_ignored( $root, $path ) {
	$line = pm_zip_git( $root, 'check-attr export-ignore -- ' . escapeshellarg( $path ) );
	return isset( $line[0] ) && ': export-ignore: set' === substr( $line[0], -strlen( ': export-ignore: set' ) );
}

function pm_zip_git( $root, $args ) {
	$output = array();
	$status = 0;
	exec( 'git -C ' . escapeshellarg( $root ) . ' ' . $args . ' 2>/dev/null', $output, $status );
	if ( 0 !== $status ) {
		pm_zip_fail( 'git ' . $args . ' failed' );
	}
	return $output;
}

if ( ! class_exists( 'ZipArchive' ) ) {
	pm_zip_fail( 'the PHP zip extension is required' );
}
if ( ! is_file( $zip ) ) {
	pm_zip_fail( 'archive not found: ' . $zip . ' (run bash bin/build.sh first)' );
}

$archive = new ZipArchive();
if ( true !== $archive->open( $zip ) ) {
	pm_zip_fail( 'cannot open ' . $zip );
}

// Files in the archive (directory entries carry no content and are skipped).
$archived = array();
for ( $i = 0; $i < $archive->numFiles; $i++ ) {
	$name = $archive->getNameIndex( $i );
	if ( '/' === substr( $name, -1 ) ) {
		continue;
	}
	if ( 0 !== strpos( $name, $prefix ) ) {
		pm_zip_fail( 'entry outside the ' . $prefix . ' folder: ' . $name );
	}
	$archived[ substr( $name, strlen( $prefix ) ) ] = $name;
}

foreach ( array_keys( $archived ) as $path ) {
	if ( ! pm_zip_approved( $path, $approved ) ) {
		pm_zip_fail( 'dev-only or unexpected file shipped: ' . $path );
	}
}

$committed = pm_zip_git( $root, 'ls-tree -r --name-only HEAD' );
foreach ( $committed as $path ) {
	if ( pm_zip_approved( $path, $approved ) && ! isset( $archived[ $path ] ) && ! pm_zip_export_ignored( $root, $path ) ) {
		pm_zip_fail( 'committed runtime file missing from the archive: ' . $path );
	}
}

foreach ( $archived as $path => $name ) {
	if ( ! in_array( $path, $committed, true ) ) {
		pm_zip_fail( 'archived file is not committed at HEAD: ' . $path );
	}
	// Exact bytes, except CRLF vs LF (a Windows checkout's line endings).
	$expected = str_replace( "\r\n", "\n", pm_zip_blob( $root, $path ) );
	$actual   = str_replace( "\r\n", "\n", (string) $archive->getFromName( $name ) );
	if ( $actual !== $expected ) {
		pm_zip_fail( 'archived file differs from HEAD: ' . $path );
	}
}

$readme    = (string) $archive->getFromName( $prefix . 'readme.txt' );
$bootstrap = (string) $archive->getFromName( $prefix . 'purrfect-match.php' );
$archive->close();

preg_match( '/^Stable tag:\s*(\S+)\s*$/m', $readme, $tag );
preg_match( '/^ \* Version:\s*(\S+)\s*$/m', $bootstrap, $header );
preg_match( "/PURRFECT_MATCH_VERSION', '([^']+)'/", $bootstrap, $constant );
$versions = array(
	'readme Stable tag' => isset( $tag[1] ) ? $tag[1] : '',
	'plugin header'     => isset( $header[1] ) ? $header[1] : '',
	'version constant'  => isset( $constant[1] ) ? $constant[1] : '',
);
if ( in_array( '', $versions, true ) || 1 !== count( array_unique( $versions ) ) ) {
	pm_zip_fail( 'versions disagree inside the archive: ' . json_encode( $versions ) );
}

echo 'RELEASE ARCHIVE VERIFICATION PASSED (' . count( $archived ) . ' files, version ' . $versions['plugin header'] . ")\n";
