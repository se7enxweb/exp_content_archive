<?php
/**
 * File containing the expContentArchiveInstaller class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

/**
 * What the install command creates, each step idempotent: the object state group content_archive (live, archived),
 * the section archive, and the archive folder.
 */
class expContentArchiveInstaller
{
    const GROUP = 'content_archive';
    const SECTION = 'archive';

    /** @var array state identifier => array( name, description ); the first is the default of every object */
    public static $states = array(
        'live' => array( 'Live', 'In its section, not archived' ),
        'archived' => array( 'Archived', 'Moved into the archive by an archive rule' ),
    );

    /** @var bool */
    public $failed = false;

    /** @var bool */
    protected $dryRun;

    /** @var callable */
    protected $say;

    public function __construct( $dryRun, $say )
    {
        $this->dryRun = (bool)$dryRun;
        $this->say = $say;
    }

    public function installStateGroup()
    {
        $top = eZContentLanguage::topPriorityLanguage();
        $locale = $top instanceof eZContentLanguage ? (string)$top->attribute( 'locale' ) : 'eng-GB';
        $group = eZContentObjectStateGroup::fetchByIdentifier( self::GROUP );
        if ( !$group instanceof eZContentObjectStateGroup )
        {
            if ( $this->dryRun )
            {
                $this->line( 'WOULD create the object state group ' . self::GROUP . ' with the states ' . implode( ', ', array_keys( self::$states ) ) );
                return;
            }
            $group = new eZContentObjectStateGroup();
            $group->setAttribute( 'identifier', self::GROUP );
            $translation = $group->translationByLocale( $locale );
            if ( !$translation )
            {
                $this->fail( "the language $locale is not available for the state group" );
                return;
            }
            $group->setAttribute( 'default_language_id', (int)$translation->realLanguageID() );
            $translation->setAttribute( 'name', 'Archive' );
            $translation->setAttribute( 'description', 'Whether content was moved into the archive by an archive rule' );
            $group->store();
            $group = eZContentObjectStateGroup::fetchByIdentifier( self::GROUP );
            if ( !$group instanceof eZContentObjectStateGroup )
            {
                $this->fail( 'the state group ' . self::GROUP . ' was not stored' );
                return;
            }
            $this->line( 'DONE  created the object state group ' . self::GROUP );
        }
        else
            $this->line( 'OK    the object state group ' . self::GROUP . ' exists' );

        foreach ( self::$states as $identifier => $texts )
        {
            if ( $group->stateByIdentifier( $identifier ) instanceof eZContentObjectState )
            {
                $this->line( 'OK    the state ' . self::GROUP . '/' . $identifier . ' exists' );
                continue;
            }
            if ( $this->dryRun )
            {
                $this->line( 'WOULD create the state ' . self::GROUP . '/' . $identifier );
                continue;
            }
            $state = $group->newState( $identifier );
            $translation = $state->translationByLocale( $locale );
            $state->setAttribute( 'default_language_id', (int)$translation->realLanguageID() );
            $translation->setAttribute( 'name', $texts[0] );
            $translation->setAttribute( 'description', $texts[1] );
            $state->store();
            $group = eZContentObjectStateGroup::fetchByIdentifier( self::GROUP );
            $this->line( 'DONE  created the state ' . self::GROUP . '/' . $identifier );
        }
        if ( !$this->dryRun )
        {
            eZContentObjectState::cleanDefaultsCache();
            eZExpiryHandler::instance()->setTimestamp( 'state-limitations', time() );
            eZExpiryHandler::instance()->store();
        }
    }

    public function installSection()
    {
        $section = eZSection::fetchByIdentifier( self::SECTION );
        if ( $section instanceof eZSection )
        {
            $this->line( 'OK    the section ' . self::SECTION . ' exists (id ' . $section->attribute( 'id' ) . ')' );
            return;
        }
        if ( $this->dryRun )
        {
            $this->line( 'WOULD create the section "Archive" (' . self::SECTION . ')' );
            return;
        }
        $section = new eZSection( array( 'name' => 'Archive', 'identifier' => self::SECTION,
                                         'navigation_part_identifier' => 'ezcontentnavigationpart', 'locale' => '' ) );
        $section->store();
        $this->line( 'DONE  created the section "Archive" (' . self::SECTION . ', id ' . $section->attribute( 'id' ) . ')' );
        $this->line( 'NOTE  visitors see content of this section only with content/read for it: --grant-read=Anonymous' );
    }

