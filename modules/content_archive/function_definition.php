<?php
/**
 * The template fetch functions of the content_archive module (see expContentArchiveFunctionCollection).
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

$FunctionList = array();
$FunctionList['rules'] = array(
    'name' => 'rules',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expContentArchiveFunctionCollection', 'method' => 'fetchRules' ),
    'parameter_type' => 'standard',
    'parameters' => array() );
$FunctionList['calendar'] = array(
    'name' => 'calendar',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expContentArchiveFunctionCollection', 'method' => 'fetchCalendar' ),
    'parameter_type' => 'standard',
    'parameters' => array( array( 'name' => 'rule', 'type' => 'string', 'required' => true ) ) );
$FunctionList['items'] = array(
    'name' => 'items',
    'operation_types' => array( 'read' ),
    'call_method' => array( 'class' => 'expContentArchiveFunctionCollection', 'method' => 'fetchItems' ),
    'parameter_type' => 'standard',
    'parameters' => array( array( 'name' => 'rule', 'type' => 'string', 'required' => true ),
                           array( 'name' => 'path', 'type' => 'string', 'required' => false, 'default' => '' ),
                           array( 'name' => 'offset', 'type' => 'integer', 'required' => false, 'default' => 0 ),
                           array( 'name' => 'limit', 'type' => 'integer', 'required' => false, 'default' => 20 ) ) );
