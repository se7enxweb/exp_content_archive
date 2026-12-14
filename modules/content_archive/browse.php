<?php
/**
 * content_archive/browse/<rule>[/<folder>[/<folder>]][/(offset)/<n>]: the calendar of an archive and the items of
 * one dated folder. GET only; what a reader may not read is neither counted nor listed.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

/** @var eZModule $Module */
/** @var array $Params */
$rule = isset( $Params['Rule'] ) ? (string)$Params['Rule'] : '';
if ( $rule === '' || !preg_match( '/^[A-Za-z0-9_\-]+$/', $rule ) )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );

$calendar = expContentArchiveCalendar::forRule( $rule );
if ( !$calendar )
    return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );

// the folder names after the rule: /2024/05 (ordered parameters past the declared ones)
$path = array();
foreach ( isset( $Params['Parameters'] ) ? (array)$Params['Parameters'] : array() as $i => $value )
{
    if ( $i === 0 )
        continue;
    if ( !preg_match( '/^[A-Za-z0-9_\-. ]{1,40}$/', (string)$value ) )
        return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
    $path[] = (string)$value;
}
$offset = isset( $Params['UserParameters']['offset'] ) ? max( 0, (int)$Params['UserParameters']['offset'] ) : 0;
$limit = max( 1, (int)expContentArchiver::setting( 'BrowseLimit', 20 ) );

$items = null;
if ( $path )
{
    $items = expContentArchiveCalendar::items( $rule, implode( '/', $path ), $offset, $limit );
    if ( !$items )
        return $Module->handleError( eZError::KERNEL_NOT_AVAILABLE, 'kernel' );
}

$tpl = eZTemplate::factory();
$tpl->setVariable( 'calendar', $calendar );
$tpl->setVariable( 'items', $items );
$tpl->setVariable( 'rule', $rule );
$tpl->setVariable( 'path', implode( '/', $path ) );
$tpl->setVariable( 'offset', $offset );
$tpl->setVariable( 'limit', $limit );
$tpl->setVariable( 'view_parameters', array( 'offset' => $offset ) );

$Result = array();
$Result['content'] = $tpl->fetch( 'design:content_archive/browse.tpl' );
$Result['path'] = array( array( 'text' => $calendar['title'], 'url' => 'content_archive/browse/' . $rule ) );
if ( $items )
    $Result['path'][] = array( 'text' => $items['label'], 'url' => false );
