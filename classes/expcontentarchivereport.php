<?php
/**
 * File containing the expContentArchiveReport class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

/**
 * What an archive run did, one row per candidate, and the totals. Rendered as text (the console), JSON or CSV.
 *
 * Row keys: rule, node_id, object_id, name, class, date (Y-m-d), action, target, old_url, new_url, history, note.
 * action is one of: moved, would move, queued, skipped, failed.
 * history is "kept" when the old URL is still stored as a history alias of the node (it redirects), "missing"
 * when it is not, "" when nothing was moved.
 */
class expContentArchiveReport
{
    const MOVED = 'moved';
    const WOULD_MOVE = 'would move';
    const QUEUED = 'queued';
    const SKIPPED = 'skipped';
    const FAILED = 'failed';

    /** @var array[] */
    public $rows = array();

    /** @var string[] lines that are not about one candidate (a folder created, a rule that cannot run) */
    public $notes = array();

    /** @var bool */
    public $dryRun = false;

    /**
     * @param bool $dryRun
     */
    public function __construct( $dryRun = false )
    {
        $this->dryRun = (bool)$dryRun;
    }

    /**
     * @param array $row
     */
    public function add( array $row )
    {
        $this->rows[] = array_merge( array( 'rule' => '', 'node_id' => 0, 'object_id' => 0, 'name' => '', 'class' => '',
            'date' => '', 'action' => '', 'target' => '', 'old_url' => '', 'new_url' => '', 'history' => '', 'note' => '' ), $row );
    }

    /**
     * @param string $line
     */
    public function note( $line )
    {
        $this->notes[] = (string)$line;
    }

    /**
     * The number of rows per action.
     *
     * @return int[]
     */
    public function totals()
    {
        $totals = array( self::MOVED => 0, self::WOULD_MOVE => 0, self::QUEUED => 0, self::SKIPPED => 0, self::FAILED => 0 );
        foreach ( $this->rows as $row )
        {
            if ( isset( $totals[$row['action']] ) )
                $totals[$row['action']]++;
        }
        return $totals;
    }

    /**
     * Did anything fail?
     *
     * @return bool
     */
    public function failed()
    {
        $t = $this->totals();
        return $t[self::FAILED] > 0;
    }

    /**
     * The report as text lines for the console and the log.
     *
     * @param bool $withSkipped list the skipped candidates too
     * @return string[]
     */
    public function textLines( $withSkipped = true )
    {
        $lines = array();
        foreach ( $this->notes as $note )
            $lines[] = 'NOTE  ' . $note;
        foreach ( $this->rows as $r )
        {
            if ( !$withSkipped && $r['action'] === self::SKIPPED )
                continue;
            $line = sprintf( '%-10s [%s] node %d "%s" (%s, %s)', strtoupper( $r['action'] ), $r['rule'], $r['node_id'],
                             $r['name'], $r['class'], $r['date'] !== '' ? $r['date'] : 'no date' );
            if ( $r['target'] !== '' )
                $line .= ' -> ' . $r['target'];
            if ( $r['old_url'] !== '' && $r['new_url'] !== '' && $r['old_url'] !== $r['new_url'] )
                $line .= ' | /' . $r['old_url'] . ' -> /' . $r['new_url'];
            if ( $r['history'] !== '' )
                $line .= ' | old URL ' . ( $r['history'] === 'kept' ? 'redirects (history alias kept)' : 'NOT kept' );
            if ( $r['note'] !== '' )
                $line .= ' | ' . $r['note'];
            $lines[] = $line;
        }
        $t = $this->totals();
        $lines[] = sprintf( 'TOTAL %s%d moved, %d would move, %d queued as jobs, %d skipped, %d failed',
                            $this->dryRun ? '(dry run) ' : '', $t[self::MOVED], $t[self::WOULD_MOVE], $t[self::QUEUED],
                            $t[self::SKIPPED], $t[self::FAILED] );
        return $lines;
    }

    /**
     * @return string
     */
    public function json()
    {
        return json_encode( array( 'dry_run' => $this->dryRun, 'totals' => $this->totals(), 'notes' => $this->notes,
                                   'rows' => $this->rows ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    }

    /**
     * @return string
     */
    public function csv()
    {
        $handle = fopen( 'php://temp', 'w+' );
        $columns = array( 'rule', 'node_id', 'object_id', 'name', 'class', 'date', 'action', 'target', 'old_url', 'new_url', 'history', 'note' );
        fputcsv( $handle, $columns, ',', '"', '\\' );
        foreach ( $this->rows as $row )
        {
            $line = array();
            foreach ( $columns as $c )
                $line[] = self::csvSafe( (string)$row[$c] );
            fputcsv( $handle, $line, ',', '"', '\\' );
        }
        rewind( $handle );
        $out = stream_get_contents( $handle );
        fclose( $handle );
        return $out;
    }

    /**
     * A cell that a spreadsheet would read as a formula gets a leading apostrophe (names are written by editors).
     *
     * @param string $value
     * @return string
     */
    public static function csvSafe( $value )
    {
        return ( $value !== '' && strpos( '=+-@', $value[0] ) !== false ) ? "'" . $value : $value;
    }
}
