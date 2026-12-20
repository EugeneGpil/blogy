{extends file="layout.tpl"}
{block name="title"}{$page->article->title} - Blogy{/block}
{block name="content"}
    {assign var="article" value=$page->article}
    {assign var="cover" value=$article->images->pickCover()}
    <article class="article">
        <header class="article__head">
            <h1 class="article__title">{$article->title}</h1>
            <p class="article__meta">
                {if $article->publishedAt}
                    <time class="article__date" datetime="{$article->publishedAt->format('Y-m-d')}">{$article->publishedAt->format('F j, Y')}</time>
                {/if}
                <span class="article__views">{$article->views} views</span>
            </p>
            {if $page->categories}
                <ul class="article__categories">
                    {foreach $page->categories as $category}
                        <li class="article__category"><a class="article__category-link" href="{category_url slug=$category->slug}">{$category->name}</a></li>
                    {/foreach}
                </ul>
            {/if}
        </header>
        {include file="partials/article-picture.tpl" article=$article cover=$cover imageClass="article__image"}
        <p class="article__announce">{$article->announce}</p>
        <div class="article__content">
            {foreach $article->splitParagraphs() as $paragraph}
                <p class="article__paragraph">{$paragraph}</p>
            {/foreach}
        </div>
    </article>
    {if $page->similar}
        <section class="similar">
            <h2 class="similar__title">Similar articles</h2>
            <div class="article-grid">
                {foreach $page->similar as $item}
                    {assign var="isSpare" value=($item@index == 3)}
                    {include file="partials/article-card.tpl" article=$item isSpare=$isSpare}
                {/foreach}
            </div>
        </section>
    {/if}
{/block}
