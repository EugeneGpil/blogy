{if $pagination->pages > 1}
    <nav class="pagination" aria-label="Pages">
        {if $pagination->hasPrevious()}
            <a class="pagination__link" href="{$pageUrlPrefix}{$pagination->page - 1}" aria-label="Previous page">&laquo;</a>
        {/if}
        {foreach $pagination->pageLinks as $number}
            {if $number == $pagination->page}
                <a class="pagination__link pagination__link--current" href="{$pageUrlPrefix}{$number}" aria-current="page">{$number}</a>
            {else}
                <a class="pagination__link" href="{$pageUrlPrefix}{$number}">{$number}</a>
            {/if}
        {/foreach}
        {if $pagination->hasNext()}
            <a class="pagination__link" href="{$pageUrlPrefix}{$pagination->page + 1}" aria-label="Next page">&raquo;</a>
        {/if}
    </nav>
{/if}
