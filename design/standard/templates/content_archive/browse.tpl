{* content_archive/browse: the calendar of a rule's archive and the items of one dated folder.
   Variables: calendar, items (null on the calendar page), rule, path, offset, limit, view_parameters. *}
<div class="exp-archive">
    <div class="exp-archive__nav">
        {include uri='design:content_archive/calendar.tpl' calendar=$calendar current=$path}
    </div>
    <section class="exp-archive__main">
    {if $items}
        <h1 class="exp-archive__heading">{$items.label|wash}</h1>
        <p class="exp-archive__summary">{'%count items in the archive'|i18n( 'extension/exp_content_archive', '', hash( '%count', $items.count ) )}</p>
        <ul class="exp-archive__items">
        {foreach $items.entries as $entry}
            <li class="exp-archive__item">
                <a href={$entry.node.url_alias|ezurl}>{$entry.node.name|wash}</a>
                {if $entry.date}<span class="exp-archive__date">{$entry.date|l10n( 'shortdate' )}</span>{/if}
            </li>
        {/foreach}
        </ul>
        {include name=navigator uri='design:navigator/google.tpl' page_uri=concat( 'content_archive/browse/', $rule, '/', $path )
                 item_count=$items.count view_parameters=$view_parameters item_limit=$limit}
    {else}
        <h1 class="exp-archive__heading">{$calendar.title|wash}</h1>
        <p class="exp-archive__summary">{'%count items in the archive. Choose a year or a month.'|i18n( 'extension/exp_content_archive', '', hash( '%count', $calendar.count ) )}</p>
    {/if}
    </section>
</div>
