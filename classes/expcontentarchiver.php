<?php
/**
 * File containing the expContentArchiver class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @license GNU General Public License v2.0 (or any later version), see LICENSE
 * @package exp_content_archive
 */

/**
 * Runs archive rules: finds the content of a rule that is old enough, moves it into dated folders below the
 * archive node (created on demand), then sets the object state and the section the rule names.
 *
 *   $archiver = new expContentArchiver( array( 'dry_run' => true ) );
 *   $report = $archiver->runRule( expContentArchiveRule::fromIni( 'news' ) );
 *   foreach ( $report->textLines() as $line ) echo $line, "\n";
 *
 * Every change goes through the kernel's own operations, so workflows, caches, search and URL aliases behave as
 * for an editor: the move is the operation content/move (eZContentOperationCollection::moveNode() when no
 * workflow is attached), which keeps the old URL alias as a history entry that redirects to the new one; a node
 * with a subtree of content.ini [ContentJobSettings] SynchronousLimit nodes or more is handed to the kernel's
 * background content job "move" (LargeSubtree=job); the state and the section use the operations
 * updateobjectstate and updatesection.
 *
 * The decisions themselves (age, folder names, filters) are in expContentArchivePlanner.
 */
class expContentArchiver
{
    /** @var bool */
    protected $dryRun = false;

    /** @var int the most nodes the whole run archives (0: only the rules' BatchSize) */
    protected $runLimit = 0;

    /** @var int a batch size used instead of each rule's BatchSize (0: the rule's) */
    protected $batchSize = 0;

    /** @var int the time "now" for the age */
    protected $now;

    /** @var callable|null receives each line as it happens */
    protected $say;

    /** @var int nodes archived (or that would be) in this run, over every rule */
    protected $done = 0;

    /** @var array folder cache: parent node id + name => node id */
    protected $folders = array();

    /** @var int the user who creates the folders */
    protected $userID = 0;

    /**
     * @param array $options dry_run (bool), limit (int, 0 none), batch_size (int, 0: each rule's), now (int), say (callable)
     */
    public function __construct( array $options = array() )
    {
        $this->dryRun = !empty( $options['dry_run'] );
        $this->runLimit = isset( $options['limit'] ) ? max( 0, (int)$options['limit'] ) : self::setting( 'MaxPerRun', 0 );
        $this->batchSize = isset( $options['batch_size'] ) ? max( 0, (int)$options['batch_size'] ) : 0;
        $this->now = isset( $options['now'] ) && (int)$options['now'] > 0 ? (int)$options['now'] : time();
        $this->say = isset( $options['say'] ) && is_callable( $options['say'] ) ? $options['say'] : null;
        $this->userID = (int)eZUser::currentUserID();
    }

    /**
     * A value of exp_content_archive.ini [ArchiveSettings].
     *
     * @param string $name
     * @param mixed $default
     * @return mixed
     */
    public static function setting( $name, $default = null )
    {
        $ini = eZINI::instance( 'exp_content_archive.ini' );
        return $ini->hasVariable( 'ArchiveSettings', $name ) ? $ini->variable( 'ArchiveSettings', $name ) : $default;
    }

    /**
     * Signs in the user that archive runs act as (exp_content_archive.ini [ArchiveSettings] RunAsUser), for the
     * cronjob and the console, where nobody is signed in.
     *
     * @param string|null $login null: the setting
     * @return eZUser|null null when there is no such user
     */
    public static function signInRunUser( $login = null )
    {
        $login = $login !== null && $login !== '' ? (string)$login : (string)self::setting( 'RunAsUser', 'admin' );
        $user = eZUser::fetchByName( $login );
        if ( !$user instanceof eZUser )
            return null;
        eZUser::setCurrentlyLoggedInUser( $user, (int)$user->attribute( 'contentobject_id' ) );
        return $user;
    }

