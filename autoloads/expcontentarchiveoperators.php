<?php
/**
 * File containing the expContentArchiveOperators class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

/**
 * Template operators:
 *
 *   exp_content_archive_calendar( $rule )   the year/month navigation of a rule's archive (a rule name, or the
 *                                           archive node id), as fetch( 'content_archive', 'calendar', ... )
 *   exp_content_archive_month_name( $n )    the month's name in the site's locale ("05" -> "May")
 *
 * Example: a sidebar on any page, cached until the next archive run changes the tree (view cache of the archive
 * folders is cleared by the moves):
 *   {def $cal = exp_content_archive_calendar( 'news' )}
 *   {if $cal}{include uri='design:content_archive/calendar.tpl' calendar=$cal}{/if}
 */
class expContentArchiveOperators
{
    /** @var string[] */
    protected $operators = array( 'exp_content_archive_calendar', 'exp_content_archive_month_name' );

    function operatorList()
    {
        return $this->operators;
    }

    function namedParameterPerOperator()
    {
        return true;
    }

    function namedParameterList()
    {
        return array(
            'exp_content_archive_calendar' => array( 'rule' => array( 'type' => 'string', 'required' => true, 'default' => '' ) ),
            'exp_content_archive_month_name' => array( 'month' => array( 'type' => 'integer', 'required' => false, 'default' => 0 ) ),
        );
    }

    function modify( $tpl, $operatorName, $operatorParameters, $rootNamespace, $currentNamespace, &$operatorValue, $namedParameters, $placement )
    {
        switch ( $operatorName )
        {
            case 'exp_content_archive_calendar':
                $operatorValue = expContentArchiveCalendar::forRule( $namedParameters['rule'] );
                break;
            case 'exp_content_archive_month_name':
                $month = (int)$namedParameters['month'] > 0 ? (int)$namedParameters['month'] : (int)$operatorValue;
                $operatorValue = expContentArchiveCalendar::label( (string)$month, 'month' );
                break;
        }
    }
}
