<?php
/**
 * File containing the expContentArchiveFunctionCollection class: the template fetch functions of content_archive.
 *
 *   fetch( 'content_archive', 'rules' )                                      the rules (name, title, archive_node)
 *   fetch( 'content_archive', 'calendar', hash( 'rule', 'news' ) )           years and months with counts
 *   fetch( 'content_archive', 'items', hash( 'rule', 'news', 'path', '2024/05', 'offset', 0, 'limit', 20 ) )
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */
class expContentArchiveFunctionCollection
{
    public function fetchRules()
    {
        $rules = array();
        foreach ( expContentArchiveRule::names() as $name )
        {
            $rule = expContentArchiveRule::fromIni( $name );
            $rules[] = array( 'name' => $rule['name'], 'title' => $rule['title'], 'archive_node' => $rule['archive_node'],
                              'valid' => !$rule['errors'] );
        }
        return array( 'result' => $rules );
    }

    public function fetchCalendar( $rule )
    {
        return array( 'result' => expContentArchiveCalendar::forRule( $rule ) );
    }

    public function fetchItems( $rule, $path, $offset, $limit )
    {
        return array( 'result' => expContentArchiveCalendar::items( $rule, (string)$path, (int)$offset, (int)$limit ) );
    }
}