    /**
     * Runs every rule of RuleList[] (only those with Cronjob=enabled when $cronjobOnly).
     *
     * @param bool $cronjobOnly
     * @return expContentArchiveReport
     */
    public function runAll( $cronjobOnly = false )
    {
        $report = new expContentArchiveReport( $this->dryRun );
        foreach ( expContentArchiveRule::names() as $name )
        {
            $rule = expContentArchiveRule::fromIni( $name );
            if ( $cronjobOnly && !$rule['cronjob'] )
            {
                $report->note( "rule $name: Cronjob=disabled, left to the console" );
                continue;
            }
            $this->runRule( $rule, $report );
        }
        return $report;
    }

    /**
     * Runs one rule.
     *
     * @param array $rule from expContentArchiveRule
     * @param expContentArchiveReport|null $report add to this report
     * @return expContentArchiveReport
     */
    public function runRule( array $rule, $report = null )
    {
        if ( !$report instanceof expContentArchiveReport )
            $report = new expContentArchiveReport( $this->dryRun );
        $name = $rule['name'];
        if ( $rule['errors'] )
        {
            foreach ( $rule['errors'] as $error )
                $this->note( $report, "rule $name cannot run: $error" );
            $report->add( array( 'rule' => $name, 'action' => expContentArchiveReport::FAILED, 'note' => 'invalid rule: ' . implode( '; ', $rule['errors'] ) ) );
            return $report;
        }

        $archive = eZContentObjectTreeNode::fetch( $rule['archive_node'] );
        if ( !$archive instanceof eZContentObjectTreeNode )
        {
            $report->add( array( 'rule' => $name, 'action' => expContentArchiveReport::FAILED, 'note' => 'ArchiveNodeID ' . $rule['archive_node'] . ' does not exist' ) );
            return $report;
        }
        if ( !eZContentClass::fetchByIdentifier( $rule['folder_class'] ) )
        {
            $report->add( array( 'rule' => $name, 'action' => expContentArchiveReport::FAILED, 'note' => 'FolderClass ' . $rule['folder_class'] . ' does not exist' ) );
            return $report;
        }
        $stateID = 0;
        if ( $rule['set_state'] !== '' )
        {
            $stateID = self::stateID( $rule['set_state'] );
            if ( !$stateID )
            {
                $report->add( array( 'rule' => $name, 'action' => expContentArchiveReport::FAILED,
                                     'note' => 'SetState ' . $rule['set_state'] . ' does not exist (install it: ext:exp_content_archive:install --state-group)' ) );
                return $report;
            }
        }
        $sectionID = 0;
        if ( $rule['set_section'] !== '' )
        {
            $section = eZSection::fetchByIdentifier( $rule['set_section'] );
            if ( !$section instanceof eZSection )
            {
                $report->add( array( 'rule' => $name, 'action' => expContentArchiveReport::FAILED,
                                     'note' => 'SetSection ' . $rule['set_section'] . ' does not exist' ) );
                return $report;
            }
            $sectionID = (int)$section->attribute( 'id' );
        }

        $cutoff = expContentArchivePlanner::cutoff( $rule['age_spec'], $this->now );
        $this->say( "rule $name: archive " . implode( ', ', $rule['classes'] ) . ' dated on or before ' . date( 'Y-m-d H:i', $cutoff )
                    . ' (' . $rule['age'] . ') into node ' . $rule['archive_node'] . ' (' . $archive->attribute( 'url_alias' ) . ')' );
        $largeLimit = class_exists( 'expContentJob' ) ? (int)expContentJob::setting( 'SynchronousLimit' ) : 0;
        $budget = expContentArchivePlanner::remaining( $this->batchSize > 0 ? $this->batchSize : $rule['batch_size'], $this->runLimit, $this->done );

        foreach ( $rule['sources'] as $sourceID )
        {
            $source = eZContentObjectTreeNode::fetch( $sourceID );
            if ( !$source instanceof eZContentObjectTreeNode )
            {
                $this->note( $report, "rule $name: source node $sourceID does not exist; skipped" );
                continue;
            }
            foreach ( $rule['classes'] as $class )
            {
                if ( $budget <= 0 )
                    break 2;
                $budget -= $this->runClass( $rule, $report, $source, $archive, $class, $cutoff, $largeLimit, $budget, $stateID, $sectionID );
            }
        }
        if ( $budget <= 0 )
            $this->note( $report, "rule $name: batch limit reached; the next run takes what is left" );
        return $report;
    }

