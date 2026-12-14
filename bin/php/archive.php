#!/usr/bin/env php
<?php
/**
 * Runs the archive rules now, or shows what they would do. Ends with PASS or FAIL.
 *
 *   ./console ext:exp_content_archive:archive --list                     the rules and whether they are valid
 *   ./console ext:exp_content_archive:archive --dry-run                  every rule, report only, change nothing
 *   ./console ext:exp_content_archive:archive --rule=news --limit=20     one rule, at most 20 nodes
 *   ./console ext:exp_content_archive:archive --dry-run --format=json --report-file=var/tmp/archive.json
 *   ./console ext:exp_content_archive:archive --dry-run --now=2027-06-01 how the rules would see that day
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

require 'autoload.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array( 'description' => 'exp_content_archive: move old content into dated archive folders',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[list][rule:][dry-run][limit:][now:][format:][report-file:][skipped][batch-size:][user:]', '',
    array( 'list' => 'List the rules and what is wrong with them, then stop',
           'rule' => 'Run only this rule (also one with Cronjob=disabled)',
           'dry-run' => 'Report what would be archived, change nothing (no folder, no move)',
           'limit' => 'At most this many nodes in the run (default: [ArchiveSettings] MaxPerRun)',
           'now' => 'Count the age from this date (YYYY-MM-DD) instead of today, e.g. to preview a coming run',
           'format' => 'text (default), json or csv',
           'report-file' => 'Also write the report to this file (format from --format, or the file extension)',
           'skipped' => 'List the skipped candidates too (text format)',
           'batch-size' => 'Archive at most this many nodes per rule (default: each rule\'s BatchSize)',
           'user' => 'Act as this login (default: [ArchiveSettings] RunAsUser)' ) );
$script->initialize();

$names = expContentArchiveRule::names();
if ( $options['list'] )
{
    if ( !$names )
        $cli->output( 'No rules: exp_content_archive.ini [ArchiveSettings] RuleList[] is empty.' );
    $bad = 0;
    foreach ( $names as $name )
    {
        $rule = expContentArchiveRule::fromIni( $name );
        $cli->output( sprintf( '%-4s %s "%s": %s from node(s) %s, age %s, into node %d as %s, cronjob %s', $rule['errors'] ? 'BAD' : 'OK',
            $name, $rule['title'], implode( ', ', $rule['classes'] ), implode( ', ', $rule['sources'] ), $rule['age'],
            $rule['archive_node'], $rule['folder_pattern'], $rule['cronjob'] ? 'on' : 'off' ) );
        foreach ( $rule['errors'] as $error )
            $cli->output( '     - ' . $error );
        $bad += $rule['errors'] ? 1 : 0;
    }
    $cli->output( $bad ? 'FAIL' : 'PASS' );
    $script->shutdown( $bad ? 1 : 0 );
}

$now = time();
if ( $options['now'] )
{
    $parsed = DateTime::createFromFormat( '!Y-m-d', (string)$options['now'] );
    if ( !$parsed )
    {
        $cli->output( 'FAIL  --now must be a date as YYYY-MM-DD' );
        $script->shutdown( 1 );
    }
    $now = $parsed->getTimestamp();
}
if ( $options['rule'] && !in_array( (string)$options['rule'], $names, true ) )
{
    $cli->output( 'FAIL  no rule "' . $options['rule'] . '" in RuleList[] (see --list)' );
    $script->shutdown( 1 );
}
$user = expContentArchiver::signInRunUser( $options['user'] ? (string)$options['user'] : null );
if ( !$user )
{
    $cli->output( 'FAIL  no such user (RunAsUser or --user)' );
    $script->shutdown( 1 );
}

$format = $options['format'] ? strtolower( (string)$options['format'] ) : '';
$file = $options['report-file'] ? (string)$options['report-file'] : '';
if ( $format === '' && $file !== '' )
    $format = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
if ( !in_array( $format, array( '', 'text', 'txt', 'json', 'csv' ), true ) )
{
    $cli->output( 'FAIL  --format must be text, json or csv' );
    $script->shutdown( 1 );
}
$text = $format === '' || $format === 'text' || $format === 'txt';

$archiver = new expContentArchiver( array(
    'dry_run' => (bool)$options['dry-run'],
    'limit' => $options['limit'] !== null && $options['limit'] !== false ? (int)$options['limit'] : (int)expContentArchiver::setting( 'MaxPerRun', 0 ),
    'batch_size' => $options['batch-size'] ? (int)$options['batch-size'] : 0,
    'now' => $now,
    'say' => $text ? function ( $line ) use ( $cli ) { $cli->output( '... ' . $line ); } : null ) );
$report = $options['rule'] ? $archiver->runRule( expContentArchiveRule::fromIni( (string)$options['rule'] ) ) : $archiver->runAll( false );

if ( $format === 'json' )
    $out = $report->json();
elseif ( $format === 'csv' )
    $out = $report->csv();
else
    $out = implode( "\n", $report->textLines( (bool)$options['skipped'] ) );
if ( $file !== '' )
{
    if ( file_put_contents( $file, $out . "\n" ) === false )
    {
        $cli->output( "FAIL  cannot write $file" );
        $script->shutdown( 1 );
    }
    $cli->output( "report written to $file" );
}
if ( $file === '' || $text )
    $cli->output( $out );
$cli->output( $report->failed() ? 'FAIL' : 'PASS' );
$script->shutdown( $report->failed() ? 1 : 0 );
