{extends file="layout.tpl"}
{block name="title"}{$page->category->name} - Blogy{/block}
{block name="content"}
    <header class="category-head">
        <h1 class="category-head__title">{$page->category->name}</h1>
        {if $page->category->description !== ''}
            <p class="category-head__description">{$page->category->description}</p>
        {/if}
    </header>
    {if $page->articles}
        <nav class="sort" aria-label="Sorting">
            {foreach $page->sortLinks as $link}
                {if $link->isCurrent}
                    <a class="sort__link sort__link--current" href="{$link->url}">
                        {$link->label}
                        {if $page->direction->isAsc()}&uarr;{else}&darr;{/if}
                    </a>
                {else}
                    <a class="sort__link" href="{$link->url}">{$link->label}</a>
                {/if}
            {/foreach}
        </nav>
        <div class="article-grid">
            {foreach $page->articles as $article}
                {include file="partials/article-card.tpl" article=$article}
            {/foreach}
        </div>
        {include file="partials/pagination.tpl" pagination=$page->pagination pageUrlPrefix=$page->pageUrlPrefix}
    {else}
        <p>No articles yet</p>
    {/if}
{/block}
