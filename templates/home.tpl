{extends file="layout.tpl"}
{block name="content"}
    {foreach $page->sections as $section}
        <section class="category-section">
            <header class="category-section__head">
                <h2 class="category-section__title"><a class="category-section__title-link" href="{category_url slug=$section->category->slug}">{$section->category->name|upper}</a></h2>
                <a class="category-section__all-link" href="{category_url slug=$section->category->slug}">View All</a>
            </header>
            <div class="article-grid">
                {foreach $section->articles as $article}
                    {assign var="isSpare" value=($article@index == 3)}
                    {include file="partials/article-card.tpl" article=$article isSpare=$isSpare}
                {/foreach}
            </div>
        </section>
    {foreachelse}
        <p>No articles yet</p>
    {/foreach}
{/block}
