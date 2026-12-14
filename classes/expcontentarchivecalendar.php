<?php
/**
 * File containing the expContentArchiveCalendar class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

/**
 * "Archive by year and month" navigation: reads the dated folders below a rule's archive node and counts what is
 * archived in each. The answer respects the reader's access (a visitor counts and sees only what they may read).
 *
 *   expContentArchiveCalendar::forRule( 'news' )
 *     array( 'rule' => 'news', 'title' => ..., 'node_id' => 812, 'url_alias' => 'archive', 'count' => 37,
 *            'levels' => array( 'year', 'month' ),
 *            'children' => array( array( 'name' => '2024', 'label' => '2024', 'node_id' => 813, 'url_alias' => ...,
 *                                        'count' => 12, 'path' => '2024', 'children' => array( ...months... ) ), ... ) )
 *
 *   expContentArchiveCalendar::items( 'news', '2024/05', 0, 20 )
 *     array( 'folder' => <node>, 'items' => <nodes, newest first>, 'dates' => array( node id => the rule's date ),
 *            'entries' => array( array( 'node' => <node>, 'date' => <the rule's date> ), ... ),
 *            'count' => 9, 'path' => '2024/05', 'label' => 'May 2024' )
 *
 * Newest year first, newest month first. Folder names that are not numbers keep the tree's order.
 */
class expContentArchiveCalendar
{
    /**
     * The calendar of a rule (by its name) or of an archive node id.
     *
     * @param string|int $ruleOrNode
     * @return array|null null when the rule or node does not exist or cannot be read
     */
    public static function forRule( $ruleOrNode )
    {
        $context = self::context( $ruleOrNode );
        if ( !$context )
            return null;
        list( $rule, $archive ) = $context;
        $kinds = expContentArchivePlanner::levelKinds( $rule['folder_pattern'] );
        $tree = self::level( $archive, $rule, $kinds, 0, array(), array() );
        $total = 0;
        foreach ( $tree as $child )
            $total += $child['count'];
        return array( 'rule' => $rule['name'], 'title' => $rule['title'], 'node_id' => (int)$archive->attribute( 'node_id' ),
                      'url_alias' => (string)$archive->attribute( 'url_alias' ), 'count' => $total, 'levels' => $kinds,
                      'children' => $tree );
    }

    /**
     * The archived items of one dated folder ("2024/05"; "" or "2024" for the items of a whole year).
     *
     * @param string|int $ruleOrNode
     * @param string $path folder names separated by /
     * @param int $offset
     * @param int $limit
     * @return array|null folder, items, count, path, label; null when the folder does not exist
     */
    public static function items( $ruleOrNode, $path, $offset = 0, $limit = 20 )
    {
        $context = self::context( $ruleOrNode );
        if ( !$context )
            return null;
        list( $rule, $archive ) = $context;
        $kinds = expContentArchivePlanner::levelKinds( $rule['folder_pattern'] );
        $names = array_values( array_filter( explode( '/', trim( (string)$path, '/' ) ), 'strlen' ) );
        if ( count( $names ) > count( $kinds ) )
            return null;
        $folder = $archive;
        foreach ( $names as $name )
        {
            $next = null;
            foreach ( self::folders( $folder, $rule ) as $child )
            {
                if ( (string)$child->attribute( 'name' ) === (string)$name )
                {
                    $next = $child;
                    break;
                }
            }
            if ( !$next )
                return null;
            $folder = $next;
        }
        $params = array( 'ClassFilterType' => 'include', 'ClassFilterArray' => $rule['classes'], 'SortBy' => self::sortBy( $rule ) );
        $count = (int)$folder->subTreeCount( $params );
        $items = $folder->subTree( $params + array( 'Offset' => max( 0, (int)$offset ), 'Limit' => max( 1, min( 200, (int)$limit ) ) ) );
        $items = is_array( $items ) ? $items : array();
        // the date each item was archived by (its rule date), for display: published is when it was put online
        $dates = array();
        $entries = array();
        foreach ( $items as $node )
        {
            $class = (string)$node->attribute( 'class_identifier' );
            $attribute = isset( $rule['date_attributes'][$class] ) ? $rule['date_attributes'][$class] : 'published';
            $date = expContentArchiver::dateOf( $node->object(), $attribute );
            $dates[(int)$node->attribute( 'node_id' )] = $date;
            $entries[] = array( 'node' => $node, 'date' => $date );
        }
        $labels = array();
        foreach ( $names as $i => $name )
            $labels[] = self::label( $name, $kinds[$i] );
        return array( 'folder' => $folder, 'items' => $items, 'dates' => $dates, 'entries' => $entries, 'count' => $count,
                      'path' => implode( '/', $names ), 'label' => implode( ' ', array_reverse( $labels ) ),
                      'rule' => $rule['name'], 'title' => $rule['title'] );
    }

