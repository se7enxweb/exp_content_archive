<?php
/**
 * Registers the template operators of exp_content_archive.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

$eZTemplateOperatorArray = array();
$eZTemplateOperatorArray[] = array(
    'script' => 'extension/exp_content_archive/autoloads/expcontentarchiveoperators.php',
    'class' => 'expContentArchiveOperators',
    'operator_names' => array( 'exp_content_archive_calendar', 'exp_content_archive_month_name' ),
);