    /**
     * Archives the old content of one class below one source node.
     *
     * @return int how many were archived (or would be, or were queued)
     */
    protected function runClass( array $rule, expContentArchiveReport $report, eZContentObjectTreeNode $source,
                                 eZContentObjectTreeNode $archive, $class, $cutoff, $largeLimit, $budget, $stateID, $sectionID )
    {
        $attribute = $rule['date_attributes'][$class];
        $params = array( 'ClassFilterType' => 'include', 'ClassFilterArray' => array( $class ), 'Limitation' => array(),
                         'MainNodeOnly' => $rule['main_node_only'], 'IgnoreVisibility' => true, 'LoadDataMap' => false );
        if ( in_array( $attribute, expContentArchiveRule::OBJECT_DATES, true ) )
        {
            $params['AttributeFilter'] = array( 'and', array( $attribute, '<=', $cutoff ), array( $attribute, '>', 0 ) );
            $params['SortBy'] = array( array( $attribute, true ) );
        }
        else
        {
            if ( !self::classHasAttribute( $class, $attribute ) )
            {
                $report->add( array( 'rule' => $rule['name'], 'class' => $class, 'action' => expContentArchiveReport::FAILED,
                                     'note' => "class $class has no attribute $attribute (DateAttributeList)" ) );
                return 0;
            }
            $params['AttributeFilter'] = array( 'and', array( "$class/$attribute", '<=', $cutoff ), array( "$class/$attribute", '>', 0 ) );
            $params['SortBy'] = array( array( 'attribute', true, "$class/$attribute" ) );
        }

        $archived = 0;
        $offset = 0;
        $page = max( 10, min( 100, (int)$budget * 2 ) );
        $seen = array();
        while ( $archived < $budget )
        {
            $nodes = $source->subTree( $params + array( 'Limit' => $page, 'Offset' => $offset ) );
            if ( !is_array( $nodes ) || !$nodes )
                break;
            $stayed = 0;
            $fresh = 0;
            foreach ( $nodes as $node )
            {
                $nodeID = (int)$node->attribute( 'node_id' );
                if ( isset( $seen[$nodeID] ) )
                {
                    $stayed++;
                    continue;
                }
                $seen[$nodeID] = true;
                $fresh++;
                if ( $archived >= $budget )
                {
                    $stayed++;
                    continue;
                }
                $result = $this->handle( $rule, $report, $node, $archive, $attribute, $cutoff, $largeLimit, $stateID, $sectionID );
                if ( $result === expContentArchiveReport::MOVED || $result === expContentArchiveReport::WOULD_MOVE
                     || $result === expContentArchiveReport::QUEUED )
                {
                    $archived++;
                    $this->done++;
                }
                // a moved node has left the subtree, the next page starts earlier by one
                if ( $result !== expContentArchiveReport::MOVED )
                    $stayed++;
            }
            eZContentObject::clearCache();
            if ( $fresh === 0 )
                break;
            $offset += $stayed;
        }
        return $archived;
    }

