<?php
/**
 * exp_content_archive tests that need no kernel and no database: reading a rule block, ages and cut-off times,
 * folder patterns and names, the decision per candidate, batch budgets, and the report (text, JSON, CSV).
 * Run: php tests/run.php (exit 1 on a failure).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 */
error_reporting( E_ALL );
ini_set( 'display_errors', '1' );
date_default_timezone_set( 'UTC' );

$root = dirname( __DIR__ );
require $root . '/classes/expcontentarchiveplanner.php';
require $root . '/classes/expcontentarchiverule.php';
require $root . '/classes/expcontentarchivereport.php';

$fail = 0;
$n = 0;
function check( $name, $ok )
{
    global $fail, $n;
    $n++;
    if ( !$ok )
    {
        $fail++;
        echo "FAIL: $name\n";
    }
}

// --- rules -----------------------------------------------------------------------------------------------------
$block = array(
    'Title' => 'News archive',
    'SourceNodeList' => array( '61', '62' ),
    'ClassList' => array( 'article', 'blog_post' ),
    'DateAttributeList' => array( 'blog_post' => 'publication_date' ),
    'Age' => '18 months',
    'ArchiveNodeID' => '2050',
    'SetState' => 'content_archive/archived',
    'StateFilter' => array( 'content_archive/live' ),
    'BatchSize' => '25',
);
$rule = expContentArchiveRule::normalize( 'news', $block );
check( 'valid rule has no errors', $rule['errors'] === array() );
check( 'title read', $rule['title'] === 'News archive' );
check( 'sources are ints', $rule['sources'] === array( 61, 62 ) );
check( 'per-class date attribute', $rule['date_attributes']['blog_post'] === 'publication_date' );
check( 'default date attribute is published', $rule['date_attributes']['article'] === 'published' );
check( 'age parsed', $rule['age_spec'] === array( 18, 'month' ) );
check( 'pattern default Y/m', $rule['folder_pattern'] === 'Y/m' );
check( 'batch size read', $rule['batch_size'] === 25 );
check( 'cronjob default on', $rule['cronjob'] === true );
check( 'main node only default', $rule['main_node_only'] === true );
check( 'large subtree default job', $rule['large_subtree'] === 'job' );
check( 'keep old url default alias', $rule['keep_old_url'] === 'alias' );
check( 'keep old url history', expContentArchiveRule::normalize( 'h', array( 'KeepOldUrl' => 'History' ) + $block )['keep_old_url'] === 'history' );

$empty = expContentArchiveRule::normalize( 'x', array() );
check( 'empty rule: sources error', (bool)preg_grep( '/SourceNodeList/', $empty['errors'] ) );
check( 'empty rule: class error', (bool)preg_grep( '/ClassList/', $empty['errors'] ) );
check( 'empty rule: archive node error', (bool)preg_grep( '/ArchiveNodeID/', $empty['errors'] ) );

$bad = expContentArchiveRule::normalize( 'bad', array( 'SourceNodeList' => array( 'news' ), 'ClassList' => array( 'article' ),
    'ArchiveNodeID' => '9', 'Age' => 'soon', 'FolderPattern' => 'Y//m', 'SetState' => 'archived', 'LargeSubtree' => 'maybe',
    'DateAttributeList' => array( 'article' => 'Pub Date' ), 'KeepOldUrl' => 'never' ) );
check( 'non-numeric source refused', (bool)preg_grep( '/not a node id/', $bad['errors'] ) );
check( 'bad age refused', (bool)preg_grep( '/Age=soon/', $bad['errors'] ) );
check( 'bad pattern refused', (bool)preg_grep( '/FolderPattern/', $bad['errors'] ) );
check( 'state without group refused', (bool)preg_grep( '/group identifier/', $bad['errors'] ) );
check( 'bad large subtree mode refused', (bool)preg_grep( '/LargeSubtree/', $bad['errors'] ) );
check( 'bad keep old url refused', (bool)preg_grep( '/KeepOldUrl/', $bad['errors'] ) );
check( 'bad attribute identifier refused', (bool)preg_grep( '/DateAttributeList\[article\]/', $bad['errors'] ) );
check( 'node 1 is not a source', (bool)preg_grep( '/not a node id/', expContentArchiveRule::normalize( 'r', array( 'SourceNodeList' => array( '1' ) ) )['errors'] ) );