    /**
     * Adds the policy content/read limited to the section archive to a role (e.g. Anonymous), so visitors keep
     * seeing archived content when a rule moves it into that section (SetSection=archive).
     *
     * @param string $roleName
     */
    public function grantRead( $roleName )
    {
        $section = eZSection::fetchByIdentifier( self::SECTION );
        if ( !$section instanceof eZSection )
        {
            $this->fail( 'the section ' . self::SECTION . ' does not exist (--section first)' );
            return;
        }
        $sectionID = (int)$section->attribute( 'id' );
        $role = eZRole::fetchByName( (string)$roleName );
        if ( !$role instanceof eZRole )
        {
            $this->fail( "no role \"$roleName\"" );
            return;
        }
        foreach ( $role->policyList() as $policy )
        {
            if ( $policy->attribute( 'module_name' ) !== 'content' || !in_array( $policy->attribute( 'function_name' ), array( 'read', '*' ), true ) )
                continue;
            $limitations = $policy->limitationList();
            if ( !$limitations && $policy->attribute( 'module_name' ) === 'content' )
            {
                $this->line( "OK    the role \"$roleName\" reads all content already" );
                return;
            }
            foreach ( $limitations as $limitation )
            {
                if ( $limitation->attribute( 'identifier' ) === 'Section' && count( $limitations ) === 1
                     && in_array( $sectionID, array_map( 'intval', $limitation->allValues() ), true ) )
                {
                    $this->line( "OK    the role \"$roleName\" reads the section " . self::SECTION . ' already' );
                    return;
                }
            }
        }
        if ( $this->dryRun )
        {
            $this->line( "WOULD add content/read (Section: " . self::SECTION . ") to the role \"$roleName\"" );
            return;
        }
        $role->appendPolicy( 'content', 'read', array( 'Section' => array( $sectionID ) ) );
        $role->store();
        eZRole::expireCache();
        eZUser::cleanupCache();
        $this->line( "DONE  added content/read (Section: " . self::SECTION . ") to the role \"$roleName\"" );
    }

    public function installArchiveFolder( $parentNodeID, $name, $userID )
    {
        $parent = eZContentObjectTreeNode::fetch( (int)$parentNodeID );
        if ( !$parent instanceof eZContentObjectTreeNode )
        {
            $this->fail( "no node $parentNodeID for --archive-parent" );
            return;
        }
        $children = $parent->subTree( array( 'Depth' => 1, 'DepthOperator' => 'eq', 'Limitation' => array(), 'IgnoreVisibility' => true,
                                             'ClassFilterType' => 'include', 'ClassFilterArray' => array( 'folder' ),
                                             'AttributeFilter' => array( array( 'name', '=', $name ) ) ) );
        if ( is_array( $children ) && $children )
        {
            $this->line( 'OK    the folder "' . $name . '" exists: node ' . $children[0]->attribute( 'node_id' ) . ' (use it as ArchiveNodeID)' );
            return;
        }
        if ( $this->dryRun )
        {
            $this->line( 'WOULD create the folder "' . $name . '" below node ' . (int)$parentNodeID );
            return;
        }
        $object = eZContentFunctions::createAndPublishObject( array( 'parent_node_id' => (int)$parentNodeID, 'class_identifier' => 'folder',
                                                                     'creator_id' => (int)$userID, 'attributes' => array( 'name' => $name ) ) );
        if ( !$object instanceof eZContentObject )
        {
            $this->fail( 'the folder could not be created' );
            return;
        }
        $this->line( 'DONE  created the folder "' . $name . '": node ' . $object->attribute( 'main_node_id' ) . ' (use it as ArchiveNodeID)' );
    }

    protected function line( $text )
    {
        call_user_func( $this->say, $text );
    }

    protected function fail( $text )
    {
        $this->failed = true;
        $this->line( 'FAIL  ' . $text );
    }
}
