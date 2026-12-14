<?php
/**
 * File containing the expContentArchiveRule class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

/**
 * One archive rule set: the block [Rule-<name>] of exp_content_archive.ini, read into a plain array and checked.
 *
 *   $rule = expContentArchiveRule::fromIni( 'news' );            // reads exp_content_archive.ini
 *   $rule = expContentArchiveRule::normalize( 'news', $group );  // the same from an array (tests)
 *   if ( $rule['errors'] ) ...                                   // what is wrong, one message each
 *
 * The array keys: name, title, cronjob, sources (int[]), classes (string[]), date_attributes (class => attribute or
 * "published"/"modified"), age (the text), age_spec (array( n, unit ) or null), archive_node (int), folder_pattern,
 * folder_class, folder_name_attribute, state_filter (string[] "group/state"), section_filter (string[] section
 * identifiers), set_state ("group/state" or ''), set_section (section identifier or ''), batch_size, main_node_only,
 * large_subtree ("job" or "skip"), keep_old_url ("alias" or "history"), errors (string[]).
 *
 * No kernel call in here: the class is tested without a database (tests/run.php).
 */
class expContentArchiveRule
{
    /** The dates that are not a class attribute but a property of the object */
    const OBJECT_DATES = array( 'published', 'modified' );

    /** @var string[] the defaults of a rule block */
    public static $defaults = array(
        'Title' => '',
        'Cronjob' => 'enabled',
        'Age' => '12 months',
        'DefaultDateAttribute' => 'published',
        'FolderPattern' => 'Y/m',
        'FolderClass' => 'folder',
        'FolderNameAttribute' => 'name',
        'SetState' => '',
        'SetSection' => '',
        'BatchSize' => '50',
        'MainNodeOnly' => 'enabled',
        'LargeSubtree' => 'job',
        'KeepOldUrl' => 'alias',
    );

    /**
     * The names of the rules exp_content_archive.ini [ArchiveSettings] RuleList[] lists.
     *
     * @return string[]
     */
    public static function names()
    {
        $ini = eZINI::instance( 'exp_content_archive.ini' );
        $list = $ini->hasVariable( 'ArchiveSettings', 'RuleList' ) ? (array)$ini->variable( 'ArchiveSettings', 'RuleList' ) : array();
        $names = array();
        foreach ( $list as $name )
        {
            $name = trim( (string)$name );
            if ( $name !== '' && !in_array( $name, $names, true ) )
                $names[] = $name;
        }
        return $names;
    }

    /**
     * Reads the rule $name from exp_content_archive.ini.
     *
     * @param string $name
     * @return array the normalized rule; errors lists why it cannot run (a missing block is one of them)
     */
    public static function fromIni( $name )
    {
        $ini = eZINI::instance( 'exp_content_archive.ini' );
        $group = 'Rule-' . $name;
        if ( !$ini->hasGroup( $group ) )
        {
            $rule = self::normalize( $name, array() );
            array_unshift( $rule['errors'], "exp_content_archive.ini has no block [$group]" );
            return $rule;
        }
        return self::normalize( $name, $ini->group( $group ) );
    }