    /**
     * Newest first by the rule's date: in SQL when the rule has one class (its date attribute, or published or
     * modified), else by published (the kernel cannot sort several classes by different attributes).
     *
     * @param array $rule
     * @return array a SortBy for subTree()
     */
    public static function sortBy( array $rule )
    {
        if ( count( $rule['classes'] ) === 1 )
        {
            $class = $rule['classes'][0];
            $attribute = $rule['date_attributes'][$class];
            if ( in_array( $attribute, expContentArchiveRule::OBJECT_DATES, true ) )
                return array( array( $attribute, false ) );
            return array( array( 'attribute', false, "$class/$attribute" ) );
        }
        return array( array( 'published', false ) );
    }

    /**
     * A readable label for a folder name: a month number becomes the month's name in the site's locale.
     *
     * @param string $name
     * @param string $kind from expContentArchivePlanner::levelKinds()
     * @return string
     */
    public static function label( $name, $kind )
    {
        if ( $kind === 'month' && ctype_digit( (string)$name ) && (int)$name >= 1 && (int)$name <= 12 )
        {
            $locale = eZLocale::instance();
            return (string)$locale->longMonthName( (int)$name );
        }
        return (string)$name;
    }

    /**
     * Sorts folder entries newest first: numeric names descending, others as they come.
     *
     * @param array $entries each with a 'name'
     * @return array
     */
    public static function sortNewestFirst( array $entries )
    {
        $numeric = array();
        $other = array();
        foreach ( $entries as $e )
        {
            if ( ctype_digit( (string)$e['name'] ) )
                $numeric[] = $e;
            else
                $other[] = $e;
        }
        usort( $numeric, function ( $a, $b ) { return (int)$b['name'] - (int)$a['name']; } );
        return array_merge( $numeric, $other );
    }

    /**
     * @return array|null array( rule, archive node )
     */
    protected static function context( $ruleOrNode )
    {
        if ( is_numeric( $ruleOrNode ) )
        {
            $rule = null;
            foreach ( expContentArchiveRule::names() as $name )
            {
                $candidate = expContentArchiveRule::fromIni( $name );
                if ( $candidate['archive_node'] === (int)$ruleOrNode )
                {
                    $rule = $candidate;
                    break;
                }
            }
            if ( !$rule )
                return null;
        }
        else
        {
            if ( !in_array( (string)$ruleOrNode, expContentArchiveRule::names(), true ) )
                return null;
            $rule = expContentArchiveRule::fromIni( (string)$ruleOrNode );
        }
        if ( $rule['archive_node'] <= 1 || !$rule['classes'] )
            return null;
        $archive = eZContentObjectTreeNode::fetch( $rule['archive_node'] );
        if ( !$archive instanceof eZContentObjectTreeNode || !$archive->canRead() )
            return null;
        return array( $rule, $archive );
    }

    /**
     * @return eZContentObjectTreeNode[] the dated folders directly below $node the reader can see
     */
    protected static function folders( eZContentObjectTreeNode $node, array $rule )
    {
        $children = $node->subTree( array( 'Depth' => 1, 'DepthOperator' => 'eq', 'ClassFilterType' => 'include',
                                           'ClassFilterArray' => array( $rule['folder_class'] ), 'SortBy' => array( array( 'name', false ) ) ) );
        return is_array( $children ) ? $children : array();
    }

    protected static function level( eZContentObjectTreeNode $node, array $rule, array $kinds, $depth, array $path, array $labels )
    {
        if ( $depth >= count( $kinds ) )
            return array();
        $entries = array();
        foreach ( self::folders( $node, $rule ) as $child )
        {
            $name = (string)$child->attribute( 'name' );
            $count = (int)$child->subTreeCount( array( 'ClassFilterType' => 'include', 'ClassFilterArray' => $rule['classes'] ) );
            if ( $count === 0 )
                continue;
            $childPath = array_merge( $path, array( $name ) );
            $label = self::label( $name, $kinds[$depth] );
            $entries[] = array(
                'name' => $name,
                'label' => $label,
                'full_label' => implode( ' ', array_reverse( array_merge( $labels, array( $label ) ) ) ),
                'kind' => $kinds[$depth],
                'node_id' => (int)$child->attribute( 'node_id' ),
                'url_alias' => (string)$child->attribute( 'url_alias' ),
                'path' => implode( '/', $childPath ),
                'count' => $count,
                'children' => self::level( $child, $rule, $kinds, $depth + 1, $childPath, array_merge( $labels, array( $label ) ) ),
            );
        }
        return self::sortNewestFirst( $entries );
    }
}