    /**
     * Decides about one node and archives it.
     *
     * @return string the action of its report row
     */
    protected function handle( array $rule, expContentArchiveReport $report, eZContentObjectTreeNode $node,
                               eZContentObjectTreeNode $archive, $attribute, $cutoff, $largeLimit, $stateID, $sectionID )
    {
        $object = $node->object();
        $date = self::dateOf( $object, $attribute );
        $section = eZSection::fetch( (int)$object->attribute( 'section_id' ) );
        $candidate = array(
            'node_id' => (int)$node->attribute( 'node_id' ),
            'path' => (string)$node->attribute( 'path_string' ),
            'date' => $date,
            'states' => (array)$object->stateIdentifierArray(),
            'section' => $section instanceof eZSection ? (string)$section->attribute( 'identifier' ) : '',
            'subtree_size' => (int)$node->subTreeCount( array( 'Limitation' => array(), 'IgnoreVisibility' => true ) ),
        );
        $row = array( 'rule' => $rule['name'], 'node_id' => $candidate['node_id'], 'object_id' => (int)$object->attribute( 'id' ),
                      'name' => (string)$node->attribute( 'name' ), 'class' => (string)$node->attribute( 'class_identifier' ),
                      'date' => $date > 0 ? date( 'Y-m-d', $date ) : '', 'old_url' => (string)$node->attribute( 'url_alias' ) );

        $why = expContentArchivePlanner::decide( $candidate, $rule, $cutoff, $rule['archive_node'], $largeLimit );
        if ( $why !== '' )
        {
            $report->add( $row + array( 'action' => expContentArchiveReport::SKIPPED, 'note' => $why ) );
            return expContentArchiveReport::SKIPPED;
        }

        $names = expContentArchivePlanner::folderNames( $rule['folder_pattern'], $date );
        $row['target'] = trim( $archive->attribute( 'url_alias' ) . '/' . implode( '/', $names ), '/' );
        if ( $this->dryRun )
        {
            $missing = $this->missingFolders( $archive, $names, $rule );
            $row['note'] = $missing ? 'would create folder(s): ' . implode( '/', $missing ) : '';
            if ( expContentArchivePlanner::useJob( $candidate, $rule, $largeLimit ) )
                $row['note'] = trim( $row['note'] . ' | large subtree (' . $candidate['subtree_size'] . ' nodes): a background move job', ' |' );
            $report->add( $row + array( 'action' => expContentArchiveReport::WOULD_MOVE ) );
            $this->say( 'WOULD MOVE node ' . $row['node_id'] . ' "' . $row['name'] . '" -> ' . $row['target'] );
            return expContentArchiveReport::WOULD_MOVE;
        }

        try
        {
            $folder = $this->ensureFolders( $archive, $names, $rule, $sectionID, $report );
            $folderID = (int)$folder->attribute( 'node_id' );
            $nodeID = $candidate['node_id'];
            $objectID = (int)$object->attribute( 'id' );

            if ( expContentArchivePlanner::useJob( $candidate, $rule, $largeLimit ) )
            {
                $user = eZUser::currentUser();
                $job = expContentJob::create( 'move', array( 'node_id' => $nodeID, 'new_parent_node_id' => $folderID, 'mode' => 'job' ), $user );
                $job->spawn();
                if ( $stateID )
                    self::setState( $objectID, $stateID );
                $row['note'] = 'large subtree (' . $candidate['subtree_size'] . ' nodes): content job ' . $job->id()
                             . ' moves it in the background' . ( $sectionID ? '; the section comes from the archive folder' : '' );
                $report->add( $row + array( 'action' => expContentArchiveReport::QUEUED ) );
                $this->log( "queued node $nodeID into node $folderID as content job " . $job->id() );
                return expContentArchiveReport::QUEUED;
            }

            $oldElements = self::urlElements( $nodeID );
            if ( !self::move( $nodeID, $objectID, $folderID ) )
                throw new RuntimeException( 'the kernel did not move it (a workflow on content/move may have stopped it)' );
            if ( $sectionID && (int)eZContentObject::fetch( $objectID )->attribute( 'section_id' ) !== $sectionID )
                self::setSection( $nodeID, $sectionID );
            if ( $stateID )
                self::setState( $objectID, $stateID );

            eZContentObject::clearCache( array( $objectID ) );
            $moved = eZContentObjectTreeNode::fetch( $nodeID );
            $row['new_url'] = $moved ? (string)$moved->attribute( 'url_alias' ) : '';
            $row['history'] = '';
            if ( $row['old_url'] !== '' && $row['old_url'] !== $row['new_url'] )
            {
                if ( $rule['keep_old_url'] === 'alias' && $moved )
                    $row['note'] = self::pinOldUrl( $oldElements, $moved ) ? 'old URL pinned as a redirecting alias' : 'old URL could not be pinned (taken)';
                $row['history'] = self::historyKept( $row['old_url'], $row['new_url'], $nodeID ) ? 'kept' : 'missing';
            }
            $report->add( $row + array( 'action' => expContentArchiveReport::MOVED ) );
            $this->log( "moved node $nodeID \"" . $row['name'] . "\" /" . $row['old_url'] . ' -> /' . $row['new_url'] );
            $this->say( 'MOVED node ' . $nodeID . ' "' . $row['name'] . '" -> /' . $row['new_url'] );
            return expContentArchiveReport::MOVED;
        }
        catch ( Throwable $e )
        {
            $report->add( $row + array( 'action' => expContentArchiveReport::FAILED, 'note' => $e->getMessage() ) );
            $this->log( 'failed node ' . $candidate['node_id'] . ': ' . $e->getMessage() );
            eZDebug::writeError( 'node ' . $candidate['node_id'] . ': ' . $e->getMessage(), __METHOD__ );
            return expContentArchiveReport::FAILED;
        }
    }

