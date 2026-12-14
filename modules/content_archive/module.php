<?php
/**
 * The content_archive module: browse an archive by year and month, and the template fetch functions
 * (function_definition.php). The view only reads (GET); it needs no policy (site.ini [RoleSettings]
 * PolicyOmitList[]), and every list in it respects the reader's content/read access.
 *
 *   /content_archive/browse/<rule>                the calendar of the rule's archive
 *   /content_archive/browse/<rule>/2024           the items of 2024 and its months
 *   /content_archive/browse/<rule>/2024/05        the items of May 2024 (view parameter (offset) for paging)
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */
$Module = array( 'name' => 'content_archive', 'variable_params' => true );

$ViewList = array();
$ViewList['browse'] = array( 'script' => 'browse.php', 'params' => array( 'Rule' ), 'unordered_params' => array( 'offset' => 'Offset' ) );

$FunctionList = array();
