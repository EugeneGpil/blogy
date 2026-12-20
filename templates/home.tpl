{extends file="layout.tpl"}
{block name="content"}
    {foreach $page->sections as $section}
        <section class="category-section">
            <header class="category-section__head">
                <h2 class="category-section__title">{$section->category->name|upper}</h2>
                <a class="category-section__all-link" href="/category?id={$section->category->id}">View All</a>
            </header>
            <div class="article-grid">
                {foreach $section->articles as $article}
                    {include file="partials/article-card.tpl" article=$article}
                {/foreach}
            </div>
        </section>
    {foreachelse}
        <p>No articles yet</p>
    {/foreach}
{/block}
