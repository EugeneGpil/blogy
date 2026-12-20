{assign var="itemClass" value="article-card article-grid__item"}
{if $isSpare|default:false}
    {assign var="itemClass" value="$itemClass article-grid__item--spare"}
{/if}
<article class="{$itemClass}">
    {assign var="cover" value=$article->images->pickCover()}
    <a class="article-card__image-link" href="{article_url slug=$article->slug}">
        {include file="partials/article-picture.tpl" article=$article cover=$cover imageClass="article-card__image" loading="lazy"}
    </a>
    <div class="article-card__body">
        <h3 class="article-card__title"><a class="article-card__title-link" href="{article_url slug=$article->slug}">{$article->title}</a></h3>
        <time class="article-card__date" datetime="{$article->publishedAt->format('Y-m-d')}">{$article->publishedAt->format('F j, Y')}</time>
        <p class="article-card__description">{$article->announce}</p>
        <a class="article-card__more" href="{article_url slug=$article->slug}">Continue Reading</a>
    </div>
</article>