    /**
     * Turns the settings of a rule block into the rule array and checks them.
     *
     * @param string $name
     * @param array $group the block as eZINI::group() returns it
     * @return array
     */
    public static function normalize( $name, array $group )
    {
        $get = function ( $key ) use ( $group )
        {
            if ( isset( $group[$key] ) && !is_array( $group[$key] ) && trim( (string)$group[$key] ) !== '' )
                return trim( (string)$group[$key] );
            return self::$defaults[$key];
        };
        $list = function ( $key ) use ( $group )
        {
            $out = array();
            foreach ( isset( $group[$key] ) ? (array)$group[$key] : array() as $k => $v )
            {
                $v = trim( (string)$v );
                if ( $v !== '' )
                    $out[$k] = $v;
            }
            return $out;
        };

        $errors = array();
        $sources = array();
        foreach ( $list( 'SourceNodeList' ) as $id )
        {
            if ( ctype_digit( $id ) && (int)$id > 1 )
                $sources[] = (int)$id;
            else
                $errors[] = "SourceNodeList has \"$id\", which is not a node id";
        }
        if ( !$sources )
            $errors[] = 'SourceNodeList[] is empty: the rule needs at least one subtree to take content from';

        $classes = array_values( array_unique( array_values( $list( 'ClassList' ) ) ) );
        if ( !$classes )
            $errors[] = 'ClassList[] is empty: name the content classes the rule archives';

        $default = $get( 'DefaultDateAttribute' );
        $dates = array();
        $map = $list( 'DateAttributeList' );
        foreach ( $classes as $class )
            $dates[$class] = isset( $map[$class] ) ? $map[$class] : $default;
        foreach ( $dates as $class => $attribute )
        {
            if ( !preg_match( '/^[a-z0-9_]+$/', $attribute ) )
                $errors[] = "DateAttributeList[$class]=$attribute is not an attribute identifier";
        }

        $age = $get( 'Age' );
        $ageSpec = expContentArchivePlanner::parseAge( $age );
        if ( $ageSpec === null )
            $errors[] = "Age=$age is not understood: write a number and a unit, e.g. \"18 months\", \"2 years\", \"90 days\"";

        $archive = isset( $group['ArchiveNodeID'] ) && !is_array( $group['ArchiveNodeID'] ) ? trim( (string)$group['ArchiveNodeID'] ) : '';
        if ( !ctype_digit( $archive ) || (int)$archive <= 1 )
            $errors[] = 'ArchiveNodeID is not set: the node the dated folders are created below';

        $pattern = $get( 'FolderPattern' );
        if ( !expContentArchivePlanner::validPattern( $pattern ) )
            $errors[] = "FolderPattern=$pattern is not valid: date() letters separated by /, e.g. Y/m or Y";

        $stateFilter = array_values( $list( 'StateFilter' ) );
        $setState = $get( 'SetState' );
        foreach ( array_merge( $stateFilter, $setState !== '' ? array( $setState ) : array() ) as $state )
        {
            if ( !preg_match( '#^[a-z0-9_]+/[a-z0-9_]+$#', $state ) )
                $errors[] = "\"$state\" is not a state: write <group identifier>/<state identifier>";
        }

        $large = strtolower( $get( 'LargeSubtree' ) );
        if ( !in_array( $large, array( 'job', 'skip' ), true ) )
        {
            $errors[] = "LargeSubtree=$large is not job or skip";
            $large = 'skip';
        }

        $keep = strtolower( $get( 'KeepOldUrl' ) );
        if ( !in_array( $keep, array( 'alias', 'history' ), true ) )
        {
            $errors[] = "KeepOldUrl=$keep is not alias or history";
            $keep = 'alias';
        }

        $batch = (int)$get( 'BatchSize' );
        if ( $batch < 1 )
            $batch = (int)self::$defaults['BatchSize'];

        return array(
            'name' => (string)$name,
            'title' => $get( 'Title' ) !== '' ? $get( 'Title' ) : (string)$name,
            'cronjob' => strtolower( $get( 'Cronjob' ) ) === 'enabled',
            'sources' => array_values( array_unique( $sources ) ),
            'classes' => $classes,
            'date_attributes' => $dates,
            'age' => $age,
            'age_spec' => $ageSpec,
            'archive_node' => (int)$archive,
            'folder_pattern' => $pattern,
            'folder_class' => $get( 'FolderClass' ),
            'folder_name_attribute' => $get( 'FolderNameAttribute' ),
            'state_filter' => $stateFilter,
            'section_filter' => array_values( $list( 'SectionFilter' ) ),
            'set_state' => $setState,
            'set_section' => $get( 'SetSection' ),
            'batch_size' => $batch,
            'main_node_only' => strtolower( $get( 'MainNodeOnly' ) ) === 'enabled',
            'large_subtree' => $large,
            'keep_old_url' => $keep,
            'errors' => $errors,
        );
    }
}
