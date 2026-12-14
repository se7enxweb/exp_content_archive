<?php
/**
 * Cronjob part contentarchive (runcronjobs.php contentarchive): runs every rule of exp_content_archive.ini
 * [ArchiveSettings] RuleList[] with Cronjob=enabled, as the user RunAsUser, at most MaxPerRun nodes per run and
 * BatchSize per rule; the next run goes on where this one stopped. Every move is written to var/log/<LogFile>.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

/** @var eZCLI $cli */
$cli = isset( $cli ) && $cli instanceof eZCLI ? $cli : eZCLI::instance();
$quiet = !empty( $isQuiet );

$previous = eZUser::currentUser();
$user = expContentArchiver::signInRunUser();
if ( !$user )
{
    $cli->error( 'content archive: no user ' . expContentArchiver::setting( 'RunAsUser', 'admin' ) . ' (exp_content_archive.ini [ArchiveSettings] RunAsUser); nothing archived' );
    return;
}
try
{
    $archiver = new expContentArchiver( array( 'say' => $quiet ? null : function ( $line ) use ( $cli ) { $cli->output( 'content archive: ' . $line ); } ) );
    $report = $archiver->runAll( true );
    $lines = $report->textLines( false );
    $cli->output( 'content archive: ' . end( $lines ) );
    if ( $report->failed() )
        foreach ( $report->rows as $row )
            if ( $row['action'] === expContentArchiveReport::FAILED )
                $cli->error( 'content archive: failed [' . $row['rule'] . '] node ' . $row['node_id'] . ': ' . $row['note'] );
}
finally
{
    if ( $previous instanceof eZUser )
        eZUser::setCurrentlyLoggedInUser( $previous, (int)$previous->attribute( 'contentobject_id' ) );
}
