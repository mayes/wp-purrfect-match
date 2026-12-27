<?php
/**
 * How the PHP verifiers report: every failure, not only the first. A failed
 * check is printed and the run goes on; the run still ends with exit code 1.
 */

$GLOBALS['pm_report'] = array( 'failures' => 0 );

/**
 * Report one failure.
 *
 * @param string $suite   The verifier's name, in capitals.
 * @param string $message What went wrong.
 * @return void
 */
function pm_report_failure( $suite, $message ) {
	fwrite( STDERR, $suite . ' FAILURE: ' . $message . "\n" );
	if ( ++$GLOBALS['pm_report']['failures'] >= 25 ) {
		fwrite( STDERR, "Stopping after 25 failures: the later ones usually follow from the first.\n" );
		exit( 1 );
	}
}

/**
 * End a verifier.
 *
 * @param string $passed The line to print when nothing failed.
 * @return void
 */
function pm_report_end( $passed ) {
	$failures = $GLOBALS['pm_report']['failures'];
	if ( $failures ) {
		fwrite( STDERR, $failures . ( 1 === $failures ? " failure\n" : " failures\n" ) );
		exit( 1 );
	}
	echo $passed . "\n";
	exit( 0 );
}