// --- ages and cut-off ------------------------------------------------------------------------------------------
check( 'age days', expContentArchivePlanner::parseAge( '90 days' ) === array( 90, 'day' ) );
check( 'age singular', expContentArchivePlanner::parseAge( '1 year' ) === array( 1, 'year' ) );
check( 'age case and spaces', expContentArchivePlanner::parseAge( ' 6 Weeks ' ) === array( 6, 'week' ) );
check( 'age zero refused', expContentArchivePlanner::parseAge( '0 days' ) === null );
check( 'age without unit refused', expContentArchivePlanner::parseAge( '30' ) === null );
check( 'age negative refused', expContentArchivePlanner::parseAge( '-3 months' ) === null );
$now = gmmktime( 12, 0, 0, 12, 13, 2026 );
check( 'cutoff 12 months', expContentArchivePlanner::cutoff( array( 12, 'month' ), $now ) === gmmktime( 12, 0, 0, 12, 13, 2025 ) );
check( 'cutoff 1 day', expContentArchivePlanner::cutoff( array( 1, 'day' ), $now ) === $now - 86400 );
check( 'cutoff 2 weeks', expContentArchivePlanner::cutoff( array( 2, 'week' ), $now ) === $now - 14 * 86400 );
check( 'cutoff 2 years', expContentArchivePlanner::cutoff( array( 2, 'year' ), $now ) === gmmktime( 12, 0, 0, 12, 13, 2024 ) );

// --- folder patterns -------------------------------------------------------------------------------------------
$may = gmmktime( 9, 30, 0, 5, 17, 2024 );
check( 'pattern Y/m', expContentArchivePlanner::folderNames( 'Y/m', $may ) === array( '2024', '05' ) );
check( 'pattern Y', expContentArchivePlanner::folderNames( 'Y', $may ) === array( '2024' ) );
check( 'pattern Y/m/d', expContentArchivePlanner::folderNames( 'Y/m/d', $may ) === array( '2024', '05', '17' ) );
check( 'pattern Y/F', expContentArchivePlanner::folderNames( 'Y/F', $may ) === array( '2024', 'May' ) );
check( 'pattern valid', expContentArchivePlanner::validPattern( 'Y/m' ) && expContentArchivePlanner::validPattern( 'Y-m' ) );
check( 'pattern empty level invalid', !expContentArchivePlanner::validPattern( 'Y//m' ) );
check( 'pattern with path chars invalid', !expContentArchivePlanner::validPattern( '../Y' ) );
check( 'pattern too deep invalid', !expContentArchivePlanner::validPattern( 'Y/m/d/H/i' ) );
check( 'level kinds', expContentArchivePlanner::levelKinds( 'Y/m' ) === array( 'year', 'month' ) );
check( 'level kinds month name', expContentArchivePlanner::levelKinds( 'Y/F/d' ) === array( 'year', 'monthname', 'day' ) );

// --- decisions -------------------------------------------------------------------------------------------------
$cutoff = gmmktime( 0, 0, 0, 1, 1, 2025 );
$base = array( 'node_id' => 500, 'path' => '/1/2/61/500/', 'date' => $may, 'states' => array( 'content_archive/live' ),
               'section' => 'standard', 'subtree_size' => 0 );
