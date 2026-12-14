{* Year/month navigation of an archive.
   Parameters: calendar (from exp_content_archive_calendar() or fetch( 'content_archive', 'calendar' )),
               current (optional, the path shown now, e.g. "2024/05"). *}
{if is_unset( $current )}{def $current = ''}{/if}
<nav class="exp-archive-calendar" aria-label="{'Archive by date'|i18n( 'extension/exp_content_archive' )}">
    <h2 class="exp-archive-calendar__title">{$calendar.title|wash}</h2>
    <ul class="exp-archive-calendar__years">
    {foreach $calendar.children as $year}
        <li class="exp-archive-calendar__year">
            <a href={concat( 'content_archive/browse/', $calendar.rule, '/', $year.path )|ezurl}{if $current|eq( $year.path )} aria-current="page"{/if}>{$year.label|wash}</a>
            <span class="exp-archive-calendar__count">{$year.count}</span>
            {if $year.children|count}
            <ul class="exp-archive-calendar__months">
            {foreach $year.children as $month}
                <li class="exp-archive-calendar__month">
                    <a href={concat( 'content_archive/browse/', $calendar.rule, '/', $month.path )|ezurl}{if $current|eq( $month.path )} aria-current="page"{/if}>{$month.label|wash}</a>
                    <span class="exp-archive-calendar__count">{$month.count}</span>
                </li>
            {/foreach}
            </ul>
            {/if}
        </li>
    {/foreach}
    </ul>
</nav>