    /**
     * The date of an object a rule reads: published, modified, or a date/datetime attribute (its timestamp).
     *
     * @param eZContentObject $object
     * @param string $attribute
     * @return int 0 when there is none
     */
    public static function dateOf( eZContentObject $object, $attribute )
    {
        if ( in_array( $attribute, expContentArchiveRule::OBJECT_DATES, true ) )
            return (int)$object->attribute( $attribute );
        $map = $object->fetchDataMap();
        if ( !isset( $map[$attribute] ) )
            return 0;
        $content = $map[$attribute]->content();
        if ( is_object( $content ) && method_exists( $content, 'attribute' ) && $content->hasAttribute( 'timestamp' ) )
            return (int)$content->attribute( 'timestamp' );
        return (int)$map[$attribute]->attribute( 'data_int' );
    }

    /**
     * @param string $class
     * @param string $attribute
     * @return bool
     */
    public static function classHasAttribute( $class, $attribute )
    {
        $contentClass = eZContentClass::fetchByIdentifier( $class );
        if ( !$contentClass instanceof eZContentClass )
            return false;
        foreach ( $contentClass->fetchAttributes() as $a )
        {
            if ( $a->attribute( 'identifier' ) === $attribute )
                return true;
        }
        return false;
    }

    /**
     * The id of the state "group/state", 0 when there is none.
     *
     * @param string $groupAndState
     * @return int
     */
    public static function stateID( $groupAndState )
    {
        $parts = explode( '/', (string)$groupAndState, 2 );
        if ( count( $parts ) !== 2 )
            return 0;
        $group = eZContentObjectStateGroup::fetchByIdentifier( $parts[0] );
        if ( !$group instanceof eZContentObjectStateGroup )
            return 0;
        $state = $group->stateByIdentifier( $parts[1] );
        return $state instanceof eZContentObjectState ? (int)$state->attribute( 'id' ) : 0;
    }

    /**
     * The folders below $archive that the names would need and that do not exist yet (for the dry run).
     *
     * @return string[]
     */
    protected function missingFolders( eZContentObjectTreeNode $archive, array $names, array $rule )
    {
        $parentID = (int)$archive->attribute( 'node_id' );
        $missing = array();
        foreach ( $names as $name )
        {
            $childID = $parentID ? $this->findFolder( $parentID, $name, $rule ) : 0;
            if ( !$childID )
                $missing[] = $name;
            $parentID = $childID;
        }
        return $missing;
    }

