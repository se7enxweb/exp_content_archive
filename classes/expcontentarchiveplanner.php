<?php
/**
 * File containing the expContentArchivePlanner class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

/**
 * The decisions of the archive, as pure functions on plain values: how old is "old", which dated folder a page
 * goes to, and whether one candidate is archived or skipped (and why). expContentArchiver reads the content and
 * calls these; tests/run.php tests them without a database.
 */
class expContentArchivePlanner
{
    /** Why a candidate is not archived */
    const SKIP_NO_DATE = 'no date';
    const SKIP_TOO_NEW = 'not old enough';
    const SKIP_IN_ARCHIVE = 'already in the archive';
    const SKIP_STATE = 'object state does not match StateFilter';
    const SKIP_SECTION = 'section does not match SectionFilter';
    const SKIP_LARGE = 'subtree too large (LargeSubtree=skip)';
    const SKIP_IS_SOURCE = 'is a source node itself';

    /**
     * Reads an age such as "18 months", "2 years", "6 weeks", "90 days" (singular or plural, any case).
     *
     * @param string $text
     * @return array|null array( number, unit ) with unit day, week, month or year; null when not understood
     */
    public static function parseAge( $text )
    {
        if ( !preg_match( '/^\s*(\d+)\s*(day|week|month|year)s?\s*$/i', (string)$text, $m ) )
            return null;
        $n = (int)$m[1];
        if ( $n < 1 )
            return null;
        return array( $n, strtolower( $m[2] ) );
    }

    /**
     * The cut-off time: content dated on or before it is old enough to archive.
     *
     * @param array $ageSpec array( number, unit ) from parseAge()
     * @param int $now
     * @return int
     */
    public static function cutoff( array $ageSpec, $now )
    {
        $date = new DateTime( '@' . (int)$now );
        $date->setTimezone( new DateTimeZone( date_default_timezone_get() ) );
        $date->modify( '-' . (int)$ageSpec[0] . ' ' . $ageSpec[1] . ( $ageSpec[0] > 1 ? 's' : '' ) );
        return $date->getTimestamp();
    }

    /**
     * A folder pattern is one or more date() formats separated by "/", each made of date letters only (and - _ .).
     *
     * @param string $pattern
     * @return bool
     */
    public static function validPattern( $pattern )
    {
        $parts = explode( '/', (string)$pattern );
        foreach ( $parts as $part )
        {
            if ( !preg_match( '/^[dDjlNSwzWFmMntLoYyaABgGhHisuveIOPpTZcrU\-_. ]+$/', $part ) || !preg_match( '/[A-Za-z]/', $part ) )
                return false;
        }
        return count( $parts ) <= 4;
    }

    /**
     * The names of the dated folders for a time: "Y/m" and 2024-05-17 give array( "2024", "05" ).
     *
     * @param string $pattern
     * @param int $timestamp
     * @return string[]
     */
    public static function folderNames( $pattern, $timestamp )
    {
        $names = array();
        foreach ( explode( '/', (string)$pattern ) as $part )
            $names[] = trim( date( $part, (int)$timestamp ) );
        return $names;
    }

    /**
     * The kind of each level of a pattern, for labels in navigation: "year", "month" (a month number), "monthname",
     * "day" or "other".
     *
     * @param string $pattern
     * @return string[]
     */
    public static function levelKinds( $pattern )
    {
        $kinds = array();
        foreach ( explode( '/', (string)$pattern ) as $part )
        {
            $part = trim( $part );
            if ( $part === 'Y' || $part === 'y' || $part === 'o' )
                $kinds[] = 'year';
            elseif ( $part === 'm' || $part === 'n' )
                $kinds[] = 'month';
            elseif ( $part === 'F' || $part === 'M' )
                $kinds[] = 'monthname';
            elseif ( $part === 'd' || $part === 'j' )
                $kinds[] = 'day';
            else
                $kinds[] = 'other';
        }
        return $kinds;
    }

    /**
     * Is the node with the path string $path inside the subtree of node $nodeID (or that node itself)?
     *
     * @param string $path "/1/2/59/"
     * @param int $nodeID
     * @return bool
     */
    public static function isInside( $path, $nodeID )
    {
        return (int)$nodeID > 0 && strpos( (string)$path, '/' . (int)$nodeID . '/' ) !== false;
    }

    /**
     * Decides about one candidate.
     *
     * @param array $candidate node_id, path (path string), date (int, 0 when none), states ("group/state" list),
     *                         section (section identifier), subtree_size (nodes below it, the node not counted)
     * @param array $rule from expContentArchiveRule
     * @param int $cutoff
     * @param int $archivePathNodeID the node id of the archive root (candidates inside it are skipped)
     * @param int $largeLimit from this many nodes below a candidate on, it is a large subtree (0: no limit)
     * @return string '' to archive it, else one of the SKIP_ reasons
     */
    public static function decide( array $candidate, array $rule, $cutoff, $archivePathNodeID, $largeLimit )
    {
        if ( in_array( (int)$candidate['node_id'], $rule['sources'], true ) )
            return self::SKIP_IS_SOURCE;
        if ( self::isInside( $candidate['path'], $archivePathNodeID ) )
            return self::SKIP_IN_ARCHIVE;
        if ( (int)$candidate['date'] <= 0 )
            return self::SKIP_NO_DATE;
        if ( (int)$candidate['date'] > (int)$cutoff )
            return self::SKIP_TOO_NEW;
        if ( $rule['state_filter'] && !array_intersect( $rule['state_filter'], (array)$candidate['states'] ) )
            return self::SKIP_STATE;
        if ( $rule['section_filter'] && !in_array( (string)$candidate['section'], $rule['section_filter'], true ) )
            return self::SKIP_SECTION;
        if ( $rule['large_subtree'] === 'skip' && (int)$largeLimit > 0 && (int)$candidate['subtree_size'] >= (int)$largeLimit )
            return self::SKIP_LARGE;
        return '';
    }

    /**
     * Should a candidate go through a background content job ("move" job of the kernel) instead of a move now?
     *
     * @param array $candidate
     * @param array $rule
     * @param int $largeLimit
     * @return bool
     */
    public static function useJob( array $candidate, array $rule, $largeLimit )
    {
        return $rule['large_subtree'] === 'job' && (int)$largeLimit > 0 && (int)$candidate['subtree_size'] >= (int)$largeLimit;
    }

    /**
     * How many more a run may archive: the rule's batch size, the run's limit and what the run has done already.
     *
     * @param int $batchSize
     * @param int $runLimit 0: none
     * @param int $doneInRun
     * @return int
     */
    public static function remaining( $batchSize, $runLimit, $doneInRun )
    {
        $left = (int)$batchSize;
        if ( (int)$runLimit > 0 )
            $left = min( $left, (int)$runLimit - (int)$doneInRun );
        return max( 0, $left );
    }
}