check( 'old candidate archived', expContentArchivePlanner::decide( $base, $rule, $cutoff, 2050, 50 ) === '' );
check( 'new candidate skipped', expContentArchivePlanner::decide( array( 'date' => $cutoff + 1 ) + $base, $rule, $cutoff, 2050, 50 ) === expContentArchivePlanner::SKIP_TOO_NEW );
check( 'cutoff itself is old enough', expContentArchivePlanner::decide( array( 'date' => $cutoff ) + $base, $rule, $cutoff, 2050, 50 ) === '' );
check( 'no date skipped', expContentArchivePlanner::decide( array( 'date' => 0 ) + $base, $rule, $cutoff, 2050, 50 ) === expContentArchivePlanner::SKIP_NO_DATE );
check( 'inside archive skipped', expContentArchivePlanner::decide( array( 'path' => '/1/2/2050/2051/500/' ) + $base, $rule, $cutoff, 2050, 50 ) === expContentArchivePlanner::SKIP_IN_ARCHIVE );
check( 'node id prefix is not inside', expContentArchivePlanner::isInside( '/1/2/20500/', 2050 ) === false );
check( 'state filter skips', expContentArchivePlanner::decide( array( 'states' => array( 'content_archive/archived' ) ) + $base, $rule, $cutoff, 2050, 50 ) === expContentArchivePlanner::SKIP_STATE );
check( 'source node itself skipped', expContentArchivePlanner::decide( array( 'node_id' => 61 ) + $base, $rule, $cutoff, 2050, 50 ) === expContentArchivePlanner::SKIP_IS_SOURCE );
$sectionRule = array( 'section_filter' => array( 'news' ) ) + $rule;
check( 'section filter skips', expContentArchivePlanner::decide( $base, $sectionRule, $cutoff, 2050, 50 ) === expContentArchivePlanner::SKIP_SECTION );
check( 'section filter passes', expContentArchivePlanner::decide( array( 'section' => 'news' ) + $base, $sectionRule, $cutoff, 2050, 50 ) === '' );
$skipRule = array( 'large_subtree' => 'skip' ) + $rule;
check( 'large subtree skipped in skip mode', expContentArchivePlanner::decide( array( 'subtree_size' => 50 ) + $base, $skipRule, $cutoff, 2050, 50 ) === expContentArchivePlanner::SKIP_LARGE );
check( 'large subtree archived in job mode', expContentArchivePlanner::decide( array( 'subtree_size' => 50 ) + $base, $rule, $cutoff, 2050, 50 ) === '' );
check( 'job mode uses a job', expContentArchivePlanner::useJob( array( 'subtree_size' => 50 ) + $base, $rule, 50 ) === true );
check( 'small subtree moved now', expContentArchivePlanner::useJob( array( 'subtree_size' => 49 ) + $base, $rule, 50 ) === false );
check( 'no limit no job', expContentArchivePlanner::useJob( array( 'subtree_size' => 5000 ) + $base, $rule, 0 ) === false );

// --- budgets ---------------------------------------------------------------------------------------------------
check( 'budget batch only', expContentArchivePlanner::remaining( 50, 0, 10 ) === 50 );
check( 'budget run limit', expContentArchivePlanner::remaining( 50, 30, 10 ) === 20 );
check( 'budget used up', expContentArchivePlanner::remaining( 50, 30, 40 ) === 0 );

// --- report ----------------------------------------------------------------------------------------------------
$report = new expContentArchiveReport( true );
$report->add( array( 'rule' => 'news', 'node_id' => 500, 'name' => 'Old story', 'class' => 'article', 'date' => '2024-05-17',
                     'action' => expContentArchiveReport::WOULD_MOVE, 'target' => 'archive/2024/05' ) );
$report->add( array( 'rule' => 'news', 'node_id' => 501, 'name' => '=HYPERLINK("x")', 'action' => expContentArchiveReport::SKIPPED, 'note' => 'not old enough' ) );
$report->note( 'created the folder archive/2024' );
$totals = $report->totals();
check( 'report totals', $totals['would move'] === 1 && $totals['skipped'] === 1 && $totals['moved'] === 0 );
$lines = $report->textLines( false );
check( 'text hides skipped', !preg_grep( '/node 501/', $lines ) );
check( 'text shows target', (bool)preg_grep( '#WOULD MOVE.*-> archive/2024/05#', $lines ) );
check( 'text total says dry run', strpos( end( $lines ), '(dry run)' ) !== false );
$json = json_decode( $report->json(), true );
check( 'json parses', is_array( $json ) && $json['dry_run'] === true && count( $json['rows'] ) === 2 );
check( 'csv neutralizes formulas', strpos( $report->csv(), "'=HYPERLINK" ) !== false );
check( 'report not failed', $report->failed() === false );
$report->add( array( 'action' => expContentArchiveReport::FAILED ) );
check( 'report failed', $report->failed() === true );

echo $fail ? "FAIL: $fail of $n checks failed\n" : "PASS: $n checks\n";
exit( $fail ? 1 : 0 );