    /**
     * The dated folder for the names below $archive, created where missing.
     *
     * @return eZContentObjectTreeNode
     */
    protected function ensureFolders( eZContentObjectTreeNode $archive, array $names, array $rule, $sectionID, expContentArchiveReport $report )
    {
        $parentID = (int)$archive->attribute( 'node_id' );
        foreach ( $names as $name )
        {
            $childID = $this->findFolder( $parentID, $name, $rule );
            if ( !$childID )
            {
                $params = array( 'parent_node_id' => $parentID, 'class_identifier' => $rule['folder_class'],
                                 'creator_id' => $this->userID, 'attributes' => array( $rule['folder_name_attribute'] => $name ) );
                if ( $sectionID )
                    $params['section_id'] = $sectionID;
                $object = eZContentFunctions::createAndPublishObject( $params );
                if ( !$object instanceof eZContentObject || !$object->mainNode() )
                    throw new RuntimeException( "could not create the folder \"$name\" below node $parentID" );
                $childID = (int)$object->attribute( 'main_node_id' );
                $this->folders[$parentID . '/' . $name] = $childID;
                $this->note( $report, 'created the folder ' . $object->mainNode()->attribute( 'url_alias' ) . " (node $childID)" );
                $this->log( "created folder \"$name\" node $childID below node $parentID" );
            }
            $parentID = $childID;
        }
        $folder = eZContentObjectTreeNode::fetch( $parentID );
        if ( !$folder instanceof eZContentObjectTreeNode )
            throw new RuntimeException( "the archive folder node $parentID cannot be read" );
        return $folder;
    }

    /**
     * The node id of the child folder of $parentID named $name, 0 when there is none.
     *
     * @return int
     */
    protected function findFolder( $parentID, $name, array $rule )
    {
        $key = $parentID . '/' . $name;
        if ( isset( $this->folders[$key] ) )
            return $this->folders[$key];
        $children = eZContentObjectTreeNode::subTreeByNodeID( array(
            'Depth' => 1, 'DepthOperator' => 'eq', 'Limitation' => array(), 'IgnoreVisibility' => true,
            'ClassFilterType' => 'include', 'ClassFilterArray' => array( $rule['folder_class'] ),
            'AttributeFilter' => array( array( 'name', '=', $name ) ), 'Limit' => 5 ), $parentID );
        $id = 0;
        foreach ( is_array( $children ) ? $children : array() as $child )
        {
            if ( (string)$child->attribute( 'name' ) === (string)$name )
            {
                $id = (int)$child->attribute( 'node_id' );
                break;
            }
        }
        if ( $id )
            $this->folders[$key] = $id;
        return $id;
    }

    /**
     * Moves a node the way content/action MoveNode does.
     *
     * @return bool
     */
    public static function move( $nodeID, $objectID, $newParentID )
    {
        if ( eZOperationHandler::operationIsAvailable( 'content_move' ) )
        {
            $result = eZOperationHandler::execute( 'content', 'move', array( 'node_id' => (int)$nodeID, 'object_id' => (int)$objectID,
                                                                             'new_parent_node_id' => (int)$newParentID ), null, true );
            if ( is_array( $result ) && isset( $result['status'] ) && $result['status'] != eZModuleOperationInfo::STATUS_CONTINUE )
                return false;
        }
        else
        {
            $result = eZContentOperationCollection::moveNode( (int)$nodeID, (int)$objectID, (int)$newParentID );
            if ( empty( $result['status'] ) )
                return false;
        }
        $moved = eZContentObjectTreeNode::fetch( (int)$nodeID, false, false );
        return is_array( $moved ) && (int)$moved['parent_node_id'] === (int)$newParentID;
    }

    /**
     * @param int $nodeID
     * @param int $sectionID
     */
    public static function setSection( $nodeID, $sectionID )
    {
        $params = array( 'node_id' => (int)$nodeID, 'selected_section_id' => (int)$sectionID, 'update_search_indexes' => true );
        if ( eZOperationHandler::operationIsAvailable( 'content_updatesection' ) )
            eZOperationHandler::execute( 'content', 'updatesection', $params, null, true );
        else
            eZContentOperationCollection::updateSection( (int)$nodeID, (int)$sectionID );
    }

    /**
     * @param int $objectID
     * @param int $stateID
     */
    public static function setState( $objectID, $stateID )
    {
        eZOperationHandler::execute( 'content', 'updateobjectstate', array( 'object_id' => (int)$objectID, 'state_id_list' => array( (int)$stateID ) ), null, true );
    }

