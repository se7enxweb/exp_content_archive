#!/usr/bin/env php
<?php
/**
 * Prepares a site for archive rules. Idempotent; --dry-run reports only. Ends with PASS or FAIL.
 *
 *   ./console ext:exp_content_archive:install --state-group             the object state group content_archive
 *                                                                       with the states live (default) and archived
 *   ./console ext:exp_content_archive:install --section                 the section "Archive" (identifier archive)
 *   ./console ext:exp_content_archive:install --grant-read=Anonymous    visitors may read that section
 *   ./console ext:exp_content_archive:install --archive-parent=2 --archive-name="Archive"
 *                                                                       the folder the dated folders go below
 *
 * Note: a new state group gives every existing object its default state (live); on a large site that takes a
 * while, as when a group is created in the administration.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

require 'autoload.php';

$cli = eZCLI::instance();
$script = eZScript::instance( array( 'description' => 'exp_content_archive: install the state group, section, its read access and the archive folder',
                                     'use-session' => false, 'use-modules' => true, 'use-extensions' => true ) );
$script->startup();
$options = $script->getOptions( '[dry-run][state-group][section][grant-read:][archive-parent:][archive-name:][user:]', '',
    array( 'dry-run' => 'Report only, change nothing',
           'state-group' => 'Create the object state group content_archive (states live, archived)',
           'section' => 'Create the section "Archive" (identifier archive)',
           'grant-read' => 'Let this role (e.g. Anonymous) read content of the section archive',
           'archive-parent' => 'Create a folder for the archive below this node id',
           'archive-name' => 'Name of that folder (default "Archive")',
           'user' => 'Login of the user who owns what is created (default: [ArchiveSettings] RunAsUser)' ) );
$script->initialize();

$user = expContentArchiver::signInRunUser( $options['user'] ? (string)$options['user'] : null );
if ( !$user )
{
    $cli->output( 'FAIL  no such user (RunAsUser or --user)' );
    $script->shutdown( 1 );
}
if ( !$options['state-group'] && !$options['section'] && !$options['grant-read'] && !$options['archive-parent'] )
{
    $cli->output( 'Nothing to do: give --state-group, --section and/or --archive-parent (see --help).' );
    $cli->output( 'PASS' );
    $script->shutdown( 0 );
}
$installer = new expContentArchiveInstaller( (bool)$options['dry-run'], function ( $line ) use ( $cli ) { $cli->output( $line ); } );
if ( $options['state-group'] )
    $installer->installStateGroup();
if ( $options['section'] )
    $installer->installSection();
if ( $options['grant-read'] )
    $installer->grantRead( (string)$options['grant-read'] );
if ( $options['archive-parent'] )
    $installer->installArchiveFolder( (int)$options['archive-parent'], $options['archive-name'] ? (string)$options['archive-name'] : 'Archive',
                                      (int)$user->attribute( 'contentobject_id' ) );
$cli->output( $installer->failed ? 'FAIL' : 'PASS' );
$script->shutdown( $installer->failed ? 1 : 0 );