    /**
     * Does the old URL still lead to the node? After a move the kernel keeps the old path as a history entry, and
     * a request for it is answered with a 301 redirect to the new path: translate() returns that new path then.
     *
     * @param string $oldUrl without the leading slash
     * @param string $newUrl the node's URL now, without the leading slash
     * @param int $nodeID
     * @return bool
     */
    public static function historyKept( $oldUrl, $newUrl, $nodeID )
    {
        $uri = (string)$oldUrl;
        $result = eZURLAliasML::translate( $uri );
        if ( is_string( $result ) )
            return trim( $result, '/' ) === trim( (string)$newUrl, '/' );
        return $result === true && trim( $uri, '/' ) === 'content/view/full/' . (int)$nodeID;
    }

    /**
     * The URL entries of a node as they are now: one per language, each its parent entry and its text. Read before
     * a move, they say exactly where the old URL lives in the URL table, whatever path prefix a siteaccess hides.
     *
     * @param int $nodeID
     * @return array[] each: parent (int), text (string), lang_mask (int)
     */
    public static function urlElements( $nodeID )
    {
        $filter = new eZURLAliasQuery();
        $filter->actions = array( 'eznode:' . (int)$nodeID );
        $filter->type = 'name';
        $filter->limit = false;
        $out = array();
        foreach ( (array)$filter->fetchAll() as $element )
        {
            if ( !(int)$element->attribute( 'is_original' ) )
                continue;
            $key = $element->attribute( 'parent' ) . '/' . $element->attribute( 'text' );
            $out[$key] = array( 'parent' => (int)$element->attribute( 'parent' ), 'text' => (string)$element->attribute( 'text' ),
                                'lang_mask' => (int)$element->attribute( 'lang_mask' ) );
        }
        return array_values( $out );
    }

    /**
     * Stores the old URL of a moved node as a custom alias that redirects to the node (KeepOldUrl=alias).
     *
     * The kernel keeps the old URL as a history entry by itself, but a history entry is given away: when a new
     * page with the same name is published where the archived one was, it takes the old URL over, and the archived
     * page loses it. A custom alias is not given away (the new page gets "name2" instead), so archived URLs stay
     * permanent. The alias redirects (301) to the node's current URL, as the history entry did.
     *
     * @param array[] $oldElements from urlElements(), read before the move
     * @param eZContentObjectTreeNode $node the node at its new place
     * @return bool true when every old entry is pinned
     */
    public static function pinOldUrl( array $oldElements, eZContentObjectTreeNode $node )
    {
        if ( !$oldElements )
            return false;
        $nodeID = (int)$node->attribute( 'node_id' );
        $object = $node->object();
        $now = self::urlElements( $nodeID );
        $linkID = false;
        foreach ( (array)eZURLAliasML::fetchByAction( 'eznode', $nodeID ) as $element )
        {
            if ( (int)$element->attribute( 'is_original' ) && !(int)$element->attribute( 'is_alias' ) )
            {
                $linkID = (int)$element->attribute( 'id' );
                break;
            }
        }
        $language = eZContentLanguage::fetch( (int)$object->attribute( 'initial_language_id' ) );
        $alwaysMask = (int)$object->attribute( 'language_mask' ) & 1;
        $ok = true;
        foreach ( $oldElements as $old )
        {
            // the old entry is the node's own again (moved back): nothing to pin
            foreach ( $now as $current )
            {
                if ( $current['parent'] === $old['parent'] && $current['text'] === $old['text'] )
                    continue 2;
            }
            $result = eZURLAliasML::storePath( $old['text'], 'eznode:' . $nodeID, $language ? $language : false, $linkID,
                                               $alwaysMask, $old['parent'], true, false, false, true );
            $ok = $ok && is_array( $result ) && $result['status'] === true;
        }
        return $ok;
    }

    protected function note( expContentArchiveReport $report, $line )
    {
        $report->note( $line );
        $this->say( $line );
    }

    protected function say( $line )
    {
        if ( $this->say )
            call_user_func( $this->say, $line );
    }

    protected function log( $line )
    {
        $file = (string)self::setting( 'LogFile', 'content_archive.log' );
        if ( $file !== '' )
            eZLog::write( $line, $file );
    }
}
